<?php
/**
 * create_payment.php — Phiên bản ổn định (2025)
 * ✅ Hỗ trợ VNPay (sandbox) + PayOS (VietQR thật)
 * ✅ Kiểm tra session, quyền sở hữu đơn hàng, lấy amount từ Orders
 * ✅ Dùng cấu hình từ config.php (không hardcode)
 */

session_start();
require_once "../../../includes/db.php";
require_once __DIR__ . "/config.php";

if (!isset($_SESSION['userid'])) {
  http_response_code(401);
  die("❌ Bạn chưa đăng nhập!");
}

$userID = (int)$_SESSION['userid'];

// 🔐 Lấy orderId từ query (bắt buộc, không random nữa)
$orderIdParam = $_GET['orderId'] ?? null;
if (!$orderIdParam || !ctype_digit($orderIdParam)) {
  http_response_code(400);
  die("❌ Thiếu hoặc sai orderId.");
}
$orderId = (int)$orderIdParam;

// Phương thức thanh toán client chọn
$paymentMethod = strtolower($_GET['payment_method'] ?? 'vietqr');
$clientIp      = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';

// === Base URL ===
$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$host   = $_SERVER['HTTP_HOST'] ?? 'localhost';
$base   = rtrim($scheme . '://' . $host, '/');

// === Lấy cấu hình ===
$vnp_TmnCode    = $config['vnpay']['tmncode'];
$vnp_HashSecret = $config['vnpay']['hashsecret'];
$vnp_Returnurl  = $config['vnpay']['returnurl'];
$vnp_Url        = $config['vnpay']['url'];

$PAYOS_CLIENT_ID = $config['payos']['client_id'];
$PAYOS_API_KEY   = $config['payos']['api_key'];
$PAYOS_CHECKSUM  = $config['payos']['checksum_key'];

// === URL trả về ===
$returnUrl = $base . "/HeThongChamSocCaKoi/frontend/thanks.php?order={$orderId}";
$cancelUrl = $base . "/HeThongChamSocCaKoi/frontend/cancel.php?order={$orderId}";

// ====================================================
// 🔎 LẤY THÔNG TIN ĐƠN HÀNG TỪ DB (và kiểm tra quyền)
// ====================================================
$stmtOrder = $conn->prepare("
  SELECT OrderID, UserID, TotalAmount, Status, PaymentStatus
  FROM Orders
  WHERE OrderID = ?
");
$stmtOrder->bind_param("i", $orderId);
$stmtOrder->execute();
$orderRow = $stmtOrder->get_result()->fetch_assoc();
$stmtOrder->close();

if (!$orderRow) {
  http_response_code(404);
  die("❌ Đơn hàng không tồn tại.");
}

// 🚫 Không cho thanh toán đơn của người khác
if ((int)$orderRow['UserID'] !== $userID) {
  http_response_code(403);
  die("❌ Bạn không có quyền thanh toán đơn hàng này.");
}

// 🚫 Không cho thanh toán lại đơn đã PAID
if (strtoupper((string)$orderRow['PaymentStatus']) === 'PAID') {
  http_response_code(400);
  die("✅ Đơn hàng này đã được thanh toán.");
}

// 🔢 Lấy số tiền từ Orders (không tin GET ?amount)
$amountFromDb = (float)$orderRow['TotalAmount'];
if ($amountFromDb <= 0) {
  http_response_code(400);
  die("❌ Số tiền đơn hàng không hợp lệ.");
}

// Gateway yêu cầu integer VND
$amountRaw = (int)round($amountFromDb);

// (Optional) cập nhật PaymentMethod trong Orders cho khớp lựa chọn mới nhất
$methodLabel = ($paymentMethod === 'vnpay') ? 'vnpay' : 'vietqr';
$updMethod = $conn->prepare("UPDATE Orders SET PaymentMethod = ? WHERE OrderID = ?");
$updMethod->bind_param("si", $methodLabel, $orderId);
$updMethod->execute();
$updMethod->close();


// ====================================================
// 🟢 XỬ LÝ PAYOS (VIETQR - chuyển khoản thật)
// ====================================================
if ($paymentMethod === 'vietqr') {
  // Mô tả: KOI + 6 số cuối orderId
  $description = 'KOI' . substr((string)$orderId, -6);

  $baseSign = 'amount=' . $amountRaw
            . '&cancelUrl=' . $cancelUrl
            . '&description=' . $description
            . '&orderCode=' . $orderId
            . '&returnUrl=' . $returnUrl;

  $signature = hash_hmac('sha256', $baseSign, $PAYOS_CHECKSUM);

  $payload = [
    'orderCode'   => $orderId,
    'amount'      => $amountRaw,
    'description' => $description,
    'cancelUrl'   => $cancelUrl,
    'returnUrl'   => $returnUrl,
    'signature'   => $signature
  ];

  $ch = curl_init('https://api-merchant.payos.vn/v2/payment-requests');
  curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_POST           => true,
    CURLOPT_HTTPHEADER     => [
      'Content-Type: application/json',
      'x-client-id: ' . $PAYOS_CLIENT_ID,
      'x-api-key: ' . $PAYOS_API_KEY
    ],
    CURLOPT_POSTFIELDS => json_encode($payload)
  ]);

  $respBody = curl_exec($ch);
  $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
  $curlErr  = curl_error($ch);
  curl_close($ch);

  if ($httpCode < 200 || $httpCode >= 300) {
    file_put_contents(
      __DIR__ . '/payos_error.log',
      "[" . date('Y-m-d H:i:s') . "] HTTP {$httpCode} - {$respBody}\n",
      FILE_APPEND
    );
    die("⚠️ PayOS API ERROR (HTTP {$httpCode})<br><pre>{$respBody}</pre>");
  }

  $resp = json_decode($respBody, true);
  $checkoutUrl = $resp['data']['checkoutUrl'] ?? null;

  if (!$checkoutUrl) {
    die("⚠️ Không nhận được checkoutUrl từ PayOS");
  }

  // ✅ Lưu vào bảng Payment
  $stmt = $conn->prepare("
    INSERT INTO Payment (UserID, OrderID, PaymentMethod, Provider, PaymentStatus, Amount, PaymentLink)
    VALUES (?, ?, 'VietQR', 'vietqr', 'Pending', ?, ?)
  ");
  $stmt->bind_param("iids", $userID, $orderId, $amountRaw, $checkoutUrl);

  if (!$stmt->execute()) {
    file_put_contents(
      __DIR__ . '/sql_error.log',
      "[" . date('Y-m-d H:i:s') . "] SQL: " . $stmt->error . "\n",
      FILE_APPEND
    );
    die("SQL ERROR: " . $stmt->error);
  }

  header("Location: " . $checkoutUrl);
  exit;
}


