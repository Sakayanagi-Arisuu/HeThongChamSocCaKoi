<?php
require_once "../../../includes/db.php";
session_start();

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $username = trim($_POST['username'] ?? '');
    $inputPassword = $_POST['password'] ?? '';

    // Lấy thông tin user
    $stmt = $conn->prepare("SELECT * FROM Users WHERE Username = ?");
    $stmt->bind_param("s", $username);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows === 1) {
        $user = $result->fetch_assoc();

        // ✅ Kiểm tra tài khoản có bị vô hiệu không
        if (isset($user['IsActive']) && $user['IsActive'] == 0) {
            header('Location: /HeThongChamSocCaKoi/frontend/auth/login.php?error=disabled');
            exit;
        }

        // ✅ Kiểm tra mật khẩu đúng
        if (password_verify($inputPassword, $user['PasswordHash'])) {
            // Lưu session
            $_SESSION['userid'] = $user['UserID'];
            $_SESSION['username'] = $user['Username'];
            $_SESSION['fullname'] = $user['FullName'];
            $_SESSION['email'] = $user['Email'];
            $_SESSION['role'] = $user['Role'];
            $_SESSION['avatarurl'] = $user['AvatarURL'];

            // Cập nhật thời gian đăng nhập
            $conn->query("UPDATE Users SET LastSeen = NOW() WHERE UserID = {$user['UserID']}");

            // Chuyển hướng về dashboard chung
            header('Location: ../../../frontend/dashboards/dashboard.php');
            exit;
        }
    }

    // ❌ Sai tài khoản hoặc mật khẩu
    header('Location: /HeThongChamSocCaKoi/frontend/auth/login.php?error=1');
    exit;
}

// Hiển thị form đăng nhập nếu chưa submit
if ($_SERVER["REQUEST_METHOD"] !== "POST") {
?>
    <form method="POST">
        <h2>Đăng nhập</h2>

        <?php if (isset($_GET['error'])): ?>
            <?php if ($_GET['error'] === '1'): ?>
                <div style="color: red; margin-bottom: 10px; font-weight: bold;">
                    Sai tên đăng nhập hoặc mật khẩu!
                </div>
            <?php elseif ($_GET['error'] === 'disabled'): ?>
                <div style="color: red; margin-bottom: 10px; font-weight: bold;">
                    Tài khoản của bạn đã bị vô hiệu hóa. Vui lòng liên hệ quản trị viên.
                </div>
            <?php endif; ?>
        <?php endif; ?>

        <label>Tên đăng nhập:</label>
        <input type="text" name="username" required><br>

        <label>Mật khẩu:</label>
        <input type="password" name="password" required><br>

        <input type="submit" value="Đăng nhập">
        <p>Bạn chưa có tài khoản?</p>
        <p><a href="register.php">Đăng ký</a></p>
    </form>

    <link rel="stylesheet" href="css/style.css">
<?php
}
?>
