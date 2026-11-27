-- ==========================================================
-- AUTOCARE CSKH - MIGRATION V2
-- Mục đích: Thêm cột role vào admin_users để phân quyền
-- An toàn: Chỉ ADD COLUMN, không xóa / không thay đổi dữ liệu cũ
-- Chạy: Import file này qua phpMyAdmin hoặc MySQL CLI
-- ==========================================================

USE `autocar_db`;

-- Bước 1: Thêm cột role vào bảng admin_users (nếu chưa có)
ALTER TABLE `admin_users`
  ADD COLUMN IF NOT EXISTS `role` ENUM('admin', 'staff') NOT NULL DEFAULT 'staff'
  AFTER `full_name`;

-- Bước 2: Cập nhật tài khoản 'admin' thành Quản trị viên
UPDATE `admin_users` SET `role` = 'admin' WHERE `username` = 'admin';

-- Bước 3: Các tài khoản còn lại mặc định là 'staff' (đã được DEFAULT xử lý)

-- Kiểm tra kết quả
SELECT id, username, full_name, role, created_at FROM `admin_users`;
