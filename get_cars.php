<?php
header('Content-Type: application/json; charset=utf-8');
require_once 'db_connect.php';

$sql = "SELECT id, ten_xe, hang_xe, gia_ban FROM xe WHERE trang_thai = 'con_hang' ORDER BY id ASC";
$res = $conn->query($sql);

$cars = [];
if ($res) {
    while ($row = $res->fetch_assoc()) {
        $cars[] = $row;
    }
}

echo json_encode(['status' => 'success', 'data' => $cars], JSON_UNESCAPED_UNICODE);
$conn->close();
?>