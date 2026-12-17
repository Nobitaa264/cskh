<?php
require_once 'session_config.php';
require_once 'db_connect.php';
require_once 'CskhService.php';
require_once 'login_rate_limiter.php';

$action      = $_GET['action'] ?? $_POST['action'] ?? 'send_message';
$userId      = isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null;
$sessionCode = $_SESSION['chat_session_code'] ?? '';

// Nếu khách đã đăng nhập nhưng chưa có session_code trong PHP Session -> khôi phục phiên gần nhất chưa đóng
if ($sessionCode === '' && $userId !== null) {
    $findStmt = $conn->prepare(
        "SELECT session_code FROM chat_conversations
         WHERE user_id = ? AND status != 'closed'
         ORDER BY updated_at DESC LIMIT 1"
    );
    $findStmt->bind_param("i", $userId);
    $findStmt->execute();
    if ($found = $findStmt->get_result()->fetch_assoc()) {
        $sessionCode = $found['session_code'];
        $_SESSION['chat_session_code'] = $sessionCode;
    }
    $findStmt->close();
}

$conversationId = null;
$convStatus     = 'open';

// Kiểm tra phiên chat hiện tại trong CSDL (chỉ dựa trên session phía server, chống IDOR)
if ($sessionCode !== '') {
    $stmt = $conn->prepare("SELECT conversation_id, status, user_id FROM chat_conversations WHERE session_code = ?");
    $stmt->bind_param("s", $sessionCode);
    $stmt->execute();
    $conv = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($conv) {
        // Nếu phiên thuộc user khác -> không cho phép dùng lại
        if ($conv['user_id'] !== null && $userId !== null && (int)$conv['user_id'] !== $userId) {
            $sessionCode = '';
        } elseif ($conv['status'] === 'closed' && $action === 'send_message') {
            // Phiên cũ đã đóng và khách nhắn mới -> tạo phiên mới
            $sessionCode = '';
        } else {
            $conversationId = (int)$conv['conversation_id'];
            $convStatus     = $conv['status'];
        }
    } else {
        $sessionCode = '';
    }
}

// Khởi tạo phiên chat mới nếu chưa có
if ($sessionCode === '') {
    if ($action === 'get_history') {
        jsonResponse(['status' => 'success', 'conv_status' => 'open', 'data' => []]);
    }

    $sessionCode = 'CHAT_' . date('ymd') . '_' . strtoupper(bin2hex(random_bytes(4)));
    $_SESSION['chat_session_code'] = $sessionCode;

    $custName  = $_SESSION['user_fullname'] ?? null;
    $custPhone = $_SESSION['user_phone'] ?? null;
    $custEmail = $_SESSION['user_email'] ?? null;

    $insertConv = $conn->prepare(
        "INSERT INTO chat_conversations (session_code, user_id, customer_name, customer_phone, customer_email, status, created_at)
         VALUES (?, ?, ?, ?, ?, 'open', NOW())"
    );
    $insertConv->bind_param("sisss", $sessionCode, $userId, $custName, $custPhone, $custEmail);
    $insertConv->execute();
    $conversationId = (int)$insertConv->insert_id;
    $insertConv->close();
    $convStatus = 'open';
}

