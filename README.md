# Module Chăm Sóc Khách Hàng (CSKH) & Chatbot – AutoCare

Hệ thống hỗ trợ khách hàng đăng ký/đăng nhập tài khoản, gửi yêu cầu tư vấn, tra cứu tiến độ xử lý, hỏi đáp tự động qua Chatbot FAQ, chuyển tiếp nhân viên CSKH trực tiếp và quản lý nhiều phản hồi cho một yêu cầu.

---

## 1. Yêu cầu môi trường (XAMPP trên Windows)
- **XAMPP** (Apache + MySQL/MariaDB).
- **PHP >= 8.3** (bật các extension: `mysqli`, `mbstring`, `json`, `openssl`).
- **Composer** (quản lý PHPUnit `^12.5`).

---

## 2. Hướng dẫn cài đặt và chạy dự án

### Bước 1: Cài đặt XAMPP & Khởi động dịch vụ
1. Cài đặt XAMPP và đặt mã nguồn vào thư mục `c:\xampp\htdocs\cskh`.
2. Mở **XAMPP Control Panel** → nhấn **Start** cho cả **Apache** và **MySQL**.

### Bước 2: Tạo Database & Import SQL
1. Mở phpMyAdmin tại `http://localhost/phpmyadmin`.
2. Chọn **Import** → chọn file `database.sql` → nhấn **Go**, hoặc chạy trong PowerShell:
   ```powershell
   Get-Content database.sql | C:\xampp\mysql\bin\mysql.exe -u root
   ```
   *(File `database.sql` đã bao gồm đầy đủ 13 bảng và tự động tương thích khi chạy lại trên database cũ).*

### Bước 3: Cấu hình kết nối & Bảo mật
1. Sao chép `db_connect.example.php` thành `db_connect.php` và cập nhật thông số MySQL của bạn nếu khác mặc định XAMPP.
2. Sao chép `config.example.php` thành `config.php` và đặt giá trị ngẫu nhiên, đủ mạnh cho `ADMIN_RESET_CODE`.
   *(Cả `config.php` và `db_connect.php` đều được liệt kê trong `.gitignore` và bảo vệ bởi `.htaccess`)*.

### Bước 4: Cài đặt thư viện qua Composer
Mở PowerShell tại `c:\xampp\htdocs\cskh` và chạy:
```powershell
composer install
```

### Bước 5: Tạo tài khoản quản trị an toàn
Khởi tạo hoặc cập nhật mật khẩu tài khoản quản trị trực tiếp bằng PHP CLI (`password_hash`) trước khi đưa vào sử dụng:
```powershell
php -r "$c = new mysqli('localhost','root','','autocar_db'); $h = password_hash('MatKhauManhCuaBan@2026', PASSWORD_DEFAULT); $s = $c->prepare('UPDATE admin_users SET password=? WHERE username=?'); $u='admin'; $s->bind_param('ss', $h, $u); $s->execute();"
```
*(Không sử dụng mật khẩu mặc định yếu khi triển khai thực tế).*

### Bước 6: Truy cập website
- **Trang khách hàng (Đăng ký, Đăng nhập, Gửi yêu cầu, Tra cứu, Chatbot):** `http://localhost/cskh/index.html`
- **Trang tra cứu yêu cầu độc lập:** `http://localhost/cskh/track_request.php`
- **Trang đăng nhập quản trị / nhân viên:** `http://localhost/cskh/admin_login.php`
- **Bảng điều khiển CSKH:** `http://localhost/cskh/admin_dashboard.php`

---

## 3. Hướng dẫn chạy Unit Test (PHPUnit)

Bộ kiểm thử đơn vị nằm tại `test/CskhServiceTest.php` (**25 Test Cases**), kiểm thử độc lập các hàm nghiệp vụ trong `CskhService.php` (không cần kết nối MySQL).

```powershell
composer test
```
Hoặc chạy trực tiếp:
```powershell
.\vendor\bin\phpunit.bat test\CskhServiceTest.php --testdox
```

---

## 4. Khắc phục các lỗi thường gặp
- **Lỗi `403 Forbidden` khi gửi form/Fetch POST:** Phiên làm việc hết hạn hoặc thiếu CSRF token → tải lại trang (F5) để nhận token mới.
- **Lỗi `429 Too Many Requests` khi đăng nhập:** Đã nhập sai mật khẩu quá 5 lần → đợi hết 15 phút (hoặc xóa bản ghi thử nghiệm trong bảng `login_attempts` khi test nội bộ).
- **Lỗi thiếu `mbstring`:** Mở `C:\xampp\php\php.ini`, bỏ dấu `;` ở dòng `extension=mbstring` rồi khởi động lại Apache.

**STT** | **Họ và tên** | **MSSV** | **Nhiệm vụ phụ trách chính** | **Đóng góp**

**1** | Nguyễn Đình Minh Đạt | 3120224028 | Trưởng nhóm; Phân tích yêu cầu; Xây dựng lớp nghiệp vụ CskhService, API Chatbot/Chat trực tiếp, tích hợp PHPUnit (Unit/Integration/Security Test)  bảo mật hệ thống. Tổng hợp tài liệu Requirement & Design và báo cáo dự án. | 25%

**2** | Nguyễn Hữu Tuân | 3120224170 | Phát triển Backend PHP | 25%

**3** | Dương Quang Sơn | 3120224123 | Phát triển Frontend giao diện, Chatbox & Fetch API kèm CSRF. | 25%

**4** | Phạm Huy Hoàng | 3120224062 | Thiết kế kịch bản kiểm thử (45 Test Cases), kiểm thử, thiết kế CSDL. | 25%
