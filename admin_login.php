<?php
require_once 'session_config.php';
if (isset($_SESSION['admin_id'])) {
    header("Location: admin_dashboard.php");
    exit;
}
$csrfToken = getCsrfToken();
?>
<!doctype html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
    <title>AutoCare - Đăng nhập Quản trị</title>
    <link rel="stylesheet" href="style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body class="admin-login-body">
    <div class="admin-container">
      <div id="loginView" class="autonex-card-3d" style="display: flex !important;">
        <div class="autonex-banner-left">
          <div>
            <div class="brand-header"><i class="fas fa-car-alt"></i><span>AutoCare</span></div>
            <h2 class="banner-title">Professional Garage Management System</h2>
            <p class="banner-desc">Streamline your automotive service center — from customer intake and job cards to final invoice and reports.</p>
          </div>
          <div class="banner-footer"><span>AutoCare Management</span><span class="badge-version">v1.2.0</span></div>
        </div>

        <div class="autonex-form-right">
          <!-- FORM ĐĂNG NHẬP -->
          <div id="loginFormBox">
            <h2 class="login-title">Welcome back</h2>
            <p class="login-subtext">Sign in to your AutoCare Management account</p>

            <form id="frmLogin">
              <div class="form-group-custom">
                <label>Username</label>
                <div class="input-icon-wrapper">
                  <i class="fas fa-user"></i>
                  <input type="text" id="username" name="username" placeholder="Enter your username" required />
                </div>
              </div>

              <div class="form-group-custom">
                <label>Password</label>
                <div class="input-icon-wrapper">
                  <i class="fas fa-lock"></i>
                  <input type="password" id="password" name="password" placeholder="Enter your password" required />
                </div>
              </div>

              <div style="text-align: right; margin-bottom: 10px;">
                <a href="javascript:void(0)" onclick="toggleForgot(true)" style="color: #6d28d9; font-size: 0.85rem; text-decoration: none; font-weight: 600;">
                  Quên mật khẩu?
                </a>
              </div>

              <button type="submit" class="btn-autonex-submit"><i class="fas fa-sign-in-alt"></i> Sign In</button>

              <!-- NÚT QUAY VỀ TRANG CHỦ -->
              <div style="text-align: center; margin-top: 18px;">
                <a href="index.html" style="color: #64748b; font-size: 0.88rem; text-decoration: none; font-weight: 500;">
                  <i class="fas fa-arrow-left"></i> Quay về trang chủ
                </a>
              </div>
            </form>
          </div>

          <!-- FORM QUÊN MẬT KHẨU -->
          <div id="forgotFormBox" style="display: none;">
            <h2 class="login-title">Đặt lại mật khẩu</h2>
            <p class="login-subtext">Nhập tên đăng nhập và mã xác thực nội bộ</p>

            <form id="frmForgot">
              <div class="form-group-custom">
                <label>Tên đăng nhập (Username)</label>
                <div class="input-icon-wrapper">
                  <i class="fas fa-user"></i>
                  <input type="text" name="username" placeholder="VD: admin" required />
                </div>
              </div>

              <div class="form-group-custom">
                <label>Mã xác thực nội bộ</label>
                <div class="input-icon-wrapper">
                  <i class="fas fa-key"></i>
                  <input type="text" name="secret_code" placeholder="Nhập mã xác thực..." required />
                </div>
              </div>

              <div class="form-group-custom">
                <label>Mật khẩu mới</label>
                <div class="input-icon-wrapper">
                  <i class="fas fa-lock"></i>
                  <input type="password" name="new_password" placeholder="Tối thiểu 6 ký tự" required />
                </div>
              </div>

              <button type="submit" class="btn-autonex-submit"><i class="fas fa-sync-alt"></i> Cập nhật mật khẩu</button>

              <div style="text-align: center; margin-top: 15px;">
                <a href="javascript:void(0)" onclick="toggleForgot(false)" style="color: #64748b; font-size: 0.85rem; text-decoration: none;">
                  <i class="fas fa-arrow-left"></i> Quay lại đăng nhập
                </a>
              </div>
            </form>
          </div>
        </div>
      </div>
    </div>

    <script>
      function toggleForgot(showForgot) {
        document.getElementById("loginFormBox").style.display = showForgot ? "none" : "block";
        document.getElementById("forgotFormBox").style.display = showForgot ? "block" : "none";
      }

      function getCsrf() {
        const meta = document.querySelector('meta[name="csrf-token"]');
        return meta ? meta.getAttribute("content") : "";
      }

      document.getElementById("frmLogin").addEventListener("submit", function (e) {
        e.preventDefault();
        let formData = new FormData(this);

        fetch("login.php", {
          method: "POST",
          headers: { "X-CSRF-Token": getCsrf() },
          body: formData,
          credentials: "same-origin"
        })
          .then((res) => res.json())
          .then((data) => {
            if (data.status === "success") {
              window.location.href = "admin_dashboard.php";
            } else {
              alert(data.message || "Đăng nhập thất bại!");
            }
          })
          .catch(() => alert("Lỗi kết nối máy chủ!"));
      });

      document.getElementById("frmForgot").addEventListener("submit", function (e) {
        e.preventDefault();
        let formData = new FormData(this);

        fetch("forgot_password.php", {
          method: "POST",
          headers: { "X-CSRF-Token": getCsrf() },
          body: formData,
          credentials: "same-origin"
        })
          .then((res) => res.json())
          .then((data) => {
            alert(data.message || "Có lỗi xảy ra!");
            if (data.status === "success") {
              this.reset();
              toggleForgot(false);
            }
          })
          .catch(() => alert("Lỗi kết nối máy chủ!"));
      });
    </script>
</body>
</html>