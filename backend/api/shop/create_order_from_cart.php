<?php
require_once '../../../includes/db.php';
session_start();
header('Content-Type: application/json');

// ✅ Kiểm tra đăng nhập
if (!isset($_SESSION['userid'])) {
  echo json_encode(['success' => false, 'error' => 'Chưa đăng nhập!']);
  exit;
}

$userID = (int)$_SESSION['userid'];

// ✅ Lấy phương thức thanh toán từ request
$data = json_decode(file_get_contents('php://input'), true);
$paymentMethod = $data['PaymentMethod'] ?? 'vietqr';

try {
  $conn->begin_transaction();

  // 🛒 Lấy danh sách sản phẩm trong giỏ hàng
  $cartQuery = $conn->prepare("
    SELECT c.ProductID, c.Quantity, p.Price, p.Stock
    FROM Cart c
    JOIN Product p ON c.ProductID = p.ProductID
    WHERE c.UserID = ?
  ");
  $cartQuery->bind_param("i", $userID);
  $cartQuery->execute();
  $cartResult = $cartQuery->get_result();

  if ($cartResult->num_rows === 0) {
    throw new Exception("Giỏ hàng trống!");
  }

  $totalAmount = 0;
  $cartItems = [];

  while ($row = $cartResult->fetch_assoc()) {
    if ($row['Quantity'] > $row['Stock']) {
      throw new Exception("Sản phẩm có ID {$row['ProductID']} vượt quá số lượng tồn kho!");
    }
    $cartItems[] = $row;
    $totalAmount += $row['Price'] * $row['Quantity'];
  }

  // 🧾 Tạo đơn hàng
  $stmt = $conn->prepare("
    INSERT INTO Orders (UserID, TotalAmount, PaymentMethod, Status)
    VALUES (?, ?, ?, 'Pending')
  ");
  $stmt->bind_param("ids", $userID, $totalAmount, $paymentMethod);
  $stmt->execute();
  $orderID = $stmt->insert_id;

  // 📦 Thêm chi tiết đơn hàng
  $detailStmt = $conn->prepare("
    INSERT INTO OrderDetail (OrderID, ProductID, Quantity, UnitPrice)
    VALUES (?, ?, ?, ?)
  ");

  foreach ($cartItems as $item) {
    $detailStmt->bind_param("iiid", $orderID, $item['ProductID'], $item['Quantity'], $item['Price']);
    $detailStmt->execute();

    // Giảm tồn kho
    $updateStock = $conn->prepare("UPDATE Product SET Stock = Stock - ? WHERE ProductID = ?");
    $updateStock->bind_param("ii", $item['Quantity'], $item['ProductID']);
    $updateStock->execute();
  }

  // 🗑️ Xóa giỏ hàng sau khi tạo đơn
  $delCart = $conn->prepare("DELETE FROM Cart WHERE UserID = ?");
  $delCart->bind_param("i", $userID);
  $delCart->execute();

  $conn->commit();

  echo json_encode([
    'success' => true,
    'order_id' => $orderID,
    'total_amount' => $totalAmount
  ]);
} catch (Exception $e) {
  $conn->rollback();
  echo json_encode([
    'success' => false,
    'error' => $e->getMessage()
  ]);
}
?>
