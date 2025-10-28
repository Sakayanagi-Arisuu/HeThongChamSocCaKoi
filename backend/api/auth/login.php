<?php
require_once "../../../includes/db.php";
session_start();

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $username = $_POST['username'] ?? '';
    $inputPassword = $_POST['password'] ?? '';

    $stmt = $conn->prepare("SELECT * FROM Users WHERE Username = ?");
    $stmt->bind_param("s", $username);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows === 1) {
        $user = $result->fetch_assoc();
        if (password_verify($inputPassword, $user['PasswordHash'])) {
            // Đăng nhập thành công
            $_SESSION['userid'] = $user['UserID'];
            $_SESSION['username'] = $user['Username'];
            $_SESSION['fullname'] = $user['FullName'];
            $_SESSION['email'] = $user['Email'];
            $_SESSION['role'] = $user['Role'];
            $_SESSION['avatarurl'] = $user['AvatarURL'];

            // Chuyển về dashboard chung
            header('Location: ../../../frontend/dashboards/dashboard.php');
            exit;
        }
    }

    // Nếu sai tên đăng nhập hoặc mật khẩu
    header('Location: /HeThongChamSocCaKoi/frontend/auth/login.php?error=1');
    exit;
}

// Hiển thị form đăng nhập nếu chưa submit
if ($_SERVER["REQUEST_METHOD"] !== "POST") {
?>
    <form method="POST">
        <h2>Đăng nhập</h2>
        <?php if (isset($_GET['error'])): ?>
            <div style="color: red; margin-bottom: 10px; font-weight: bold;">
                Sai tên đăng nhập hoặc mật khẩu!
            </div>
        <?php endif; ?>
        Tên đăng nhập: <input type="text" name="username" required><br>
        Mật khẩu: <input type="password" name="password" required><br>
        <input type="submit" value="Đăng nhập">
        <p>Bạn chưa có tài khoản?</p>
        <p><a href="register.php">Đăng ký</a></p>
    </form>
    <link rel="stylesheet" href="css/style.css">
<?php
}
?>
