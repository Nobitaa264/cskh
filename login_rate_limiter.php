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
 * Trả về chuỗi thông báo lỗi nếu đang bị khóa, hoặc null nếu được phép thử đăng nhập.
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

    // Nếu đã hết thời gian khóa 15 phút -> reset bộ đếm để cho phép thử lại
    if ($row['locked_until'] !== null) {
        clearLoginAttempts($conn, $loginKey);
    }

    return null;
}

/**
 * Ghi nhận 1 lần nhập sai mật khẩu. Khóa 15 phút nếu sai >= 5 lần.
 */
function recordFailedLoginAttempt(mysqli $conn, string $loginKey): string
{
    $maxAttempts = 5;
    $lockMinutes = 15;

    $stmt = $conn->prepare("SELECT failed_count FROM login_attempts WHERE login_key = ?");
    $stmt->bind_param("s", $loginKey);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    $newCount = ($row ? (int)$row['failed_count'] : 0) + 1;

    if ($newCount >= $maxAttempts) {
        $lockedUntil = date('Y-m-d H:i:s', time() + ($lockMinutes * 60));
        $upStmt = $conn->prepare(
            "INSERT INTO login_attempts (login_key, failed_count, locked_until)
             VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE failed_count = VALUES(failed_count), locked_until = VALUES(locked_until)"
        );
        $upStmt->bind_param("sis", $loginKey, $newCount, $lockedUntil);
        $upStmt->execute();
        $upStmt->close();

        return "Bạn đã nhập sai mật khẩu quá 5 lần. Tài khoản tạm khóa trong {$lockMinutes} phút!";
    }

    $upStmt = $conn->prepare(
        "INSERT INTO login_attempts (login_key, failed_count, locked_until)
         VALUES (?, ?, NULL)
         ON DUPLICATE KEY UPDATE failed_count = VALUES(failed_count), locked_until = NULL"
    );
    $upStmt->bind_param("si", $loginKey, $newCount);
    $upStmt->execute();
    $upStmt->close();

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
?>
