<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <title>Đăng nhập - Koi Care System</title>
    <!-- CSS -->
    <link rel="stylesheet" href="/HeThongChamSocCaKoi/assets/css/auth/login.css">
</head>
<body>
    <?php
    // include __DIR__ . '/../../includes/header.php';
    // include __DIR__ . '/../../includes/navbar_guest.php';
    ?>

    <?php if (isset($_GET['error'])): ?>
        <div class="login-error">
            <?php
            if ($_GET['error'] === 'invalid') echo "Sai tên đăng nhập hoặc mật khẩu!";
            elseif ($_GET['error'] === 'missing') echo "Vui lòng nhập đầy đủ thông tin!";
            else echo "Đã xảy ra lỗi. Vui lòng thử lại!";
            ?>
        </div>
    <?php endif; ?>

    <div class="login-container">
        <form class="login-form" method="POST" action="/HeThongChamSocCaKoi/backend/api/auth/login.php">
            <h2>Đăng nhập hệ thống Koi Care</h2>

            <input type="text" name="username" placeholder="Tên đăng nhập" required autocomplete="username">
            <input type="password" name="password" placeholder="Mật khẩu" required autocomplete="current-password">

            <div class="login-links">
                <a href="#">Quên mật khẩu?</a>
                <a href="/HeThongChamSocCaKoi/frontend/auth/register.php">Đăng ký</a>
            </div>

            <button type="submit">Đăng nhập</button>
        </form>
    </div>

    <?php include __DIR__ . '/../../includes/footer.php'; ?>
</body>
</html>
