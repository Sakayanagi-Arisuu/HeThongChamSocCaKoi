<?php
require_once "../includes/db.php";
require_once "../backend/api/payment/config.php";
session_start();

$orderID = intval($_GET['orderCode'] ?? $_GET['order'] ?? 0);
$code    = $_GET['code'] ?? '';
$status  = $_GET['status'] ?? '';
$message = '';

if (!$orderID) {
  http_response_code(400);
  die("🚫 Thiếu mã đơn hàng hợp lệ.");
}

// 🧠 Chỉ hiển thị nếu trả về từ PayOS hoặc người dùng xem lại đơn đã thanh toán
$referer = $_SERVER['HTTP_REFERER'] ?? '';
$isPayOS = (stripos($referer, 'payos.vn') !== false || stripos($referer, 'sandbox.payos.vn') !== false);
$isPaidParam = ($code === '00' && strtoupper($status) === 'PAID');

if (!$isPayOS && !$isPaidParam) {
  http_response_code(403);
  die("🚫 Truy cập bị từ chối (chỉ hiển thị sau khi thanh toán thành công).");
}

// 📦 Truy vấn đơn hàng & trạng thái thanh toán thực tế trong DB
$stmt = $conn->prepare("
  SELECT o.OrderID, o.Status, o.TotalAmount, p.PaymentStatus, p.PaymentMethod, u.FullName 
  FROM Orders o
  JOIN Users u ON u.UserID = o.UserID
  LEFT JOIN Payment p ON p.OrderID = o.OrderID
  WHERE o.OrderID = ?
");
$stmt->bind_param("i", $orderID);
$stmt->execute();
$order = $stmt->get_result()->fetch_assoc();

if (!$order) {
  http_response_code(404);
  die("❌ Không tìm thấy đơn hàng #" . htmlspecialchars($orderID));
}

// 🧾 Xác định trạng thái hiển thị
if (strtoupper($order['PaymentStatus']) === 'PAID' || strtoupper($order['Status']) === 'PAID') {
  $message = "✅ Thanh toán thành công! Đơn hàng #" . $order['OrderID'] . " đã được xác nhận.";
} elseif (strtoupper($order['PaymentStatus']) === 'CANCELLED' || strtoupper($order['Status']) === 'CANCELLED') {
  $message = "❌ Thanh toán đã bị hủy hoặc không hoàn tất.";
} else {
  $message = "⚠️ Thanh toán đang được xử lý. Vui lòng kiểm tra lại sau vài phút.";
}
?>
<!DOCTYPE html>
<html lang="vi">
<head>
  <meta charset="UTF-8">
  <title>Kết quả thanh toán</title>
  <style>
    body {
      font-family: Arial, sans-serif;
      background: #f7fdf8;
      text-align: center;
      padding-top: 70px;
    }
    .box {
      display: inline-block;
      background: white;
      border-radius: 10px;
      box-shadow: 0 0 10px rgba(0,0,0,0.1);
      padding: 25px 40px;
      max-width: 480px;
    }
    h1 { color: #28a745; margin-bottom: 10px; }
    .fail h1 { color: #dc3545; }
    p { font-size: 16px; color: #333; }
    .btn {
      display: inline-block;
      margin-top: 20px;
      padding: 10px 18px;
      background: #007bff;
      color: #fff;
      border-radius: 5px;
      text-decoration: none;
    }
    .btn:hover { background: #0056b3; }
  </style>
</head>
<body>
  <div class="box <?= (strtoupper($order['PaymentStatus']) === 'PAID') ? 'success' : 'fail' ?>">
    <h1><?= htmlspecialchars($order['PaymentStatus'] === 'PAID' ? 'Thanh toán thành công!' : 'Kết quả thanh toán') ?></h1>
    <p><?= htmlspecialchars($message) ?></p>
    <p><b>Tên khách hàng:</b> <?= htmlspecialchars($order['FullName']) ?></p>
    <p><b>Tổng tiền:</b> <?= number_format($order['TotalAmount']) ?> đ</p>
    <p><b>Phương thức:</b> <?= htmlspecialchars($order['PaymentMethod'] ?? '—') ?></p>
    <a class="btn" href="/HeThongChamSocCaKoi/frontend/shop/products.php">⬅️ Quay lại cửa hàng</a>
  </div>
</body>
</html>
