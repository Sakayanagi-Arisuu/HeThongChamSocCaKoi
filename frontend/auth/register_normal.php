<?php
session_start();
require_once '../../includes/db.php';
header('Content-Type: text/html; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($username === '' || $password === '') {
        $error = "Vui lòng nhập đầy đủ tên đăng nhập và mật khẩu.";
    } else {
        // Kiểm tra username đã tồn tại chưa
        $stmt = $conn->prepare("SELECT UserID FROM Users WHERE Username=?");
        $stmt->bind_param("s", $username);
        $stmt->execute();
        $stmt->store_result();

        if ($stmt->num_rows > 0) {
            $error = "Tên đăng nhập đã tồn tại.";
        } else {
            // Tạo các giá trị mặc định để tránh lỗi NOT NULL
            $password_hash = password_hash($password, PASSWORD_DEFAULT);
            $role = "Customer";
            $auth_provider = "local";
            $avatar = "/uploads/avatars/default.png";
            $fullname = "Người dùng mới";
            $email = $username . "@noemail.local";
            $phone = null;
            $address = null;

            $insert = $conn->prepare("
                INSERT INTO Users (FullName, Email, PasswordHash, Username, Phone, Address, Role, AuthProvider, AvatarURL)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $insert->bind_param("sssssssss", $fullname, $email, $password_hash, $username, $phone, $address, $role, $auth_provider, $avatar);

            if ($insert->execute()) {
                $success = "Đăng ký thành công! Bạn có thể đăng nhập ngay.";
            } else {
                $error = "Lỗi SQL: " . htmlspecialchars($insert->error);
            }

            $insert->close();
        }
        $stmt->close();
    }
}
?>

<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <title>Đăng ký tài khoản KoiCare</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body {
            background: url('/HeThongChamSocCaKoi/assets/images/login-koi.jpg') center/cover no-repeat;
            font-family: 'Segoe UI', sans-serif;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            color: #fff;
            position: relative;
        }
        body::before {
            content: "";
            position: absolute;
            inset: 0;
            background: rgba(0, 0, 0, 0.6);
            backdrop-filter: blur(3px);
        }
        .register-box {
            position: relative;
            background: rgba(255, 255, 255, 0.1);
            padding: 30px;
            border-radius: 16px;
            box-shadow: 0 8px 30px rgba(0, 0, 0, 0.5);
            width: 100%;
            max-width: 400px;
            z-index: 1;
        }
        .register-box h2 {
            font-weight: 700;
            margin-bottom: 25px;
            text-align: center;
        }
        .form-control {
            border-radius: 10px;
            margin-bottom: 12px;
        }
        .btn-register {
            width: 100%;
            background: #f59e0b;
            border: none;
            color: #fff;
            font-weight: 600;
            padding: 10px;
            border-radius: 10px;
        }
        .btn-register:hover {
            background: #d97706;
        }
        .message {
            text-align: center;
            padding: 10px;
            border-radius: 10px;
            margin-bottom: 15px;
        }
        .message.error {
            background: rgba(255, 0, 0, 0.3);
            color: #ffbfbf;
        }
        .message.success {
            background: rgba(0, 255, 100, 0.3);
            color: #a6f7c1;
        }
        a { color: #facc15; }
    </style>
</head>
<body>

<div class="register-box">
    <h2>Đăng ký</h2>

    <?php if (!empty($error)): ?>
        <div class="message error"><?= htmlspecialchars($error) ?></div>
    <?php elseif (!empty($success)): ?>
        <div class="message success"><?= htmlspecialchars($success) ?></div>
    <?php endif; ?>

    <form method="POST">
        <input type="text" name="username" class="form-control" placeholder="Tên đăng nhập" required>
        <input type="password" name="password" class="form-control" placeholder="Mật khẩu" required>
        <button type="submit" class="btn-register">Đăng ký</button>
    </form>

    <div class="text-center mt-3">
        <a href="/HeThongChamSocCaKoi/frontend/auth/login_normal.php">Đã có tài khoản? Đăng nhập</a>
    </div>
</div>

</body>
</html>
