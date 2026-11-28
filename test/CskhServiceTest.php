<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;
require_once __DIR__ . '/../CskhService.php';

/** Unit test cho logic độc lập, không cần kết nối MySQL. */
final class CskhServiceTest extends TestCase
{
    private CskhService $service;
    private array $sampleFaqs;

    protected function setUp(): void
    {
        $this->service = new CskhService();
        $this->sampleFaqs = [
            ['faq_id'=>1, 'question'=>'Báo giá xe', 'answer'=>'Bảng báo giá lăn bánh chi tiết.',
             'keywords'=>'báo giá, giá xe, lăn bánh', 'is_active'=>1],
            ['faq_id'=>2, 'question'=>'Chính sách bảo dưỡng', 'answer'=>'Bảo hành chính hãng 3 năm.',
             'keywords'=>'bảo dưỡng, bảo hành', 'is_active'=>1],
            ['faq_id'=>3, 'question'=>'FAQ đã tắt', 'answer'=>'Không được trả lời.',
             'keywords'=>'khuyến mãi bí mật', 'is_active'=>0],
        ];
    }

    // US01: Tiếp nhận yêu cầu liên hệ
    public function testContactInputAcceptsValidData(): void
    {
        $r = $this->service->validateContactInput('Nguyễn Văn A', '0905123456', 'Tư vấn Mazda CX-5');
        self::assertSame(['valid'=>true, 'message'=>'Hợp lệ'], $r);
    }

    public function testContactInputTrimsWhitespace(): void
    {
        $r = $this->service->validateContactInput('  Nguyễn Văn A ', ' 0905123456 ', ' Nội dung ');
        self::assertTrue($r['valid']);
    }

    public function testContactInputRejectsMissingRequiredFields(): void
    {
        $cases = [
            ['', '0905123456', 'Nội dung'],
            ['Nguyễn Văn A', '', 'Nội dung'],
            ['Nguyễn Văn A', '0905123456', ''],
            [" \t ", '0905123456', 'Nội dung'],
            ['Nguyễn Văn A', '0905123456', " \n "],
        ];
        foreach ($cases as [$name, $phone, $content]) {
            $r = $this->service->validateContactInput($name, $phone, $content);
            self::assertFalse($r['valid']);
            self::assertStringContainsString('Vui lòng nhập đầy đủ', $r['message']);
        }
    }

    public function testContactInputRejectsInvalidPhoneNumbers(): void
    {
        foreach (['1234567890', '090512345', '09051234567', '09051A3456', '+84905123456', 'abcdefghij'] as $phone) {
            $r = $this->service->validateContactInput('Nguyễn Văn A', $phone, 'Cần tư vấn');
            self::assertFalse($r['valid'], 'Không được chấp nhận số: ' . $phone);
            self::assertStringContainsString('Số điện thoại không đúng định dạng', $r['message']);
        }
    }

    public function testContactInputAcceptsTenDigitPhoneStartingWithZero(): void
    {
        foreach (['0900000000', '0987654321', '0123456789'] as $phone) {
            self::assertTrue($this->service->validateContactInput('Khách hàng', $phone, 'Nội dung')['valid']);
        }
    }

    // US02: Sinh mã yêu cầu
    public function testGeneratedRequestCodeHasExpectedFormat(): void
    {
        self::assertMatchesRegularExpression('/^LH\d{12}$/', $this->service->generateRequestCode());
    }

    public function testGeneratedRequestCodeIsStringWithCorrectLength(): void
    {
        $code = $this->service->generateRequestCode();
        self::assertIsString($code);
        self::assertStringStartsWith('LH', $code);
        self::assertSame(14, strlen($code));
    }

    // US05: Chatbot và FAQ
    public function testChatbotReturnsMatchingFaq(): void
    {
        $r = $this->service->processChatMessage('Cho tôi hỏi báo giá xe CX-5?', $this->sampleFaqs);
        self::assertSame('faq', $r['type']);
        self::assertSame(1, $r['faq_id']);
        self::assertSame($this->sampleFaqs[0]['answer'], $r['reply']);
    }

    public function testChatbotMatchesKeywordWithoutCaseSensitivity(): void
    {
        $r = $this->service->processChatMessage('BAO GIÁ XE MAZDA', $this->sampleFaqs);
        self::assertSame('faq', $r['type']);
        self::assertSame(1, $r['faq_id']);
    }

    public function testChatbotMatchesVietnameseKeyword(): void
    {
        $r = $this->service->processChatMessage('Tôi muốn hỏi về bảo dưỡng xe', $this->sampleFaqs);
        self::assertSame('faq', $r['type']);
        self::assertSame(2, $r['faq_id']);
    }

    public function testChatbotIgnoresInactiveFaq(): void
    {
        $r = $this->service->processChatMessage('Khuyến mãi bí mật thế nào?', $this->sampleFaqs);
        self::assertSame('fallback', $r['type']);
    }

