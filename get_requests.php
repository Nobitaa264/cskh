<?php
require_once 'session_config.php';
require_once 'db_connect.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    jsonResponse(['status' => 'error', 'message' => 'Phương thức không hợp lệ!'], 405);
}

$scope      = trim($_GET['scope'] ?? 'admin');
$isAdmin    = isset($_SESSION['admin_id']);
$isCustomer = isset($_SESSION['user_id']);

// Trường hợp khách hàng xem danh sách yêu cầu của riêng mình
if ($scope === 'mine') {
    if (!$isCustomer) {
        jsonResponse(['status' => 'unauthorized', 'message' => 'Vui lòng đăng nhập để xem yêu cầu của bạn!'], 401);
    }
    $uid   = (int)$_SESSION['user_id'];
    $email = $_SESSION['user_email'] ?? '';
    $phone = $_SESSION['user_phone'] ?? '';

    $stmt = $conn->prepare(
        "SELECT request_id, request_code, customer_name, phone, vehicle_interest, content, status, created_at
         FROM contact_requests
         WHERE user_id = ? OR (user_id IS NULL AND ((? != '' AND email = ?) OR (? != '' AND phone = ?)))
         ORDER BY created_at DESC"
    );
    $stmt->bind_param("issss", $uid, $email, $email, $phone, $phone);
    $stmt->execute();
    $data = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    jsonResponse(['status' => 'success', 'data' => $data]);
}

// Danh sách quản trị (chỉ Admin / Staff)
if (!$isAdmin) {
    jsonResponse([
        'status'  => 'unauthorized',
        'message' => 'Phiên đăng nhập hết hạn!'
    ], 401);
}

$search = trim($_GET['search'] ?? '');
$status = trim($_GET['status'] ?? '');

$sql    = "SELECT request_id, request_code, user_id, customer_name, phone, email, vehicle_interest, content, status, created_at, responded_at, processed_by FROM contact_requests WHERE 1=1";
$params = [];
$types  = "";

if (!empty($search)) {
    $sql .= " AND (customer_name LIKE ? OR phone LIKE ? OR request_code LIKE ?)";
    $searchTerm = "%" . $search . "%";
    $params[]   = $searchTerm;
    $params[]   = $searchTerm;
    $params[]   = $searchTerm;
    $types     .= "sss";
}

if (!empty($status)) {
    $sql     .= " AND status = ?";
    $params[] = $status;
    $types   .= "s";
}

$sql .= " ORDER BY created_at DESC";

$stmt = $conn->prepare($sql);
if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$data = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

jsonResponse([
    'status' => 'success',
    'data'   => $data
]);
?>
