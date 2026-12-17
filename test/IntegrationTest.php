<?php
declare(strict_types=1);

use PHPUnit\Framework\Attributes\Depends;
use PHPUnit\Framework\TestCase;
require_once __DIR__ . '/../CskhService.php';

/**
 * INTEGRATION TEST – Kiểm tra tương tác PHP ↔ MySQL
 *
 * YÊU CẦU TIỀN ĐIỀU KIỆN:
 *   1. XAMPP đang chạy (MySQL hoạt động)
 *   2. Database autocar_db đã được tạo và import database.sql
 *   3. Tài khoản MySQL: root / (không có mật khẩu) – mặc định XAMPP
 *
 * Chạy: cd c:\xampp\htdocs\cskh && vendor\bin\phpunit test\IntegrationTest.php --no-coverage
 */
final class IntegrationTest extends TestCase
{
    private static ?mysqli $db = null;
    private static bool    $dbAvailable = false;

    // ----------------------------------------------------------------
    // Thiết lập kết nối DB một lần cho cả class
    // ----------------------------------------------------------------
    public static function setUpBeforeClass(): void
    {
        try {
            mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
            $conn = new mysqli('localhost', 'root', '', 'autocar_db');
            $conn->set_charset('utf8mb4');
            static::$db          = $conn;
            static::$dbAvailable = true;
        } catch (\Throwable $e) {
            static::$dbAvailable = false;
        }
    }

    public static function tearDownAfterClass(): void
    {
        static::$db?->close();
    }

    protected function setUp(): void
    {
        if (!static::$dbAvailable) {
            $this->markTestSkipped('MySQL không khả dụng – bỏ qua Integration Test.');
        }
    }

    private function db(): mysqli { return static::$db; }

    // ================================================================
    // IT01 – IT03: contact_requests (Tiếp nhận yêu cầu)
    // ================================================================

    /**
     * IT01: Thêm yêu cầu liên hệ vào database
     */
    public function testInsertContactRequestSucceeds(): int
    {
        $svc  = new CskhService();
        $code = $svc->generateRequestCode();

        $stmt = $this->db()->prepare(
            "INSERT INTO contact_requests (request_code, customer_name, phone, content)
             VALUES (?, 'Test Khách Hàng IT', '0912345678', 'Integration test content')"
        );
        $stmt->bind_param("s", $code);
        $result = $stmt->execute();
        $newId  = $stmt->insert_id;
        $stmt->close();

        $this->assertTrue($result, 'INSERT contact_requests phải thành công');
        $this->assertGreaterThan(0, $newId, 'Phải trả về insert_id > 0');

        // Xác nhận bản ghi tồn tại
        $check = $this->db()->prepare("SELECT status FROM contact_requests WHERE request_id = ?");
        $check->bind_param("i", $newId);
        $check->execute();
        $row = $check->get_result()->fetch_assoc();
        $check->close();

        $this->assertSame('Chưa xử lý', $row['status'], 'Trạng thái mặc định phải là "Chưa xử lý"');

        return $newId; // Truyền cho test tiếp theo
    }

    /**
     * IT02: Lưu nhiều phản hồi cho 1 yêu cầu (quan hệ 1-N)
     */
    #[Depends('testInsertContactRequestSucceeds')]
    public function testMultipleRepliesForOneRequest(int $requestId): void
    {
        // Gửi 3 phản hồi cho cùng 1 yêu cầu
        for ($i = 1; $i <= 3; $i++) {
            $content = "Phản hồi lần thứ $i từ nhân viên";
            $stmt    = $this->db()->prepare(
                "INSERT INTO request_replies (request_id, admin_id, reply_content) VALUES (?, 1, ?)"
            );
            $stmt->bind_param("is", $requestId, $content);
            $ok = $stmt->execute();
            $stmt->close();
            $this->assertTrue($ok, "INSERT phản hồi lần $i phải thành công");
        }

        // Kiểm tra đủ 3 phản hồi
        $count = $this->db()->prepare("SELECT COUNT(*) AS cnt FROM request_replies WHERE request_id = ?");
        $count->bind_param("i", $requestId);
        $count->execute();
        $row = $count->get_result()->fetch_assoc();
        $count->close();

        $this->assertSame(3, (int)$row['cnt'], 'Phải lưu được đúng 3 phản hồi cho 1 yêu cầu');
    }

