<?php
require_once '../../../includes/db.php';
session_start();
header('Content-Type: application/json');

// ✅ Lấy thông tin người dùng từ session (đã thống nhất chữ thường)
$userID = $_SESSION['userid'] ?? 1;

$data = json_decode(file_get_contents('php://input'), true);
$productID = intval($data['ProductID']);
$qty = intval($data['Quantity']);
$total = floatval($data['TotalAmount']);
$method = $data['PaymentMethod'] ?? 'vietqr';

try {
  $conn->begin_transaction();

  // ✅ Tạo đơn hàng
  $stmt = $conn->prepare("
      INSERT INTO Orders (UserID, TotalAmount, PaymentMethod, Status)
      VALUES (?, ?, ?, 'Pending')
  ");
  $stmt->bind_param("ids", $userID, $total, $method);
  $stmt->execute();
  $orderID = $stmt->insert_id;

  // ✅ Lấy giá sản phẩm
  $p = $conn->query("SELECT Price FROM Product WHERE ProductID=$productID")->fetch_assoc();
  $price = $p['Price'] ?? 0;

  // ✅ Thêm chi tiết đơn hàng
  $stmt2 = $conn->prepare("
      INSERT INTO OrderDetail (OrderID, ProductID, Quantity, UnitPrice)
      VALUES (?, ?, ?, ?)
  ");
  $stmt2->bind_param("iiid", $orderID, $productID, $qty, $price);
  $stmt2->execute();

  $conn->commit();
  echo json_encode(['success' => true, 'order_id' => $orderID]);
} catch (Exception $e) {
  $conn->rollback();
  echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
?>
