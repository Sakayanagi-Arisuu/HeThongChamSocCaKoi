<?php
require_once "../../../includes/db.php";
session_start();

if (!empty($_SESSION['userid'])) {
    $uid = (int)$_SESSION['userid'];

    // 🔸 Chỉ xóa token nếu bảng tồn tại
    if ($conn->query("SHOW TABLES LIKE 'RememberTokens'")->num_rows > 0) {
        $stmt = $conn->prepare("DELETE FROM RememberTokens WHERE UserID = ?");
        $stmt->bind_param("i", $uid);
        $stmt->execute();
        $stmt->close();
    }
}

// Xóa cookie
setcookie("remember_token", "", time() - 3600, "/", "", false, true);

// Xóa session
session_unset();
session_destroy();

// Quay lại trang đăng nhập
header("Location: ../../../frontend/auth/login.php");
exit;
