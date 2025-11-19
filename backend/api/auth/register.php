<?php
require_once "../../../includes/db.php";
session_start();
header('Content-Type: application/json');

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    echo json_encode(['success' => false, 'message' => 'Yêu cầu không hợp lệ!']);
    exit;
}

if (!empty($_SESSION['csrf_token'])) {
    if (empty($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        echo json_encode(['success' => false, 'message' => 'Mã bảo mật không hợp lệ, vui lòng tải lại trang.']);
        exit;
    }
}

$username         = trim($_POST['username'] ?? '');
$rawPassword      = $_POST['password'] ?? '';
$confirmPassword  = $_POST['confirm_password'] ?? '';
$fullName         = trim($_POST['full_name'] ?? '');
$email            = trim($_POST['email'] ?? '');
$phone            = trim($_POST['phone'] ?? '');
$address          = trim($_POST['address'] ?? '');

if ($username === "" || $rawPassword === "" || $confirmPassword === "" ||
    $fullName === "" || $email === "" || $phone === "") {
    echo json_encode(['success' => false, 'message' => 'Vui lòng nhập đầy đủ thông tin.']);
    exit;
}

// Validate email
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    echo json_encode(['success' => false, 'message' => 'Email không hợp lệ.']);
    exit;
}

// Validate phone
if (!preg_match('/^[0-9]{9,12}$/', $phone)) {
    echo json_encode(['success' => false, 'message' => 'Số điện thoại không hợp lệ.']);
    exit;
}

if ($rawPassword !== $confirmPassword) {
    echo json_encode(['success' => false, 'message' => 'Mật khẩu xác nhận không khớp.']);
    exit;
}

if (strlen($rawPassword) < 8) {
    echo json_encode(['success' => false, 'message' => 'Mật khẩu phải có ít nhất 8 ký tự.']);
    exit;
}

$hashedPassword = password_hash($rawPassword, PASSWORD_DEFAULT);

// Check username tồn tại
$checkUsername = $conn->prepare("SELECT UserID FROM Users WHERE Username = ?");
$checkUsername->bind_param("s", $username);
$checkUsername->execute();
$checkUsername->store_result();
if ($checkUsername->num_rows > 0) {
    echo json_encode(['success' => false, 'message' => 'Tên đăng nhập đã tồn tại.']);
    exit;
}

// Check email tồn tại
$checkEmail = $conn->prepare("SELECT UserID FROM Users WHERE Email = ?");
$checkEmail->bind_param("s", $email);
$checkEmail->execute();
$checkEmail->store_result();
if ($checkEmail->num_rows > 0) {
    echo json_encode(['success' => false, 'message' => 'Email đã được sử dụng.']);
    exit;
}

// Check phone tồn tại
$checkPhone = $conn->prepare("SELECT UserID FROM Users WHERE Phone = ?");
$checkPhone->bind_param("s", $phone);
$checkPhone->execute();
$checkPhone->store_result();
if ($checkPhone->num_rows > 0) {
    echo json_encode(['success' => false, 'message' => 'Số điện thoại đã được sử dụng.']);
    exit;
}

$role         = 'Customer';
$authProvider = 'local';
$avatarURL    = '/uploads/avatars/default.png';

$stmt = $conn->prepare("
    INSERT INTO Users (FullName, Email, PasswordHash, Username, Phone, Address, Role, AuthProvider, AvatarURL)
    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
");

$stmt->bind_param(
    "sssssssss",
    $fullName,
    $email,
    $hashedPassword,
    $username,
    $phone,
    $address,
    $role,
    $authProvider,
    $avatarURL
);

if ($stmt->execute()) {
    echo json_encode(['success' => true, 'message' => 'Đăng ký thành công!']);
} else {
    echo json_encode(['success' => false, 'message' => 'Lỗi khi đăng ký, vui lòng thử lại sau.']);
}

exit;
