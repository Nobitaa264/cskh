# AUTOCARE – MODULE CHĂM SÓC KHÁCH HÀNG (CSKH) & CHATBOT

## 1. GIỚI THIỆU DỰ ÁN

**AutoCare – Module Chăm Sóc Khách Hàng (CSKH) & Chatbot** là hệ thống hỗ trợ khách hàng trực tuyến, giúp khách hàng gửi yêu cầu tư vấn, theo dõi tiến độ xử lý và tương tác với bộ phận chăm sóc khách hàng thông qua Chatbot FAQ hoặc nhân viên hỗ trợ trực tiếp.

Hệ thống được xây dựng nhằm nâng cao hiệu quả tiếp nhận, quản lý và xử lý yêu cầu của khách hàng, đồng thời hỗ trợ nhân viên CSKH quản lý nhiều phản hồi cho cùng một yêu cầu.

### Các chức năng chính

- Đăng ký và đăng nhập tài khoản khách hàng.
- Gửi yêu cầu tư vấn và hỗ trợ trực tuyến.
- Tra cứu trạng thái và tiến độ xử lý yêu cầu.
- Chatbot FAQ tự động trả lời các câu hỏi thường gặp.
- Chuyển tiếp cuộc hội thoại đến nhân viên CSKH khi cần hỗ trợ trực tiếp.
- Lưu trữ lịch sử hội thoại giữa khách hàng và Chatbot.
- Quản lý nhiều phản hồi cho một yêu cầu hỗ trợ.
- Quản lý yêu cầu và phản hồi thông qua trang quản trị dành cho nhân viên CSKH.
- Hỗ trợ bảo mật tài khoản, kiểm soát truy cập và bảo vệ dữ liệu đầu vào.

---

## 2. CÔNG NGHỆ SỬ DỤNG

| Thành phần | Công nghệ |
|---|---|
| Backend | PHP >= 8.3 |
| Frontend | HTML, CSS, JavaScript |
| Cơ sở dữ liệu | MySQL / MariaDB |
| Máy chủ web | Apache (XAMPP) |
| Kết nối CSDL | PHP MySQLi |
| Quản lý thư viện | Composer |
| Unit Testing | PHPUnit ^12.5 |
| Kiểm thử | Unit Test, Integration Test, Security Test |

### Yêu cầu môi trường

- Hệ điều hành: Windows.
- XAMPP bao gồm Apache và MySQL/MariaDB.
- PHP phiên bản 8.3 trở lên.
- Composer.
- Các PHP Extension cần thiết:
  - mysqli
  - mbstring
  - json
  - openssl

---

## 3. HƯỚNG DẪN CÀI ĐẶT VÀ CHẠY DỰ ÁN

### Bước 1. Cài đặt XAMPP và khởi động dịch vụ

1. Cài đặt XAMPP trên Windows.
2. Sao chép mã nguồn dự án vào thư mục:

```text
C:\xampp\htdocs\cskh
```

3. Mở XAMPP Control Panel.
4. Khởi động hai dịch vụ:
   - Apache
   - MySQL

### Bước 2. Tạo cơ sở dữ liệu và Import SQL

1. Mở trình duyệt và truy cập:

```text
http://localhost/phpmyadmin
```

2. Chọn chức năng Import.
3. Chọn file `database.sql` trong thư mục dự án.
4. Nhấn Go để thực thi.

Hoặc sử dụng PowerShell tại thư mục dự án:

```powershell
Get-Content database.sql | C:\xampp\mysql\bin\mysql.exe -u root
```

File `database.sql` bao gồm cấu trúc và dữ liệu khởi tạo cho 12 bảng của hệ thống, đồng thời hỗ trợ chạy lại trên cơ sở dữ liệu đã tồn tại theo thiết kế SQL.

### Bước 3. Cấu hình kết nối cơ sở dữ liệu

Tại thư mục gốc của dự án:

1. Sao chép:

```text
db_connect.example.php
```

Thành:

```text
db_connect.php
```

2. Cập nhật thông tin kết nối MySQL nếu cần:

- Host: localhost
- Username: root
- Password: Để trống nếu sử dụng cấu hình XAMPP mặc định.
- Database: autocar_db

3. Sao chép:

```text
config.example.php
```

Thành:

```text
config.php
```

4. Thiết lập giá trị ngẫu nhiên, đủ mạnh cho biến `ADMIN_RESET_CODE`.

**Lưu ý bảo mật:**

- Không công khai `config.php` và `db_connect.php`.
- Không đưa mật khẩu, thông tin kết nối hoặc mã khôi phục quản trị lên GitHub.
- Hai file cấu hình thực tế đã được đưa vào `.gitignore` và được bảo vệ bằng `.htaccess` theo cấu hình dự án.

