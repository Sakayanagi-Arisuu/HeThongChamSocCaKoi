<?php
$host = "localhost";
$user = "root";
$pass = "";
$dbname = "koi_care_system"; // hoặc tên database của bạn

$conn = new mysqli($host, $user, $pass, $dbname);

if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}
?>
