<?php
session_start();
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$err  = $_SESSION['forgot_error']   ?? null;
$ok   = $_SESSION['forgot_success'] ?? null;
unset($_SESSION['forgot_error'], $_SESSION['forgot_success']);
?>
<!DOCTYPE html>
<html lang="vi">
<head>
  <meta charset="UTF-8">
  <title>Quên mật khẩu - KoiCareS</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">

<div class="container py-5">
  <div class="row justify-content-center">
    <div class="col-md-5">
      <div class="card shadow-sm">
        <div class="card-body">
          <h4 class="mb-3">Quên mật khẩu</h4>
          <p class="text-muted" style="font-size: 14px;">
            Nhập email bạn đã dùng để đăng ký. Nếu email tồn tại trong hệ thống, chúng tôi sẽ gửi hướng dẫn đặt lại mật khẩu.
          </p>

          <?php if ($err): ?>
            <div class="alert alert-danger alert-custom"><?php echo htmlspecialchars($err); ?></div>
          <?php endif; ?>

          <?php if ($ok): ?>
            <div class="alert alert-success alert-custom"><?php echo htmlspecialchars($ok); ?></div>
          <?php endif; ?>

          <form method="post" action="../../backend/api/auth/forgot_password_request.php">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">

            <div class="mb-3">
              <label class="form-label">Email</label>
              <input type="email" name="email" class="form-control" required placeholder="Nhập email của bạn">
            </div>

            <button type="submit" class="btn btn-primary w-100">Gửi liên kết đặt lại mật khẩu</button>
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
