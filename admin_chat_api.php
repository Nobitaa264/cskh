<?php
require_once 'session_config.php';
require_once 'db_connect.php';

if (!isset($_SESSION['admin_id'])) {
    jsonResponse(['status' => 'unauthorized', 'message' => 'Vui lòng đăng nhập!'], 401);
}

$action    = $_GET['action'] ?? $_POST['action'] ?? '';
$adminId   = (int)$_SESSION['admin_id'];
$adminRole = $_SESSION['admin_role'] ?? 'staff';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireCsrfToken();
}

// 1. Lấy danh sách các phiên chat đang chờ ('waiting'), đang xử lý ('assigned') hoặc mới đóng ('closed')
if ($action === 'get_waiting_chats') {
    $sql = "SELECT c.*, cr.request_code, cr.vehicle_interest,
            au.full_name AS assigned_admin_name,
            (SELECT message_content FROM chat_messages WHERE conversation_id = c.conversation_id ORDER BY sent_at DESC, message_id DESC LIMIT 1) AS last_msg
            FROM chat_conversations c
            LEFT JOIN contact_requests cr ON c.request_id = cr.request_id
            LEFT JOIN admin_users au ON c.assigned_admin_id = au.id
            WHERE c.status IN ('waiting', 'assigned', 'closed')
            ORDER BY FIELD(c.status, 'waiting', 'assigned', 'closed'), c.updated_at DESC
            LIMIT 50";
    $res  = $conn->query($sql);
    $data = $res ? $res->fetch_all(MYSQLI_ASSOC) : [];
    jsonResponse(['status' => 'success', 'data' => $data]);
}

// 2. Lấy toàn bộ lịch sử tin nhắn của 1 phiên chat
if ($action === 'get_chat_detail') {
    $convId = intval($_GET['conversation_id'] ?? 0);
    if ($convId <= 0) {
        jsonResponse(['status' => 'error', 'message' => 'Mã phiên chat không hợp lệ!'], 400);
    }

    $convStmt = $conn->prepare(
        "SELECT c.*, cr.request_code, cr.vehicle_interest, cr.content AS request_content,
                au.full_name AS assigned_admin_name
         FROM chat_conversations c
         LEFT JOIN contact_requests cr ON c.request_id = cr.request_id
         LEFT JOIN admin_users au ON c.assigned_admin_id = au.id
         WHERE c.conversation_id = ?"
    );
    $convStmt->bind_param("i", $convId);
    $convStmt->execute();
    $convInfo = $convStmt->get_result()->fetch_assoc();
    $convStmt->close();

    if (!$convInfo) {
        jsonResponse(['status' => 'error', 'message' => 'Không tìm thấy phiên chat!'], 404);
    }

    $msgStmt = $conn->prepare(
        "SELECT m.*, au.full_name AS admin_name
         FROM chat_messages m
         LEFT JOIN admin_users au ON m.admin_id = au.id
         WHERE m.conversation_id = ?
         ORDER BY m.sent_at ASC, m.message_id ASC"
    );
    $msgStmt->bind_param("i", $convId);
    $msgStmt->execute();
    $messages = $msgStmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $msgStmt->close();

    jsonResponse([
        'status'       => 'success',
        'conversation' => $convInfo,
        'messages'     => $messages
    ]);
}

// 3. Nhân viên tiếp nhận & trả lời tin nhắn cho khách (chống ghi đè đồng thời)
if ($action === 'reply_chat') {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        jsonResponse(['status' => 'error', 'message' => 'Phương thức không hợp lệ!'], 405);
    }

    $convId = intval($_POST['conversation_id'] ?? 0);
    $msg    = trim($_POST['message'] ?? '');

    if ($convId <= 0 || $msg === '') {
        jsonResponse(['status' => 'error', 'message' => 'Nội dung không hợp lệ!'], 422);
    }
    if (mb_strlen($msg, 'UTF-8') > 2000) {
        jsonResponse(['status' => 'error', 'message' => 'Tin nhắn không được vượt quá 2000 ký tự!'], 422);
    }

    $conn->begin_transaction();
    try {
        // Khóa bản ghi hội thoại để tránh 2 nhân viên tiếp nhận đồng thời
        $lockStmt = $conn->prepare(
            "SELECT c.status, c.assigned_admin_id, au.full_name AS assigned_name
             FROM chat_conversations c
             LEFT JOIN admin_users au ON c.assigned_admin_id = au.id
             WHERE c.conversation_id = ? FOR UPDATE"
        );
        $lockStmt->bind_param("i", $convId);
        $lockStmt->execute();
        $conv = $lockStmt->get_result()->fetch_assoc();
        $lockStmt->close();

        if (!$conv) {
            $conn->rollback();
            jsonResponse(['status' => 'error', 'message' => 'Không tìm thấy phiên chat!'], 404);
        }

        if ($conv['status'] === 'closed') {
            $conn->rollback();
            jsonResponse(['status' => 'error', 'message' => 'Phiên chat đã kết thúc. Vui lòng mở lại phiên trước khi trả lời!'], 409);
        }

        $currentAssigned = $conv['assigned_admin_id'] !== null ? (int)$conv['assigned_admin_id'] : null;
        if ($currentAssigned !== null && $currentAssigned !== $adminId && $adminRole !== 'admin') {
            $conn->rollback();
            $holder = $conv['assigned_name'] ?: 'nhân viên khác';
            jsonResponse([
                'status'  => 'conflict',
                'message' => "Phiên chat này đã được {$holder} tiếp nhận!"
            ], 409);
        }

        $upd = $conn->prepare(
            "UPDATE chat_conversations SET status = 'assigned', assigned_admin_id = ?, updated_at = NOW()
             WHERE conversation_id = ?"
        );
        $upd->bind_param("ii", $adminId, $convId);
        $upd->execute();
        $upd->close();

        $stmt = $conn->prepare(
            "INSERT INTO chat_messages (conversation_id, sender_type, admin_id, message_content, sent_at)
             VALUES (?, 'employee', ?, ?, NOW())"
        );
        $stmt->bind_param("iis", $convId, $adminId, $msg);
        $stmt->execute();
        $stmt->close();

        $conn->commit();
        jsonResponse(['status' => 'success']);
    } catch (Throwable $e) {
        $conn->rollback();
        error_log('[AutoCare admin_chat_api reply] ' . $e->getMessage());
        jsonResponse(['status' => 'error', 'message' => 'Lỗi hệ thống khi gửi phản hồi!'], 500);
    }
}

