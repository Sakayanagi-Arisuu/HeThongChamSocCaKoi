<?php
require_once '../../../../includes/db.php';
require_once '../../../../includes/commerce_order_guards.php';
require_once '../../../../includes/shop_wallet_helpers.php';
session_start();
require_once '../../../../includes/security/csrf.php';
header('Content-Type: application/json; charset=utf-8');
kcs_csrf_verify_request('commerce');

if (empty($_SESSION['userid']) || ($_SESSION['role'] ?? '') !== 'Shop') {
    echo json_encode(['success' => false, 'error' => 'Không có quyền truy cập.'], JSON_UNESCAPED_UNICODE);
    exit;
}

$shopId = (int)$_SESSION['userid'];
$data = json_decode(file_get_contents('php://input'), true) ?: [];
$orderId = (int)($data['order_id'] ?? 0);
$action = (string)($data['action'] ?? '');
$reply = trim((string)($data['reply'] ?? ''));

if ($orderId <= 0 || !in_array($action, ['refund', 'reject'], true)) {
    echo json_encode(['success' => false, 'error' => 'Dữ liệu không hợp lệ.'], JSON_UNESCAPED_UNICODE);
    exit;
}

function kcs_shop_dispute_notify(mysqli $conn, int $userId, string $type, string $title, string $message, string $link): void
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
        SELECT o.OrderID, o.Status, o.TotalAmount, o.UserID AS CustomerID
        FROM Orders o
        JOIN OrderDetail od ON o.OrderID = od.OrderID
        JOIN Product p ON od.ProductID = p.ProductID
        WHERE o.OrderID = ?
          AND p.ShopID = ?
          AND o.Status = 'Dispute'
        LIMIT 1
        FOR UPDATE
    ");
    $stmt->bind_param('ii', $orderId, $shopId);
    $stmt->execute();
    $order = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$order) {
        throw new RuntimeException('Đơn hàng không tồn tại hoặc trạng thái đã thay đổi.');
    }

    kcs_order_assert_shop_owns_entire_order($conn, $orderId, $shopId);

    $totalAmount = (float)$order['TotalAmount'];
    $customerId = (int)$order['CustomerID'];
    $customerLink = "/HeThongChamSocCaKoi/frontend/customer/shopping/order_detail.php?id={$orderId}";
    $adminLink = "/HeThongChamSocCaKoi/frontend/admin/disputes.php";

    if ($action === 'refund') {
        $upd = $conn->prepare("UPDATE Orders SET Status = 'Refunded' WHERE OrderID = ? AND Status = 'Dispute'");
        $upd->bind_param('i', $orderId);
        $upd->execute();
        if ($upd->affected_rows === 0) {
            throw new RuntimeException('Trạng thái đơn đã thay đổi. Vui lòng tải lại.');
        }
        $upd->close();

        $stmtRefundCus = $conn->prepare("UPDATE Users SET AccountBalance = AccountBalance + ? WHERE UserID = ?");
        $stmtRefundCus->bind_param('di', $totalAmount, $customerId);
        $stmtRefundCus->execute();
        $stmtRefundCus->close();

        $descCus = "Hoàn tiền đơn #{$orderId} (Shop chấp nhận khiếu nại)";
        $logCus = $conn->prepare("
            INSERT INTO CustomerTransactions (UserID, OrderID, Type, Amount, Description)
            VALUES (?, ?, 'refund', ?, ?)
        ");
        $logCus->bind_param('iids', $customerId, $orderId, $totalAmount, $descCus);
        $logCus->execute();
        $logCus->close();

        $penaltyAmount = round($totalAmount * 0.02, 2);
        $penaltyBreakdown = kcs_shop_apply_seller_liability(
            $conn,
            $shopId,
            $orderId,
            $penaltyAmount,
            "Phạt thua khiếu nại đơn #{$orderId} (shop chấp nhận hoàn tiền)"
        );

        $note = 'Shop chấp nhận hoàn tiền. Lời nhắn: ' . ($reply !== '' ? $reply : '[Không có]');
        $hist = $conn->prepare("
            INSERT INTO OrderStatusHistory (OrderID, OldStatus, NewStatus, Note, ChangedByUserID)
            VALUES (?, 'Dispute', 'Refunded', ?, ?)
        ");
        $hist->bind_param('isi', $orderId, $note, $shopId);
        $hist->execute();
        $hist->close();

        $msg = 'Đã hoàn tiền cho khách. Phí phạt: ' . number_format($penaltyAmount, 0, ',', '.') . ' đ.';
        if ($penaltyBreakdown['reserve_debit'] > 0) {
            $msg .= ' Một phần phí được trừ từ quỹ bảo đảm và sẽ được bù bằng doanh thu sau.';
        }
        if (($penaltyBreakdown['uncovered_liability'] ?? 0) > 0) {
            $msg .= ' Phần thiếu sẽ được ghi nhận và khấu trừ từ doanh thu mới trước khi shop có thể rút.';
        }
    } else {
        $upd = $conn->prepare("UPDATE Orders SET Status = 'AdminReview' WHERE OrderID = ? AND Status = 'Dispute'");
        $upd->bind_param('i', $orderId);
        $upd->execute();
        if ($upd->affected_rows === 0) {
            throw new RuntimeException('Trạng thái đơn đã thay đổi.');
        }
        $upd->close();

        $note = 'Shop từ chối khiếu nại: ' . ($reply !== '' ? $reply : '[Không có]');
        $hist = $conn->prepare("
            INSERT INTO OrderStatusHistory (OrderID, OldStatus, NewStatus, Note, ChangedByUserID)
            VALUES (?, 'Dispute', 'AdminReview', ?, ?)
        ");
        $hist->bind_param('isi', $orderId, $note, $shopId);
        $hist->execute();
        $hist->close();

        $msg = 'Đã chuyển khiếu nại lên Admin xử lý.';
    }

    if ($action === 'refund') {
        kcs_shop_dispute_notify(
            $conn,
            $customerId,
            'success',
            "Khiếu nại đơn #{$orderId} đã được hoàn tiền",
            "Shop đã chấp nhận khiếu nại. Số tiền " . number_format($totalAmount, 0, ',', '.') . " đ đã được hoàn vào ví KoiPay của bạn.",
            $customerLink
        );
    } else {
        kcs_shop_dispute_notify(
            $conn,
            $customerId,
            'info',
            "Khiếu nại đơn #{$orderId} đang chờ Admin xử lý",
            "Shop đã phản hồi và chuyển khiếu nại lên KoiCareS. Admin sẽ xem xét bằng chứng và đưa ra phán quyết cuối.",
            $customerLink
        );

        $adminRes = $conn->query("SELECT UserID FROM Users WHERE Role = 'Admin'");
        if ($adminRes) {
            while ($adminRow = $adminRes->fetch_assoc()) {
                kcs_shop_dispute_notify(
                    $conn,
                    (int)$adminRow['UserID'],
                    'warning',
                    "Đơn #{$orderId} cần Admin phán quyết",
                    "Shop đã từ chối khiếu nại và chuyển hồ sơ lên Admin xử lý.",
                    $adminLink
                );
            }
        }
    }

    $conn->commit();
    echo json_encode(['success' => true, 'message' => $msg], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    $conn->rollback();
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
}
