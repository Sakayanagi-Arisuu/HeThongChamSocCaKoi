<?php
require_once "../includes/db.php";
require_once "../backend/api/payment/config.php";
session_start();

$orderID = intval($_GET['orderCode'] ?? $_GET['order'] ?? 0);
$code = $_GET['code'] ?? '';
$status = $_GET['status'] ?? '';
$message = '';

if (!$orderID) {
  http_response_code(403);
  die("🚫 Thiếu mã đơn hàng.");
}

// ✅ Chỉ xử lý nếu PayOS redirect về và báo thành công
if ($code === '00' && strtoupper($status) === 'PAID') {

  try {
    $conn->begin_transaction();

    // Kiểm tra đơn hàng tồn tại
    $stmt = $conn->prepare("SELECT * FROM Orders WHERE OrderID=?");
    $stmt->bind_param("i", $orderID);
    $stmt->execute();
    $order = $stmt->get_result()->fetch_assoc();

    if (!$order) throw new Exception("Không tìm thấy đơn hàng.");

    // Nếu đơn hàng chưa cập nhật, tiến hành cập nhật
    if ($order['Status'] !== 'Paid') {

      // Cập nhật Payment
      $update1 = $conn->prepare("
        UPDATE Payment 
        SET PaymentStatus='PAID', PaymentDate=NOW(), PaymentMethod='VietQR'
        WHERE OrderID=?");
      $update1->bind_param("i", $orderID);
      $update1->execute();

      // Cập nhật Orders
      $update2 = $conn->prepare("UPDATE Orders SET Status='Paid' WHERE OrderID=?");
      $update2->bind_param("i", $orderID);
      $update2->execute();

      // Trừ tồn kho
      $update3 = $conn->prepare("
        UPDATE Product p
        JOIN OrderDetail od ON p.ProductID = od.ProductID
        SET p.Stock = GREATEST(p.Stock - od.Quantity, 0)
        WHERE od.OrderID=?");
      $update3->bind_param("i", $orderID);
      $update3->execute();

      $conn->commit();
      $message = "✅ Thanh toán thành công! Đơn hàng #$orderID đã được xác nhận và trừ kho.";
    } else {
      $message = "✅ Đơn hàng #$orderID đã được xác nhận trước đó.";
    }

  } catch (Exception $e) {
    $conn->rollback();
    $message = "⚠️ Lỗi khi cập nhật đơn hàng: " . htmlspecialchars($e->getMessage());
  }

} else {
  http_response_code(403);
  die("🚫 Truy cập bị từ chối (chỉ cho phép sau khi thanh toán thành công PayOS).");
}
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
  <h1>Thanh toán thành công</h1>
  <p><?= $message ?></p>
  <p><a href="/HeThongChamSocCaKoi/frontend/shop/products.php">⬅️ Quay lại cửa hàng</a></p>
</body>
</html>