### Bước 4. Cài đặt thư viện Composer

Mở PowerShell tại:

```text
C:\xampp\htdocs\cskh
```

Chạy lệnh:

```powershell
composer install
```

Composer sẽ cài đặt các thư viện cần thiết, bao gồm PHPUnit theo cấu hình trong `composer.json`.

### Bước 5. Khởi tạo mật khẩu tài khoản quản trị

Để đảm bảo an toàn, mật khẩu quản trị cần được mã hóa bằng `password_hash()` trước khi lưu vào cơ sở dữ liệu.

Mở PowerShell và chạy:

```powershell
php -r "$c = new mysqli('localhost','root','','autocar_db'); $h = password_hash('MatKhauManhCuaBan@2026', PASSWORD_DEFAULT); $s = $c->prepare('UPDATE admin_users SET password=? WHERE username=?'); $u='admin'; $s->bind_param('ss', $h, $u); $s->execute();"
```

Trong đó:

- `admin`: Tên tài khoản quản trị cần cập nhật.
- `MatKhauManhCuaBan@2026`: Mật khẩu mới do người triển khai tự đặt.

Nên thay mật khẩu ví dụ bằng mật khẩu mạnh và không chia sẻ mật khẩu quản trị công khai.

### Bước 6. Truy cập hệ thống

Sau khi hoàn thành các bước cài đặt, mở trình duyệt và truy cập:

| Chức năng | Đường dẫn |
|---|---|
| Trang khách hàng | http://localhost/cskh/index.html |
| Trang tra cứu yêu cầu | http://localhost/cskh/track_request.php |
| Trang đăng nhập quản trị / nhân viên | http://localhost/cskh/admin_login.php |
| Bảng điều khiển CSKH | http://localhost/cskh/admin_dashboard.php |

---

## 4. HƯỚNG DẪN CHẠY UNIT TEST

### 4.1. Công cụ kiểm thử

Dự án sử dụng **PHPUnit phiên bản ^12.5** để thực hiện kiểm thử tự động các chức năng nghiệp vụ.

Bộ kiểm thử chính được đặt tại:

```text
test/CskhServiceTest.php
```

Bộ kiểm thử này bao gồm 25 Test Cases, tập trung kiểm tra các hàm nghiệp vụ trong lớp `CskhService.php` mà không yêu cầu kết nối trực tiếp đến MySQL.

### 4.2. Cách chạy kiểm thử

Mở PowerShell tại thư mục gốc của dự án.

**Cách 1: Sử dụng Composer**

```powershell
composer test
```

**Cách 2: Sử dụng PHPUnit trực tiếp**

```powershell
.\vendor\bin\phpunit.bat test\CskhServiceTest.php --testdox
```

### 4.3. Nội dung kiểm thử

Các trường hợp kiểm thử tập trung vào:

- Kiểm tra tính đúng đắn của các hàm xử lý nghiệp vụ.
- Kiểm tra dữ liệu đầu vào hợp lệ và không hợp lệ.
- Kiểm tra xử lý trạng thái yêu cầu hỗ trợ.
- Kiểm tra xử lý nội dung phản hồi.
- Kiểm tra các trường hợp dữ liệu biên và dữ liệu rỗng.
- Kiểm tra các tình huống lỗi và ngoại lệ.

### 4.4. Kết quả kiểm thử

Sau khi chạy lệnh PHPUnit, hệ thống hiển thị danh sách các Test Cases cùng trạng thái thực thi.

- PASS: Kiểm thử thành công.
- FAIL: Kiểm thử thất bại.
- ERROR: Xảy ra lỗi trong quá trình thực thi.

Kết quả kiểm thử thực tế được sử dụng để đánh giá chất lượng và độ ổn định của các chức năng nghiệp vụ.

---

## 5. CẤU TRÚC CƠ SỞ DỮ LIỆU

Hệ thống sử dụng MySQL/MariaDB với cơ sở dữ liệu:

```text
autocar_db
```

Cơ sở dữ liệu gồm 12 bảng phục vụ các nghiệp vụ chính:

- Quản lý tài khoản khách hàng.
- Quản lý tài khoản quản trị và nhân viên.
- Quản lý yêu cầu chăm sóc khách hàng.
- Quản lý nhiều phản hồi cho một yêu cầu.
- Quản lý câu hỏi và câu trả lời FAQ.
- Quản lý cuộc hội thoại Chatbot.
- Lưu trữ lịch sử tin nhắn.
- Quản lý trạng thái và dữ liệu hỗ trợ các nghiệp vụ liên quan.

Chi tiết cấu trúc bảng, khóa chính, khóa ngoại và các ràng buộc được thể hiện trong file `database.sql` và tài liệu thiết kế cơ sở dữ liệu của dự án.

