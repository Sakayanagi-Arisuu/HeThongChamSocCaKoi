<?php
$orderID = $_GET['order'] ?? '';
?>
<!DOCTYPE html>
<html lang="vi">
<head>
  <meta charset="UTF-8">
  <title>Thanh toán bị huỷ</title>
  <style>
    body { font-family: Arial, sans-serif; text-align: center; background: #fff8f8; padding-top: 80px; }
    h1 { color: #dc3545; }
    p { font-size: 16px; }
    a { color: #007bff; text-decoration: none; }
    a:hover { text-decoration: underline; }
  </style>
</head>
<body>
  <h1>❌ Thanh toán chưa hoàn tất</h1>
  <?php if ($orderID): ?>
    <p>Đơn hàng #<?= htmlspecialchars($orderID) ?> của bạn chưa được thanh toán.</p>
  <?php endif; ?>
  <p>Bạn có thể thử lại bất kỳ lúc nào.</p>
  <p><a href="/HeThongChamSocCaKoi/frontend/shop/checkout.php?order=<?= urlencode($orderID) ?>">🔁 Thử thanh toán lại</a></p>
  <p><a href="/HeThongChamSocCaKoi/frontend/shop/products.php">⬅️ Quay lại cửa hàng</a></p>
</body>
</html>
