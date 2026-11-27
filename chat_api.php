<?php
require_once 'session_config.php';
header('Content-Type: application/json; charset=utf-8');
require_once 'db_connect.php';

$action = $_GET['action'] ?? $_POST['action'] ?? 'send_message';
$sessionCode = $_POST['session_code'] ?? $_SESSION['chat_session_code'] ?? '';

$conversationId = null;
$convStatus = 'open';

// Kiểm tra phiên chat hiện tại trong CSDL
if (!empty($sessionCode)) {
    $stmt = $conn->prepare("SELECT conversation_id, status FROM chat_conversations WHERE session_code = ?");
    $stmt->bind_param("s", $sessionCode);
    $stmt->execute();
    $convResult = $stmt->get_result();

    if ($conv = $convResult->fetch_assoc()) {
        // Nếu phiên cũ đã bị Admin đóng ('closed') và khách nhắn tin mới -> tạo phiên mới
        if ($conv['status'] === 'closed' && $action === 'send_message') {
            $sessionCode = '';
        } else {
            $conversationId = $conv['conversation_id'];
            $convStatus = $conv['status'];
        }
    } else {
        $sessionCode = '';
    }
}

// Khởi tạo phiên chat mới nếu chưa có
if (empty($sessionCode)) {
    $sessionCode = 'CHAT_' . time() . '_' . rand(1000, 9999);
    $_SESSION['chat_session_code'] = $sessionCode;

    $insertConv = $conn->prepare("INSERT INTO chat_conversations (session_code, status, created_at) VALUES (?, 'open', NOW())");
    $insertConv->bind_param("s", $sessionCode);
    $insertConv->execute();
    $conversationId = $insertConv->insert_id;
    $convStatus = 'open';
}

// 1. XỬ LÝ GỬI TIN NHẮN TỪ KHÁCH HÀNG
if ($action === 'send_message') {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        echo json_encode(['status' => 'error', 'message' => 'Phương thức không hợp lệ!']);
        exit;
    }
    requireCsrfToken();
    $messageContent = trim($_POST['message'] ?? '');

    if (empty($messageContent)) {
        echo json_encode(['status' => 'error', 'message' => 'Nội dung tin nhắn không được để trống!']);
        exit;
    }

    // Lưu tin nhắn của khách hàng
    $msgStmt = $conn->prepare("INSERT INTO chat_messages (conversation_id, sender_type, message_content, sent_at) VALUES (?, 'customer', ?, NOW())");
    $msgStmt->bind_param("is", $conversationId, $messageContent);
    $msgStmt->execute();

    // Cập nhật thời gian hoạt động của phiên chat (Prepared Statement)
    $updTime = $conn->prepare("UPDATE chat_conversations SET updated_at = NOW() WHERE conversation_id = ?");
    $updTime->bind_param("i", $conversationId);
    $updTime->execute();
    $updTime->close();

    // Nếu phiên chat đã được nhân viên tiếp nhận ('assigned') hoặc đang chờ ('waiting'), không để bot chen ngang
    if ($convStatus === 'assigned') {
        echo json_encode([
            'status' => 'success',
            'session_code' => $sessionCode,
            'reply' => null,
            'is_assigned' => true
        ]);
        exit;
    }

    // Kiểm tra yêu cầu gặp nhân viên (US13)
    $loweredMsg = mb_strtolower($messageContent, 'UTF-8');
    if (
        strpos($loweredMsg, 'gặp nhân viên') !== false ||
        strpos($loweredMsg, 'tư vấn viên') !== false ||
        strpos($loweredMsg, 'người thật') !== false
    ) {
        $updStatus = $conn->prepare("UPDATE chat_conversations SET status = 'waiting' WHERE conversation_id = ?");
        $updStatus->bind_param("i", $conversationId);
        $updStatus->execute();

        $botReply = "Yêu cầu của bạn đã được ghi nhận. Hệ thống đang kết nối bạn tới nhân viên CSKH, vui lòng đợi trong giây lát!";

        $botStmt = $conn->prepare("INSERT INTO chat_messages (conversation_id, sender_type, message_content, sent_at) VALUES (?, 'chatbot', ?, NOW())");
        $botStmt->bind_param("is", $conversationId, $botReply);
        $botStmt->execute();

        echo json_encode([
            'status' => 'success',
            'session_code' => $sessionCode,
            'reply' => $botReply,
            'is_waiting' => true
        ]);
        exit;
    }

    // Tìm kiếm câu trả lời FAQ tự động (US05)
    $faqStmt = $conn->query("SELECT faq_id, question, answer, keywords FROM chat_faq WHERE is_active = 1");
    $matchedAnswer = null;
    $matchedFaqId = null;

    while ($faq = $faqStmt->fetch_assoc()) {
        $keywords = array_map('trim', explode(',', $faq['keywords']));
        foreach ($keywords as $kw) {
            if (!empty($kw) && strpos($loweredMsg, mb_strtolower($kw, 'UTF-8')) !== false) {
                $matchedAnswer = $faq['answer'];
                $matchedFaqId = $faq['faq_id'];
                break 2;
            }
        }
    }

    if (!$matchedAnswer) {
        $matchedAnswer = "Cảm ơn bạn đã liên hệ AutoCare! Tôi chưa hiểu rõ câu hỏi của bạn. Bạn có thể chọn các nút câu hỏi nhanh bên dưới hoặc bấm 'Gặp nhân viên' để được hỗ trợ trực tiếp.";
    }

    $botMsgStmt = $conn->prepare("INSERT INTO chat_messages (conversation_id, sender_type, faq_id, message_content, sent_at) VALUES (?, 'chatbot', ?, ?, NOW())");
    $botMsgStmt->bind_param("iis", $conversationId, $matchedFaqId, $matchedAnswer);
    $botMsgStmt->execute();

    echo json_encode([
        'status' => 'success',
        'session_code' => $sessionCode,
        'reply' => $matchedAnswer
    ]);
    exit;
}

// 2. XỬ LÝ LẤY LỊCH SỬ HỘI THOẠI (US14)
if ($action === 'get_history') {
    $histStmt = $conn->prepare("SELECT sender_type, message_content, sent_at FROM chat_messages WHERE conversation_id = ? ORDER BY sent_at ASC, message_id ASC");
    $histStmt->bind_param("i", $conversationId);
    $histStmt->execute();
    $res = $histStmt->get_result();

    $messages = [];
    while ($r = $res->fetch_assoc()) {
        $messages[] = $r;
    }

    echo json_encode([
        'status' => 'success',
        'conv_status' => $convStatus,
        'data' => $messages
    ]);
    exit;
}
?>