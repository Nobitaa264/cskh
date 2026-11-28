<?php
ob_start();
require_once 'session_config.php';
require_once 'db_connect.php';
require_once 'login_rate_limiter.php';
ob_clean();

header('Content-Type: application/json; charset=utf-8');

$action = $_GET['action'] ?? $_POST['action'] ?? '';

// 1. Kiểm tra trạng thái phiên đăng nhập hiện tại & cấp CSRF Token
if ($action === 'check_session') {
    $csrfToken = getCsrfToken();
    if (isset($_SESSION['admin_id'])) {
        echo json_encode([
            'status'     => 'logged_in',
            'role'       => 'admin',
            'csrf_token' => $csrfToken,
            'user'       => [
                'id'         => $_SESSION['admin_id'],
                'full_name'  => $_SESSION['admin_name'] ?? 'Quản trị viên',
                'admin_role' => $_SESSION['admin_role'] ?? 'staff'
            ]
        ], JSON_UNESCAPED_UNICODE);
    } elseif (isset($_SESSION['user_id'])) {
        echo json_encode([
            'status'     => 'logged_in',
            'role'       => 'customer',
            'csrf_token' => $csrfToken,
            'user'       => [
                'id'        => $_SESSION['user_id'],
                'full_name' => $_SESSION['user_fullname'] ?? '',
                'email'     => $_SESSION['user_email'] ?? '',
                'phone'     => $_SESSION['user_phone'] ?? ''
            ]
        ], JSON_UNESCAPED_UNICODE);
    } else {
        echo json_encode([
            'status'     => 'guest',
            'csrf_token' => $csrfToken
        ]);
    }
    exit;
}

