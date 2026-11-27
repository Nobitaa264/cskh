<?php
$servername = "localhost";
$username   = "root"; // Tài khoản mặc định của XAMPP
$password   = "";     // Mật khẩu mặc định của XAMPP (thường để trống)
$dbname     = "autocar_db";

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

try {
    $conn = new mysqli($servername, $username, $password, $dbname);
    $conn->set_charset("utf8mb4");
} catch (Throwable $e) {
    error_log("[AutoCare DB Error] " . $e->getMessage());
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'status'  => 'error',
        'message' => 'Hệ thống đang bảo trì kết nối dữ liệu. Vui lòng thử lại sau!'
    ], JSON_UNESCAPED_UNICODE);
    exit;
}
?>
