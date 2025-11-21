<?php
session_start();
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$token = $_GET['token'] ?? '';
if ($token === '') {
    echo "Liên kết đặt lại mật khẩu không hợp lệ.";
    exit;
}

$err = $_SESSION['reset_error'] ?? null;
unset($_SESSION['reset_error']);
?>
<!DOCTYPE html>
<html lang="vi">
<head>
  <meta charset="UTF-8">
  <title>Đặt lại mật khẩu - KoiCareS</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">

<div class="container py-5">
  <div class="row justify-content-center">
    <div class="col-md-5">
      <div class="card shadow-sm">
        <div class="card-body">
          <h4 class="mb-3">Đặt lại mật khẩu</h4>

          <?php if ($err): ?>
            <div class="alert alert-danger alert-custom"><?php echo htmlspecialchars($err); ?></div>
          <?php endif; ?>

          <form method="post" action="../../backend/api/auth/reset_password.php">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
            <input type="hidden" name="token" value="<?php echo htmlspecialchars($token); ?>">

            <div class="mb-3">
              <label class="form-label">Mật khẩu mới</label>
              <input type="password" name="password" class="form-control" required>
            </div>

            <div class="mb-3">
              <label class="form-label">Nhập lại mật khẩu mới</label>
              <input type="password" name="confirm_password" class="form-control" required>
            </div>

            <button type="submit" class="btn btn-primary w-100">Cập nhật mật khẩu</button>
          </form>

          <div class="mt-3">
            <a href="login_normal.php">&laquo; Quay lại đăng nhập</a>
          </div>
        </div>
      </div>
    </div>
  </div>
</div>

</body>
</html>
