<?php
require_once("config.php");

if (isset($_GET['vnp_ResponseCode'])) {
    $responseCode = $_GET['vnp_ResponseCode'];
    $secureHash = $_GET['vnp_SecureHash'];

    // Xác minh lại chữ ký phản hồi (để đảm bảo dữ liệu VNPay gửi về không bị sửa)
    $inputData = array();
    foreach ($_GET as $key => $value) {
        if (substr($key, 0, 4) == "vnp_") {
            $inputData[$key] = $value;
        }
    }
    unset($inputData['vnp_SecureHash']);
    ksort($inputData);
    $hashData = urldecode(http_build_query($inputData, '', '&'));
    $verifiedHash = hash_hmac('sha512', $hashData, $vnp_HashSecret);

    echo "<h2 style='text-align:center;margin-top:50px;'>";

    if ($verifiedHash !== $secureHash) {
        echo "❌ Lỗi xác thực chữ ký! Dữ liệu có thể đã bị thay đổi.";
    } elseif ($responseCode == "00") {
        echo "✅ Thanh toán thành công!<br>Cảm ơn bạn đã mua hàng tại Koi Care System.";
    } else {
        echo "❌ Thanh toán thất bại!<br>Mã lỗi: " . $responseCode;
    }

    echo "</h2>";
} else {
    echo "<h3 style='color:red;text-align:center;'>Không nhận được phản hồi từ VNPay!</h3>";
}
?>