    public function testChatbotReturnsFallbackWhenNoKeywordMatches(): void
    {
        $r = $this->service->processChatMessage('Thời tiết hôm nay thế nào?', $this->sampleFaqs);
        self::assertSame('fallback', $r['type']);
        self::assertNotEmpty($r['reply']);
    }

    public function testChatbotRejectsEmptyMessage(): void
    {
        foreach (['', '   ', "\n\t"] as $message) {
            $r = $this->service->processChatMessage($message, $this->sampleFaqs);
            self::assertSame('error', $r['type']);
            self::assertStringContainsString('không được để trống', $r['reply']);
        }
    }

    public function testChatbotReturnsFallbackWhenFaqListIsEmpty(): void
    {
        $r = $this->service->processChatMessage('Tôi cần hỏi thông tin', []);
        self::assertSame('fallback', $r['type']);
    }

    // US13: Chuyển khách đến nhân viên
    public function testChatbotHandsOffWhenCustomerRequestsHumanAgent(): void
    {
        foreach (['Tôi muốn gặp nhân viên', 'Cho tôi gặp tư vấn viên', 'Tôi muốn nói chuyện với người thật'] as $message) {
            $r = $this->service->processChatMessage($message, $this->sampleFaqs);
            self::assertSame('handoff', $r['type']);
            self::assertSame('waiting', $r['status']);
            self::assertNotEmpty($r['reply']);
        }
    }

    public function testHandoffHasPriorityOverFaqMatching(): void
    {
        $r = $this->service->processChatMessage('Tôi muốn báo giá xe và gặp nhân viên', $this->sampleFaqs);
        self::assertSame('handoff', $r['type']);
    }

    // US11: Trạng thái yêu cầu
    public function testRequestStatusAcceptsAllDefinedStatuses(): void
    {
        foreach (['Chưa xử lý', 'Đang xử lý', 'Đã xử lý'] as $status) {
            self::assertTrue($this->service->isValidRequestStatus($status));
        }
    }

    public function testRequestStatusRejectsUnknownOrIncorrectValues(): void
    {
        foreach (['Trạng thái ảo', '', 'chưa xử lý', 'Đang xử lý ', 'Đã hủy', 'pending'] as $status) {
            self::assertFalse($this->service->isValidRequestStatus($status));
        }
    }

    // Đăng ký tài khoản khách hàng
    public function testRegistrationAcceptsValidData(): void
    {
        $r = $this->service->validateRegistrationInput(
            'Nguyễn Văn B',
            'khachhang_02',
            'khach02@gmail.com',
            '0905123456',
            '123456',
            '123456'
        );
        self::assertTrue($r['valid']);
    }

    public function testRegistrationRejectsInvalidInputs(): void
    {
        // Thiếu trường bắt buộc
        self::assertFalse($this->service->validateRegistrationInput('', 'user01', 'a@b.com', '', '123456', '123456')['valid']);
        // Username chứa ký tự đặc biệt hoặc quá ngắn
        self::assertFalse($this->service->validateRegistrationInput('Tên', 'ab', 'a@b.com', '', '123456', '123456')['valid']);
        self::assertFalse($this->service->validateRegistrationInput('Tên', 'user@123', 'a@b.com', '', '123456', '123456')['valid']);
        // Email không hợp lệ
        self::assertFalse($this->service->validateRegistrationInput('Tên', 'user01', 'email-sai', '', '123456', '123456')['valid']);
        // SĐT sai định dạng
        self::assertFalse($this->service->validateRegistrationInput('Tên', 'user01', 'a@b.com', '12345', '123456', '123456')['valid']);
        // Mật khẩu < 6 ký tự
        self::assertFalse($this->service->validateRegistrationInput('Tên', 'user01', 'a@b.com', '', '12345', '12345')['valid']);
        // Xác nhận mật khẩu không khớp
        self::assertFalse($this->service->validateRegistrationInput('Tên', 'user01', 'a@b.com', '', '123456', '654321')['valid']);
    }

    // Khóa đăng nhập 15 phút khi sai quá 5 lần
    public function testLoginLockStateWhenWithinLockWindow(): void
    {
        $now = 1700000000;
        $lockedUntil = date('Y-m-d H:i:s', $now + (15 * 60));
        $state = $this->service->evaluateLoginLockState(5, $lockedUntil, $now);

        self::assertTrue($state['locked']);
        self::assertSame(15, $state['remaining_minutes']);
        self::assertStringContainsString('15 phút', $state['message']);
    }

    public function testLoginLockStateWhenLockExpiredOrNotLocked(): void
    {
        $now = 1700000000;
        $expired = date('Y-m-d H:i:s', $now - 60);

        self::assertFalse($this->service->evaluateLoginLockState(5, $expired, $now)['locked']);
        self::assertFalse($this->service->evaluateLoginLockState(3, null, $now)['locked']);
    }
}
