<?php
// frontend/shop/checkout.php
require_once "../../backend/api/payment/config.php";

$orderID = $_GET['order'] ?? '';
if (!$orderID) {
  die("Không có mã đơn hàng!");
}

// ⚙️ Ở đây bạn có thể truy vấn DB lấy thông tin đơn hàng nếu có (nếu chưa có thì hiển thị demo)
$orderDemo = [
  'OrderID' => $orderID,
  'CustomerName' => $_SESSION['fullname'] ?? 'Khách hàng demo',
  'Total' => 50000,
  'Description' => 'Thanh toán đơn hàng #' . $orderID
];
?>
<!DOCTYPE html>
<html lang="vi">
<head>
  <meta charset="UTF-8">
  <title>Thanh toán đơn hàng #<?= htmlspecialchars($orderDemo['OrderID']) ?></title>
  <link rel="stylesheet" href="/HeThongChamSocCaKoi/assets/css/payment_result.css">
</head>
<body>
  <div class="payment-result">
    <h2>Thanh toán đơn hàng #<?= htmlspecialchars($orderDemo['OrderID']) ?></h2>
    <p>Tên khách hàng: <?= htmlspecialchars($orderDemo['CustomerName']) ?></p>
    <p>Tổng tiền: <?= number_format($orderDemo['Total']) ?> đ</p>
    <p>Nội dung: <?= htmlspecialchars($orderDemo['Description']) ?></p>

    <a class="btn" href="/HeThongChamSocCaKoi/backend/api/payment/vnpay_create_payment.php?amount=<?= $orderDemo['Total'] ?>">
      💳 Thanh toán VNPay
    </a>
    <br><br>
    <a href="/HeThongChamSocCaKoi/frontend/shop/products.php">⬅️ Quay lại cửa hàng</a>
  </div>
</body>
</html>
