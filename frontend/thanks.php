<?php
session_start();
$orderID = $_GET['order'] ?? '';

// Bạn có thể truy vấn DB để lấy trạng thái đơn nếu muốn hiển thị chi tiết
?>
<!DOCTYPE html>
<html lang="vi">
<head>
  <meta charset="UTF-8">
  <title>Thanh toán thành công</title>
  <style>
    body { font-family: Arial, sans-serif; text-align: center; background: #f8fff8; padding-top: 80px; }
    h1 { color: #28a745; }
    p { font-size: 16px; }
    a { color: #007bff; text-decoration: none; }
    a:hover { text-decoration: underline; }
  </style>
</head>
<body>
  <h1>✅ Thanh toán thành công!</h1>
  <?php if ($orderID): ?>
    <p>Đơn hàng #<?= htmlspecialchars($orderID) ?> của bạn đã được xác nhận.</p>
  <?php endif; ?>
  <p>Cảm ơn bạn đã mua hàng tại <strong>Koi Care System</strong> 🐟</p>
  <p><a href="/HeThongChamSocCaKoi/frontend/shop/products.php">⬅️ Quay lại cửa hàng</a></p>
</body>
</html>
