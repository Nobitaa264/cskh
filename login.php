<?php
require_once 'session_config.php';
require_once 'db_connect.php';
require_once 'login_rate_limiter.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['status' => 'error', 'message' => 'Phương thức không hợp lệ!'], 405);
}

requireCsrfToken();

$username = trim($_POST['username'] ?? '');
$password = trim($_POST['password'] ?? '');

if (empty($username) || empty($password)) {
    jsonResponse(['status' => 'error', 'message' => 'Vui lòng nhập đầy đủ tài khoản và mật khẩu!'], 422);
}

$loginKey = buildLoginKey($username);
if ($lockMsg = checkLoginLocked($conn, $loginKey)) {
    jsonResponse(['status' => 'error', 'message' => $lockMsg], 429);
}

// Chỉ dùng password_verify() – không fallback plaintext
$stmt = $conn->prepare("SELECT id, username, password, full_name, role FROM admin_users WHERE username = ?");
$stmt->bind_param("s", $username);
$stmt->execute();
$row = $stmt->get_result()->fetch_assoc();
$stmt->close();

if ($row && password_verify($password, $row['password'])) {
    clearLoginAttempts($conn, $loginKey);
    session_regenerate_id(true);
    $_SESSION['admin_logged_in'] = true;
    $_SESSION['admin_id']        = (int)$row['id'];
    $_SESSION['admin_username']  = $row['username'];
    $_SESSION['admin_name']      = $row['full_name'];
    $_SESSION['admin_role']      = $row['role'];
    $_SESSION['last_activity']   = time();
    getCsrfToken();

    session_write_close();

    jsonResponse(['status' => 'success', 'message' => 'Đăng nhập thành công!']);
}

$errMsg = recordFailedLoginAttempt($conn, $loginKey);
jsonResponse(['status' => 'error', 'message' => $errMsg], 401);
?>
