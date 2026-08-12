<?php
require_once '../../../../includes/db.php';
require_once '../../../../includes/commerce_order_guards.php';
require_once '../../utils/fee_calculator.php';
require_once '../../../../includes/shop_wallet_helpers.php';
session_start();
require_once '../../../../includes/security/csrf.php';
header('Content-Type: application/json; charset=utf-8');
kcs_csrf_verify_request('commerce');

function receipt_response(array $payload, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

if (empty($_SESSION['userid'])) {
    receipt_response(['success' => false, 'error' => 'Chưa đăng nhập.'], 401);
}

$userId = (int)$_SESSION['userid'];
$data = json_decode(file_get_contents('php://input'), true) ?: [];
$orderId = (int)($data['order_id'] ?? 0);

if ($orderId <= 0) {
    receipt_response(['success' => false, 'error' => 'Thiếu mã đơn hàng.'], 400);
}

try {
    $conn->begin_transaction();

    $stmt = $conn->prepare("
        SELECT UserID, TotalAmount, Status, PlatformVoucherAmount
        FROM Orders
        WHERE OrderID = ?
        LIMIT 1
        FOR UPDATE
    ");
    $stmt->bind_param('i', $orderId);
    $stmt->execute();
    $order = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$order || (int)$order['UserID'] !== $userId) {
        throw new RuntimeException('Bạn không có quyền xác nhận đơn hàng này.');
    }
    if (($order['Status'] ?? '') !== 'Delivered') {
        throw new RuntimeException('Đơn hàng chưa ở trạng thái đã giao nên chưa thể xác nhận nhận hàng.');
    }

    kcs_order_require_single_shop($conn, $orderId);

    $shopQuery = $conn->prepare("
        SELECT p.ShopID
        FROM OrderDetail od
        JOIN Product p ON od.ProductID = p.ProductID
        WHERE od.OrderID = ?
        LIMIT 1
    ");
    $shopQuery->bind_param('i', $orderId);
    $shopQuery->execute();
    $shopRes = $shopQuery->get_result()->fetch_assoc();
    $shopQuery->close();

    $shopId = (int)($shopRes['ShopID'] ?? 0);
    if ($shopId <= 0) {
        throw new RuntimeException('Không tìm thấy shop của đơn hàng.');
    }

    $totalAmount = (float)$order['TotalAmount'];
    $platformVoucher = (float)($order['PlatformVoucherAmount'] ?? 0);
    $realRevenue = $totalAmount + $platformVoucher;
    $platformFee = calculatePlatformFee($realRevenue);
    $netEarnings = max(0, $realRevenue - $platformFee);

    $upd = $conn->prepare("
        UPDATE Orders
        SET Status = 'Completed',
            CompletedAt = NOW(),
            PlatformFee = ?,
            NetEarnings = ?
        WHERE OrderID = ? AND Status = 'Delivered'
    ");
    $upd->bind_param('ddi', $platformFee, $netEarnings, $orderId);
    $upd->execute();
    if ($upd->affected_rows === 0) {
        throw new RuntimeException('Trạng thái đơn hàng đã thay đổi.');
    }
    $upd->close();

    $walletCredit = kcs_shop_credit_order_revenue(
        $conn,
        $shopId,
        $orderId,
        $realRevenue,
        $platformFee,
        $netEarnings,
        "Doanh thu đơn #{$orderId}",
        "Phí sàn đơn #{$orderId}"
    );

    $note = 'Khách xác nhận đã nhận hàng.';
    $hist = $conn->prepare("
        INSERT INTO OrderStatusHistory (OrderID, OldStatus, NewStatus, Note, ChangedByUserID)
        VALUES (?, 'Delivered', 'Completed', ?, ?)
    ");
    $hist->bind_param('isi', $orderId, $note, $userId);
    $hist->execute();
    $hist->close();

    $eventType = 'customer';
    $statusCode = 'completed';
    $title = 'Khách đã xác nhận nhận hàng';
    if (($walletCredit['debt_clear'] ?? 0) > 0) {
        $description = 'Đơn hàng đã hoàn tất. Một phần doanh thu được dùng để khấu trừ công nợ trước khi ghi nhận vào ví shop.';
    } elseif ($walletCredit['reserve_top_up'] > 0) {
        $description = 'Đơn hàng đã hoàn tất. Một phần doanh thu được bù vào quỹ bảo đảm trước khi cộng số dư khả dụng cho shop.';
    } else {
        $description = 'Đơn hàng đã hoàn tất, doanh thu được ghi nhận cho shop.';
    }
    $eventTime = date('Y-m-d H:i:s');
    $track = $conn->prepare("
        INSERT INTO OrderTrackingEvent (OrderID, EventType, StatusCode, Title, Description, EventTime, CreatedByUserID)
        VALUES (?, ?, ?, ?, ?, ?, ?)
    ");
    $track->bind_param('isssssi', $orderId, $eventType, $statusCode, $title, $description, $eventTime, $userId);
    $track->execute();
    $track->close();

    $reviewUrl = '/HeThongChamSocCaKoi/frontend/customer/shopping/review_order.php?order_id=' . $orderId;
    $notiStmt = $conn->prepare("
        INSERT INTO SystemNotifications (UserID, Type, Title, Message, Link, IsRead, CreatedAt)
        VALUES (?, 'success', ?, ?, ?, 0, NOW())
    ");
    if ($notiStmt) {
        $notiTitle = 'Đánh giá đơn #' . $orderId . ' để nhận Koi xu';
        $notiMessage = 'Đơn #' . $orderId . ' đã hoàn thành. Hãy đánh giá sản phẩm và shop để nhận Koi xu thưởng vào ví KoiPay.';
        $notiStmt->bind_param('isss', $userId, $notiTitle, $notiMessage, $reviewUrl);
        $notiStmt->execute();
        $notiStmt->close();
    }

    $conn->commit();
    receipt_response([
        'success' => true,
        'message' => 'Đơn hàng đã hoàn thành.',
        'review_url' => $reviewUrl,
        'review_reward_hint' => 'Đánh giá ngay để nhận Koi xu vào ví KoiPay.',
        'wallet_credit' => $walletCredit,
    ]);
} catch (Throwable $e) {
    $conn->rollback();
    receipt_response(['success' => false, 'error' => $e->getMessage()], 400);
}
