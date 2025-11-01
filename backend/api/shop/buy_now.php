<?php
require_once '../../../includes/db.php';
session_start();
header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['username'])) {
  echo json_encode(['error' => 'Chưa đăng nhập']);
  exit;
}

$username = $_SESSION['username'];
$stmt = $conn->prepare("SELECT UserID FROM Users WHERE Username=?");
$stmt->bind_param("s", $username);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();

if (!$user) {
  echo json_encode(['error' => 'Không tìm thấy người dùng']);
  exit;
}
$userID = $user['UserID'];

$data = json_decode(file_get_contents("php://input"), true);
$productID = intval($data['ProductID'] ?? 0);
$quantity = intval($data['Quantity'] ?? 1);

if ($productID <= 0) {
  echo json_encode(['error' => 'Thiếu ID sản phẩm']);
  exit;
}

$stmt = $conn->prepare("SELECT Name, Price, Stock FROM Product WHERE ProductID=?");
$stmt->bind_param("i", $productID);
$stmt->execute();
$product = $stmt->get_result()->fetch_assoc();

if (!$product) {
  echo json_encode(['error' => 'Sản phẩm không tồn tại']);
  exit;
}

if ($product['Stock'] < $quantity) {
  echo json_encode(['error' => 'Không đủ hàng trong kho']);
  exit;
}

$total = $product['Price'] * $quantity;

$conn->begin_transaction();
try {
  // 🟡 1. Tạo đơn hàng với trạng thái "Pending"
  $order = $conn->prepare("INSERT INTO Orders (UserID, TotalAmount, Status, CreatedAt) VALUES (?, ?, 'Pending', NOW())");
  $order->bind_param("id", $userID, $total);
  $order->execute();
  $orderID = $conn->insert_id;

  // 🟡 2. Lưu chi tiết đơn hàng (chưa trừ kho)
  $detail = $conn->prepare("INSERT INTO OrderDetail (OrderID, ProductID, Quantity, UnitPrice) VALUES (?, ?, ?, ?)");
  $detail->bind_param("iiid", $orderID, $productID, $quantity, $product['Price']);
  $detail->execute();

  $conn->commit();

  // 🟡 3. Chuyển hướng đến VNPay để thanh toán
  require_once '../../api/payment/config.php';

  $vnp_TxnRef = $orderID;
  $vnp_OrderInfo = "Thanh toán đơn hàng #" . $orderID;
  $vnp_Amount = $total * 100; // nhân 100 theo chuẩn VNPay
  $vnp_Returnurl = $vnp_Returnurl; // lấy từ config.php
  $vnp_IpAddr = $_SERVER['REMOTE_ADDR'];

  $inputData = array(
    "vnp_Version" => "2.1.0",
    "vnp_TmnCode" => $vnp_TmnCode,
    "vnp_Amount" => $vnp_Amount,
    "vnp_Command" => "pay",
    "vnp_CreateDate" => date('YmdHis'),
    "vnp_CurrCode" => "VND",
    "vnp_IpAddr" => $vnp_IpAddr,
    "vnp_Locale" => "vn",
    "vnp_OrderInfo" => $vnp_OrderInfo,
    "vnp_OrderType" => "billpayment",
    "vnp_ReturnUrl" => $vnp_Returnurl,
    "vnp_TxnRef" => $vnp_TxnRef,
  );

  ksort($inputData);
  $hashdata = urldecode(http_build_query($inputData));
  $vnp_Url = $vnp_Url . "?" . http_build_query($inputData);
  $vnpSecureHash = hash_hmac('sha512', $hashdata, $vnp_HashSecret);
  $vnp_Url .= '&vnp_SecureHash=' . $vnpSecureHash;

  echo json_encode(['success' => true, 'redirect' => $vnp_Url, 'OrderID' => $orderID]);
} catch (Exception $e) {
  $conn->rollback();
  http_response_code(500);
  echo json_encode(['error' => 'Không thể tạo đơn hàng']);
}
