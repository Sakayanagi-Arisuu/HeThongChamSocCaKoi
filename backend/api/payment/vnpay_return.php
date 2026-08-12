<?php
require_once("config.php");
require_once("../../../includes/db.php");

error_reporting(E_ALL);
ini_set('display_errors', '0');

function parseVnpayOrderId($txnRef): int
{
    $txnRef = (string)$txnRef;
    if (preg_match('/^\d+/', $txnRef, $matches)) {
        return (int)$matches[0];
    }
    return 0;
}

function redirectPaymentResult(int $orderID, string $status, string $code): void
{
    $query = [
        'status' => $status,
        'code' => $code,
    ];
    if ($orderID > 0) {
        $query['orderCode'] = $orderID;
    }

    header('Location: /HeThongChamSocCaKoi/frontend/thanks.php?' . http_build_query($query));
    exit;
}

$orderID = parseVnpayOrderId($_GET['vnp_TxnRef'] ?? 0);

if (empty($config['vnpay']['configured'])) {
    error_log('VNPay return blocked: missing payment gateway configuration.');
    redirectPaymentResult($orderID, 'FAILED', 'CONFIG');
}

if (!isset($_GET['vnp_ResponseCode'])) {
    redirectPaymentResult($orderID, 'FAILED', 'NO_RESPONSE');
}

$responseCode = (string)$_GET['vnp_ResponseCode'];
$secureHash = $_GET['vnp_SecureHash'] ?? '';

$inputData = [];
foreach ($_GET as $key => $value) {
    if (substr($key, 0, 4) === "vnp_") {
        $inputData[$key] = $value;
    }
}
unset($inputData['vnp_SecureHash'], $inputData['vnp_SecureHashType']);
ksort($inputData);

$hashData = '';
foreach ($inputData as $key => $value) {
    $hashData .= $key . '=' . $value . '&';
}
$hashData = rtrim($hashData, '&');
$verifiedHash = hash_hmac('sha512', $hashData, $vnp_HashSecret);

if (!hash_equals($verifiedHash, (string)$secureHash)) {
    redirectPaymentResult($orderID, 'FAILED', 'VERIFY');
}

$amount = (float)(($_GET['vnp_Amount'] ?? 0) / 100);
$bank = $_GET['vnp_BankCode'] ?? '';
$txnId = $_GET['vnp_TransactionNo'] ?? '';
$timePay = date('Y-m-d H:i:s');

