<?php
header("Content-Type: application/json; charset=UTF-8");
require_once "../../config/db.php";

$data = json_decode(file_get_contents("php://input"), true);

if (!isset($data['fullname'], $data['email'], $data['username'], $data['password'])) {
    echo json_encode(["status" => "error", "message" => "Thiếu thông tin đăng ký"]);
    exit;
}

$fullname = trim($data['fullname']);
$email = trim($data['email']);
$username = trim($data['username']);
$password = password_hash($data['password'], PASSWORD_DEFAULT);
$role = "user"; // mặc định user thường

// Kiểm tra trùng email hoặc username
$check = $conn->prepare("SELECT * FROM Users WHERE Email = ? OR Username = ?");
$check->bind_param("ss", $email, $username);
$check->execute();
$result = $check->get_result();

if ($result->num_rows > 0) {
    echo json_encode(["status" => "error", "message" => "Email hoặc Username đã tồn tại"]);
    exit;
}
$check->close();

// Thêm người dùng mới
$stmt = $conn->prepare("INSERT INTO Users (FullName, Email, Username, PasswordHash, Role) VALUES (?, ?, ?, ?, ?)");
$stmt->bind_param("sssss", $fullname, $email, $username, $password, $role);

if ($stmt->execute()) {
    echo json_encode(["status" => "success", "message" => "Đăng ký thành công"]);
} else {
    echo json_encode(["status" => "error", "message" => "Lỗi khi đăng ký"]);
}

$stmt->close();
$conn->close();
?>
