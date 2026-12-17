<?php
class CskhService
{
    /**
     * 1. Kiểm tra tính hợp lệ của dữ liệu form gửi yêu cầu liên hệ (US01)
     */
    public function validateContactInput(string $name, string $phone, string $content, string $email = ''): array
    {
        $name    = trim($name);
        $phone   = trim($phone);
        $content = trim($content);
        $email   = trim($email);

        if ($name === '' || $phone === '' || $content === '') {
            return ['valid' => false, 'message' => 'Vui lòng nhập đầy đủ Họ tên, Số điện thoại và Nội dung.'];
        }

        if (mb_strlen($name, 'UTF-8') > 100) {
            return ['valid' => false, 'message' => 'Họ tên không được vượt quá 100 ký tự.'];
        }

        if (!preg_match('/^0[0-9]{9}$/', $phone)) {
            return ['valid' => false, 'message' => 'Số điện thoại không đúng định dạng (10 chữ số, bắt đầu bằng 0).'];
        }

        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['valid' => false, 'message' => 'Địa chỉ Email không hợp lệ.'];
        }

        if (mb_strlen($content, 'UTF-8') > 2000) {
            return ['valid' => false, 'message' => 'Nội dung yêu cầu không được vượt quá 2000 ký tự.'];
        }

        return ['valid' => true];
    }

    /**
     * 2. Sinh mã yêu cầu duy nhất, khó đoán (US02)
     * Format: LH + 6 chữ số ngày (yymmdd) + 8 ký tự hex ngẫu nhiên = 16 ký tự
     * Ví dụ: LH261217A3F9C102
     */
    public function generateRequestCode(): string
    {
        return 'LH' . date('ymd') . strtoupper(bin2hex(random_bytes(4)));
    }

    /**
     * 3. Xử lý đối chiếu từ khóa Chatbot FAQ có chấm điểm & nhận diện yêu cầu gặp nhân viên (US05, US13)
     */
    public function processChatMessage(string $message, array $faqList): array
    {
        $normalizedMsg = preg_replace('/\s+/u', ' ', mb_strtolower(trim($message), 'UTF-8'));

        if ($normalizedMsg === '' || $normalizedMsg === null) {
            return ['type' => 'error', 'reply' => 'Nội dung tin nhắn không được để trống!'];
        }

        // Kiểm tra yêu cầu chuyển sang nhân viên (ưu tiên trước FAQ)
        if (
            mb_strpos($normalizedMsg, 'gặp nhân viên', 0, 'UTF-8') !== false ||
            mb_strpos($normalizedMsg, 'tư vấn viên', 0, 'UTF-8') !== false ||
            mb_strpos($normalizedMsg, 'người thật', 0, 'UTF-8') !== false
        ) {
            return [
                'type'   => 'handoff',
                'status' => 'waiting',
                'reply'  => 'Hệ thống đang kết nối bạn tới nhân viên CSKH, vui lòng đợi trong giây lát!'
            ];
        }

        // Tìm câu trả lời tốt nhất trong danh sách FAQ theo điểm số khớp từ khóa
        $bestFaq   = null;
        $bestScore = 0;

        foreach ($faqList as $faq) {
            if (($faq['is_active'] ?? 1) != 1) {
                continue;
            }

            $keywords = array_filter(
                array_map(static fn($k) => mb_strtolower(trim($k), 'UTF-8'), explode(',', $faq['keywords'] ?? '')),
                static fn($k) => mb_strlen($k, 'UTF-8') >= 2
            );

            $faqScore = 0;
            foreach ($keywords as $kw) {
                $pos = mb_strpos($normalizedMsg, $kw, 0, 'UTF-8');
                if ($pos !== false) {
                    // Tránh khớp từ quá ngắn nằm bên trong từ khác (vd: "xe" trong "xem")
                    $beforeOk = ($pos === 0) || preg_match('/[\s,\.\?\!\:\;]/u', mb_substr($normalizedMsg, $pos - 1, 1, 'UTF-8'));
                    $afterIdx = $pos + mb_strlen($kw, 'UTF-8');
                    $afterOk  = ($afterIdx >= mb_strlen($normalizedMsg, 'UTF-8')) || preg_match('/[\s,\.\?\!\:\;]/u', mb_substr($normalizedMsg, $afterIdx, 1, 'UTF-8'));

                    if ($beforeOk && $afterOk) {
                        $faqScore += 10 + mb_strlen($kw, 'UTF-8');
                    } elseif (mb_strlen($kw, 'UTF-8') >= 4) {
                        $faqScore += mb_strlen($kw, 'UTF-8');
                    }
                }
            }

            if ($faqScore > $bestScore) {
                $bestScore = $faqScore;
                $bestFaq   = $faq;
            }
        }

        if ($bestFaq !== null) {
            return [
                'type'   => 'faq',
                'faq_id' => $bestFaq['faq_id'],
                'reply'  => $bestFaq['answer']
            ];
        }

        return [
            'type'  => 'fallback',
            'reply' => 'Tôi chưa hiểu rõ câu hỏi của bạn. Vui lòng chọn nút câu hỏi nhanh hoặc bấm Gặp nhân viên.'
        ];
    }

    /**
     * 4. Kiểm tra trạng thái hợp lệ của yêu cầu (US11)
     */
    public function isValidRequestStatus(string $status): bool
    {
        $allowed = ['Chưa xử lý', 'Đang xử lý', 'Đã xử lý'];
        return in_array($status, $allowed, true);
    }

    /**
     * 4b. Kiểm tra quy tắc chuyển trạng thái nghiệp vụ hợp lệ
     */
    public function isValidStatusTransition(string $currentStatus, string $newStatus, string $role = 'staff'): bool
    {
        if (!$this->isValidRequestStatus($newStatus)) {
            return false;
        }
        if ($currentStatus === $newStatus) {
            return true;
        }

        $transitions = [
            'Chưa xử lý' => ['Đang xử lý', 'Đã xử lý'],
            'Đang xử lý' => ['Đã xử lý'],
            // Chỉ Admin mới được mở lại yêu cầu đã xử lý sang Đang xử lý
            'Đã xử lý'   => $role === 'admin' ? ['Đang xử lý'] : [],
        ];

        return in_array($newStatus, $transitions[$currentStatus] ?? [], true);
    }

    /**
     * 5. Kiểm tra tính hợp lệ dữ liệu đăng ký tài khoản khách hàng
     */
    public function validateRegistrationInput(
        string $fullName,
        string $username,
        string $email,
        string $phone,
        string $password,
        string $confirmPassword
    ): array {
        $fullName = trim($fullName);
        $username = trim($username);
        $email    = trim($email);
        $phone    = trim($phone);

        if ($fullName === '' || $username === '' || $email === '' || $password === '') {
            return ['valid' => false, 'message' => 'Vui lòng nhập đầy đủ Họ tên, Tên đăng nhập, Email và Mật khẩu.'];
        }

        if (mb_strlen($fullName, 'UTF-8') > 100) {
            return ['valid' => false, 'message' => 'Họ tên không được vượt quá 100 ký tự.'];
        }

        if (!preg_match('/^[a-zA-Z0-9_]{3,50}$/', $username)) {
            return ['valid' => false, 'message' => 'Tên đăng nhập dài 3–50 ký tự, chỉ gồm chữ cái, số và dấu gạch dưới (_).'];
        }

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['valid' => false, 'message' => 'Địa chỉ Email không hợp lệ.'];
        }

        if ($phone !== '' && !preg_match('/^0[0-9]{9}$/', $phone)) {
            return ['valid' => false, 'message' => 'Số điện thoại không đúng định dạng (10 chữ số, bắt đầu bằng 0).'];
        }

        if (strlen($password) < 6 || strlen($password) > 128) {
            return ['valid' => false, 'message' => 'Mật khẩu phải có độ dài từ 6 đến 128 ký tự.'];
        }

        if ($password !== $confirmPassword) {
            return ['valid' => false, 'message' => 'Mật khẩu xác nhận không khớp.'];
        }

        return ['valid' => true, 'message' => 'Hợp lệ'];
    }

    /**
     * 6. Kiểm tra dữ liệu đầu vào FAQ
     */
    public function validateFaqInput(string $question, string $answer, string $keywords): array
    {
        $question = trim($question);
        $answer   = trim($answer);
        $keywords = trim($keywords);

        if ($question === '' || $answer === '') {
            return ['valid' => false, 'message' => 'Câu hỏi và câu trả lời không được để trống!'];
        }
        if (mb_strlen($question, 'UTF-8') > 255) {
            return ['valid' => false, 'message' => 'Câu hỏi không được vượt quá 255 ký tự!'];
        }
        if ($keywords === '') {
            return ['valid' => false, 'message' => 'Vui lòng nhập ít nhất 1 từ khóa nhận diện!'];
        }
        foreach (explode(',', $keywords) as $kw) {
            $kw = trim($kw);
            if ($kw !== '' && mb_strlen($kw, 'UTF-8') < 2) {
                return ['valid' => false, 'message' => 'Mỗi từ khóa phải có ít nhất 2 ký tự để tránh nhận diện nhầm!'];
            }
        }

        return ['valid' => true];
    }

    /**
     * 7. Đánh giá trạng thái khóa đăng nhập (quá 5 lần sai khóa 15 phút)
     */
    public function evaluateLoginLockState(int $failedCount, ?string $lockedUntil, int $nowTimestamp): array
    {
        if ($lockedUntil !== null && $lockedUntil !== '') {
            $lockTs = strtotime($lockedUntil);
            if ($lockTs !== false && $lockTs > $nowTimestamp) {
                $remainingMinutes = (int)ceil(($lockTs - $nowTimestamp) / 60);
                return [
                    'locked'            => true,
                    'remaining_minutes' => $remainingMinutes,
                    'message'           => "Bạn đã nhập sai mật khẩu quá 5 lần. Vui lòng đợi {$remainingMinutes} phút rồi thử lại!"
                ];
            }
        }

        return [
            'locked'            => false,
            'remaining_minutes' => 0,
            'message'           => ''
        ];
    }

    /**
     * 8. Che bớt thông tin nhạy cảm (SĐT) khi hiển thị cho khách chưa đăng nhập
     */
    public function maskPhone(string $phone): string
    {
        $phone = trim($phone);
        if (strlen($phone) < 7) {
            return '***';
        }
        return substr($phone, 0, 4) . '***' . substr($phone, -3);
    }
}
