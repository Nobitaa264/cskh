<?php
header('Content-Type: application/json; charset=utf-8');
require_once 'db_connect.php';

// Mã xác thực nội bộ đọc từ file config (không hardcode trong source)
// Tạo file config.php với: define('ADMIN_RESET_CODE', 'mã_bí_mật_của_bạn');
$configFile = __DIR__ . '/config.php';
if (file_exists($configFile)) {
    require_once $configFile;
}
$SYSTEM_RESET_CODE = defined('ADMIN_RESET_CODE') ? ADMIN_RESET_CODE : '';

$username    = trim($_POST['username'] ?? '');
$secretCode  = trim($_POST['secret_code'] ?? '');
$newPassword = trim($_POST['new_password'] ?? '');

if (empty($username) || empty($secretCode) || empty($newPassword)) {
    echo json_encode(['status' => 'error', 'message' => 'Vui lòng nhập đầy đủ thông tin!']);
    exit;
}

if (empty($SYSTEM_RESET_CODE) || $secretCode !== $SYSTEM_RESET_CODE) {
    echo json_encode(['status' => 'error', 'message' => 'Mã xác thực nội bộ không chính xác!']);
    exit;
}

if (strlen($newPassword) < 6) {
    echo json_encode(['status' => 'error', 'message' => 'Mật khẩu mới phải có ít nhất 6 ký tự!']);
    exit;
}

$stmt = $conn->prepare("SELECT id FROM admin_users WHERE username = ?");
$stmt->bind_param("s", $username);
$stmt->execute();
$res = $stmt->get_result();

if ($res->num_rows === 0) {
    echo json_encode(['status' => 'error', 'message' => 'Tên đăng nhập không tồn tại trong hệ thống!']);
    exit;
}

$hashedPassword = password_hash($newPassword, PASSWORD_DEFAULT);
$upd = $conn->prepare("UPDATE admin_users SET password = ? WHERE username = ?");
$upd->bind_param("ss", $hashedPassword, $username);

if ($upd->execute()) {
    echo json_encode(['status' => 'success', 'message' => 'Đặt lại mật khẩu thành công! Vui lòng đăng nhập lại.']);
} else {
    echo json_encode(['status' => 'error', 'message' => 'Lỗi hệ thống, không thể cập nhật mật khẩu!']);
}
?>
