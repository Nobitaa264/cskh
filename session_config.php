<?php
// Thiết lập cấu hình Session chuẩn toàn hệ thống
if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'lifetime' => 86400, // Duy trì phiên 24h
        'path'     => '/',
        'domain'   => '',
        'secure'   => false, // Đặt true nếu chạy HTTPS
        'httponly' => true,
        'samesite' => 'Lax'
    ]);
    session_start();
}

/**
 * Lấy hoặc khởi tạo CSRF token trong session hiện tại.
 */
function getCsrfToken(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Kiểm tra CSRF token từ header X-CSRF-Token hoặc POST field csrf_token.
 * Trả về true nếu hợp lệ, false nếu thiếu hoặc sai.
 */
function verifyCsrfToken(): bool
{
    $sessionToken = $_SESSION['csrf_token'] ?? '';
    if ($sessionToken === '') {
        return false;
    }

    $providedToken = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($_POST['csrf_token'] ?? '');
    if (!is_string($providedToken) || $providedToken === '') {
        return false;
    }

    return hash_equals($sessionToken, $providedToken);
}

/**
 * Bắt buộc xác thực CSRF cho các request POST; tự động trả JSON 403 và thoát nếu sai.
 */
function requireCsrfToken(): void
{
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && !verifyCsrfToken()) {
        http_response_code(403);
        echo json_encode([
            'status'  => 'error',
            'message' => 'Phiên làm việc không hợp lệ hoặc thiếu CSRF Token. Vui lòng tải lại trang!'
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }
}
?>
