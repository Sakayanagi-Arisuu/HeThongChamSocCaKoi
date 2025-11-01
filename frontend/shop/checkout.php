<?php
require_once "../../backend/api/payment/config.php";
require_once "../../includes/db.php";
session_start();

$orderID = $_GET['order'] ?? '';
if (!$orderID) {
  die("Không có mã đơn hàng!");
}

// ✅ Lấy đơn hàng thật từ DB
$stmt = $conn->prepare("SELECT o.TotalAmount, u.FullName 
                        FROM Orders o 
                        JOIN Users u ON u.UserID = o.UserID
                        WHERE o.OrderID = ?");
$stmt->bind_param("i", $orderID);
$stmt->execute();
$order = $stmt->get_result()->fetch_assoc();

if (!$order) {
  die("Không tìm thấy đơn hàng!");
}

$orderDemo = [
  'OrderID' => $orderID,
  'CustomerName' => $order['FullName'],
  'Total' => $order['TotalAmount'],
  'Description' => 'Thanh toán đơn hàng #' . $orderID
];
?>
<!DOCTYPE html>
<html lang="vi">
<head>
  <meta charset="UTF-8">
  <title>Thanh toán đơn hàng #<?= htmlspecialchars($orderDemo['OrderID']) ?></title>
  <link rel="stylesheet" href="/HeThongChamSocCaKoi/assets/css/payment_result.css">
  <style>
    body { font-family: Arial, sans-serif; }
    .payment-box { max-width: 480px; margin: 50px auto; padding: 25px; border-radius: 10px; box-shadow: 0 0 8px #ccc; }
    h2 { text-align: center; }
    .btn { display: inline-block; margin-top: 10px; background: #007bff; color: white; padding: 10px 15px; border-radius: 5px; text-decoration: none; }
    .btn:hover { background: #0056b3; }
    form { text-align: center; }
    label { display: block; margin: 10px 0; cursor: pointer; }
  </style>
</head>
<body>
  <div class="payment-box">
    <h2>Thanh toán đơn hàng #<?= htmlspecialchars($orderDemo['OrderID']) ?></h2>
    <p><strong>Tên khách hàng:</strong> <?= htmlspecialchars($orderDemo['CustomerName']) ?></p>
    <p><strong>Tổng tiền:</strong> <?= number_format($orderDemo['Total']) ?> đ</p>
    <p><strong>Nội dung:</strong> <?= htmlspecialchars($orderDemo['Description']) ?></p>

    <hr>

    <form id="payForm">
      <input type="hidden" name="amount" value="<?= $orderDemo['Total'] ?>">
      <input type="hidden" name="orderId" value="<?= $orderDemo['OrderID'] ?>">

      <label>
        <input type="radio" name="payment_method" value="vietqr" checked>
        💰 <b>VietQR (PayOS - chuyển khoản thật)</b>
      </label>

      <label>
        <input type="radio" name="payment_method" value="vnpay">
        💳 <b>VNPay (môi trường test)</b>
      </label>

      <button type="submit" class="btn">Thanh toán</button>
    </form>

    <p style="text-align:center;margin-top:20px;">
      <a href="/HeThongChamSocCaKoi/frontend/shop/products.php">⬅️ Quay lại cửa hàng</a>
    </p>
  </div>

  <script>
  document.getElementById("payForm").addEventListener("submit", function(e) {
    e.preventDefault();
    const amount = this.amount.value;
    const orderId = this.orderId.value;
    const method = this.payment_method.value;
    window.location.href = `/HeThongChamSocCaKoi/backend/api/payment/create_payment.php?amount=${amount}&orderId=${orderId}&payment_method=${method}`;
  });
  </script>
</body>
</html>
