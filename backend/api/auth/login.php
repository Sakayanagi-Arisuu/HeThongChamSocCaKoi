<?php
header("Content-Type: application/json; charset=UTF-8");
require_once "../../database/db_connect.php";

$data = json_decode(file_get_contents("php://input"), true);

if (!isset($data['email'], $data['password'])) {
    echo json_encode(["status" => "error", "message" => "Thiếu thông tin đăng nhập"]);
    exit;
}

$email = trim($data['email']);
$password = $data['password'];

$stmt = $conn->prepare("SELECT UserID, FullName, Email, PasswordHash, Role FROM Users WHERE Email = ?");
$stmt->execute([$email]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);

if ($user && password_verify($password, $user['PasswordHash'])) {
    echo json_encode([
        "status" => "success",
        "message" => "Đăng nhập thành công",
        "user" => [
            "id" => $user['UserID'],
            "name" => $user['FullName'],
            "email" => $user['Email'],
            "role" => $user['Role']
        ]
    ]);
} else {
    echo json_encode(["status" => "error", "message" => "Sai email hoặc mật khẩu"]);
}
?>
