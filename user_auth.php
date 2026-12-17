<?php
ob_start();
require_once 'session_config.php';
require_once 'db_connect.php';
require_once 'login_rate_limiter.php';
require_once 'CskhService.php';
ob_clean();

$action = $_GET['action'] ?? $_POST['action'] ?? '';

// 1. Kiểm tra trạng thái phiên đăng nhập hiện tại & cấp CSRF Token
if ($action === 'check_session') {
    $csrfToken = getCsrfToken();
    if (isset($_SESSION['admin_id'])) {
        jsonResponse([
            'status'     => 'logged_in',
            'role'       => 'admin',
            'csrf_token' => $csrfToken,
            'user'       => [
                'id'         => $_SESSION['admin_id'],
                'full_name'  => $_SESSION['admin_name'] ?? 'Quản trị viên',
                'admin_role' => $_SESSION['admin_role'] ?? 'staff'
            ]
        ]);
    } elseif (isset($_SESSION['user_id'])) {
        jsonResponse([
            'status'     => 'logged_in',
            'role'       => 'customer',
            'csrf_token' => $csrfToken,
            'user'       => [
                'id'        => $_SESSION['user_id'],
                'full_name' => $_SESSION['user_fullname'] ?? '',
                'email'     => $_SESSION['user_email'] ?? '',
                'phone'     => $_SESSION['user_phone'] ?? ''
            ]
        ]);
    } else {
        jsonResponse([
            'status'     => 'guest',
            'csrf_token' => $csrfToken
        ]);
    }
}

// Các hành động còn lại đều thay đổi trạng thái -> bắt buộc POST + CSRF Token
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['status' => 'error', 'message' => 'Phương thức không hợp lệ!'], 405);
}
requireCsrfToken();

// 2. Đăng nhập (phân quyền Admin vs Khách hàng)
if ($action === 'login') {
    $loginId  = trim($_POST['username'] ?? '');
    $password = trim($_POST['password'] ?? '');

    if (empty($loginId) || empty($password)) {
        jsonResponse(['status' => 'error', 'message' => 'Vui lòng nhập đầy đủ tài khoản và mật khẩu!'], 422);
    }

    $loginKey = buildLoginKey($loginId);
    if ($lockMsg = checkLoginLocked($conn, $loginKey)) {
        jsonResponse(['status' => 'error', 'message' => $lockMsg], 429);
    }

    // Bước A: Kiểm tra tài khoản Quản trị / Nhân viên (admin_users)
    $adminStmt = $conn->prepare("SELECT id, username, password, full_name, role FROM admin_users WHERE username = ?");
    $adminStmt->bind_param("s", $loginId);
    $adminStmt->execute();
    $admin = $adminStmt->get_result()->fetch_assoc();
    $adminStmt->close();

    if ($admin && password_verify($password, $admin['password'])) {
        clearLoginAttempts($conn, $loginKey);
        session_regenerate_id(true);
        unset($_SESSION['user_id'], $_SESSION['user_fullname'], $_SESSION['user_email'], $_SESSION['user_phone']);

        $_SESSION['admin_logged_in'] = true;
        $_SESSION['admin_id']        = (int)$admin['id'];
        $_SESSION['admin_username']  = $admin['username'];
        $_SESSION['admin_name']      = $admin['full_name'];
        $_SESSION['admin_role']      = $admin['role'];
        $_SESSION['last_activity']   = time();
        getCsrfToken();
        session_write_close();

        jsonResponse([
            'status'   => 'success',
            'role'     => 'admin',
            'redirect' => 'admin_dashboard.php',
            'message'  => 'Đăng nhập thành công!'
        ]);
    }

    // Bước B: Kiểm tra tài khoản Khách hàng (users)
    $userStmt = $conn->prepare("SELECT id, username, password, full_name, email, phone, status FROM users WHERE username = ? OR email = ?");
    $userStmt->bind_param("ss", $loginId, $loginId);
    $userStmt->execute();
    $user = $userStmt->get_result()->fetch_assoc();
    $userStmt->close();

    if ($user && password_verify($password, $user['password'])) {
        if ((int)$user['status'] !== 1) {
            jsonResponse([
                'status'  => 'error',
                'message' => 'Tài khoản của bạn hiện đang bị khóa. Vui lòng liên hệ bộ phận CSKH!'
            ], 403);
        }

        clearLoginAttempts($conn, $loginKey);
        session_regenerate_id(true);
        unset($_SESSION['admin_logged_in'], $_SESSION['admin_id'], $_SESSION['admin_username'], $_SESSION['admin_name'], $_SESSION['admin_role']);

        $_SESSION['user_id']       = (int)$user['id'];
        $_SESSION['user_fullname'] = $user['full_name'];
        $_SESSION['user_email']    = $user['email'];
        $_SESSION['user_phone']    = $user['phone'] ?? '';
        $_SESSION['last_activity'] = time();
        getCsrfToken();
        session_write_close();

        jsonResponse([
            'status'  => 'success',
            'role'    => 'customer',
            'message' => 'Đăng nhập thành công!',
            'user'    => [
                'full_name' => $user['full_name'],
                'email'     => $user['email'],
                'phone'     => $user['phone'] ?? ''
            ]
        ]);
    }

    $errMsg = recordFailedLoginAttempt($conn, $loginKey);
    jsonResponse(['status' => 'error', 'message' => $errMsg], 401);
}

