<?php
require_once 'session_config.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['status' => 'error', 'message' => 'Phương thức không hợp lệ!'], 405);
}
requireCsrfToken();

// Xóa toàn bộ biến Session
$_SESSION = [];

// Hủy Cookie Session trên trình duyệt
if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();
    setcookie(
        session_name(),
        '',
        time() - 42000,
        $params["path"],
        $params["domain"],
        $params["secure"],
        $params["httponly"]
    );
}

// Hủy phiên làm việc
session_destroy();

jsonResponse(['status' => 'success', 'message' => 'Đăng xuất thành công!']);
?>
