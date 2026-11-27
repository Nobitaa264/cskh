<?php
require_once 'session_config.php';
header('Content-Type: application/json; charset=utf-8');
require_once 'db_connect.php';

if (!isset($_SESSION['admin_id'])) {
    echo json_encode(['status' => 'unauthorized']);
    exit;
}

$action = $_GET['action'] ?? $_POST['action'] ?? '';
$adminId = (int)$_SESSION['admin_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireCsrfToken();
}

// 1. Lấy danh sách các phiên chat đang chờ ('waiting') hoặc đang xử lý ('assigned') kèm thông tin yêu cầu liên kết
if ($action === 'get_waiting_chats') {
    $sql = "SELECT c.*, cr.request_code, cr.vehicle_interest,
            (SELECT message_content FROM chat_messages WHERE conversation_id = c.conversation_id ORDER BY sent_at DESC, message_id DESC LIMIT 1) as last_msg
            FROM chat_conversations c
            LEFT JOIN contact_requests cr ON c.request_id = cr.request_id
            WHERE c.status IN ('waiting', 'assigned')
            ORDER BY FIELD(c.status, 'waiting', 'assigned'), c.updated_at DESC";
    $res = $conn->query($sql);
    $data = [];
    while ($r = $res->fetch_assoc()) {
        $data[] = $r;
    }
    echo json_encode(['status' => 'success', 'data' => $data], JSON_UNESCAPED_UNICODE);
    exit;
}

// 2. Lấy toàn bộ lịch sử tin nhắn của 1 phiên chat để nhân viên xem trước khi trả lời (US14)
if ($action === 'get_chat_detail') {
    $convId = intval($_GET['conversation_id'] ?? 0);
    if ($convId <= 0) {
        echo json_encode(['status' => 'error', 'message' => 'Mã phiên chat không hợp lệ!']);
        exit;
    }

    $convStmt = $conn->prepare("SELECT c.*, cr.request_code, cr.vehicle_interest, cr.content as request_content
                                FROM chat_conversations c
                                LEFT JOIN contact_requests cr ON c.request_id = cr.request_id
                                WHERE c.conversation_id = ?");
    $convStmt->bind_param("i", $convId);
    $convStmt->execute();
    $convInfo = $convStmt->get_result()->fetch_assoc();

    $msgStmt = $conn->prepare("SELECT m.*, au.full_name as admin_name
                               FROM chat_messages m
                               LEFT JOIN admin_users au ON m.admin_id = au.id
                               WHERE m.conversation_id = ?
                               ORDER BY m.sent_at ASC, m.message_id ASC");
    $msgStmt->bind_param("i", $convId);
    $msgStmt->execute();
    $res = $msgStmt->get_result();

    $messages = [];
    while ($r = $res->fetch_assoc()) {
        $messages[] = $r;
    }

    echo json_encode([
        'status' => 'success',
        'conversation' => $convInfo,
        'messages' => $messages
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// 3. Nhân viên tiếp nhận & trả lời tin nhắn cho khách
if ($action === 'reply_chat') {
    $convId = intval($_POST['conversation_id'] ?? 0);
    $msg = trim($_POST['message'] ?? '');

    if ($convId <= 0 || empty($msg)) {
        echo json_encode(['status' => 'error', 'message' => 'Nội dung không hợp lệ!']);
        exit;
    }

    $upd = $conn->prepare("UPDATE chat_conversations SET status = 'assigned', assigned_admin_id = ? WHERE conversation_id = ?");
    $upd->bind_param("ii", $adminId, $convId);
    $upd->execute();

    $stmt = $conn->prepare("INSERT INTO chat_messages (conversation_id, sender_type, admin_id, message_content, sent_at) VALUES (?, 'employee', ?, ?, NOW())");
    $stmt->bind_param("iis", $convId, $adminId, $msg);
    $stmt->execute();

    echo json_encode(['status' => 'success']);
    exit;
}

// 4. Đóng phiên chat khi hỗ trợ xong (US14 / Mục 2.2.3)
if ($action === 'close_chat') {
    $convId = intval($_POST['conversation_id'] ?? 0);
    if ($convId <= 0) {
        echo json_encode(['status' => 'error', 'message' => 'Mã phiên chat không hợp lệ!']);
        exit;
    }

    $sysMsg = "Nhân viên CSKH đã kết thúc phiên hỗ trợ. Nếu cần tư vấn thêm, bạn có thể nhắn tin để bắt đầu phiên mới!";
    $msgStmt = $conn->prepare("INSERT INTO chat_messages (conversation_id, sender_type, message_content, sent_at) VALUES (?, 'chatbot', ?, NOW())");
    $msgStmt->bind_param("is", $convId, $sysMsg);
    $msgStmt->execute();

    $upd = $conn->prepare("UPDATE chat_conversations SET status = 'closed' WHERE conversation_id = ?");
    $upd->bind_param("i", $convId);
    $upd->execute();

    echo json_encode(['status' => 'success', 'message' => 'Đã đóng phiên chat!']);
    exit;
}
?>