try {
    $conn->begin_transaction();

    $stmt = $conn->prepare("SELECT OrderID, UserID, TotalAmount, Status, PaymentStatus FROM Orders WHERE OrderID = ? LIMIT 1 FOR UPDATE");
    $stmt->bind_param("i", $orderID);
    $stmt->execute();
    $order = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$order) {
        throw new Exception("ORDER_NOT_FOUND");
    }
    if (abs((float)$order['TotalAmount'] - $amount) > 0.5) {
        throw new Exception("AMOUNT_MISMATCH");
    }

    $orderUserID = (int)$order['UserID'];
    $oldStatus = (string)($order['Status'] ?? 'Pending');
    $oldPaymentStatus = strtoupper((string)($order['PaymentStatus'] ?? 'PENDING'));

    $stmt = $conn->prepare("SELECT PaymentID FROM Payment WHERE OrderID = ? ORDER BY PaymentID DESC LIMIT 1");
    $stmt->bind_param("i", $orderID);
    $stmt->execute();
    $existingPayment = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($responseCode === "00") {
        if ($existingPayment) {
            $paymentID = (int)$existingPayment['PaymentID'];
            $stmt = $conn->prepare("
                UPDATE Payment
                SET PaymentStatus = 'PAID',
                    PaymentDate = ?,
                    PaidAt = ?,
                    Reference = ?,
                    GatewayTxnId = ?,
                    PaymentMethod = 'VNPay',
                    Provider = 'vnpay',
                    Bank = ?,
                    SignatureVerified = 1
                WHERE PaymentID = ?
            ");
            $stmt->bind_param("sssssi", $timePay, $timePay, $txnId, $txnId, $bank, $paymentID);
            $stmt->execute();
            $stmt->close();
        } else {
            $stmt = $conn->prepare("
                INSERT INTO Payment
                    (UserID, OrderID, Amount, PaymentDate, PaidAt, PaymentStatus, PaymentMethod, Provider, Reference, GatewayTxnId, Bank, SignatureVerified)
                VALUES
                    (?, ?, ?, ?, ?, 'PAID', 'VNPay', 'vnpay', ?, ?, ?, 1)
            ");
            $stmt->bind_param("iidsssss", $orderUserID, $orderID, $amount, $timePay, $timePay, $txnId, $txnId, $bank);
            $stmt->execute();
            $stmt->close();
        }

        if ($oldPaymentStatus === 'PAID') {
            $conn->commit();
            redirectPaymentResult($orderID, 'PAID', '00');
        }

        $stmt = $conn->prepare("UPDATE Orders SET Status = 'Processing', PaymentStatus = 'PAID', PaymentMethod = 'vnpay' WHERE OrderID = ?");
        $stmt->bind_param("i", $orderID);
        $stmt->execute();
        $stmt->close();

        $stmt = $conn->prepare("
            UPDATE ProductVariant pv
            JOIN OrderDetail od ON pv.VariantID = od.VariantID
            SET pv.Stock = GREATEST(pv.Stock - od.Quantity, 0)
            WHERE od.OrderID = ? AND od.VariantID IS NOT NULL
        ");
        $stmt->bind_param("i", $orderID);
        $stmt->execute();
        $stmt->close();

        $stmt = $conn->prepare("
            UPDATE Product p
            JOIN OrderDetail od ON p.ProductID = od.ProductID
            SET p.Stock = GREATEST(p.Stock - od.Quantity, 0)
            WHERE od.OrderID = ?
        ");
        $stmt->bind_param("i", $orderID);
        $stmt->execute();
        $stmt->close();

        $stmt = $conn->prepare("
            DELETE c
            FROM Cart c
            INNER JOIN OrderDetail od
                ON od.ProductID = c.ProductID
               AND od.VariantID <=> c.VariantID
            WHERE c.UserID = ? AND od.OrderID = ?
        ");
        $stmt->bind_param("ii", $orderUserID, $orderID);
        $stmt->execute();
        $stmt->close();

        if ($oldStatus !== 'Processing') {
            $note = 'Thanh toán VNPay thành công';
            $stmt = $conn->prepare("
                INSERT INTO OrderStatusHistory (OrderID, OldStatus, NewStatus, Note, ChangedByUserID)
                VALUES (?, ?, 'Processing', ?, ?)
            ");
            $stmt->bind_param("issi", $orderID, $oldStatus, $note, $orderUserID);
            $stmt->execute();
            $stmt->close();
        }

        $conn->commit();
        redirectPaymentResult($orderID, 'PAID', '00');
    }

    $failurePaymentStatus = ($responseCode === '24') ? 'CANCELLED' : 'FAILED';
    $failureResultStatus = ($responseCode === '24') ? 'CANCELLED' : 'FAILED';
    $failureNote = ($responseCode === '24') ? 'Thanh toan VNPay bi huy boi khach hang' : 'Thanh toan VNPay that bai';

    if ($oldPaymentStatus === 'PAID') {
        $conn->commit();
        redirectPaymentResult($orderID, 'PAID', '00');
    }

    if ($existingPayment) {
        $paymentID = (int)$existingPayment['PaymentID'];
        $stmt = $conn->prepare("
            UPDATE Payment
            SET PaymentStatus = ?,
                PaymentDate = ?,
                Reference = ?,
                GatewayTxnId = ?,
                PaymentMethod = 'VNPay',
                Provider = 'vnpay',
                Bank = ?,
                SignatureVerified = 1
            WHERE PaymentID = ?
        ");
        $stmt->bind_param("sssssi", $failurePaymentStatus, $timePay, $txnId, $txnId, $bank, $paymentID);
        $stmt->execute();
        $stmt->close();
    } else {
        $stmt = $conn->prepare("
            INSERT INTO Payment
                (UserID, OrderID, Amount, PaymentDate, PaymentStatus, PaymentMethod, Provider, Reference, GatewayTxnId, Bank, SignatureVerified)
            VALUES
                (?, ?, ?, ?, ?, 'VNPay', 'vnpay', ?, ?, ?, 1)
        ");
        $stmt->bind_param("iidsssss", $orderUserID, $orderID, $amount, $timePay, $failurePaymentStatus, $txnId, $txnId, $bank);
        $stmt->execute();
        $stmt->close();
    }

    $stmt = $conn->prepare("UPDATE Orders SET Status = 'Cancelled', PaymentStatus = ?, PaymentMethod = 'vnpay' WHERE OrderID = ?");
    $stmt->bind_param("si", $failurePaymentStatus, $orderID);
    $stmt->execute();
    $stmt->close();

    if ($oldStatus !== 'Cancelled') {
        $note = $failureNote;
        $stmt = $conn->prepare("
            INSERT INTO OrderStatusHistory (OrderID, OldStatus, NewStatus, Note, ChangedByUserID)
            VALUES (?, ?, 'Cancelled', ?, ?)
        ");
        $stmt->bind_param("issi", $orderID, $oldStatus, $note, $orderUserID);
        $stmt->execute();
        $stmt->close();
    }

    $conn->commit();
    redirectPaymentResult($orderID, $failureResultStatus, $responseCode);
} catch (Throwable $e) {
    $conn->rollback();
    redirectPaymentResult($orderID, 'FAILED', 'PROCESSING_ERROR');
}
