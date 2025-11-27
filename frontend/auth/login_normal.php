<?php
session_start();
require_once '../../includes/db.php';

// Nếu đã đăng nhập rồi thì chuyển thẳng về dashboard
if (isset($_SESSION['username'])) {
    header("Location: /HeThongChamSocCaKoi/frontend/dashboards/dashboard.php");
    exit;
}

// Xử lý khi nhấn nút đăng nhập
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($username === '' || $password === '') {
        $error = "Vui lòng nhập đầy đủ tên đăng nhập và mật khẩu.";
    } else {
        $stmt = $conn->prepare("SELECT * FROM Users WHERE Username = ? LIMIT 1");
        $stmt->bind_param("s", $username);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result->num_rows === 1) {
            $user = $result->fetch_assoc();
            if (password_verify($password, $user['PasswordHash'])) {
                $_SESSION['userid'] = $user['UserID'];
                $_SESSION['username'] = $user['Username'];
                $_SESSION['role'] = $user['Role'] ?? 'Customer';
                header("Location: /HeThongChamSocCaKoi/frontend/dashboards/dashboard.php");
                exit;
            } else {
                $error = "Mật khẩu không chính xác.";
            }
        } else {
            $error = "Tài khoản không tồn tại.";
        }
        $stmt->close();
    }
}
?>

<!DOCTYPE html>
<html lang="vi">
<head>
  <meta charset="UTF-8">
  <title>Đăng nhập KoiCare System</title>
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
    .login-box {
      position: relative;
      background: rgba(255, 255, 255, 0.1);
      padding: 30px;
      border-radius: 16px;
      box-shadow: 0 8px 30px rgba(0, 0, 0, 0.5);
      width: 100%;
      max-width: 400px;
      z-index: 1;
    }
    .login-box h2 {
      font-weight: 700;
      margin-bottom: 25px;
      text-align: center;
    }
    .form-control {
      border-radius: 10px;
      margin-bottom: 12px;
    }
    .btn-login {
      width: 100%;
      background: #f59e0b;
      border: none;
      color: #fff;
      font-weight: 600;
      padding: 10px;
      border-radius: 10px;
    }
    .btn-login:hover { background: #d97706; }
    .message {
      text-align: center;
      padding: 10px;
      border-radius: 10px;
      margin-bottom: 15px;
    }
    .message.error { background: rgba(255, 0, 0, 0.3); color: #ffbfbf; }
    a { color: #facc15; }
  </style>
</head>
<body>

<div class="login-box">
    <h2>Đăng nhập</h2>

    <?php if (!empty($error)): ?>
        <div class="message error"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <form method="POST">
        <input type="text" name="username" class="form-control" placeholder="Tên đăng nhập" required>
        <input type="password" name="password" class="form-control" placeholder="Mật khẩu" required>
        <button type="submit" class="btn-login">Đăng nhập</button>
    </form>

    <div class="text-center mt-3">
        <a href="/HeThongChamSocCaKoi/frontend/auth/register_normal.php">Chưa có tài khoản? Đăng ký</a>
    </div>
</div>

</body>
</html>