// 3. Đăng ký tài khoản khách hàng mới
if ($action === 'register') {
    if ($rateMsg = checkAndConsumeRateLimit($conn, 'register', '', 5, 600)) {
        jsonResponse(['status' => 'error', 'message' => $rateMsg], 429);
    }

    $fullName        = trim($_POST['full_name'] ?? '');
    $username        = trim($_POST['username'] ?? '');
    $email           = trim($_POST['email'] ?? '');
    $phone           = trim($_POST['phone'] ?? '');
    $password        = $_POST['password'] ?? '';
    $confirmPassword = $_POST['confirm_password'] ?? '';

    $service    = new CskhService();
    $validation = $service->validateRegistrationInput($fullName, $username, $email, $phone, $password, $confirmPassword);
    if (!$validation['valid']) {
        jsonResponse(['status' => 'error', 'message' => $validation['message']], 422);
    }

    // Kiểm tra trùng username với admin_users
    $chkAdmin = $conn->prepare("SELECT id FROM admin_users WHERE username = ?");
    $chkAdmin->bind_param("s", $username);
    $chkAdmin->execute();
    if ($chkAdmin->get_result()->num_rows > 0) {
        $chkAdmin->close();
        jsonResponse(['status' => 'error', 'message' => 'Tên đăng nhập này đã được sử dụng!'], 409);
    }
    $chkAdmin->close();

    // Kiểm tra trùng username hoặc email trong bảng users
    $chkUser = $conn->prepare("SELECT id, username, email FROM users WHERE username = ? OR email = ?");
    $chkUser->bind_param("ss", $username, $email);
    $chkUser->execute();
    if ($dup = $chkUser->get_result()->fetch_assoc()) {
        $chkUser->close();
        $msg = ($dup['email'] === $email) ? 'Email này đã được đăng ký!' : 'Tên đăng nhập này đã tồn tại!';
        jsonResponse(['status' => 'error', 'message' => $msg], 409);
    }
    $chkUser->close();

    $hashedPassword = password_hash($password, PASSWORD_DEFAULT);
    $phoneParam     = $phone !== '' ? $phone : null;

    $insStmt = $conn->prepare(
        "INSERT INTO users (username, password, full_name, email, phone, status) VALUES (?, ?, ?, ?, ?, 1)"
    );
    $insStmt->bind_param("sssss", $username, $hashedPassword, $fullName, $email, $phoneParam);
    $insStmt->execute();
    $newUserId = (int)$insStmt->insert_id;
    $insStmt->close();

    session_regenerate_id(true);
    unset($_SESSION['admin_logged_in'], $_SESSION['admin_id'], $_SESSION['admin_username'], $_SESSION['admin_name'], $_SESSION['admin_role']);

    $_SESSION['user_id']       = $newUserId;
    $_SESSION['user_fullname'] = $fullName;
    $_SESSION['user_email']    = $email;
    $_SESSION['user_phone']    = $phone;
    $_SESSION['last_activity'] = time();
    getCsrfToken();
    session_write_close();

    jsonResponse([
        'status'  => 'success',
        'role'    => 'customer',
        'message' => 'Đăng ký tài khoản thành công!',
        'user'    => [
            'full_name' => $fullName,
            'email'     => $email,
            'phone'     => $phone
        ]
    ]);
}

// 4. Đổi mật khẩu (dành cho tài khoản đang đăng nhập)
if ($action === 'change_password') {
    $isAdmin    = isset($_SESSION['admin_id']);
    $isCustomer = isset($_SESSION['user_id']);
    if (!$isAdmin && !$isCustomer) {
        jsonResponse(['status' => 'unauthorized', 'message' => 'Vui lòng đăng nhập để đổi mật khẩu!'], 401);
    }

    $currentPass = $_POST['current_password'] ?? '';
    $newPass     = $_POST['new_password'] ?? '';
    $confirmPass = $_POST['confirm_password'] ?? '';

    if ($currentPass === '' || strlen($newPass) < 6 || strlen($newPass) > 128) {
        jsonResponse(['status' => 'error', 'message' => 'Mật khẩu mới phải từ 6 đến 128 ký tự!'], 422);
    }
    if ($newPass !== $confirmPass) {
        jsonResponse(['status' => 'error', 'message' => 'Mật khẩu xác nhận không khớp!'], 422);
    }

    $table = $isAdmin ? 'admin_users' : 'users';
    $id    = $isAdmin ? (int)$_SESSION['admin_id'] : (int)$_SESSION['user_id'];

    $stmt = $conn->prepare("SELECT password FROM {$table} WHERE id = ?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$row || !password_verify($currentPass, $row['password'])) {
        jsonResponse(['status' => 'error', 'message' => 'Mật khẩu hiện tại không chính xác!'], 401);
    }

    $newHash = password_hash($newPass, PASSWORD_DEFAULT);
    $upd     = $conn->prepare("UPDATE {$table} SET password = ? WHERE id = ?");
    $upd->bind_param("si", $newHash, $id);
    $upd->execute();
    $upd->close();

    session_regenerate_id(true);
    jsonResponse(['status' => 'success', 'message' => 'Đổi mật khẩu thành công!']);
}

// 5. Đăng xuất
if ($action === 'logout') {
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            $params['secure'],
            $params['httponly']
        );
    }
    session_destroy();
    jsonResponse(['status' => 'success', 'message' => 'Đã đăng xuất khỏi hệ thống!']);
}

jsonResponse(['status' => 'error', 'message' => 'Hành động không hợp lệ!'], 400);
?>
