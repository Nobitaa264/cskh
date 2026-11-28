<?php
require_once 'session_config.php';
header('Content-Type: application/json; charset=utf-8');
require_once 'db_connect.php';
require_once 'login_rate_limiter.php';

$username = trim($_POST['username'] ?? '');
$password = trim($_POST['password'] ?? '');

if (empty($username) || empty($password)) {
    echo json_encode(['status' => 'error', 'message' => 'Vui lòng nhập đầy đủ tài khoản và mật khẩu!']);
    exit;
}

$loginKey = buildLoginKey($username);
if ($lockMsg = checkLoginLocked($conn, $loginKey)) {
    http_response_code(429);
    echo json_encode(['status' => 'error', 'message' => $lockMsg]);
    exit;
}

// Chỉ dùng password_verify() – không fallback plaintext
$stmt = $conn->prepare("SELECT id, username, password, full_name, role FROM admin_users WHERE username = ?");
$stmt->bind_param("s", $username);
$stmt->execute();
$result = $stmt->get_result();

if ($row = $result->fetch_assoc()) {
    if (password_verify($password, $row['password'])) {
        clearLoginAttempts($conn, $loginKey);
        session_regenerate_id(true);
        $_SESSION['admin_logged_in'] = true;
        $_SESSION['admin_id']        = $row['id'];
        $_SESSION['admin_username']  = $row['username'];
        $_SESSION['admin_name']      = $row['full_name'];
        $_SESSION['admin_role']      = $row['role'];  // 'admin' hoặc 'staff'
        getCsrfToken();

        session_write_close();

        echo json_encode(['status' => 'success', 'message' => 'Đăng nhập thành công!']);
        exit;
    }
}

$stmt->close();
$errMsg = recordFailedLoginAttempt($conn, $loginKey);
echo json_encode(['status' => 'error', 'message' => $errMsg]);
?>