// 4. Đóng phiên chat khi hỗ trợ xong
if ($action === 'close_chat') {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        jsonResponse(['status' => 'error', 'message' => 'Phương thức không hợp lệ!'], 405);
    }

    $convId = intval($_POST['conversation_id'] ?? 0);
    if ($convId <= 0) {
        jsonResponse(['status' => 'error', 'message' => 'Mã phiên chat không hợp lệ!'], 400);
    }

    $conn->begin_transaction();
    try {
        $lockStmt = $conn->prepare(
            "SELECT status, assigned_admin_id FROM chat_conversations WHERE conversation_id = ? FOR UPDATE"
        );
        $lockStmt->bind_param("i", $convId);
        $lockStmt->execute();
        $conv = $lockStmt->get_result()->fetch_assoc();
        $lockStmt->close();

        if (!$conv) {
            $conn->rollback();
            jsonResponse(['status' => 'error', 'message' => 'Không tìm thấy phiên chat!'], 404);
        }

        if ($conv['status'] === 'closed') {
            $conn->rollback();
            jsonResponse(['status' => 'error', 'message' => 'Phiên chat này đã được đóng trước đó!'], 409);
        }

        $currentAssigned = $conv['assigned_admin_id'] !== null ? (int)$conv['assigned_admin_id'] : null;
        if ($currentAssigned !== null && $currentAssigned !== $adminId && $adminRole !== 'admin') {
            $conn->rollback();
            jsonResponse(['status' => 'forbidden', 'message' => 'Chỉ nhân viên đang phụ trách hoặc Admin mới được đóng phiên chat này!'], 403);
        }

        $sysMsg  = "Nhân viên CSKH đã kết thúc phiên hỗ trợ. Nếu cần tư vấn thêm, bạn có thể nhắn tin để bắt đầu phiên mới!";
        $msgStmt = $conn->prepare(
            "INSERT INTO chat_messages (conversation_id, sender_type, message_content, sent_at)
             VALUES (?, 'chatbot', ?, NOW())"
        );
        $msgStmt->bind_param("is", $convId, $sysMsg);
        $msgStmt->execute();
        $msgStmt->close();

        $upd = $conn->prepare("UPDATE chat_conversations SET status = 'closed', updated_at = NOW() WHERE conversation_id = ?");
        $upd->bind_param("i", $convId);
        $upd->execute();
        $upd->close();

        $conn->commit();
        jsonResponse(['status' => 'success', 'message' => 'Đã đóng phiên chat!']);
    } catch (Throwable $e) {
        $conn->rollback();
        error_log('[AutoCare admin_chat_api close] ' . $e->getMessage());
        jsonResponse(['status' => 'error', 'message' => 'Lỗi hệ thống khi đóng phiên chat!'], 500);
    }
}

// 5. Mở lại phiên chat đã đóng (chỉ Admin)
if ($action === 'reopen_chat') {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        jsonResponse(['status' => 'error', 'message' => 'Phương thức không hợp lệ!'], 405);
    }
    if ($adminRole !== 'admin') {
        jsonResponse(['status' => 'forbidden', 'message' => 'Chỉ Quản trị viên mới được mở lại phiên chat đã đóng!'], 403);
    }

    $convId = intval($_POST['conversation_id'] ?? 0);
    if ($convId <= 0) {
        jsonResponse(['status' => 'error', 'message' => 'Mã phiên chat không hợp lệ!'], 400);
    }

    $upd = $conn->prepare("UPDATE chat_conversations SET status = 'waiting', updated_at = NOW() WHERE conversation_id = ? AND status = 'closed'");
    $upd->bind_param("i", $convId);
    $upd->execute();
    $affected = $upd->affected_rows;
    $upd->close();

    if ($affected === 0) {
        jsonResponse(['status' => 'error', 'message' => 'Phiên chat không tồn tại hoặc chưa ở trạng thái đóng!'], 409);
    }

    jsonResponse(['status' => 'success', 'message' => 'Đã mở lại phiên chat!']);
}

jsonResponse(['status' => 'error', 'message' => 'Hành động không hợp lệ!'], 400);
?>
