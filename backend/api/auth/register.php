<?php
header("Content-Type: application/json; charset=UTF-8");
require_once "../../database/db_connect.php";

$data = json_decode(file_get_contents("php://input"), true);

if (!isset($data['username'], $data['email'], $data['password'], $data['fullname'])) {
    echo json_encode(["status" => "error", "message" => "Thiếu dữ liệu"]);
    exit;
}

$username = trim($data['username']);
$email = trim($data['email']);
$password = password_hash($data['password'], PASSWORD_BCRYPT);
$fullname = trim($data['fullname']);

try {
    $stmt = $conn->prepare("INSERT INTO Users (FullName, Email, PasswordHash, Username) VALUES (?, ?, ?, ?)");
    $stmt->execute([$fullname, $email, $password, $username]);
    echo json_encode(["status" => "success", "message" => "Đăng ký thành công"]);
} catch (PDOException $e) {
    if ($e->getCode() == 23000) {
        echo json_encode(["status" => "error", "message" => "Email đã được sử dụng"]);
    } else {
        echo json_encode(["status" => "error", "message" => $e->getMessage()]);
    }
}
?>
