<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;
require_once __DIR__ . '/../CskhService.php';

/**
 * SECURITY TEST – Kiểm thử các yêu cầu bảo mật cốt lõi:
 * - Chống SQL Injection trong dữ liệu đầu vào
 * - Chống XSS payload
 * - Cơ chế CSRF Token (tạo & xác thực)
 * - Không tồn tại mã reset mật khẩu hardcode hay so sánh plaintext trong mã nguồn
 */
final class SecurityTest extends TestCase
{
    private CskhService $service;

    protected function setUp(): void
    {
        $this->service = new CskhService();
    }

    /**
     * ST01: Dữ liệu đầu vào chứa SQL Injection ở trường SĐT bị từ chối
     */
    public function testSqlInjectionInPhoneIsRejected(): void
    {
        $payloads = [
            "0905123456' OR '1'='1",
            "0905123456; DROP TABLE contact_requests;--",
            "' UNION SELECT 1,2,3--",
        ];

        foreach ($payloads as $payload) {
            $res = $this->service->validateContactInput('Khách Test', $payload, 'Cần tư vấn');
            self::assertFalse($res['valid'], "Phải từ chối payload SQLi: $payload");
        }
    }

    /**
     * ST02: Kiểm tra CSRF Token sinh ra đủ độ dài và xác thực đúng/sai
     */
    public function testCsrfTokenGenerationAndVerification(): void
    {
        if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
            @session_start();
        }

        require_once __DIR__ . '/../session_config.php';

        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        $token = getCsrfToken();

        self::assertSame(64, strlen($token), 'CSRF token phải dài 64 ký tự hex (32 bytes)');

        // Token hợp lệ qua header
        $_SERVER['HTTP_X_CSRF_TOKEN'] = $token;
        self::assertTrue(verifyCsrfToken(), 'CSRF token hợp lệ phải trả về true');

        // Token sai
        $_SERVER['HTTP_X_CSRF_TOKEN'] = str_repeat('a', 64);
        self::assertFalse(verifyCsrfToken(), 'CSRF token sai phải trả về false');

        // Thiếu token
        unset($_SERVER['HTTP_X_CSRF_TOKEN'], $_POST['csrf_token']);
        self::assertFalse(verifyCsrfToken(), 'Thiếu CSRF token phải trả về false');
    }

    /**
     * ST03: Chatbot không thực thi hoặc bị crash bởi XSS payload
     */
    public function testChatbotSafelyHandlesXssPayload(): void
    {
        $faqs = [
            ['faq_id' => 1, 'question' => 'Giá xe', 'answer' => 'Giá 829 triệu', 'keywords' => 'giá xe', 'is_active' => 1]
        ];

        $xssInput = '<script>alert("XSS")</script> báo giá xe';
        $res = $this->service->processChatMessage($xssInput, $faqs);

        self::assertContains($res['type'], ['faq', 'fallback']);
        self::assertStringNotContainsString('<script>', $res['reply']);
    }

    /**
     * ST04: Xác nhận mã nguồn login.php và user_auth.php không còn so sánh mật khẩu plaintext
     */
    public function testLoginFilesDoNotContainPlaintextPasswordComparison(): void
    {
        $loginCode = file_get_contents(__DIR__ . '/../login.php');
        $authCode  = file_get_contents(__DIR__ . '/../user_auth.php');

        self::assertNotFalse($loginCode);
        self::assertNotFalse($authCode);

        self::assertStringNotContainsString("\$password === \$row['password']", $loginCode);
        self::assertStringNotContainsString("\$password === \$admin['password']", $authCode);
        self::assertStringNotContainsString("\$password === \$user['password']", $authCode);
    }

    /**
     * ST05: Xác nhận forgot_password.php không hardcode mã bí mật AUTOCARE2026
     */
    public function testForgotPasswordDoesNotHardcodeResetSecret(): void
    {
        $forgotCode = file_get_contents(__DIR__ . '/../forgot_password.php');
        self::assertNotFalse($forgotCode);
        self::assertStringNotContainsString('AUTOCARE2026', $forgotCode);
    }

    /**
     * ST06: Xác nhận trạng thái yêu cầu từ chối giá trị giả mạo
     */
    public function testStatusValidationRejectsTamperedValues(): void
    {
        foreach (['admin', '1=1', '<script>', 'Đã xóa', ''] as $badStatus) {
            self::assertFalse($this->service->isValidRequestStatus($badStatus));
        }
    }

    /**
     * ST07: Mã yêu cầu sinh ra không trùng lặp khi gọi liên tiếp (khó đoán)
     */
    public function testGeneratedRequestCodesAreUniqueAndUnpredictable(): void
    {
        $codes = [];
        for ($i = 0; $i < 100; $i++) {
            $codes[] = $this->service->generateRequestCode();
        }
        self::assertCount(100, array_unique($codes));
    }

    /**
     * ST08: Kiểm tra phòng chống IDOR phiên chat, DOM XSS ở admin FAQ và khóa đồng thời
     */
    public function testSecurityControlsAcrossCriticalEndpoints(): void
    {
        $chatApi       = file_get_contents(__DIR__ . '/../chat_api.php');
        $adminChatApi  = file_get_contents(__DIR__ . '/../admin_chat_api.php');
        $adminDash     = file_get_contents(__DIR__ . '/../admin_dashboard.php');

        self::assertNotFalse($chatApi);
        self::assertNotFalse($adminChatApi);
        self::assertNotFalse($adminDash);

        // chat_api không nhận session_code từ $_POST để chiếm phiên người khác
        self::assertStringNotContainsString("\$_POST['session_code']", $chatApi);
        // Không để bot chen ngang khi waiting hoặc assigned
        self::assertStringContainsString("\$convStatus === 'assigned' || \$convStatus === 'waiting'", $chatApi);
        // admin_chat_api dùng FOR UPDATE chống race condition
        self::assertStringContainsString('FOR UPDATE', $adminChatApi);
        // admin_dashboard không còn nội suy chuỗi vào onclick="openFaqModal(${...})"
        self::assertStringNotContainsString('openFaqModal(${', $adminDash);
    }
}
