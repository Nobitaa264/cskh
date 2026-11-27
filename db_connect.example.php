@'
<?php
$servername = "localhost";
$username   = "root";
$password   = "";
$dbname     = "autocar_db";

$conn = new mysqli($servername, $username, $password, $dbname);

if ($conn->connect_error) {
    die("Kết nối cơ sở dữ liệu thất bại.");
}

$conn->set_charset("utf8mb4");
?>
'@ | Set-Content -Encoding UTF8 db_connect.example.php