    /**
     * IT03: Truy xuất đầy đủ lịch sử phản hồi theo thứ tự thời gian
     */
    #[Depends('testInsertContactRequestSucceeds')]
    public function testRetrieveRepliesInChronologicalOrder(int $requestId): void
    {
        $stmt = $this->db()->prepare(
            "SELECT reply_content, created_at FROM request_replies
             WHERE request_id = ? ORDER BY created_at ASC, reply_id ASC"
        );
        $stmt->bind_param("i", $requestId);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        $this->assertCount(3, $rows, 'Phải truy xuất đủ 3 phản hồi');
        $this->assertStringContainsString('lần thứ 1', $rows[0]['reply_content']);
        $this->assertStringContainsString('lần thứ 2', $rows[1]['reply_content']);
        $this->assertStringContainsString('lần thứ 3', $rows[2]['reply_content']);
    }

    // ================================================================
    // IT04 – IT06: chat_conversations & chat_messages (Lịch sử chat)
    // ================================================================

    /**
     * IT04: Tạo phiên hội thoại mới
     */
    public function testCreateChatConversation(): int
    {
        $sessionCode = 'TEST_' . time() . '_' . rand(1000, 9999);
        $stmt        = $this->db()->prepare(
            "INSERT INTO chat_conversations (session_code, status) VALUES (?, 'open')"
        );
        $stmt->bind_param("s", $sessionCode);
        $ok    = $stmt->execute();
        $convId = $stmt->insert_id;
        $stmt->close();

        $this->assertTrue($ok, 'INSERT chat_conversations phải thành công');
        $this->assertGreaterThan(0, $convId);

        return $convId;
    }

    /**
     * IT05: Lưu nhiều tin nhắn thuộc 1 hội thoại
     */
    #[Depends('testCreateChatConversation')]
    public function testSaveMultipleMessagesInConversation(int $convId): void
    {
        $messages = [
            ['customer', null, 'Xin chào, tôi muốn hỏi về giá xe'],
            ['chatbot',  null, 'Chào bạn! Vui lòng cho biết dòng xe bạn quan tâm'],
            ['customer', null, 'Tôi muốn hỏi Mazda CX-5'],
            ['chatbot',  null, 'Mazda CX-5 2026 giá 829 triệu'],
        ];

        foreach ($messages as [$senderType, $adminId, $content]) {
            $stmt = $this->db()->prepare(
                "INSERT INTO chat_messages (conversation_id, sender_type, admin_id, message_content, sent_at)
                 VALUES (?, ?, ?, ?, NOW())"
            );
            $stmt->bind_param("isss", $convId, $senderType, $adminId, $content);
            $ok = $stmt->execute();
            $stmt->close();
            $this->assertTrue($ok, "INSERT tin nhắn '$senderType' phải thành công");
        }

        // Kiểm tra đủ 4 tin nhắn
        $count = $this->db()->prepare("SELECT COUNT(*) AS cnt FROM chat_messages WHERE conversation_id = ?");
        $count->bind_param("i", $convId);
        $count->execute();
        $row = $count->get_result()->fetch_assoc();
        $count->close();

        $this->assertSame(4, (int)$row['cnt'], 'Phải lưu được đúng 4 tin nhắn');
    }

    /**
     * IT06: Truy xuất lịch sử hội thoại theo đúng thứ tự
     */
    #[Depends('testCreateChatConversation')]
    public function testRetrieveChatHistoryInOrder(int $convId): void
    {
        $stmt = $this->db()->prepare(
            "SELECT sender_type, message_content FROM chat_messages
             WHERE conversation_id = ? ORDER BY sent_at ASC, message_id ASC"
        );
        $stmt->bind_param("i", $convId);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        $this->assertCount(4, $rows);
        $this->assertSame('customer', $rows[0]['sender_type']);
        $this->assertSame('chatbot',  $rows[1]['sender_type']);
        $this->assertSame('customer', $rows[2]['sender_type']);
        $this->assertSame('chatbot',  $rows[3]['sender_type']);
    }