// 2. Đăng nhập (phân quyền Admin vs Khách hàng)
if ($action === 'login') {
    $loginId  = trim($_POST['username'] ?? '');
    $password = trim($_POST['password'] ?? '');

    if (empty($loginId) || empty($password)) {
        echo json_encode(['status' => 'error', 'message' => 'Vui lòng nhập đầy đủ tài khoản và mật khẩu!'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $loginKey = buildLoginKey($loginId);
    if ($lockMsg = checkLoginLocked($conn, $loginKey)) {
        http_response_code(429);
        echo json_encode(['status' => 'error', 'message' => $lockMsg], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // Bước A: Kiểm tra tài khoản Admin (admin_users)
    $adminStmt = $conn->prepare("SELECT id, username, password, full_name, role FROM admin_users WHERE username = ?");
    if ($adminStmt) {
        $adminStmt->bind_param("s", $loginId);
        $adminStmt->execute();
        $adminRes = $adminStmt->get_result();

        if ($admin = $adminRes->fetch_assoc()) {
            // Chỉ dùng password_verify() – không so sánh plaintext
            if (password_verify($password, $admin['password'])) {
                clearLoginAttempts($conn, $loginKey);
                session_regenerate_id(true);
                unset($_SESSION['user_id'], $_SESSION['user_fullname'], $_SESSION['user_email'], $_SESSION['user_phone']);

                $_SESSION['admin_logged_in'] = true;
                $_SESSION['admin_id']        = $admin['id'];
                $_SESSION['admin_username']  = $admin['username'];
                $_SESSION['admin_name']      = $admin['full_name'];
                $_SESSION['admin_role']      = $admin['role'];
                getCsrfToken();
                session_write_close();

                echo json_encode([
                    'status'   => 'success',
                    'role'     => 'admin',
                    'redirect' => 'admin_dashboard.php',
                    'message'  => 'Đăng nhập thành công!'
                ], JSON_UNESCAPED_UNICODE);
                exit;
            }
        }
        $adminStmt->close();
    }

    // Bước B: Kiểm tra tài khoản Khách hàng (users)
    $checkTable = $conn->query("SHOW TABLES LIKE 'users'");
    if ($checkTable && $checkTable->num_rows > 0) {
        $userStmt = $conn->prepare("SELECT id, username, password, full_name, email, phone FROM users WHERE (username = ? OR email = ?) AND status = 1");
        if ($userStmt) {
            $userStmt->bind_param("ss", $loginId, $loginId);
            $userStmt->execute();
            $userRes = $userStmt->get_result();

            if ($user = $userRes->fetch_assoc()) {
                if (password_verify($password, $user['password'])) {
                    clearLoginAttempts($conn, $loginKey);
                    session_regenerate_id(true);
                    unset($_SESSION['admin_logged_in'], $_SESSION['admin_id'], $_SESSION['admin_username'], $_SESSION['admin_name'], $_SESSION['admin_role']);

                    $_SESSION['user_id']       = $user['id'];
                    $_SESSION['user_fullname'] = $user['full_name'];
                    $_SESSION['user_email']    = $user['email'];
                    $_SESSION['user_phone']    = $user['phone'] ?? '';
                    getCsrfToken();
                    session_write_close();

                    echo json_encode([
                        'status'  => 'success',
                        'role'    => 'customer',
                        'message' => 'Đăng nhập thành công!',
                        'user'    => [
                            'full_name' => $user['full_name'],
                            'email'     => $user['email'],
                            'phone'     => $user['phone'] ?? ''
                        ]
                    ], JSON_UNESCAPED_UNICODE);
                    exit;
                }
            }
            $userStmt->close();
        }
    }

    $errMsg = recordFailedLoginAttempt($conn, $loginKey);
    echo json_encode(['status' => 'error', 'message' => $errMsg], JSON_UNESCAPED_UNICODE);
    exit;
}

// 3. Đăng ký tài khoản khách hàng mới
if ($action === 'register') {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        echo json_encode(['status' => 'error', 'message' => 'Phương thức không hợp lệ!'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    requireCsrfToken();

    require_once 'CskhService.php';
    $fullName        = trim($_POST['full_name'] ?? '');
    $username        = trim($_POST['username'] ?? '');
    $email           = trim($_POST['email'] ?? '');
    $phone           = trim($_POST['phone'] ?? '');
    $password        = $_POST['password'] ?? '';
    $confirmPassword = $_POST['confirm_password'] ?? '';

    $service    = new CskhService();
    $validation = $service->validateRegistrationInput($fullName, $username, $email, $phone, $password, $confirmPassword);
    if (!$validation['valid']) {
        echo json_encode(['status' => 'error', 'message' => $validation['message']], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // Kiểm tra trùng username với admin_users để tránh xung đột khi đăng nhập chung
    $chkAdmin = $conn->prepare("SELECT id FROM admin_users WHERE username = ?");
    $chkAdmin->bind_param("s", $username);
    $chkAdmin->execute();
    if ($chkAdmin->get_result()->num_rows > 0) {
        $chkAdmin->close();
        echo json_encode(['status' => 'error', 'message' => 'Tên đăng nhập này đã được sử dụng!'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    $chkAdmin->close();

    // Kiểm tra trùng username hoặc email trong bảng users
    $chkUser = $conn->prepare("SELECT id, username, email FROM users WHERE username = ? OR email = ?");
    $chkUser->bind_param("ss", $username, $email);
    $chkUser->execute();
    $dupRes = $chkUser->get_result();
    if ($dup = $dupRes->fetch_assoc()) {
        $chkUser->close();
        $msg = ($dup['email'] === $email) ? 'Email này đã được đăng ký!' : 'Tên đăng nhập này đã tồn tại!';
        echo json_encode(['status' => 'error', 'message' => $msg], JSON_UNESCAPED_UNICODE);
        exit;
    }
    $chkUser->close();

    $hashedPassword = password_hash($password, PASSWORD_DEFAULT);
    $phoneParam     = $phone !== '' ? $phone : null;

    $insStmt = $conn->prepare(
        "INSERT INTO users (username, password, full_name, email, phone, status) VALUES (?, ?, ?, ?, ?, 1)"
    );
    $insStmt->bind_param("sssss", $username, $hashedPassword, $fullName, $email, $phoneParam);

    if ($insStmt->execute()) {
        $newUserId = $insStmt->insert_id;
        $insStmt->close();

        session_regenerate_id(true);
        unset($_SESSION['admin_logged_in'], $_SESSION['admin_id'], $_SESSION['admin_username'], $_SESSION['admin_name'], $_SESSION['admin_role']);

        $_SESSION['user_id']       = $newUserId;
        $_SESSION['user_fullname'] = $fullName;
        $_SESSION['user_email']    = $email;
        $_SESSION['user_phone']    = $phone;
        getCsrfToken();
        session_write_close();

        echo json_encode([
            'status'  => 'success',
            'role'    => 'customer',
            'message' => 'Đăng ký tài khoản thành công!',
            'user'    => [
                'full_name' => $fullName,
                'email'     => $email,
                'phone'     => $phone
            ]
        ], JSON_UNESCAPED_UNICODE);
    } else {
        $insStmt->close();
        echo json_encode(['status' => 'error', 'message' => 'Không thể tạo tài khoản lúc này. Vui lòng thử lại!'], JSON_UNESCAPED_UNICODE);
    }
    exit;
}

// 4. Đăng xuất (chỉ chấp nhận POST để chống CSRF logout)
if ($action === 'logout') {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        echo json_encode(['status' => 'error', 'message' => 'Phương thức không hợp lệ!'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    requireCsrfToken();
    $_SESSION = [];
    session_destroy();
    echo json_encode(['status' => 'success', 'message' => 'Đã đăng xuất khỏi hệ thống!'], JSON_UNESCAPED_UNICODE);
    exit;
}
?>
