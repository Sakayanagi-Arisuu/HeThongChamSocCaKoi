<?php
require_once '../../../includes/db.php';
require_once '../utils/fee_calculator.php';
require_once '../../../includes/commerce_order_guards.php';
require_once '../../../includes/shop_wallet_helpers.php';
session_start();
require_once '../../../includes/security/csrf.php';
header('Content-Type: application/json; charset=utf-8');
kcs_csrf_verify_request('commerce');

if (empty($_SESSION['userid']) || ($_SESSION['role'] ?? '') !== 'Admin') {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'Unauthorized']);
    exit;
}

$adminId = (int)$_SESSION['userid'];
$data = json_decode(file_get_contents('php://input'), true) ?: [];
$orderId = isset($data['order_id']) ? (int)$data['order_id'] : 0;
$verdict = trim((string)($data['verdict'] ?? ''));
$reason = trim((string)($data['reason'] ?? ''));

if ($orderId <= 0 || !in_array($verdict, ['shop_win', 'customer_win'], true)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Du lieu khong hop le.']);
    exit;
}

function adminDisputeNotify(mysqli $conn, int $userId, string $type, string $title, string $message, string $link): void
{
    $stmt = $conn->prepare("
        INSERT INTO SystemNotifications (UserID, Type, Title, Message, Link, IsRead, CreatedAt)
        VALUES (?, ?, ?, ?, ?, 0, NOW())
    ");
    if (!$stmt) {
        return;
    }
    $stmt->bind_param('issss', $userId, $type, $title, $message, $link);
    $stmt->execute();
    $stmt->close();
}

try {
    $conn->begin_transaction();

    $stmt = $conn->prepare("
        SELECT
            o.OrderID,
            o.TotalAmount,
            o.Status,
            o.UserID AS CustomerID,
            p.ShopID
        FROM Orders o
        JOIN OrderDetail od ON od.OrderID = o.OrderID
        JOIN Product p ON p.ProductID = od.ProductID
        WHERE o.OrderID = ?
          AND o.Status = 'AdminReview'
        LIMIT 1
        FOR UPDATE
    ");
    $stmt->bind_param('i', $orderId);
    $stmt->execute();
    $order = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$order) {
        throw new Exception('Don hang khong o trang thai cho Admin xu ly.');
    }
    kcs_order_require_single_shop($conn, $orderId);

    $shopId = (int)$order['ShopID'];
    $customerId = (int)$order['CustomerID'];
    $totalAmount = (float)$order['TotalAmount'];
    $orderLinkCustomer = "/HeThongChamSocCaKoi/frontend/customer/shopping/order_detail.php?id={$orderId}";
    $orderLinkShop = "/HeThongChamSocCaKoi/frontend/shop/order_detail.php?id={$orderId}";

    if ($verdict === 'shop_win') {
        $platformFee = calculatePlatformFee($totalAmount);
        $netEarnings = $totalAmount - $platformFee;

        $updateOrder = $conn->prepare("
            UPDATE Orders
            SET Status = 'Completed',
                CompletedAt = NOW(),
                PlatformFee = ?,
                NetEarnings = ?
            WHERE OrderID = ?
        ");
        $updateOrder->bind_param('ddi', $platformFee, $netEarnings, $orderId);
        $updateOrder->execute();
        $updateOrder->close();

        kcs_shop_credit_order_revenue(
            $conn,
            $shopId,
            $orderId,
            $totalAmount,
            $platformFee,
            $netEarnings,
            "Doanh thu don #{$orderId} (Admin phan quyet shop thang)",
            "Phi san don #{$orderId}"
        );

        $newStatus = 'Completed';
        $note = "Admin phan quyet: Shop thang. Ly do: " . ($reason !== '' ? $reason : 'Khong ghi ro.');

        adminDisputeNotify(
            $conn,
            $shopId,
            'success',
            "Shop thang khieu nai don #{$orderId}",
            "Admin da phan quyet shop thang. Don #{$orderId} duoc hoan thanh va ghi nhan doanh thu.",
            $orderLinkShop
        );
        adminDisputeNotify(
            $conn,
            $customerId,
            'info',
            "Ket qua khieu nai don #{$orderId}",
            "Admin da phan quyet shop thang cho don #{$orderId}. Vui long xem chi tiet don hang.",
            $orderLinkCustomer
        );
    } else {
        $updateOrder = $conn->prepare("
            UPDATE Orders
            SET Status = 'Refunded',
                CompletedAt = NOW()
            WHERE OrderID = ?
        ");
        $updateOrder->bind_param('i', $orderId);
        $updateOrder->execute();
        $updateOrder->close();

        $refundStmt = $conn->prepare("UPDATE Users SET AccountBalance = AccountBalance + ? WHERE UserID = ?");
        $refundStmt->bind_param('di', $totalAmount, $customerId);
        $refundStmt->execute();
        $refundStmt->close();

        $refundDesc = "Hoan tien don #{$orderId} (Admin phan quyet khach thang)";
        $customerLog = $conn->prepare("
            INSERT INTO CustomerTransactions (UserID, OrderID, Type, Amount, Description)
            VALUES (?, ?, 'refund', ?, ?)
        ");
        if ($customerLog) {
            $customerLog->bind_param('iids', $customerId, $orderId, $totalAmount, $refundDesc);
            $customerLog->execute();
            $customerLog->close();
        }

        $penaltyAmount = round($totalAmount * 0.02, 2);
        kcs_shop_apply_seller_liability(
            $conn,
            $shopId,
            $orderId,
            $penaltyAmount,
            "Phat thua khieu nai don #{$orderId}"
        );

        $newStatus = 'Refunded';
        $note = "Admin phan quyet: Khach thang. Hoan tien " . number_format($totalAmount, 0, '.', ',') . "d. Shop bi phat " . number_format($penaltyAmount, 0, '.', ',') . "d. Ly do: " . ($reason !== '' ? $reason : 'Khong ghi ro.');

        adminDisputeNotify(
            $conn,
            $customerId,
            'success',
            "Khieu nai don #{$orderId} duoc chap nhan",
            "Admin da phan quyet khach thang. So tien don #{$orderId} da duoc hoan ve vi cua ban.",
            $orderLinkCustomer
        );
        adminDisputeNotify(
            $conn,
            $shopId,
            'warning',
            "Shop thua khieu nai don #{$orderId}",
            "Admin da phan quyet khach thang cho don #{$orderId}. He thong da ghi nhan phi phat khieu nai.",
            $orderLinkShop
        );
    }

    $historyStmt = $conn->prepare("
        INSERT INTO OrderStatusHistory (OrderID, OldStatus, NewStatus, Note, ChangedByUserID)
        VALUES (?, 'AdminReview', ?, ?, ?)
    ");
    $historyStmt->bind_param('issi', $orderId, $newStatus, $note, $adminId);
    $historyStmt->execute();
    $historyStmt->close();

    $conn->commit();
    echo json_encode(['success' => true, 'message' => 'Da xu ly xong tranh chap.']);
} catch (Throwable $e) {
    $conn->rollback();
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
?>