    // ================================================================
    // IT07: Cập nhật trạng thái yêu cầu
    // ================================================================

    /**
     * IT07: Cập nhật trạng thái yêu cầu
     */
    #[Depends('testInsertContactRequestSucceeds')]
    public function testUpdateRequestStatus(int $requestId): int
    {
        $newStatus = 'Đang xử lý';
        $stmt      = $this->db()->prepare(
            "UPDATE contact_requests SET status = ?, processed_by = 1, responded_at = NOW()
             WHERE request_id = ?"
        );
        $stmt->bind_param("si", $newStatus, $requestId);
        $ok = $stmt->execute();
        $stmt->close();

        $this->assertTrue($ok, 'UPDATE contact_requests phải thành công');

        // Xác nhận trạng thái mới
        $check = $this->db()->prepare("SELECT status FROM contact_requests WHERE request_id = ?");
        $check->bind_param("i", $requestId);
        $check->execute();
        $row = $check->get_result()->fetch_assoc();
        $check->close();

        $this->assertSame('Đang xử lý', $row['status']);

        return $requestId;
    }

    // ================================================================
    // IT08: FAQ – Lấy FAQ đang hoạt động
    // ================================================================

    /**
     * IT08: Chỉ lấy FAQ có is_active = 1
     */
    public function testFaqQueryOnlyReturnsActiveFaqs(): void
    {
        $result = $this->db()->query("SELECT faq_id FROM chat_faq WHERE is_active = 1");
        $this->assertNotFalse($result, 'Query chat_faq phải thành công');

        $rows = $result->fetch_all(MYSQLI_ASSOC);
        foreach ($rows as $row) {
            // Kiểm tra từng FAQ trả về đều is_active = 1
            $check = $this->db()->prepare("SELECT is_active FROM chat_faq WHERE faq_id = ?");
            $check->bind_param("i", $row['faq_id']);
            $check->execute();
            $faq = $check->get_result()->fetch_assoc();
            $check->close();
            $this->assertSame(1, (int)$faq['is_active'], 'FAQ được trả về phải có is_active = 1');
        }
    }

    // ================================================================
    // IT09: Dọn dẹp dữ liệu test
    // ================================================================

