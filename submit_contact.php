<?php
require_once 'session_config.php';
require_once 'db_connect.php';
require_once 'CskhService.php';
require_once 'login_rate_limiter.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['status' => 'error', 'message' => 'Phương thức không hợp lệ.'], 405);
}

requireCsrfToken();

// Yêu cầu khách hàng (hoặc nhân viên) phải đăng nhập trước khi gửi yêu cầu hỗ trợ
$userId  = isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null;
$adminId = isset($_SESSION['admin_id']) ? (int)$_SESSION['admin_id'] : null;

if ($userId === null && $adminId === null) {
    jsonResponse([
        'status'  => 'unauthorized',
        'message' => 'Vui lòng đăng ký hoặc đăng nhập tài khoản trước khi gửi yêu cầu hỗ trợ!'
    ], 401);
}

// Rate limit: tối đa 5 yêu cầu / 60 giây
$rateKey = $userId !== null ? 'u_' . $userId : 'a_' . $adminId;
if ($rateMsg = checkAndConsumeRateLimit($conn, 'submit_contact', $rateKey, 5, 60)) {
    jsonResponse(['status' => 'error', 'message' => $rateMsg], 429);
}

$customer_name    = trim($_POST['fullname'] ?? '');
$phone            = trim($_POST['phone'] ?? '');
$email            = trim($_POST['email'] ?? '');
$vehicle_interest = trim($_POST['car_model'] ?? '');
$content          = trim($_POST['message'] ?? '');

$service    = new CskhService();
$validation = $service->validateContactInput($customer_name, $phone, $content, $email);

if (!$validation['valid']) {
    jsonResponse(['status' => 'error', 'message' => $validation['message']], 422);
}

// Chống gửi yêu cầu trùng lặp trong vòng 60 giây
$dupStmt = $conn->prepare(
    "SELECT request_code FROM contact_requests
     WHERE phone = ? AND content = ? AND created_at >= DATE_SUB(NOW(), INTERVAL 60 SECOND)
     LIMIT 1"
);
$dupStmt->bind_param("ss", $phone, $content);
$dupStmt->execute();
$dupRow = $dupStmt->get_result()->fetch_assoc();
$dupStmt->close();

if ($dupRow) {
    jsonResponse([
        'status'       => 'error',
        'message'      => 'Yêu cầu có nội dung tương tự vừa được gửi trước đó (Mã: ' . $dupRow['request_code'] . '). Vui lòng không gửi trùng lặp!'
    ], 409);
}

$request_code = $service->generateRequestCode();
$emailParam   = $email !== '' ? $email : null;
$vehicleParam = $vehicle_interest !== '' ? $vehicle_interest : null;

$conn->begin_transaction();
try {
    $stmt = $conn->prepare(
        "INSERT INTO contact_requests (request_code, user_id, customer_name, phone, email, vehicle_interest, content)
         VALUES (?, ?, ?, ?, ?, ?, ?)"
    );
    $stmt->bind_param("sisssss", $request_code, $userId, $customer_name, $phone, $emailParam, $vehicleParam, $content);
    $stmt->execute();
    $newRequestId = $stmt->insert_id;
    $stmt->close();

    // Ghi lịch sử trạng thái ban đầu
    $histStmt = $conn->prepare(
        "INSERT INTO request_status_history (request_id, old_status, new_status, changed_by) VALUES (?, NULL, 'Chưa xử lý', NULL)"
    );
    $histStmt->bind_param("i", $newRequestId);
    $histStmt->execute();
    $histStmt->close();

    // Liên kết request_id vào phiên chat hiện tại nếu thuộc đúng phiên người dùng
    if (!empty($_SESSION['chat_session_code'])) {
        $sessCode = $_SESSION['chat_session_code'];
        $linkChat = $conn->prepare(
            "UPDATE chat_conversations
             SET request_id = ?, user_id = COALESCE(user_id, ?), customer_name = ?, customer_phone = ?, customer_email = ?
             WHERE session_code = ? AND status != 'closed'"
        );
        $linkChat->bind_param("iissss", $newRequestId, $userId, $customer_name, $phone, $emailParam, $sessCode);
        $linkChat->execute();
        $linkChat->close();
    }

    $conn->commit();

    jsonResponse([
        'status'       => 'success',
        'message'      => 'Gửi yêu cầu thành công!',
        'request_code' => $request_code
    ]);
} catch (Throwable $e) {
    $conn->rollback();
    error_log('[AutoCare submit_contact] ' . $e->getMessage());
    jsonResponse(['status' => 'error', 'message' => 'Có lỗi xảy ra khi lưu yêu cầu. Vui lòng thử lại!'], 500);
}
?>
