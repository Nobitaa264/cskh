<?php
require_once 'session_config.php';
require_once 'db_connect.php';
require_once 'CskhService.php';
require_once 'login_rate_limiter.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    jsonResponse(['status' => 'error', 'message' => 'Phương thức không hợp lệ!'], 405);
}

// Rate limit tra cứu: tối đa 30 lần / 60 giây
if ($rateMsg = checkAndConsumeRateLimit($conn, 'track_request', '', 30, 60)) {
    jsonResponse(['status' => 'error', 'message' => $rateMsg], 429);
}

$code = trim($_GET['code'] ?? '');
if (empty($code) || strlen($code) > 20) {
    jsonResponse(['status' => 'error', 'message' => 'Mã yêu cầu không hợp lệ!'], 400);
}

$isAdmin    = isset($_SESSION['admin_id']);
$isCustomer = isset($_SESSION['user_id']);
$sessionUid = $isCustomer ? (int)$_SESSION['user_id'] : null;

// 1. Lấy thông tin yêu cầu theo mã
$stmt = $conn->prepare(
    "SELECT request_id, request_code, user_id, customer_name, phone, email, vehicle_interest,
            content, status, response_content, processed_by, created_at
     FROM contact_requests
     WHERE request_code = ?"
);
$stmt->bind_param("s", $code);
$stmt->execute();
$reqData = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$reqData) {
    jsonResponse(['status' => 'error', 'message' => 'Không tìm thấy mã yêu cầu này!'], 404);
}

// 2. Kiểm tra quyền truy cập (chống IDOR)
if (!$isAdmin) {
    if ($isCustomer) {
        $ownerUid  = $reqData['user_id'] !== null ? (int)$reqData['user_id'] : null;
        $userEmail = $_SESSION['user_email'] ?? '';
        $userPhone = $_SESSION['user_phone'] ?? '';

        $isOwner = ($ownerUid !== null && $ownerUid === $sessionUid)
            || ($ownerUid === null && (
                ($userEmail !== '' && $reqData['email'] === $userEmail) ||
                ($userPhone !== '' && $reqData['phone'] === $userPhone)
            ));

        if (!$isOwner) {
            jsonResponse(['status' => 'forbidden', 'message' => 'Bạn không có quyền xem yêu cầu này!'], 403);
        }
    } elseif ($reqData['user_id'] !== null) {
        // Yêu cầu thuộc về tài khoản đã đăng ký -> yêu cầu đăng nhập để xem chi tiết
        jsonResponse([
            'status'  => 'unauthorized',
            'message' => 'Yêu cầu này thuộc tài khoản khách hàng. Vui lòng đăng nhập để xem chi tiết!'
        ], 401);
    }
}

$requestId = (int)$reqData['request_id'];

// 3. Lấy danh sách phản hồi từ request_replies
$replyStmt = $conn->prepare(
    "SELECT rr.reply_id, rr.reply_content, rr.created_at,
            IFNULL(au.full_name, 'AutoCare Support') AS admin_name
     FROM request_replies rr
     LEFT JOIN admin_users au ON rr.admin_id = au.id
     WHERE rr.request_id = ?
     ORDER BY rr.created_at ASC, rr.reply_id ASC"
);
$replyStmt->bind_param("i", $requestId);
$replyStmt->execute();
$replies = $replyStmt->get_result()->fetch_all(MYSQLI_ASSOC);
$replyStmt->close();

$reqData['replies_list'] = $replies;

// 4. Nếu là Admin -> kèm lịch sử thay đổi trạng thái
if ($isAdmin) {
    $histStmt = $conn->prepare(
        "SELECT h.old_status, h.new_status, h.changed_at, IFNULL(au.full_name, 'Hệ thống') AS changed_by_name
         FROM request_status_history h
         LEFT JOIN admin_users au ON h.changed_by = au.id
         WHERE h.request_id = ?
         ORDER BY h.changed_at ASC, h.history_id ASC"
    );
    $histStmt->bind_param("i", $requestId);
    $histStmt->execute();
    $reqData['status_history'] = $histStmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $histStmt->close();
}

// 5. Nếu khách vãng lai tra cứu yêu cầu cũ (chưa gắn user_id) -> ẩn/che thông tin nhạy cảm
if (!$isAdmin && !$isCustomer) {
    $svc = new CskhService();
    $reqData['phone'] = $svc->maskPhone($reqData['phone']);
    unset($reqData['email'], $reqData['processed_by'], $reqData['response_content'], $reqData['user_id']);
}

jsonResponse(['status' => 'success', 'data' => $reqData]);
?>
