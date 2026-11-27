# Module Chăm Sóc Khách Hàng (CSKH) & Chatbot – AutoCare

Hệ thống hỗ trợ khách hàng gửi yêu cầu tư vấn, tra cứu tiến độ xử lý, hỏi đáp tự động qua Chatbot FAQ, chuyển tiếp nhân viên CSKH trực tiếp và quản lý nhiều phản hồi cho một yêu cầu.

---

## 1. Yêu cầu môi trường
- **XAMPP** (Apache + MySQL/MariaDB) trên Windows.
- **PHP >= 8.3** (bật các extension: `mysqli`, `mbstring`, `json`, `openssl`).
- **Composer** (quản lý PHPUnit `^12.5`).

---

## 2. Cài đặt & Khởi tạo Cơ sở dữ liệu

### Bước 1: Cài đặt thư viện PHPUnit
Mở PowerShell tại thư mục dự án (`c:\xampp\htdocs\cskh`) và chạy:
composer install
```

### Bước 2: Khởi tạo Database (`autocar_db`)
1. Mở **XAMPP Control Panel** → **Start** cả **Apache** và **MySQL**.
2. Nếu **cài mới hoàn toàn**, import file `database.sql` qua phpMyAdmin (`http://localhost/phpmyadmin`) hoặc chạy lệnh:
   ```powershell
   C:\xampp\mysql\bin\mysql.exe -u root < database.sql
   ```
3. Nếu **đã có database `autocar_db` cũ**, chỉ cần chạy migration thêm cột phân quyền `role` (không làm mất dữ liệu cũ):
   ```powershell
   C:\xampp\mysql\bin\mysql.exe -u root autocar_db < migration_v2.sql
   ```

### Bước 3: Kiểm tra cấu hình
- `db_connect.php`: Mặc định kết nối `localhost`, user `root`, password `""`, database `autocar_db`.
- `config.php`: Chứa hằng số `ADMIN_RESET_CODE` dùng cho chức năng đặt lại mật khẩu quản trị (đã được bảo vệ bởi `.htaccess`, không truy cập được qua HTTP).

---

## 3. Tài khoản mẫu & Đường dẫn truy cập
- **Trang khách hàng (Gửi yêu cầu, Tra cứu, Chatbot):** `http://localhost/cskh/index.html`
- **Trang tra cứu yêu cầu độc lập:** `http://localhost/cskh/track_request.php`
- **Trang đăng nhập quản trị:** `http://localhost/cskh/admin_login.php`
- **Trang quản trị CSKH:** `http://localhost/cskh/admin_dashboard.php`

| Vai trò | Tên đăng nhập | Mật khẩu | Quyền hạn |
|---|---|---|---|
| Quản trị viên (`admin`) | `admin` | `123456` | Xử lý yêu cầu, chat trực tiếp, **Quản lý FAQ (CRUD)** |
| Nhân viên CSKH (`staff`) | `cskh_01` | `123456` | Xử lý yêu cầu, gửi nhiều phản hồi, chat trực tiếp |
| Khách hàng (`users`) | `khachhang01` | `123456` | Tự động điền thông tin & tra cứu yêu cầu của mình |

---

## 4. Hướng dẫn chạy kiểm thử tự động (PHPUnit)

> **Lưu ý:** Đảm bảo dịch vụ **MySQL** trong XAMPP đang chạy và đã import `database.sql` trước khi chạy toàn bộ test (để 10 Integration Test có thể kết nối `autocar_db`).

### Chạy toàn bộ 34 Test Cases (Unit + Integration + Security)
```powershell
composer test
```
Hoặc chạy trực tiếp bằng PHPUnit:
```powershell
.\vendor\bin\phpunit.bat --no-coverage --testdox
```

### Chạy riêng từng bộ test
```powershell
# 1. Chỉ chạy Unit Test (18 tests - không cần MySQL)
.\vendor\bin\phpunit.bat test\CskhServiceTest.php --testdox

# 2. Chỉ chạy Integration Test (10 tests - cần MySQL autocar_db)
.\vendor\bin\phpunit.bat test\IntegrationTest.php --testdox

# 3. Chỉ chạy Security Test (6 tests)
.\vendor\bin\phpunit.bat test\SecurityTest.php --testdox
```

---

## 5. Phạm vi kiểm thử

| Bộ kiểm thử | File | Số lượng | Nội dung kiểm tra |
|---|---|---|---|
| **Unit Test** | `test/CskhServiceTest.php` | 18 tests | Validate dữ liệu liên hệ (US01), sinh mã yêu cầu `LH...` (US02), đối chiếu FAQ tiếng Việt / không phân biệt hoa thường / bỏ qua FAQ tắt / fallback / ưu tiên gặp nhân viên (US05, US13), kiểm tra 3 trạng thái hợp lệ (US11). |
| **Integration Test** | `test/IntegrationTest.php` | 10 tests | Tương tác trực tiếp PHP ↔ MySQL: thêm `contact_requests`, lưu nhiều phản hồi vào `request_replies` (1-N), truy xuất lịch sử phản hồi, tạo `chat_conversations`, lưu & đọc `chat_messages`, cập nhật trạng thái, lọc FAQ `is_active = 1`, rollback transaction khi lỗi và tự dọn dẹp dữ liệu test. |
| **Security Test** | `test/SecurityTest.php` | 6 tests | Từ chối payload SQL Injection ở SĐT, sinh và xác thực CSRF Token (64 hex), xử lý an toàn XSS payload trong chatbot, kiểm tra mã nguồn `login.php`/`user_auth.php` không còn so sánh plaintext, kiểm tra `forgot_password.php` không hardcode mã bí mật, từ chối trạng thái giả mạo. |

---

## 6. Xử lý lỗi thường gặp khi chạy test
- **`IntegrationTest` bị `SKIPPED`:** Dịch vụ MySQL trong XAMPP chưa được bật → mở XAMPP Control Panel và bấm **Start** cho MySQL.
- **Lỗi `Access denied` hoặc `Unknown database 'autocar_db'`:** Chưa import `database.sql` hoặc mật khẩu root MySQL khác mặc định → import `database.sql` và kiểm tra thông số kết nối trong `test/IntegrationTest.php`.
- **Lỗi thiếu extension `mbstring`:** Mở `C:\xampp\php\php.ini`, bỏ dấu `;` trước dòng `extension=mbstring` và chạy lại.
