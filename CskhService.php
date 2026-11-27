<?php
class CskhService
{
    /**
     * 1. Kiểm tra tính hợp lệ của dữ liệu form gửi yêu cầu liên hệ (US01)
     */
    public function validateContactInput(string $name, string $phone, string $content): array
    {
        $name    = trim($name);
        $phone   = trim($phone);
        $content = trim($content);

        if ($name === '' || $phone === '' || $content === '') {
            return ['valid' => false, 'message' => 'Vui lòng nhập đầy đủ Họ tên, Số điện thoại và Nội dung.'];
        }

        if (!preg_match('/^0[0-9]{9}$/', $phone)) {
            return ['valid' => false, 'message' => 'Số điện thoại không đúng định dạng (10 chữ số, bắt đầu bằng 0).'];
        }

        return ['valid' => true, 'message' => 'Hợp lệ'];
    }

    /**
     * 2. Sinh mã yêu cầu duy nhất (US02)
     * Format: LH + 10 chữ số (timestamp) + 2 chữ số ngẫu nhiên = 14 ký tự
     * Ví dụ: LH175104560023
     */
    public function generateRequestCode(): string
    {
        return 'LH' . time() . rand(10, 99);
    }

    /**
     * 3. Xử lý logic đối chiếu từ khóa Chatbot FAQ & nhận diện yêu cầu gặp nhân viên (US05, US13)
     */
    public function processChatMessage(string $message, array $faqList): array
    {
        $loweredMsg = mb_strtolower(trim($message), 'UTF-8');

        if ($loweredMsg === '') {
            return ['type' => 'error', 'reply' => 'Nội dung tin nhắn không được để trống!'];
        }

        // Kiểm tra yêu cầu chuyển sang nhân viên (ưu tiên trước FAQ)
        if (
            strpos($loweredMsg, 'gặp nhân viên') !== false ||
            strpos($loweredMsg, 'tư vấn viên') !== false ||
            strpos($loweredMsg, 'người thật') !== false
        ) {
            return [
                'type'   => 'handoff',
                'status' => 'waiting',
                'reply'  => 'Hệ thống đang kết nối bạn tới nhân viên CSKH, vui lòng đợi trong giây lát!'
            ];
        }

        // Tìm câu trả lời trong danh sách FAQ
        foreach ($faqList as $faq) {
            if (($faq['is_active'] ?? 1) != 1) {
                continue;
            }
            $keywords = array_map('trim', explode(',', $faq['keywords'] ?? ''));
            foreach ($keywords as $kw) {
                if ($kw !== '' && strpos($loweredMsg, mb_strtolower($kw, 'UTF-8')) !== false) {
                    return [
                        'type'   => 'faq',
                        'faq_id' => $faq['faq_id'],
                        'reply'  => $faq['answer']
                    ];
                }
            }
        }

        return [
            'type'  => 'fallback',
            'reply' => 'Tôi chưa hiểu rõ câu hỏi của bạn. Vui lòng chọn nút câu hỏi nhanh hoặc bấm Gặp nhân viên.'
        ];
    }

    /**
     * 4. Kiểm tra trạng thái cập nhật hợp lệ của yêu cầu (US11)
     */
    public function isValidRequestStatus(string $status): bool
    {
        $allowed = ['Chưa xử lý', 'Đang xử lý', 'Đã xử lý'];
        return in_array($status, $allowed, true);
    }
}
