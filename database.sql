-- ==========================================================
-- HỆ THỐNG WEBSITE KINH DOANH Ô TÔ & CSKH - AUTOCARE
-- Database: autocar_db (Đầy đủ 13 bảng, hỗ trợ cả cài mới & nâng cấp)
-- Engine: InnoDB | Charset: utf8mb4_unicode_ci
-- ==========================================================

CREATE DATABASE IF NOT EXISTS `autocar_db`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `autocar_db`;

SET FOREIGN_KEY_CHECKS = 0;

-- ==========================================================
-- PHẦN 1: CÁC BẢNG HỆ THỐNG CHÍNH (TÀI KHOẢN, XE, LIÊN HỆ CŨ)
-- ==========================================================

-- ----------------------------------------------------------
-- 1. Bảng tài khoản nhân viên quản trị / CSKH (admin_users)
-- ----------------------------------------------------------
CREATE TABLE IF NOT EXISTS `admin_users` (
  `id` INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `username` VARCHAR(50) NOT NULL UNIQUE,
  `password` VARCHAR(255) NOT NULL,
  `full_name` VARCHAR(100) NOT NULL DEFAULT 'Nhân viên CSKH',
  `role` ENUM('admin', 'staff') NOT NULL DEFAULT 'staff',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Đảm bảo tương thích nếu bảng admin_users đã tồn tại từ phiên bản cũ
ALTER TABLE `admin_users`
  ADD COLUMN IF NOT EXISTS `role` ENUM('admin', 'staff') NOT NULL DEFAULT 'staff'
  AFTER `full_name`;

-- ----------------------------------------------------------
-- 2. Bảng tài khoản khách hàng đăng nhập website (users)
-- ----------------------------------------------------------
CREATE TABLE IF NOT EXISTS `users` (
  `id` INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `username` VARCHAR(50) NULL UNIQUE,
  `password` VARCHAR(255) NOT NULL,
  `full_name` VARCHAR(100) NOT NULL,
  `email` VARCHAR(100) NOT NULL UNIQUE,
  `phone` VARCHAR(20) NULL,
  `address` TEXT NULL,
  `avatar` VARCHAR(255) NULL,
  `status` TINYINT(1) NOT NULL DEFAULT 1 COMMENT '1: Hoạt động, 0: Khóa',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------
-- 3. Bảng danh mục & thông tin chi tiết ô tô (xe)
-- ----------------------------------------------------------
CREATE TABLE IF NOT EXISTS `xe` (
  `id` INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `ten_xe` VARCHAR(200) NOT NULL,
  `hang_xe` VARCHAR(100) NOT NULL,
  `dong_xe` VARCHAR(100) NULL COMMENT 'Sedan, SUV, Hatchback, Bán tải...',
  `nam_san_xuat` YEAR NULL,
  `gia_ban` DECIMAL(15, 2) NOT NULL DEFAULT 0.00,
  `so_km` INT NOT NULL DEFAULT 0,
  `nhien_lieu` VARCHAR(50) NULL COMMENT 'Xăng, Dầu, Điện, Hybrid',
  `hop_so` VARCHAR(50) NULL COMMENT 'Số tự động, Số sàn',
  `mau_sac` VARCHAR(50) NULL,
  `xuat_xu` VARCHAR(50) NULL COMMENT 'Nhập khẩu, Lắp ráp trong nước',
  `mo_ta` TEXT NULL,
  `thong_so_ky_thuat` JSON NULL,
  `hinh_anh` VARCHAR(255) NULL,
  `trang_thai` ENUM('con_hang', 'da_ban', 'dat_coc') NOT NULL DEFAULT 'con_hang',
  `luot_xem` INT NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX `idx_xe_hang` (`hang_xe`),
  INDEX `idx_xe_trang_thai` (`trang_thai`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------
-- 4. Bảng liên hệ nhanh cũ (lien_he - Giữ lại để tương thích)
-- ----------------------------------------------------------
CREATE TABLE IF NOT EXISTS `lien_he` (
  `id` INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `ho_ten` VARCHAR(100) NOT NULL,
  `email` VARCHAR(100) NULL,
  `so_dien_thoai` VARCHAR(20) NOT NULL,
  `tieu_de` VARCHAR(200) NULL,
  `noi_dung` TEXT NOT NULL,
  `trang_thai` ENUM('chua_xu_ly', 'da_lien_he') NOT NULL DEFAULT 'chua_xu_ly',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ==========================================================
-- PHẦN 2: PHÂN HỆ CHĂM SÓC KHÁCH HÀNG & CHATBOT (THEO BÁO CÁO)
-- ==========================================================

-- ----------------------------------------------------------
-- 5. Bảng yêu cầu liên hệ / tư vấn của khách hàng (contact_requests)
-- ----------------------------------------------------------
CREATE TABLE IF NOT EXISTS `contact_requests` (
  `request_id` INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `request_code` VARCHAR(20) NOT NULL UNIQUE,
  `user_id` INT NULL,
  `customer_name` VARCHAR(100) NOT NULL,
  `phone` VARCHAR(20) NOT NULL,
  `email` VARCHAR(100) NULL,
  `vehicle_interest` VARCHAR(255) NULL,
  `content` TEXT NOT NULL,
  `status` ENUM('Chưa xử lý', 'Đang xử lý', 'Đã xử lý') NOT NULL DEFAULT 'Chưa xử lý',
  `response_content` TEXT NULL COMMENT 'Phản hồi cũ, giữ lại để tương thích dữ liệu',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `responded_at` TIMESTAMP NULL DEFAULT NULL COMMENT 'Thời điểm phản hồi cũ/gần nhất',
  `processed_by` INT NULL,
  INDEX `idx_contact_status` (`status`),
  INDEX `idx_contact_created` (`created_at`),
  INDEX `idx_contact_user` (`user_id`),
  INDEX `idx_contact_phone` (`phone`),
  CONSTRAINT `fk_contact_user` FOREIGN KEY (`user_id`)
    REFERENCES `users` (`id`)
    ON UPDATE CASCADE ON DELETE SET NULL,
  CONSTRAINT `fk_contact_processed_by` FOREIGN KEY (`processed_by`)
    REFERENCES `admin_users` (`id`)
    ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------
-- 6. Bảng phản hồi chi tiết nhiều lần (request_replies)
-- ----------------------------------------------------------
CREATE TABLE IF NOT EXISTS `request_replies` (
  `reply_id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `request_id` INT NOT NULL,
  `admin_id` INT NOT NULL,
  `reply_content` TEXT NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX `idx_replies_request_time` (`request_id`, `created_at`),
  CONSTRAINT `fk_reply_request` FOREIGN KEY (`request_id`)
    REFERENCES `contact_requests` (`request_id`)
    ON UPDATE CASCADE ON DELETE CASCADE,
  CONSTRAINT `fk_reply_admin` FOREIGN KEY (`admin_id`)
    REFERENCES `admin_users` (`id`)
    ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------
-- 7. Bảng tri thức câu hỏi thường gặp cho Chatbot (chat_faq)
-- ----------------------------------------------------------
CREATE TABLE IF NOT EXISTS `chat_faq` (
  `faq_id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `question` VARCHAR(255) NOT NULL,
  `answer` TEXT NOT NULL,
  `keywords` TEXT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX `idx_faq_active` (`is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------
-- 8. Bảng phiên hội thoại trực tuyến (chat_conversations)
-- ----------------------------------------------------------
CREATE TABLE IF NOT EXISTS `chat_conversations` (
  `conversation_id` INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `session_code` VARCHAR(40) NOT NULL UNIQUE,
  `user_id` INT NULL,
  `customer_name` VARCHAR(100) NULL,
  `customer_phone` VARCHAR(20) NULL,
  `customer_email` VARCHAR(100) NULL,
  `status` ENUM('open', 'waiting', 'assigned', 'closed') NOT NULL DEFAULT 'open',
  `request_id` INT NULL,
  `assigned_admin_id` INT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX `idx_conversation_status` (`status`),
  INDEX `idx_conversation_user` (`user_id`),
  CONSTRAINT `fk_conversation_user` FOREIGN KEY (`user_id`)
    REFERENCES `users` (`id`)
    ON UPDATE CASCADE ON DELETE SET NULL,
  CONSTRAINT `fk_conversation_request` FOREIGN KEY (`request_id`)
    REFERENCES `contact_requests` (`request_id`)
    ON UPDATE CASCADE ON DELETE SET NULL,
  CONSTRAINT `fk_conversation_admin` FOREIGN KEY (`assigned_admin_id`)
    REFERENCES `admin_users` (`id`)
    ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------
-- 9. Bảng lưu trữ lịch sử tin nhắn (chat_messages)
-- ----------------------------------------------------------
CREATE TABLE IF NOT EXISTS `chat_messages` (
  `message_id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `conversation_id` INT NOT NULL,
  `sender_type` ENUM('customer', 'chatbot', 'employee') NOT NULL,
  `admin_id` INT NULL,
  `faq_id` INT UNSIGNED NULL,
  `message_content` TEXT NOT NULL,
  `sent_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX `idx_messages_conversation_time` (`conversation_id`, `sent_at`),
  CONSTRAINT `fk_message_conversation` FOREIGN KEY (`conversation_id`)
    REFERENCES `chat_conversations` (`conversation_id`)
    ON UPDATE CASCADE ON DELETE CASCADE,
  CONSTRAINT `fk_message_admin` FOREIGN KEY (`admin_id`)
    REFERENCES `admin_users` (`id`)
    ON UPDATE CASCADE ON DELETE SET NULL,
  CONSTRAINT `fk_message_faq` FOREIGN KEY (`faq_id`)
    REFERENCES `chat_faq` (`faq_id`)
    ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------
-- 10. Bảng theo dõi số lần đăng nhập sai (login_attempts)
-- ----------------------------------------------------------
CREATE TABLE IF NOT EXISTS `login_attempts` (
  `id` INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `login_key` VARCHAR(150) NOT NULL UNIQUE,
  `failed_count` INT NOT NULL DEFAULT 0,
  `locked_until` DATETIME NULL,
  `last_attempt_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------
-- 11. Bảng lịch sử thay đổi trạng thái yêu cầu (request_status_history)
-- ----------------------------------------------------------
CREATE TABLE IF NOT EXISTS `request_status_history` (
  `history_id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `request_id` INT NOT NULL,
  `old_status` VARCHAR(50) NULL,
  `new_status` VARCHAR(50) NOT NULL,
  `changed_by` INT NULL,
  `changed_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX `idx_status_history_req` (`request_id`, `changed_at`),
  CONSTRAINT `fk_history_request` FOREIGN KEY (`request_id`)
    REFERENCES `contact_requests` (`request_id`)
    ON UPDATE CASCADE ON DELETE CASCADE,
  CONSTRAINT `fk_history_admin` FOREIGN KEY (`changed_by`)
    REFERENCES `admin_users` (`id`)
    ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------
-- 12. Bảng giới hạn tần suất (rate_limits)
-- ----------------------------------------------------------
CREATE TABLE IF NOT EXISTS `rate_limits` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `rate_key` VARCHAR(180) NOT NULL UNIQUE,
  `hit_count` INT NOT NULL DEFAULT 1,
  `window_start` DATETIME NOT NULL,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------
-- 13. Bảng token đặt lại mật khẩu 1 lần có thời hạn (password_reset_tokens)
-- ----------------------------------------------------------
CREATE TABLE IF NOT EXISTS `password_reset_tokens` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `admin_id` INT NOT NULL,
  `token_hash` CHAR(64) NOT NULL UNIQUE,
  `expires_at` DATETIME NOT NULL,
  `used_at` DATETIME NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT `fk_reset_admin` FOREIGN KEY (`admin_id`)
    REFERENCES `admin_users` (`id`)
    ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;

-- ==========================================================
-- PHẦN 3: DỮ LIỆU MẪU ĐỂ CHẠY THỬ TOÀN BỘ WEBSITE
-- ==========================================================

-- 1. Tài khoản Quản trị viên & Nhân viên CSKH (Mật khẩu: 123456)
INSERT IGNORE INTO `admin_users` (`id`, `username`, `password`, `full_name`, `role`) VALUES
(1, 'admin', '$2y$10$nERi10N5nlvhWde1qs0Yruo2Pdkamtx3y9b5YAdtd9QZUsYueGKui', 'Quản trị viên Hệ thống', 'admin'),
(2, 'cskh_01', '$2y$10$nERi10N5nlvhWde1qs0Yruo2Pdkamtx3y9b5YAdtd9QZUsYueGKui', 'Nhân viên Tư vấn 01', 'staff');

UPDATE `admin_users` SET `role` = 'admin' WHERE `username` = 'admin';

-- 2. Tài khoản Khách hàng mẫu (Mật khẩu: 123456)
INSERT IGNORE INTO `users` (`id`, `username`, `password`, `full_name`, `email`, `phone`, `address`) VALUES
(1, 'khachhang01', '$2y$10$nERi10N5nlvhWde1qs0Yruo2Pdkamtx3y9b5YAdtd9QZUsYueGKui', 'Trần Văn Nam', 'nam.tran@example.com', '0905123456', 'Quận Hải Châu, Đà Nẵng');

-- 3. Dữ liệu danh sách xe mẫu hiển thị trên trang chủ
INSERT IGNORE INTO `xe` (`id`, `ten_xe`, `hang_xe`, `dong_xe`, `nam_san_xuat`, `gia_ban`, `so_km`, `nhien_lieu`, `hop_so`, `mau_sac`, `xuat_xu`, `mo_ta`, `hinh_anh`, `trang_thai`) VALUES
(1, 'Mazda CX-5 2.0L Premium 2026', 'Mazda', 'SUV', 2026, 829000000.00, 0, 'Xăng', 'Số tự động', 'Đỏ Pha Lê', 'Lắp ráp trong nước', 'Thiết kế KODO thế hệ mới, trang bị gói an toàn chủ động i-Activsense và màn hình giải trí trung tâm 8 inch.', 'mazda-cx5-2026.jpg', 'con_hang'),
(2, 'Toyota Camry 2.5Q 2026', 'Toyota', 'Sedan', 2026, 1349000000.00, 0, 'Xăng', 'Số tự động', 'Đen', 'Nhập khẩu', 'Sedan hạng D sang trọng, động cơ Dynamic Force 2.5L kết hợp hộp số tự động 8 cấp êm ái.', 'toyota-camry-2026.jpg', 'con_hang'),
(3, 'Hyundai Santa Fe Calligraphy 2026', 'Hyundai', 'SUV', 2026, 1295000000.00, 0, 'Xăng', 'Số tự động', 'Trắng', 'Lắp ráp trong nước', 'SUV 7 chỗ thế hệ mới với thiết kế vuông vức mạnh mẽ, nội thất da Nappa cao cấp.', 'hyundai-santafe-2026.jpg', 'con_hang');

-- 4. Bộ câu hỏi FAQ cho Chatbot
INSERT IGNORE INTO `chat_faq` (`faq_id`, `question`, `answer`, `keywords`, `is_active`) VALUES
(1, 'Báo giá xe và chi phí lăn bánh', 'Chào bạn! Để nhận bảng báo giá chi tiết kèm ưu đãi lăn bánh từng dòng xe, bạn vui lòng để lại tên dòng xe quan tâm hoặc gửi yêu cầu tại mục Liên hệ. Tư vấn viên sẽ phản hồi ngay trong 5 phút!', 'báo giá, bao gia, giá xe, gia xe, lăn bánh, lan banh', 1),
(2, 'Chính sách bảo dưỡng và bảo hành', 'AutoCare áp dụng chính sách bảo hành chính hãng 3 năm hoặc 100.000 km tùy điều kiện nào đến trước. Miễn phí công kiểm tra định kỳ 1.000 km và 5.000 km đầu tiên tại tất cả xưởng dịch vụ của AutoCare.', 'bảo dưỡng, bao duong, bảo hành, bao hanh, sửa chữa, sua chua', 1),
(3, 'Hỗ trợ mua xe trả góp qua ngân hàng', 'AutoCare liên kết với nhiều ngân hàng lớn, hỗ trợ vay trả góp lên đến 80% giá trị xe với lãi suất ưu đãi chỉ từ 0.65%/tháng, thời hạn vay tối đa 8 năm và duyệt hồ sơ nhanh trong 24h.', 'trả góp, tra gop, ngân hàng, ngan hang, vay vốn, lãi suất', 1),
(4, 'Đăng ký lái thử xe miễn phí', 'Bạn hoàn toàn có thể đăng ký lái thử miễn phí tại showroom hoặc yêu cầu mang xe tận nhà. Hãy nhập số điện thoại và dòng xe bạn muốn trải nghiệm để nhân viên đặt lịch nhé!', 'lái thử, lai thu, trải nghiệm, đặt lịch', 1);

-- 5. Dữ liệu yêu cầu mẫu & phản hồi mẫu cho phân hệ CSKH
INSERT IGNORE INTO `contact_requests` (`request_id`, `request_code`, `customer_name`, `phone`, `email`, `vehicle_interest`, `content`, `status`, `processed_by`) VALUES
(1, 'REQ2026001', 'Trần Văn Nam', '0905123456', 'nam.tran@example.com', 'Mazda CX-5 2.0L Premium 2026', 'Tư vấn giúp mình giá lăn bánh bản Premium tại Đà Nẵng và chương trình khuyến mãi tháng này.', 'Đang xử lý', 1);

INSERT IGNORE INTO `request_replies` (`reply_id`, `request_id`, `admin_id`, `reply_content`) VALUES
(1, 1, 1, 'Chào anh Nam, AutoCare đã tiếp nhận yêu cầu tư vấn mẫu Mazda CX-5 Premium. Giá niêm yết hiện tại là 829 triệu, đang được ưu đãi 50% lệ phí trước bạ.'),
(2, 1, 1, 'Em đã gửi bảng tính chi tiết chi phí lăn bánh tại Đà Nẵng qua email của anh. Anh kiểm tra giúp em nhé!');