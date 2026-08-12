<?php
require_once '../../../includes/db.php';
session_start();
header('Content-Type: application/json; charset=utf-8');

if (empty($_SESSION['userid']) || ($_SESSION['role'] ?? '') !== 'Admin') {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'Khong co quyen truy cap.']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Vui long dung thao tac POST de huy don qua han.']);
    exit;
}

$adminId = (int)$_SESSION['userid'];
$hoursThreshold = 24;
$cutoff = (new DateTimeImmutable("-{$hoursThreshold} hours"))->format('Y-m-d H:i:s');
$candidateStatuses = ['Pending', 'Paid'];
$candidatePaymentStatuses = ['PENDING', 'FAILED'];

try {
    $candidateStmt = $conn->prepare("
        SELECT OrderID
        FROM Orders
        WHERE Status IN ('Pending', 'Paid')
          AND PaymentStatus IN ('PENDING', 'FAILED')
          AND OrderDate < ?
        ORDER BY OrderID ASC
    ");
    $candidateStmt->bind_param('s', $cutoff);
    $candidateStmt->execute();
    $candidateResult = $candidateStmt->get_result();

    $orderIds = [];
    while ($row = $candidateResult->fetch_assoc()) {
        $orderIds[] = (int)$row['OrderID'];
    }
    $candidateStmt->close();

    $processed = [];
    $skipped = [];
    $errors = [];

    foreach ($orderIds as $orderId) {
        $conn->begin_transaction();

        try {
            $orderStmt = $conn->prepare("
                SELECT OrderID, UserID, Status, PaymentStatus, ShippingNote
                FROM Orders
                WHERE OrderID = ?
                  AND Status IN ('Pending', 'Paid')
                  AND PaymentStatus IN ('PENDING', 'FAILED')
                  AND OrderDate < ?
                FOR UPDATE
            ");
            $orderStmt->bind_param('is', $orderId, $cutoff);
            $orderStmt->execute();
            $order = $orderStmt->get_result()->fetch_assoc();
            $orderStmt->close();

            if (!$order) {
                $conn->rollback();
                $skipped[] = "Don #{$orderId}: khong con du dieu kien huy.";
                continue;
            }

            $oldStatus = $order['Status'];
            $oldPaymentStatus = $order['PaymentStatus'];
            $noteSuffix = "[He thong huy don chua thanh toan qua {$hoursThreshold} gio]";
            $shippingNote = trim((string)($order['ShippingNote'] ?? ''));
            $shippingNote = trim($shippingNote . ' ' . $noteSuffix);

            $updateOrder = $conn->prepare("
                UPDATE Orders
                SET Status = 'Cancelled',
                    PaymentStatus = 'CANCELLED',
                    ShippingNote = ?
                WHERE OrderID = ?
            ");
            $updateOrder->bind_param('si', $shippingNote, $orderId);
            $updateOrder->execute();
            $updateOrder->close();

            $updatePayment = $conn->prepare("
                UPDATE Payment
                SET PaymentStatus = 'CANCELLED'
                WHERE OrderID = ?
                  AND UPPER(PaymentStatus) IN ('PENDING', 'FAILED', 'CANCELLED', 'CANCELED')
            ");
            if ($updatePayment) {
                $updatePayment->bind_param('i', $orderId);
                $updatePayment->execute();
                $updatePayment->close();
            }

            $historyNote = "Tu dong huy don chua thanh toan qua {$hoursThreshold} gio. PaymentStatus cu: {$oldPaymentStatus}.";
            $historyStmt = $conn->prepare("
                INSERT INTO OrderStatusHistory (OrderID, OldStatus, NewStatus, Note, ChangedByUserID)
                VALUES (?, ?, 'Cancelled', ?, ?)
            ");
            $historyStmt->bind_param('issi', $orderId, $oldStatus, $historyNote, $adminId);
            $historyStmt->execute();
            $historyStmt->close();

            $notiStmt = $conn->prepare("
                INSERT INTO SystemNotifications (UserID, Type, Title, Message, Link, IsRead, CreatedAt)
                VALUES (?, 'warning', ?, ?, ?, 0, NOW())
            ");
            if ($notiStmt) {
                $customerId = (int)$order['UserID'];
                $title = "Don hang #{$orderId} da bi huy";
                $message = "Don hang #{$orderId} da bi huy vi chua thanh toan trong {$hoursThreshold} gio.";
                $link = "/HeThongChamSocCaKoi/frontend/customer/shopping/order_detail.php?id={$orderId}";
                $notiStmt->bind_param('isss', $customerId, $title, $message, $link);
                $notiStmt->execute();
                $notiStmt->close();
            }

            $conn->commit();
            $processed[] = [
                'order_id' => $orderId,
                'old_status' => $oldStatus,
                'old_payment_status' => $oldPaymentStatus,
            ];
        } catch (Throwable $e) {
            $conn->rollback();
            $errors[] = "Don #{$orderId}: " . $e->getMessage();
        }
    }

    echo json_encode([
        'success' => true,
        'message' => 'Da xu ly ' . count($processed) . ' don chua thanh toan qua han.',
        'cutoff' => $cutoff,
        'policy' => [
            'hours_threshold' => $hoursThreshold,
            'statuses' => $candidateStatuses,
            'payment_statuses' => $candidatePaymentStatuses,
            'note' => 'Khong huy don da thanh toan hoac don dang xu ly hop le.',
        ],
        'processed_count' => count($processed),
        'processed' => $processed,
        'skipped' => $skipped,
        'errors' => $errors,
    ]);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
?>
