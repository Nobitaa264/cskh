<?php
require_once __DIR__ . '/CskhService.php';

/**
 * Tạo khóa định danh duy nhất cho tài khoản + IP để theo dõi đăng nhập sai.
 */
function buildLoginKey(string $loginId): string
{
    $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
    return mb_strtolower(trim($loginId), 'UTF-8') . '|' . $ip;
}

/**
 * Kiểm tra xem tài khoản + IP hiện tại có đang bị khóa 15 phút hay không.
 */
function checkLoginLocked(mysqli $conn, string $loginKey): ?string
{
    $stmt = $conn->prepare("SELECT failed_count, locked_until FROM login_attempts WHERE login_key = ?");
    $stmt->bind_param("s", $loginKey);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$row) {
        return null;
    }

    $service = new CskhService();
    $state   = $service->evaluateLoginLockState((int)$row['failed_count'], $row['locked_until'], time());

    if ($state['locked']) {
        return $state['message'];
    }

    if ($row['locked_until'] !== null) {
        clearLoginAttempts($conn, $loginKey);
    }

    return null;
}

/**
 * Ghi nhận 1 lần nhập sai mật khẩu (atomic). Khóa 15 phút nếu sai >= 5 lần.
 */
function recordFailedLoginAttempt(mysqli $conn, string $loginKey): string
{
    $maxAttempts = 5;
    $lockMinutes = 15;

    $conn->begin_transaction();
    try {
        $stmt = $conn->prepare("SELECT failed_count FROM login_attempts WHERE login_key = ? FOR UPDATE");
        $stmt->bind_param("s", $loginKey);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        $newCount    = ($row ? (int)$row['failed_count'] : 0) + 1;
        $lockedUntil = $newCount >= $maxAttempts ? date('Y-m-d H:i:s', time() + ($lockMinutes * 60)) : null;

        $upStmt = $conn->prepare(
            "INSERT INTO login_attempts (login_key, failed_count, locked_until)
             VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE failed_count = VALUES(failed_count), locked_until = VALUES(locked_until)"
        );
        $upStmt->bind_param("sis", $loginKey, $newCount, $lockedUntil);
        $upStmt->execute();
        $upStmt->close();

        $conn->commit();
    } catch (Throwable $e) {
        $conn->rollback();
        throw $e;
    }

    if ($newCount >= $maxAttempts) {
        return "Bạn đã nhập sai mật khẩu quá 5 lần. Tài khoản tạm khóa trong {$lockMinutes} phút!";
    }

    $remaining = $maxAttempts - $newCount;
    return "Tài khoản hoặc mật khẩu không chính xác! (Còn {$remaining} lần thử)";
}

/**
 * Xóa lịch sử nhập sai sau khi đăng nhập thành công.
 */
function clearLoginAttempts(mysqli $conn, string $loginKey): void
{
    $stmt = $conn->prepare("DELETE FROM login_attempts WHERE login_key = ?");
    $stmt->bind_param("s", $loginKey);
    $stmt->execute();
    $stmt->close();
}

/**
 * Rate limiter dùng chung cho các API (đăng ký, quên mật khẩu, gửi yêu cầu, chat, tra cứu).
 * Sử dụng câu lệnh atomic trên bảng rate_limits để tránh race condition.
 */
function checkAndConsumeRateLimit(
    mysqli $conn,
    string $action,
    string $identifier = '',
    int $maxHits = 20,
    int $windowSeconds = 60
): ?string {
    $ip  = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
    $key = substr($action . '|' . $ip . ($identifier !== '' ? '|' . $identifier : ''), 0, 180);

    $stmt = $conn->prepare(
        "INSERT INTO rate_limits (rate_key, hit_count, window_start)
         VALUES (?, 1, NOW())
         ON DUPLICATE KEY UPDATE
           hit_count    = IF(TIMESTAMPDIFF(SECOND, window_start, NOW()) >= ?, 1, hit_count + 1),
           window_start = IF(TIMESTAMPDIFF(SECOND, window_start, NOW()) >= ?, NOW(), window_start)"
    );
    $stmt->bind_param("sii", $key, $windowSeconds, $windowSeconds);
    $stmt->execute();
    $stmt->close();

    $sel = $conn->prepare("SELECT hit_count FROM rate_limits WHERE rate_key = ?");
    $sel->bind_param("s", $key);
    $sel->execute();
    $row = $sel->get_result()->fetch_assoc();
    $sel->close();

    if ($row && (int)$row['hit_count'] > $maxHits) {
        return "Bạn thao tác quá nhanh. Vui lòng thử lại sau ít phút!";
    }

    return null;
}
?>
