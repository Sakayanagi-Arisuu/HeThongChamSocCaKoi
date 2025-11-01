<?php
require_once "../includes/db.php";
$orderID = $_GET['order'] ?? 0;

if ($orderID) {
  $orderID = intval($orderID);
  $conn->query("UPDATE Orders SET Status='Cancelled' WHERE OrderID=$orderID");
  $conn->query("UPDATE Payment SET PaymentStatus='CANCELLED' WHERE OrderID=$orderID");
}
?>
<!DOCTYPE html>
<html lang="vi">
<head>
  <meta charset="UTF-8">
  <title>Thanh toán đã hủy</title>
  <style>
    body { font-family: Arial, sans-serif; text-align: center; background: #fff8f8; padding-top: 80px; }
    h1 { color: #dc3545; }
    p { font-size: 16px; }
    a { color: #007bff; text-decoration: none; }
    a:hover { text-decoration: underline; }
  </style>
</head>
<body>
  <h1>❌ Thanh toán đã bị hủy</h1>
  <?php if ($orderID): ?>
    <p>Đơn hàng #<?= htmlspecialchars($orderID) ?> của bạn đã bị hủy.</p>
  <?php endif; ?>
  <p>Bạn có thể thử lại bất kỳ lúc nào.</p>
  <p><a href="/HeThongChamSocCaKoi/frontend/shop/products.php">⬅️ Quay lại cửa hàng</a></p>
</body>
</html>
