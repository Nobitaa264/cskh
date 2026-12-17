<?php
date_default_timezone_set('Asia/Ho_Chi_Minh');

// Thiết lập cấu hình Session chuẩn bảo mật toàn hệ thống
if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');

    $isHttps = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    session_set_cookie_params([
        'lifetime' => 86400, // Duy trì tối đa 24h
        'path'     => '/',
        'domain'   => '',
        'secure'   => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax'
    ]);
    session_start();
}

// Kiểm tra thời gian hết hạn phiên do không hoạt động (60 phút)
$sessionIdleTimeout = 3600;
if (isset($_SESSION['last_activity']) && (time() - (int)$_SESSION['last_activity']) > $sessionIdleTimeout) {
    unset(
        $_SESSION['admin_logged_in'],
        $_SESSION['admin_id'],
        $_SESSION['admin_username'],
        $_SESSION['admin_name'],
        $_SESSION['admin_role'],
        $_SESSION['user_id'],
        $_SESSION['user_fullname'],
        $_SESSION['user_email'],
        $_SESSION['user_phone']
    );
}
if (session_status() === PHP_SESSION_ACTIVE) {
    $_SESSION['last_activity'] = time();
}

/**
 * Trả về JSON thống nhất và kết thúc script.
 */
function jsonResponse(array $payload, int $statusCode = 200): void
{
    if (!headers_sent()) {
        http_response_code($statusCode);
        header('Content-Type: application/json; charset=utf-8');
    }
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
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
 * Bắt buộc xác thực CSRF cho các request POST; trả JSON 403 và thoát nếu sai.
 */
function requireCsrfToken(): void
{
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && !verifyCsrfToken()) {
        jsonResponse([
            'status'  => 'error',
            'message' => 'Phiên làm việc không hợp lệ hoặc thiếu CSRF Token. Vui lòng tải lại trang!'
        ], 403);
    }
}
?>
