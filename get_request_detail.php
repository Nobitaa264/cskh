<?php
require_once 'session_config.php';
header('Content-Type: application/json; charset=utf-8');
require_once 'db_connect.php';

$code = trim($_GET['code'] ?? '');

if (empty($code)) {
    echo json_encode(['status' => 'error', 'message' => 'Vui lòng nhập mã yêu cầu!']);
    exit;
}

// Xác định người dùng đang truy vấn
$isAdmin    = isset($_SESSION['admin_id']);
$isCustomer = isset($_SESSION['user_id']);

// 1. Lấy thông tin yêu cầu theo mã
$stmt = $conn->prepare(
    "SELECT request_id, request_code, customer_name, phone, email, vehicle_interest,
            content, status, response_content, processed_by, created_at
     FROM contact_requests
     WHERE request_code = ?"
);
$stmt->bind_param("s", $code);
$stmt->execute();
$reqResult = $stmt->get_result();

if (!($reqData = $reqResult->fetch_assoc())) {
    echo json_encode(['status' => 'error', 'message' => 'Không tìm thấy mã yêu cầu này!']);
    exit;
}

// KIỂM TRA QUYỀN TRUY CẬP:
// - Admin: xem tất cả
// - Khách hàng đã đăng nhập: chỉ xem yêu cầu khớp email/phone của mình
// - Khách chưa đăng nhập: CHỈ được xem thông tin trạng thái cơ bản (không có phản hồi nội bộ)
if (!$isAdmin && $isCustomer) {
    $userEmail = $_SESSION['user_email'] ?? '';
    $userPhone = $_SESSION['user_phone'] ?? '';
    if ($reqData['email'] !== $userEmail && $reqData['phone'] !== $userPhone) {
        echo json_encode(['status' => 'error', 'message' => 'Bạn không có quyền xem yêu cầu này!']);
        exit;
    }
}

$requestId = $reqData['request_id'];

// 2. Lấy tất cả phản hồi từ request_replies
$replyStmt = $conn->prepare(
    "SELECT rr.reply_id, rr.reply_content, rr.created_at,
            IFNULL(au.full_name, 'AutoCare Support') AS admin_name
     FROM request_replies rr
     LEFT JOIN admin_users au ON rr.admin_id = au.id
     WHERE rr.request_id = ?
     ORDER BY rr.created_at ASC"
);
$replyStmt->bind_param("i", $requestId);
$replyStmt->execute();
$repliesResult = $replyStmt->get_result();

$replies = [];
while ($row = $repliesResult->fetch_assoc()) {
    $replies[] = $row;
}

$reqData['replies_list'] = $replies;

// Nếu khách chưa đăng nhập: ẩn thông tin nhạy cảm
if (!$isAdmin && !$isCustomer) {
    unset($reqData['email'], $reqData['processed_by'], $reqData['response_content']);
}

echo json_encode(['status' => 'success', 'data' => $reqData], JSON_UNESCAPED_UNICODE);
?>
