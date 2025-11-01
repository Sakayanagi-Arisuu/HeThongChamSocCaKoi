<?php
// ✅ payos_webhook.php (phiên bản có kiểm tra trừ kho)
require_once '../../../includes/db.php';
require_once __DIR__ . '/../../config/config.php';
error_reporting(E_ALL);
ini_set('display_errors', 1);

// === Nhận dữ liệu JSON ===
$raw = file_get_contents('php://input');
$payload = json_decode($raw, true);

if (!$payload || !isset($payload['data'], $payload['signature'])) {
  http_response_code(400);
  echo "Missing data or signature";
  exit;
}

$data = $payload['data'];
$signature = $payload['signature'];

// === Bước 1: Kiểm tra chữ ký HMAC-SHA256 ===
ksort($data);
$parts = [];
foreach ($data as $k => $v) {
  if (is_array($v)) $v = json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
  if ($v === null) $v = '';
  $parts[] = $k . '=' . $v;
}
$str = implode('&', $parts);
$calc = hash_hmac('sha256', $str, $config['payos']['checksum_key']);

if (!hash_equals($calc, $signature)) {
  http_response_code(401);
  echo "Invalid signature";
  exit;
}

// === Bước 2: Đọc dữ liệu thanh toán ===
$orderCode = intval($data['orderCode']);
$amount = floatval($data['amount']);
$code = $data['code'] ?? '';
$reference = $data['reference'] ?? '';
$bank = $data['accountNumber'] ?? '';
$txnTime = $data['transactionDateTime'] ?? date('Y-m-d H:i:s');

try {
  $conn->begin_transaction();

  // Lấy thông tin đơn hàng
  $stmt = $conn->prepare("SELECT o.OrderID, o.TotalAmount, o.Status FROM Orders o WHERE o.OrderID = ?");
  $stmt->bind_param("i", $orderCode);
  $stmt->execute();
  $order = $stmt->get_result()->fetch_assoc();

  if (!$order) throw new Exception("Order not found");
  if (floatval($order['TotalAmount']) != $amount) throw new Exception("Amount mismatch");

  if ($code === '00') {
    // ✅ Thanh toán thành công
    $update1 = $conn->prepare("
      UPDATE Payment 
      SET PaymentStatus='PAID', PaymentDate=?, Reference=?, PaymentMethod='VietQR'
      WHERE OrderID=?");
    $update1->bind_param("ssi", $txnTime, $reference, $orderCode);
    $update1->execute();

    $update2 = $conn->prepare("UPDATE Orders SET Status='Paid' WHERE OrderID=?");
    $update2->bind_param("i", $orderCode);
    $update2->execute();

    // ✅ Tự động trừ kho
    $updateStock = $conn->prepare("
      UPDATE Product p
      JOIN OrderDetail od ON p.ProductID = od.ProductID
      SET p.Stock = GREATEST(p.Stock - od.Quantity, 0)
      WHERE od.OrderID = ?");
    $updateStock->bind_param("i", $orderCode);
    $updateStock->execute();

    $affected = $updateStock->affected_rows;

    if ($affected > 0) {
      $conn->commit();
      http_response_code(200);
      echo "✅ Webhook processed & stock updated ({$affected} items)";
    } else {
      throw new Exception("Stock not updated — no OrderDetail found for OrderID=$orderCode");
    }
  } else {
    // ❌ Thanh toán thất bại
    $update1 = $conn->prepare("
      UPDATE Payment 
      SET PaymentStatus='FAILED', Reference=?, PaymentMethod='VietQR'
      WHERE OrderID=?");
    $update1->bind_param("si", $reference, $orderCode);
    $update1->execute();

    $update2 = $conn->prepare("UPDATE Orders SET Status='Failed' WHERE OrderID=?");
    $update2->bind_param("i", $orderCode);
    $update2->execute();

    $conn->commit();
    http_response_code(200);
    echo "❌ Payment failed (code=$code)";
  }

} catch (Exception $e) {
  $conn->rollback();
  http_response_code(500);
  echo "❌ Error: " . $e->getMessage();
}
?>
