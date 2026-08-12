<?php
session_start();
require_once "../includes/db.php";

$orderID = (int)($_GET['order'] ?? $_GET['orderCode'] ?? 0);
$sessionUserID = (int)($_SESSION['userid'] ?? 0);
$provider = strtolower(trim((string)($_GET['provider'] ?? $_GET['payment'] ?? 'vietqr')));
$provider = in_array($provider, ['vnpay', 'vietqr', 'koipay', 'free'], true) ? $provider : 'vietqr';
$methodLabel = $provider === 'vnpay' ? 'VNPay' : ($provider === 'koipay' ? 'KoiPay' : ($provider === 'free' ? 'Free' : 'VietQR'));

if ($orderID > 0) {
    try {
        $conn->begin_transaction();

        $stmt = $conn->prepare("SELECT OrderID, UserID, Status, PaymentStatus, TotalAmount FROM Orders WHERE OrderID = ? LIMIT 1");
        $stmt->bind_param("i", $orderID);
        $stmt->execute();
        $order = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        $canCancelOrder = $order && $sessionUserID > 0 && (int)$order['UserID'] === $sessionUserID;
        if ($canCancelOrder && strtoupper((string)$order['PaymentStatus']) !== 'PAID') {
            $oldStatus = (string)($order['Status'] ?? 'Pending');
            $userID = (int)$order['UserID'];
            $amount = (float)$order['TotalAmount'];

            $stmt = $conn->prepare("UPDATE Orders SET Status = 'Cancelled', PaymentStatus = 'CANCELLED', PaymentMethod = COALESCE(PaymentMethod, ?) WHERE OrderID = ? AND (PaymentStatus IS NULL OR PaymentStatus <> 'PAID')");
            $stmt->bind_param("si", $provider, $orderID);
            $stmt->execute();
            $stmt->close();

            $stmt = $conn->prepare("SELECT PaymentID FROM Payment WHERE OrderID = ? ORDER BY PaymentID DESC LIMIT 1");
            $stmt->bind_param("i", $orderID);
            $stmt->execute();
            $paymentRow = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if ($paymentRow) {
                $stmt = $conn->prepare("UPDATE Payment SET PaymentStatus = 'CANCELLED', PaymentMethod = ?, Provider = ?, PaymentDate = NOW() WHERE PaymentID = ?");
                $paymentID = (int)$paymentRow['PaymentID'];
                $stmt->bind_param("ssi", $methodLabel, $provider, $paymentID);
                $stmt->execute();
                $stmt->close();
            } else {
                $stmt = $conn->prepare("
                    INSERT INTO Payment (UserID, OrderID, Amount, PaymentDate, PaymentStatus, PaymentMethod, Provider)
                    VALUES (?, ?, ?, NOW(), 'CANCELLED', ?, ?)
                ");
                $stmt->bind_param("iidss", $userID, $orderID, $amount, $methodLabel, $provider);
                $stmt->execute();
                $stmt->close();
            }

            if ($oldStatus !== 'Cancelled') {
                $note = 'Khách hủy giao dịch thanh toán';
                $stmt = $conn->prepare("
                    INSERT INTO OrderStatusHistory (OrderID, OldStatus, NewStatus, Note, ChangedByUserID)
                    VALUES (?, ?, 'Cancelled', ?, ?)
                ");
                $stmt->bind_param("issi", $orderID, $oldStatus, $note, $userID);
                $stmt->execute();
                $stmt->close();
            }
        }

        $conn->commit();
    } catch (Throwable $e) {
        $conn->rollback();
    }
}

$query = [
    'status' => 'CANCELLED',
    'code' => 'CANCELLED',
];
if ($orderID > 0) {
    $query['orderCode'] = $orderID;
}

header('Location: /HeThongChamSocCaKoi/frontend/thanks.php?' . http_build_query($query));
exit;