    /**
     * IT09: Xóa dữ liệu test sau khi hoàn thành
     */
    #[Depends('testUpdateRequestStatus')]
    public function testCleanupTestData(int $requestId): void
    {
        // Xóa phản hồi trước
        $stmt1 = $this->db()->prepare("DELETE FROM request_replies WHERE request_id = ?");
        $stmt1->bind_param("i", $requestId);
        $stmt1->execute();
        $stmt1->close();

        // Xóa yêu cầu
        $stmt2 = $this->db()->prepare("DELETE FROM contact_requests WHERE request_id = ?");
        $stmt2->bind_param("i", $requestId);
        $ok2 = $stmt2->execute();
        $stmt2->close();

        // Xóa chat test (tất cả session TEST_%)
        $this->db()->query("DELETE cm FROM chat_messages cm
            JOIN chat_conversations cc ON cm.conversation_id = cc.conversation_id
            WHERE cc.session_code LIKE 'TEST_%'");
        $this->db()->query("DELETE FROM chat_conversations WHERE session_code LIKE 'TEST_%'");

        $this->assertTrue($ok2, 'Dọn dẹp dữ liệu test phải thành công');
        $this->addToAssertionCount(1);
    }

    // ================================================================
    // IT10: Kiểm tra Rollback khi xảy ra lỗi trong Transaction
    // ================================================================

    /**
     * IT10: Rollback đảm bảo dữ liệu không bị lưu nửa vời khi có lỗi
     */
    public function testTransactionRollbackOnFailure(): void
    {
        $svc  = new CskhService();
        $code = $svc->generateRequestCode();

        $this->db()->begin_transaction();
        try {
            $stmt = $this->db()->prepare(
                "INSERT INTO contact_requests (request_code, customer_name, phone, content)
                 VALUES (?, 'Rollback Test', '0909999888', 'Nội dung test rollback')"
            );
            $stmt->bind_param("s", $code);
            $stmt->execute();
            $stmt->close();

            // Giả lập lỗi khóa ngoại (request_id = 99999999 không tồn tại)
            $badStmt = $this->db()->prepare(
                "INSERT INTO request_replies (request_id, admin_id, reply_content) VALUES (99999999, 1, 'Lỗi FK')"
            );
            $badStmt->execute();
            $badStmt->close();

            $this->db()->commit();
            $this->fail('Phải ném ngoại lệ khi vi phạm khóa ngoại');
        } catch (\Throwable $e) {
            $this->db()->rollback();
        }

        // Xác nhận bản ghi contact_requests vừa thêm đã bị rollback hoàn toàn
        $check = $this->db()->prepare("SELECT request_id FROM contact_requests WHERE request_code = ?");
        $check->bind_param("s", $code);
        $check->execute();
        $row = $check->get_result()->fetch_assoc();
        $check->close();

        $this->assertNull($row, 'Dữ liệu phải được rollback hoàn toàn khi có lỗi');
    }

    // ================================================================
    // IT11: Kiểm tra khóa đăng nhập 15 phút sau 5 lần sai mật khẩu
    // ================================================================
    public function testLoginRateLimiterLocksAfterFiveFailedAttempts(): void
    {
        require_once __DIR__ . '/../login_rate_limiter.php';

        $testKey = 'test_lock_user|127.0.0.1';
        clearLoginAttempts($this->db(), $testKey);

        for ($i = 1; $i <= 4; $i++) {
            $msg = recordFailedLoginAttempt($this->db(), $testKey);
            $this->assertStringContainsString('lần thử', $msg);
            $this->assertNull(checkLoginLocked($this->db(), $testKey));
        }

        // Lần thứ 5 sai -> khóa 15 phút
        $lockMsg = recordFailedLoginAttempt($this->db(), $testKey);
        $this->assertStringContainsString('15 phút', $lockMsg);
        $this->assertNotNull(checkLoginLocked($this->db(), $testKey));

        // Dọn dẹp
        clearLoginAttempts($this->db(), $testKey);
        $this->assertNull(checkLoginLocked($this->db(), $testKey));
    }

    // ================================================================
    // IT12: Kiểm tra bảng request_status_history và rate_limits
    // ================================================================
    public function testRateLimitAndStatusHistoryWorkCorrectly(): void
    {
        require_once __DIR__ . '/../login_rate_limiter.php';

        $rateAction = 'it_test_action';
        $rateId     = 'test_' . time();

        $clean = $this->db()->prepare("DELETE FROM rate_limits WHERE rate_key LIKE ?");
        $like  = $rateAction . '|%';
        $clean->bind_param("s", $like);
        $clean->execute();
        $clean->close();

        $this->assertNull(checkAndConsumeRateLimit($this->db(), $rateAction, $rateId, 2, 60));
        $this->assertNull(checkAndConsumeRateLimit($this->db(), $rateAction, $rateId, 2, 60));
        $this->assertNotNull(checkAndConsumeRateLimit($this->db(), $rateAction, $rateId, 2, 60));

        $clean = $this->db()->prepare("DELETE FROM rate_limits WHERE rate_key LIKE ?");
        $clean->bind_param("s", $like);
        $clean->execute();
        $clean->close();

        // Kiểm tra tồn tại bảng request_status_history và password_reset_tokens
        $res1 = $this->db()->query("SHOW TABLES LIKE 'request_status_history'");
        $res2 = $this->db()->query("SHOW TABLES LIKE 'password_reset_tokens'");
        $this->assertSame(1, $res1->num_rows);
        $this->assertSame(1, $res2->num_rows);
    }
}
