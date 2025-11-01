<?php
require_once '../../../includes/db.php';
require_once __DIR__ . '/config.php';
error_reporting(E_ALL);
ini_set('display_errors', 1);

// === Luôn tạo file log (dù không có quyền ghi trong VSCode) ===
$logFile = __DIR__ . '/payos_webhook_log.txt';
$logEntry = "\n\n==== [Webhook call at " . date('Y-m-d H:i:s') . "] ====\n";
try {
    $fh = fopen($logFile, 'a');
    fwrite($fh, $logEntry);
    fclose($fh);
} catch (Throwable $e) {
    error_log("Webhook log error: " . $e->getMessage());
}

// === Đọc dữ liệu JSON từ PayOS ===
$raw = file_get_contents('php://input');
file_put_contents($logFile, "Raw data: $raw\n", FILE_APPEND);

$payload = json_decode($raw, true);
if (!$payload || !isset($payload['data'])) {
    http_response_code(400);
    file_put_contents($logFile, "❌ ERROR: Invalid or missing payload\n", FILE_APPEND);
    exit("Invalid payload");
}

$data = $payload['data'];
$signature = $payload['signature'] ?? '';

ksort($data);
$parts = [];
foreach ($data as $k => $v) {
    if (is_array($v)) $v = json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $parts[] = "$k=$v";
}
$signStr = implode('&', $parts);
$calc = hash_hmac('sha256', $signStr, $config['payos']['checksum_key']);

file_put_contents($logFile, "Signature check:\n- Received: $signature\n- Calculated: $calc\n", FILE_APPEND);

if (!hash_equals($calc, $signature)) {
    file_put_contents($logFile, "❌ ERROR: Signature mismatch!\n", FILE_APPEND);
    http_response_code(401);
    exit("Invalid signature");
}

// === Dữ liệu thanh toán ===
$orderCode = intval($data['orderCode'] ?? 0);
$amount = floatval($data['amount'] ?? 0);
$code = $data['code'] ?? '';
$reference = $data['reference'] ?? '';
$txnTime = $data['transactionDateTime'] ?? date('Y-m-d H:i:s');

file_put_contents($logFile, "Data parsed:\n- OrderCode: $orderCode\n- Amount: $amount\n- Code: $code\n", FILE_APPEND);

try {
    $conn->begin_transaction();

    $stmt = $conn->prepare("SELECT OrderID, TotalAmount FROM Orders WHERE OrderID=?");
    $stmt->bind_param("i", $orderCode);
    $stmt->execute();
    $order = $stmt->get_result()->fetch_assoc();

    if (!$order) throw new Exception("Order not found");
    if (floatval($order['TotalAmount']) != $amount) throw new Exception("Amount mismatch");

    if ($code === '00') {
        // ✅ Thành công
        $conn->query("UPDATE Payment SET PaymentStatus='PAID', PaymentDate='$txnTime', Reference='$reference', PaymentMethod='VietQR' WHERE OrderID=$orderCode");
        $conn->query("UPDATE Orders SET Status='Paid' WHERE OrderID=$orderCode");
        $conn->query("UPDATE Product p JOIN OrderDetail od ON p.ProductID = od.ProductID
                      SET p.Stock = GREATEST(p.Stock - od.Quantity, 0)
                      WHERE od.OrderID=$orderCode");

        $conn->commit();
        file_put_contents($logFile, "✅ Payment success & stock updated for OrderID=$orderCode\n", FILE_APPEND);
        http_response_code(200);
        echo "OK";
    } else {
        // ❌ Hủy hoặc lỗi
        $conn->query("UPDATE Payment SET PaymentStatus='CANCELLED', Reference='$reference', PaymentMethod='VietQR' WHERE OrderID=$orderCode");
        $conn->query("UPDATE Orders SET Status='Cancelled' WHERE OrderID=$orderCode");
        $conn->commit();

        file_put_contents($logFile, "❌ Payment cancelled (code=$code)\n", FILE_APPEND);
        http_response_code(200);
        echo "CANCEL";
    }

} catch (Exception $e) {
    $conn->rollback();
    file_put_contents($logFile, "❌ Exception: " . $e->getMessage() . "\n", FILE_APPEND);
    http_response_code(500);
    echo "ERROR: " . $e->getMessage();
}
?>
