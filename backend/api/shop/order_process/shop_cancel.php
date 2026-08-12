<?php
require_once '../../../../includes/db.php';
require_once '../../../../includes/commerce_order_guards.php';
session_start();
require_once '../../../../includes/security/csrf.php';
header('Content-Type: application/json; charset=utf-8');
kcs_csrf_verify_request('commerce');

if (empty($_SESSION['userid']) || !in_array($_SESSION['role'] ?? '', ['Shop', 'Admin'], true)) {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'Không có quyền truy cập.'], JSON_UNESCAPED_UNICODE);
    exit;
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Phương thức không hợp lệ.'], JSON_UNESCAPED_UNICODE);
    exit;
}

$shopId = (int)$_SESSION['userid'];
$data = json_decode(file_get_contents('php://input'), true);
$orderId = (int)($data['order_id'] ?? 0);
$reason = trim((string)($data['reason'] ?? ''));

if ($orderId <= 0 || $reason === '') {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Thiếu mã đơn hoặc lý do hủy.'], JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    $conn->begin_transaction();

    $stmt = $conn->prepare("
        SELECT OrderID, Status, PaymentStatus, TotalAmount, UserID AS CustomerID
        FROM Orders
        WHERE OrderID = ?
        FOR UPDATE
    ");
    $stmt->bind_param('i', $orderId);
    $stmt->execute();
    $order = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$order || !in_array($order['Status'], ['Pending', 'Processing'], true)) {
        throw new RuntimeException('Không thể hủy đơn hàng này.');
    }

    if (($_SESSION['role'] ?? '') === 'Shop') {
        kcs_order_assert_shop_owns_entire_order($conn, $orderId, $shopId);
        $accessStmt = $conn->prepare("
            SELECT 1
            FROM OrderDetail od
            JOIN Product p ON p.ProductID = od.ProductID
            WHERE od.OrderID = ? AND p.ShopID = ?
            LIMIT 1
        ");
        $accessStmt->bind_param('ii', $orderId, $shopId);
        $accessStmt->execute();
        $hasAccess = (bool)$accessStmt->get_result()->fetch_row();
        $accessStmt->close();
        if (!$hasAccess) {
            throw new RuntimeException('Bạn không có quyền hủy đơn hàng này.');
        }
    }

    $wasPaid = ($order['PaymentStatus'] ?? '') === 'PAID';
    $amount = (float)$order['TotalAmount'];
    $customerId = (int)$order['CustomerID'];

    if ($wasPaid) {
        $restoreVariants = $conn->prepare("
            UPDATE ProductVariant pv
            JOIN OrderDetail od ON od.VariantID = pv.VariantID
            SET pv.Stock = pv.Stock + od.Quantity
            WHERE od.OrderID = ?
              AND od.VariantID IS NOT NULL
        ");
        $restoreVariants->bind_param('i', $orderId);
        $restoreVariants->execute();
        $restoreVariants->close();

        $restoreProducts = $conn->prepare("
            UPDATE Product p
            JOIN OrderDetail od ON od.ProductID = p.ProductID
            SET p.Stock = p.Stock + od.Quantity
            WHERE od.OrderID = ?
        ");
        $restoreProducts->bind_param('i', $orderId);
        $restoreProducts->execute();
        $restoreProducts->close();

        $refund = $conn->prepare("UPDATE Users SET AccountBalance = AccountBalance + ? WHERE UserID = ?");
        $refund->bind_param('di', $amount, $customerId);
        $refund->execute();
        $refund->close();

        $description = "Hoàn tiền do shop hủy đơn #{$orderId}";
        $transaction = $conn->prepare("
            INSERT INTO CustomerTransactions (UserID, OrderID, Type, Amount, Description)
            VALUES (?, ?, 'refund', ?, ?)
        ");
        $transaction->bind_param('iids', $customerId, $orderId, $amount, $description);
        $transaction->execute();
        $transaction->close();
    }

    $update = $conn->prepare("
        UPDATE Orders
        SET Status = 'Cancelled', PaymentStatus = 'CANCELLED'
        WHERE OrderID = ?
    ");
    $update->bind_param('i', $orderId);
    $update->execute();
    $update->close();

    $paymentStatusAfterCancel = $wasPaid ? 'REFUNDED' : 'CANCELLED';
    $payment = $conn->prepare("
        UPDATE Payment
        SET PaymentStatus = ?
        WHERE OrderID = ?
          AND (
              ? = 'REFUNDED'
              OR UPPER(PaymentStatus) <> 'PAID'
          )
    ");
    if ($payment) {
        $payment->bind_param('sis', $paymentStatusAfterCancel, $orderId, $paymentStatusAfterCancel);
        $payment->execute();
        $payment->close();
    }

    $note = "Shop hủy đơn: {$reason}";
    $history = $conn->prepare("
        INSERT INTO OrderStatusHistory (OrderID, OldStatus, NewStatus, Note, ChangedByUserID)
        VALUES (?, ?, 'Cancelled', ?, ?)
    ");
    $history->bind_param('issi', $orderId, $order['Status'], $note, $shopId);
    $history->execute();
    $history->close();

    $title = "Đơn #{$orderId} đã bị hủy";
    $message = $wasPaid
        ? "Shop đã hủy đơn #{$orderId}. Số tiền " . number_format($amount, 0, ',', '.') . " đ đã được hoàn vào ví."
        : "Shop đã hủy đơn #{$orderId}. Lý do: {$reason}";
    $link = "/HeThongChamSocCaKoi/frontend/customer/shopping/order_detail.php?id={$orderId}";
    $notification = $conn->prepare("
        INSERT INTO SystemNotifications (UserID, Type, Title, Message, Link, IsRead, CreatedAt)
        VALUES (?, 'warning', ?, ?, ?, 0, NOW())
    ");
    if ($notification) {
        $notification->bind_param('isss', $customerId, $title, $message, $link);
        $notification->execute();
        $notification->close();
    }

    $conn->commit();
    echo json_encode([
        'success' => true,
        'refunded' => $wasPaid,
        'amount' => $wasPaid ? $amount : 0,
        'payment_status' => $paymentStatusAfterCancel,
    ], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    $conn->rollback();
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
}
