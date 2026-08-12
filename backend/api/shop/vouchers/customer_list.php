<?php
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once '../../../../includes/db.php';

header('Content-Type: application/json; charset=utf-8');

function voucher_customer_response(array $data, int $status = 200): void {
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

$userId = (int)($_SESSION['userid'] ?? 0);
$role = (string)($_SESSION['role'] ?? 'Customer');
$shopId = max(0, (int)($_GET['shop_id'] ?? 0));
$orderId = max(0, (int)($_GET['order_id'] ?? 0));
$savedOnly = (int)($_GET['saved_only'] ?? 0) === 1;
$subtotal = null;

if ($orderId > 0) {
    if ($userId <= 0) {
        voucher_customer_response(['success' => false, 'error' => 'Vui lòng đăng nhập để chọn voucher.'], 401);
    }

    $orderStmt = $conn->prepare("
        SELECT o.UserID, COALESCE(o.SubTotal, o.TotalAmount, 0) AS SubTotal,
               MIN(p.ShopID) AS ShopID, COUNT(DISTINCT p.ShopID) AS ShopCount
        FROM Orders o
        LEFT JOIN OrderDetail od ON od.OrderID = o.OrderID
        LEFT JOIN Product p ON p.ProductID = od.ProductID
        WHERE o.OrderID = ?
        GROUP BY o.OrderID, o.UserID, o.SubTotal, o.TotalAmount
        LIMIT 1
    ");
    $orderStmt->bind_param('i', $orderId);
    $orderStmt->execute();
    $order = $orderStmt->get_result()->fetch_assoc();
    $orderStmt->close();

    if (!$order) {
        voucher_customer_response(['success' => false, 'error' => 'Không tìm thấy đơn hàng.'], 404);
    }
    if ((int)$order['UserID'] !== $userId && $role !== 'Admin') {
        voucher_customer_response(['success' => false, 'error' => 'Bạn không có quyền xem voucher của đơn này.'], 403);
    }

    $subtotal = (float)$order['SubTotal'];
    $shopId = (int)($order['ShopID'] ?? 0);
}

$savedJoin = $userId > 0
    ? "LEFT JOIN SavedVoucher sv ON sv.VoucherID = v.VoucherID AND sv.UserID = " . $userId
    : "LEFT JOIN SavedVoucher sv ON 1 = 0";

$where = [
    "v.Status = 'active'",
    "v.StartDate <= NOW()",
    "v.EndDate >= NOW()",
];
$params = [];
$types = '';

if ($shopId > 0) {
    $where[] = "(v.Scope = 'system' OR (v.Scope = 'shop' AND v.ShopID = ?))";
    $params[] = $shopId;
    $types .= 'i';
} elseif ($orderId > 0) {
    $where[] = "v.Scope = 'system'";
}
if ($savedOnly) {
    if ($userId <= 0) {
        voucher_customer_response(['success' => false, 'error' => 'Vui lòng đăng nhập để xem voucher đã lưu.'], 401);
    }
    $where[] = 'sv.SavedVoucherID IS NOT NULL';
}

$sql = "
    SELECT v.*, s.FullName AS ShopName,
           CASE WHEN sv.SavedVoucherID IS NULL THEN 0 ELSE 1 END AS IsSaved,
           sv.SavedAt,
           (
               SELECT COUNT(*)
               FROM OrderVoucher ov
               JOIN Orders paid_order ON paid_order.OrderID = ov.OrderID
               WHERE ov.VoucherID = v.VoucherID AND paid_order.PaymentStatus = 'PAID'
           ) AS PaidUsageTotal,
           " . ($userId > 0 ? "(
               SELECT COUNT(*)
               FROM OrderVoucher ovu
               JOIN Orders paid_user_order ON paid_user_order.OrderID = ovu.OrderID
               WHERE ovu.VoucherID = v.VoucherID
                 AND paid_user_order.UserID = {$userId}
                 AND paid_user_order.PaymentStatus = 'PAID'
           )" : "0") . " AS PaidUsageByUser
    FROM Voucher v
    LEFT JOIN Users s ON s.UserID = v.ShopID
    {$savedJoin}
    WHERE " . implode(' AND ', $where) . "
    ORDER BY IsSaved DESC, v.EndDate ASC, v.DiscountValue DESC
";

$stmt = $conn->prepare($sql);
if ($types !== '') {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$result = $stmt->get_result();

$items = [];
while ($row = $result->fetch_assoc()) {
    $eligible = true;
    $reason = '';

    if ($subtotal !== null && $subtotal < (float)$row['MinOrderAmount']) {
        $eligible = false;
        $reason = 'Đơn tối thiểu ' . number_format((float)$row['MinOrderAmount'], 0, ',', '.') . 'đ';
    } elseif (!empty($row['UsageLimitTotal'])
        && (int)$row['PaidUsageTotal'] >= (int)$row['UsageLimitTotal']) {
        $eligible = false;
        $reason = 'Voucher đã hết lượt sử dụng';
    } elseif ($userId > 0 && !empty($row['UsageLimitPerUser'])
        && (int)$row['PaidUsageByUser'] >= (int)$row['UsageLimitPerUser']) {
        $eligible = false;
        $reason = 'Bạn đã dùng hết lượt của voucher này';
    }

    $row['VoucherID'] = (int)$row['VoucherID'];
    $row['ShopID'] = $row['ShopID'] !== null ? (int)$row['ShopID'] : null;
    $row['IsSaved'] = (int)$row['IsSaved'];
    $row['Eligible'] = $eligible ? 1 : 0;
    $row['IneligibleReason'] = $reason;
    $row['DiscountValue'] = (float)$row['DiscountValue'];
    $row['MaxDiscountAmount'] = $row['MaxDiscountAmount'] !== null ? (float)$row['MaxDiscountAmount'] : null;
    $row['MinOrderAmount'] = (float)$row['MinOrderAmount'];
    $items[] = $row;
}
$stmt->close();

voucher_customer_response([
    'success' => true,
    'items' => $items,
    'order_id' => $orderId ?: null,
    'shop_id' => $shopId ?: null,
    'subtotal' => $subtotal,
    'logged_in' => $userId > 0,
]);
