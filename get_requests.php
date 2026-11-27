<?php
require_once 'session_config.php';
header('Content-Type: application/json; charset=utf-8');
require_once 'db_connect.php';

// Kiểm tra Session
if (!isset($_SESSION['admin_id'])) {
    echo json_encode([
        'status' => 'unauthorized',
        'message' => 'Phiên đăng nhập hết hạn!'
    ]);
    exit;
}

$search = trim($_GET['search'] ?? '');
$status = trim($_GET['status'] ?? '');

$sql = "SELECT * FROM contact_requests WHERE 1=1";
$params = [];
$types = "";

if (!empty($search)) {
    $sql .= " AND (customer_name LIKE ? OR phone LIKE ? OR request_code LIKE ?)";
    $searchTerm = "%" . $search . "%";
    $params[] = $searchTerm;
    $params[] = $searchTerm;
    $params[] = $searchTerm;
    $types .= "sss";
}

if (!empty($status)) {
    $sql .= " AND status = ?";
    $params[] = $status;
    $types .= "s";
}

$sql .= " ORDER BY created_at DESC";

$stmt = $conn->prepare($sql);
if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$result = $stmt->get_result();

$data = [];
while ($row = $result->fetch_assoc()) {
    $data[] = $row;
}

echo json_encode([
    'status' => 'success',
    'data' => $data
]);
?>