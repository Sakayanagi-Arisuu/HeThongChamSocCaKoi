<?php
// includes/check_login.php
error_reporting(0);
require_once __DIR__ . '/db.php';
session_start();

// ⚙️ Kiểm tra có đăng nhập hay không
if (empty($_SESSION['username'])) {
    header("Location: /HeThongChamSocCaKoi/frontend/auth/login.php");
    exit;
}

// 🔍 Lấy thông tin người dùng hiện tại
$username = $_SESSION['username'];
$stmt = $conn->prepare("SELECT UserID, FullName, Email, Role, AvatarURL, IsActive FROM Users WHERE Username = ?");
$stmt->bind_param("s", $username);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();
$stmt->close();

// ❌ Nếu tài khoản không tồn tại hoặc bị vô hiệu
if (!$user || $user['IsActive'] == 0) {
    session_destroy();
    header("Location: /HeThongChamSocCaKoi/frontend/auth/login.php?error=disabled");
    exit;
}

// ✅ Đảm bảo đồng bộ session (tránh lỗi mất UserID)
$_SESSION['userid']     = $user['UserID'];   // giữ nguyên chữ thường để khớp login.php
$_SESSION['fullname']   = $user['FullName'];
$_SESSION['email']      = $user['Email'];
$_SESSION['role']       = $user['Role'];
$_SESSION['avatarurl']  = $user['AvatarURL'];
?>
