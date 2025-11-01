<?php
require_once("config.php");
error_reporting(E_ALL);
ini_set('display_errors', 1);

// ==== DỮ LIỆU THANH TOÁN ====
$vnp_TxnRef = rand(10000, 99999);
$vnp_OrderInfo = "Thanh toan don hang KoiCareSystem";
$vnp_OrderType = "billpayment";
$vnp_Amount = isset($_GET['amount']) ? $_GET['amount'] * 100 : 1000000;
$vnp_Locale = "vn";
$vnp_BankCode = ""; // để trống => chọn ngân hàng sau
$vnp_IpAddr = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
$vnp_ExpireDate = date('YmdHis', strtotime('+15 minutes'));

$inputData = array(
    "vnp_Version"    => "2.1.0",
    "vnp_Command"    => "pay",
    "vnp_TmnCode"    => $vnp_TmnCode,
    "vnp_Amount"     => $vnp_Amount,
    "vnp_CurrCode"   => "VND",
    "vnp_TxnRef"     => $vnp_TxnRef,
    "vnp_OrderInfo"  => $vnp_OrderInfo,
    "vnp_OrderType"  => $vnp_OrderType,
    "vnp_Locale"     => $vnp_Locale,
    "vnp_IpAddr"     => $vnp_IpAddr,
    "vnp_CreateDate" => date('YmdHis'),
    "vnp_ExpireDate" => $vnp_ExpireDate,
    "vnp_ReturnUrl"  => $vnp_Returnurl
);

if (!empty($vnp_BankCode)) {
    $inputData['vnp_BankCode'] = $vnp_BankCode;
}

// ==== SẮP XẾP & HASH ====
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

$vnp_Url = $vnp_Url . "?" . $query;
$vnpSecureHash = hash_hmac('sha512', $hashdata, $vnp_HashSecret);
$vnp_Url .= 'vnp_SecureHash=' . $vnpSecureHash;

// ==== DEBUG ====
// echo "<pre>";
// echo "=== HASHDATA ===\n" . $hashdata . "\n\n";
// echo "=== SecureHash ===\n" . $vnpSecureHash . "\n\n";
// echo "=== URL ===\n" . $vnp_Url . "\n\n";
// echo "</pre>";

// ==== REDIRECT (bật dòng này sau khi test) ====
header('Location: ' . $vnp_Url);
// exit;
?>