---


## 6. KHẮC PHỤC CÁC LỖI THƯỜNG GẶP

### Lỗi 403 Forbidden khi gửi Form hoặc Fetch POST

**Nguyên nhân:** Phiên làm việc hết hạn hoặc CSRF Token không hợp lệ.

**Cách khắc phục:**

1. Tải lại trang bằng phím F5.
2. Thực hiện lại thao tác gửi yêu cầu.
3. Đảm bảo phiên đăng nhập còn hiệu lực.

### Lỗi 429 Too Many Requests khi đăng nhập

**Nguyên nhân:** Người dùng nhập sai mật khẩu quá 5 lần và bị giới hạn đăng nhập trong 15 phút.

**Cách khắc phục:**

- Chờ hết thời gian giới hạn.
- Khi kiểm thử nội bộ, có thể xóa bản ghi thử nghiệm trong bảng `login_attempts` nếu cần và được phép.

### Lỗi thiếu Extension mbstring

**Nguyên nhân:** PHP chưa bật extension `mbstring`.

**Cách khắc phục:**

1. Mở file:

```text
C:\xampp\php\php.ini
```

2. Tìm dòng:

```ini
;extension=mbstring
```

3. Bỏ dấu `;`:

```ini
extension=mbstring
```

4. Lưu file và khởi động lại Apache.

### Lỗi không kết nối được cơ sở dữ liệu

**Nguyên nhân:** Sai thông tin cấu hình hoặc MySQL chưa hoạt động.

**Cách khắc phục:**

- Kiểm tra MySQL trong XAMPP Control Panel.
- Kiểm tra thông tin trong `db_connect.php`.
- Đảm bảo cơ sở dữ liệu `autocar_db` đã được tạo và import thành công.

### Lỗi không tìm thấy PHPUnit

**Nguyên nhân:** Chưa cài đặt thư viện Composer hoặc thiếu thư mục `vendor`.

**Cách khắc phục:**

Chạy lại:

```powershell
composer install
```

---

## 7. RELEASE NOTES – THÔNG TIN NHÓM VÀ PHÂN CÔNG CÔNG VIỆC

### 7.1. Thông tin nhóm

**Tên dự án:** Module Chăm Sóc Khách Hàng (CSKH) & Chatbot – AutoCare.

**Học phần:** Công nghệ phần mềm.

**Lớp:** 24CNTT2.

**Số lượng thành viên:** 04 thành viên.

### 7.2. Danh sách thành viên và tỷ lệ đóng góp

| STT | Họ và tên | MSSV | Nhiệm vụ phụ trách chính | Đóng góp |
|---|---|---|---|---:|
| 1 | Nguyễn Đình Minh Đạt | 3120224028 | Trưởng nhóm; phân tích yêu cầu; xây dựng lớp nghiệp vụ CskhService; API Chatbot và Chat trực tiếp; tích hợp PHPUnit; kiểm thử và bảo mật hệ thống; tổng hợp tài liệu Requirement & Design và báo cáo dự án. | 25% |
| 2 | Nguyễn Hữu Tuân | 3120224170 | Phát triển Backend PHP. | 25% |
| 3 | Dương Quang Sơn | 3120224123 | Phát triển Frontend; thiết kế giao diện; xây dựng Chatbox và Fetch API tích hợp CSRF. | 25% |
| 4 | Phạm Huy Hoàng | 3120224062 | Thiết kế cơ sở dữ liệu; xây dựng kịch bản kiểm thử gồm 45 Test Cases; thực hiện kiểm thử hệ thống. | 25% |
| | **Tổng cộng** | | | **100%** |
---

## 10. KẾT LUẬN

Dự án **AutoCare – Module Chăm Sóc Khách Hàng (CSKH) & Chatbot** được xây dựng nhằm hỗ trợ quá trình tiếp nhận, quản lý và giải quyết yêu cầu của khách hàng một cách thuận tiện và có hệ thống.

Thông qua việc kết hợp giữa Chatbot FAQ, chức năng hỗ trợ trực tiếp từ nhân viên CSKH và cơ chế quản lý nhiều phản hồi cho một yêu cầu, hệ thống góp phần nâng cao hiệu quả tương tác giữa khách hàng và bộ phận chăm sóc khách hàng.

Bên cạnh việc hoàn thiện các chức năng nghiệp vụ, nhóm cũng chú trọng đến kiểm thử phần mềm, bảo mật và tài liệu hướng dẫn nhằm đảm bảo sản phẩm có thể cài đặt, vận hành và kiểm tra thuận tiện.

**Nhóm xin chân thành cảm ơn giảng viên đã hướng dẫn và hỗ trợ nhóm trong quá trình thực hiện dự án.**