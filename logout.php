<?php
require_once 'session_config.php';
header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['status' => 'error', 'message' => 'Phương thức không hợp lệ!']);
    exit;
}
requireCsrfToken();

// Xóa toàn bộ biến Session
$_SESSION = array();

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

echo json_encode(['status' => 'success', 'message' => 'Đăng xuất thành công!']);
?>