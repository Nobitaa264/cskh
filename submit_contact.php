<?php
require_once 'session_config.php';
require_once 'db_connect.php';
require_once 'CskhService.php';

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['status' => 'error', 'message' => 'Phương thức không hợp lệ.']);
    exit;
}

requireCsrfToken();

// Yêu cầu khách hàng (hoặc nhân viên) phải đăng nhập trước khi gửi yêu cầu hỗ trợ
if (!isset($_SESSION['user_id']) && !isset($_SESSION['admin_id'])) {
    http_response_code(401);
    echo json_encode([
        'status'  => 'unauthorized',
        'message' => 'Vui lòng đăng ký hoặc đăng nhập tài khoản trước khi gửi yêu cầu hỗ trợ!'
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

$customer_name    = trim($_POST['fullname'] ?? '');
$phone            = trim($_POST['phone'] ?? '');
$email            = trim($_POST['email'] ?? '');
$vehicle_interest = trim($_POST['car_model'] ?? '');
$content          = trim($_POST['message'] ?? '');

// Validate bằng CskhService (nhất quán với Unit Test)
$service    = new CskhService();
$validation = $service->validateContactInput($customer_name, $phone, $content);

if (!$validation['valid']) {
    echo json_encode(['status' => 'error', 'message' => $validation['message']]);
    exit;
}

// Sinh mã yêu cầu bằng CskhService (nhất quán với Unit Test)
$request_code = $service->generateRequestCode();
$emailParam   = $email !== '' ? $email : null;
$vehicleParam = $vehicle_interest !== '' ? $vehicle_interest : null;

$stmt = $conn->prepare(
    "INSERT INTO contact_requests (request_code, customer_name, phone, email, vehicle_interest, content)
     VALUES (?, ?, ?, ?, ?, ?)"
);
$stmt->bind_param("ssssss", $request_code, $customer_name, $phone, $emailParam, $vehicleParam, $content);

if ($stmt->execute()) {
    $newRequestId = $stmt->insert_id;

    // Liên kết request_id và thông tin khách vào phiên chat hiện tại (nếu có)
    if (!empty($_SESSION['chat_session_code'])) {
        $sessCode = $_SESSION['chat_session_code'];
        $linkChat = $conn->prepare(
            "UPDATE chat_conversations
             SET request_id = ?, customer_name = ?, customer_phone = ?, customer_email = ?
             WHERE session_code = ? AND status != 'closed'"
        );
        $linkChat->bind_param("issss", $newRequestId, $customer_name, $phone, $emailParam, $sessCode);
        $linkChat->execute();
        $linkChat->close();
    }

    echo json_encode([
        'status'       => 'success',
        'message'      => 'Gửi yêu cầu thành công!',
        'request_code' => $request_code
    ]);
} else {
    echo json_encode(['status' => 'error', 'message' => 'Có lỗi xảy ra khi lưu vào database.']);
}

$stmt->close();
?>