// 1. XỬ LÝ GỬI TIN NHẮN TỪ KHÁCH HÀNG
if ($action === 'send_message') {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        jsonResponse(['status' => 'error', 'message' => 'Phương thức không hợp lệ!'], 405);
    }
    requireCsrfToken();

    // Rate limit: tối đa 20 tin nhắn / 60 giây
    if ($rateMsg = checkAndConsumeRateLimit($conn, 'chat_send', $sessionCode, 20, 60)) {
        jsonResponse(['status' => 'error', 'message' => $rateMsg], 429);
    }

    $messageContent = trim($_POST['message'] ?? '');
    if ($messageContent === '') {
        jsonResponse(['status' => 'error', 'message' => 'Nội dung tin nhắn không được để trống!'], 422);
    }
    if (mb_strlen($messageContent, 'UTF-8') > 1500) {
        jsonResponse(['status' => 'error', 'message' => 'Tin nhắn không được vượt quá 1500 ký tự!'], 422);
    }

    // Chống lưu trùng nếu gửi 2 tin nhắn giống hệt nhau trong vòng 2 giây
    $dupStmt = $conn->prepare(
        "SELECT message_id FROM chat_messages
         WHERE conversation_id = ? AND sender_type = 'customer' AND message_content = ?
           AND sent_at >= DATE_SUB(NOW(), INTERVAL 2 SECOND)
         LIMIT 1"
    );
    $dupStmt->bind_param("is", $conversationId, $messageContent);
    $dupStmt->execute();
    if ($dupStmt->get_result()->num_rows > 0) {
        $dupStmt->close();
        jsonResponse([
            'status'       => 'success',
            'session_code' => $sessionCode,
            'reply'        => null,
            'duplicate'    => true
        ]);
    }
    $dupStmt->close();

    $conn->begin_transaction();
    try {
        // Lưu tin nhắn của khách hàng
        $msgStmt = $conn->prepare(
            "INSERT INTO chat_messages (conversation_id, sender_type, message_content, sent_at)
             VALUES (?, 'customer', ?, NOW())"
        );
        $msgStmt->bind_param("is", $conversationId, $messageContent);
        $msgStmt->execute();
        $msgStmt->close();

        // Cập nhật thời gian hoạt động & gắn user_id nếu mới đăng nhập
        $updTime = $conn->prepare(
            "UPDATE chat_conversations SET updated_at = NOW(), user_id = COALESCE(user_id, ?) WHERE conversation_id = ?"
        );
        $updTime->bind_param("ii", $userId, $conversationId);
        $updTime->execute();
        $updTime->close();

        // Nếu phiên chat đã được nhân viên tiếp nhận ('assigned') hoặc đang chờ ('waiting') -> không để bot chen ngang
        if ($convStatus === 'assigned' || $convStatus === 'waiting') {
            $conn->commit();
            jsonResponse([
                'status'       => 'success',
                'session_code' => $sessionCode,
                'reply'        => null,
                'conv_status'  => $convStatus,
                'is_assigned'  => ($convStatus === 'assigned'),
                'is_waiting'   => ($convStatus === 'waiting')
            ]);
        }

        // Lấy danh sách FAQ đang hoạt động và xử lý qua CskhService
        $faqRes  = $conn->query("SELECT faq_id, question, answer, keywords, is_active FROM chat_faq WHERE is_active = 1");
        $faqList = $faqRes ? $faqRes->fetch_all(MYSQLI_ASSOC) : [];

        $service   = new CskhService();
        $botResult = $service->processChatMessage($messageContent, $faqList);

        if ($botResult['type'] === 'handoff') {
            $updStatus = $conn->prepare("UPDATE chat_conversations SET status = 'waiting' WHERE conversation_id = ?");
            $updStatus->bind_param("i", $conversationId);
            $updStatus->execute();
            $updStatus->close();

            $botReply = $botResult['reply'];
            $botStmt  = $conn->prepare(
                "INSERT INTO chat_messages (conversation_id, sender_type, message_content, sent_at)
                 VALUES (?, 'chatbot', ?, NOW())"
            );
            $botStmt->bind_param("is", $conversationId, $botReply);
            $botStmt->execute();
            $botStmt->close();

            $conn->commit();
            jsonResponse([
                'status'       => 'success',
                'session_code' => $sessionCode,
                'reply'        => $botReply,
                'is_waiting'   => true
            ]);
        }

        $matchedAnswer = $botResult['reply'];
        $matchedFaqId  = $botResult['type'] === 'faq' ? (int)$botResult['faq_id'] : null;

        $botMsgStmt = $conn->prepare(
            "INSERT INTO chat_messages (conversation_id, sender_type, faq_id, message_content, sent_at)
             VALUES (?, 'chatbot', ?, ?, NOW())"
        );
        $botMsgStmt->bind_param("iis", $conversationId, $matchedFaqId, $matchedAnswer);
        $botMsgStmt->execute();
        $botMsgStmt->close();

        $conn->commit();
        jsonResponse([
            'status'       => 'success',
            'session_code' => $sessionCode,
            'reply'        => $matchedAnswer
        ]);
    } catch (Throwable $e) {
        $conn->rollback();
        error_log('[AutoCare chat_api] ' . $e->getMessage());
        jsonResponse(['status' => 'error', 'message' => 'Lỗi hệ thống khi xử lý tin nhắn!'], 500);
    }
}

// 2. XỬ LÝ LẤY LỊCH SỬ HỘI THOẠI (US14)
if ($action === 'get_history') {
    $histStmt = $conn->prepare(
        "SELECT sender_type, message_content, sent_at
         FROM chat_messages
         WHERE conversation_id = ?
         ORDER BY sent_at ASC, message_id ASC"
    );
    $histStmt->bind_param("i", $conversationId);
    $histStmt->execute();
    $messages = $histStmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $histStmt->close();

    jsonResponse([
        'status'      => 'success',
        'conv_status' => $convStatus,
        'data'        => $messages
    ]);
}

jsonResponse(['status' => 'error', 'message' => 'Hành động không hợp lệ!'], 400);
?>