// ====================================================
// 💳 XỬ LÝ VNPAY (sandbox test)
// ====================================================
if ($paymentMethod === 'vnpay') {
  $vnp_TxnRef     = $orderId; // dùng orderId làm mã tham chiếu
  $vnp_OrderInfo  = "Thanh toan don hang KOI #" . $orderId;
  $vnp_Amount     = $amountRaw * 100; // VNPAY yêu cầu đơn vị là VND * 100
  $vnp_IpAddr     = $clientIp;
  $vnp_ExpireDate = date('YmdHis', strtotime('+15 minutes'));

  $inputData = [
    "vnp_Version"   => "2.1.0",
    "vnp_Command"   => "pay",
    "vnp_TmnCode"   => $vnp_TmnCode,
    "vnp_Amount"    => $vnp_Amount,
    "vnp_CurrCode"  => "VND",
    "vnp_TxnRef"    => $vnp_TxnRef,
    "vnp_OrderInfo" => $vnp_OrderInfo,
    "vnp_OrderType" => "billpayment",
    "vnp_Locale"    => "vn",
    "vnp_IpAddr"    => $vnp_IpAddr,
    "vnp_CreateDate"=> date('YmdHis'),
    "vnp_ExpireDate"=> $vnp_ExpireDate,
    "vnp_ReturnUrl" => $vnp_Returnurl
  ];

  ksort($inputData);
  $i = 0;
  $hashdata = "";
  $query = "";

  foreach ($inputData as $key => $value) {
      if ($i == 1) {
          $hashdata .= '&' . urlencode($key) . "=" . urlencode($value);
      } else {
          $hashdata .= urlencode($key) . "=" . urlencode($value);
          $i = 1;
      }
      $query .= urlencode($key) . "=" . urlencode($value) . '&';
  }

  $vnpSecureHash = hash_hmac('sha512', $hashdata, $vnp_HashSecret);
  $vnp_Url_full  = $vnp_Url . "?" . $query . 'vnp_SecureHash=' . $vnpSecureHash;

  // ✅ Lưu Payment
  $stmt = $conn->prepare("
    INSERT INTO Payment (UserID, OrderID, PaymentMethod, Provider, PaymentStatus, Amount)
    VALUES (?, ?, 'VNPay', 'vnpay', 'Pending', ?)
  ");
  $stmt->bind_param("iid", $userID, $orderId, $amountRaw);
  if (!$stmt->execute()) {
    file_put_contents(
      __DIR__ . '/sql_error.log',
      "[" . date('Y-m-d H:i:s') . "] SQL: " . $stmt->error . "\n",
      FILE_APPEND
    );
    die("SQL ERROR: " . $stmt->error);
  }

  header("Location: " . $vnp_Url_full);
  exit;
}

// ====================================================
// ❌ Nếu không khớp cổng thanh toán
// ====================================================
http_response_code(400);
die("Phương thức thanh toán không hợp lệ!");
