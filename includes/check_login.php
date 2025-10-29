<?php
// includes/check_login.php
error_reporting(0);
require_once __DIR__ . '/db.php';
session_start();

// Kiểm tra có đăng nhập không
if (!isset($_SESSION['username'])) {
    header("Location: /HeThongChamSocCaKoi/frontend/auth/login.php");
    exit;
}

// Lấy thông tin người dùng hiện tại
$username = $_SESSION['username'];
$stmt = $conn->prepare("SELECT UserID, IsActive, Role FROM Users WHERE Username=?");
$stmt->bind_param("s", $username);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();

// Nếu tài khoản không tồn tại hoặc bị vô hiệu
if (!$user || $user['IsActive'] == 0) {
    session_destroy();
    header("Location: /HeThongChamSocCaKoi/frontend/auth/login.php?error=disabled");
    exit;
}

