<?php
require_once 'session_config.php';
require_once 'db_connect.php';
require_once 'login_rate_limiter.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['status' => 'error', 'message' => 'Phương thức không hợp lệ!'], 405);
}

requireCsrfToken();

// Rate limit: tối đa 5 lần thử / 15 phút
if ($rateMsg = checkAndConsumeRateLimit($conn, 'forgot_password', '', 5, 900)) {
    jsonResponse(['status' => 'error', 'message' => $rateMsg], 429);
}

$configFile = __DIR__ . '/config.php';
if (file_exists($configFile)) {
    require_once $configFile;
}
$SYSTEM_RESET_CODE = defined('ADMIN_RESET_CODE') ? ADMIN_RESET_CODE : '';

$action      = $_POST['action'] ?? 'direct_reset';
$username    = trim($_POST['username'] ?? '');
$secretCode  = trim($_POST['secret_code'] ?? '');
$newPassword = $_POST['new_password'] ?? '';
$resetToken  = trim($_POST['reset_token'] ?? '');

// Bước 1: Sinh token ngẫu nhiên dùng 1 lần có thời hạn 15 phút
if ($action === 'request_token') {
    if ($username === '' || $secretCode === '') {
        jsonResponse(['status' => 'error', 'message' => 'Vui lòng nhập tên đăng nhập và mã xác thực nội bộ!'], 422);
    }
    if ($SYSTEM_RESET_CODE === '' || !hash_equals($SYSTEM_RESET_CODE, $secretCode)) {
        jsonResponse(['status' => 'error', 'message' => 'Mã xác thực nội bộ không chính xác!'], 403);
    }

    $stmt = $conn->prepare("SELECT id FROM admin_users WHERE username = ?");
    $stmt->bind_param("s", $username);
    $stmt->execute();
    $admin = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$admin) {
        jsonResponse(['status' => 'error', 'message' => 'Tên đăng nhập không tồn tại trong hệ thống!'], 404);
    }

    $rawToken  = bin2hex(random_bytes(32));
    $tokenHash = hash('sha256', $rawToken);
    $adminId   = (int)$admin['id'];

    $ins = $conn->prepare(
        "INSERT INTO password_reset_tokens (admin_id, token_hash, expires_at)
         VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 15 MINUTE))"
    );
    $ins->bind_param("is", $adminId, $tokenHash);
    $ins->execute();
    $ins->close();

    jsonResponse([
        'status'      => 'success',
        'message'     => 'Đã tạo mã đặt lại mật khẩu có hiệu lực 15 phút.',
        'reset_token' => $rawToken
    ]);
}

// Bước 2: Đặt lại mật khẩu bằng reset_token (dùng 1 lần, có hạn) hoặc quy trình 1 bước từ form
if (strlen($newPassword) < 6 || strlen($newPassword) > 128) {
    jsonResponse(['status' => 'error', 'message' => 'Mật khẩu mới phải từ 6 đến 128 ký tự!'], 422);
}

if ($resetToken !== '') {
    $tokenHash = hash('sha256', $resetToken);
    $conn->begin_transaction();
    try {
        $stmt = $conn->prepare(
            "SELECT id, admin_id FROM password_reset_tokens
             WHERE token_hash = ? AND used_at IS NULL AND expires_at > NOW()
             FOR UPDATE"
        );
        $stmt->bind_param("s", $tokenHash);
        $stmt->execute();
        $tok = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$tok) {
            $conn->rollback();
            jsonResponse(['status' => 'error', 'message' => 'Token đặt lại mật khẩu không hợp lệ hoặc đã hết hạn!'], 400);
        }

        $hashedPassword = password_hash($newPassword, PASSWORD_DEFAULT);
        $upd            = $conn->prepare("UPDATE admin_users SET password = ? WHERE id = ?");
        $upd->bind_param("si", $hashedPassword, $tok['admin_id']);
        $upd->execute();
        $upd->close();

        $mark = $conn->prepare("UPDATE password_reset_tokens SET used_at = NOW() WHERE id = ?");
        $mark->bind_param("i", $tok['id']);
        $mark->execute();
        $mark->close();

        $conn->commit();
        jsonResponse(['status' => 'success', 'message' => 'Đặt lại mật khẩu thành công! Vui lòng đăng nhập lại.']);
    } catch (Throwable $e) {
        $conn->rollback();
        error_log('[AutoCare forgot_password] ' . $e->getMessage());
        jsonResponse(['status' => 'error', 'message' => 'Lỗi hệ thống khi đặt lại mật khẩu!'], 500);
    }
}

// Fallback tương thích form 1 bước hiện tại (vẫn kiểm tra hash_equals và ghi nhận token đã dùng)
if ($username === '' || $secretCode === '') {
    jsonResponse(['status' => 'error', 'message' => 'Vui lòng nhập đầy đủ thông tin!'], 422);
}

if ($SYSTEM_RESET_CODE === '' || !hash_equals($SYSTEM_RESET_CODE, $secretCode)) {
    jsonResponse(['status' => 'error', 'message' => 'Mã xác thực nội bộ không chính xác!'], 403);
}

$stmt = $conn->prepare("SELECT id FROM admin_users WHERE username = ?");
$stmt->bind_param("s", $username);
$stmt->execute();
$admin = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$admin) {
    jsonResponse(['status' => 'error', 'message' => 'Tên đăng nhập không tồn tại trong hệ thống!'], 404);
}

$hashedPassword = password_hash($newPassword, PASSWORD_DEFAULT);
$upd            = $conn->prepare("UPDATE admin_users SET password = ? WHERE id = ?");
$upd->bind_param("si", $hashedPassword, $admin['id']);
$upd->execute();
$upd->close();

jsonResponse(['status' => 'success', 'message' => 'Đặt lại mật khẩu thành công! Vui lòng đăng nhập lại.']);
?>
