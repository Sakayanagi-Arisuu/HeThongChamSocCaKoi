<?php
// FILE: backend/api/notifications/list.php
header('Content-Type: application/json; charset=utf-8');
if (session_status() === PHP_SESSION_NONE) session_start();
require_once '../../../includes/db.php';

function extract_order_id_from_notification_link(?string $link): int
{
    $link = (string)$link;
    if ($link === '') return 0;

    $query = parse_url($link, PHP_URL_QUERY);
    if (!$query) return 0;

    parse_str($query, $params);
    return (int)($params['id'] ?? 0);
}

function build_order_notification_message(mysqli $conn, int $orderId, int $userId): ?array
{
    if ($orderId <= 0) return null;

    $stmt = $conn->prepare("
        SELECT OrderID, UserID, Status, ReceiverAddress, ShippingCarrier, ShippingCode
        FROM Orders
        WHERE OrderID = ? AND UserID = ?
        LIMIT 1
    ");
    $stmt->bind_param("ii", $orderId, $userId);
    $stmt->execute();
    $order = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$order) return null;

    $itemStmt = $conn->prepare("
        SELECT p.Name, od.Quantity
        FROM OrderDetail od
        JOIN Product p ON p.ProductID = od.ProductID
        WHERE od.OrderID = ?
        ORDER BY od.OrderDetailID ASC
    ");
    $itemStmt->bind_param("i", $orderId);
    $itemStmt->execute();
    $result = $itemStmt->get_result();
    $parts = [];
    while ($row = $result->fetch_assoc()) {
        $parts[] = $row['Name'] . ' x' . (int)$row['Quantity'];
    }
    $itemStmt->close();

    $summary = implode(', ', array_slice($parts, 0, 2));
    if (count($parts) > 2) {
        $summary .= ' và ' . (count($parts) - 2) . ' sản phẩm khác';
    }

    $carrier = trim((string)($order['ShippingCarrier'] ?? ''));
    $code = trim((string)($order['ShippingCode'] ?? ''));
    $shippingText = $carrier !== ''
        ? ' Đơn vị vận chuyển: ' . $carrier . ($code !== '' ? ' - mã ' . $code . '.' : '.')
        : '';

    $isDelivered = in_array($order['Status'], ['Delivered', 'Completed', 'Dispute', 'AdminReview', 'Refunded'], true);
    $title = $isDelivered
        ? 'Đơn #' . $orderId . ' đã giao tới bạn'
        : 'Cập nhật đơn #' . $orderId;
    $message = 'Đơn #' . $orderId
        . ($summary !== '' ? ' gồm ' . $summary : '')
        . ($isDelivered ? ' đã được giao tới địa chỉ nhận hàng.' : ' có cập nhật trạng thái mới.')
        . $shippingText
        . ($isDelivered ? ' Vui lòng kiểm tra sản phẩm trước khi xác nhận đã nhận hàng.' : '');

    return ['Title' => $title, 'Message' => $message];
}

if (empty($_SESSION['userid']) && empty($_SESSION['username'])) {
    echo json_encode(['success'=>false, 'error'=>'Unauthorized']);
    exit;
}

$uid = !empty($_SESSION['userid']) ? (int)$_SESSION['userid'] : 0;
if ($uid <= 0 && !empty($_SESSION['username'])) {
    $u = (string)$_SESSION['username'];
    $st = $conn->prepare("SELECT UserID FROM Users WHERE Username=?");
    $st->bind_param("s", $u);
    $st->execute();
    $uid = (int)($st->get_result()->fetch_assoc()['UserID'] ?? 0);
    $st->close();
}

if ($uid <= 0) {
    echo json_encode(['success'=>false, 'error'=>'User not found']);
    exit;
}

// Lấy 10 thông báo mới nhất
$sql = "SELECT NotiID, Type, Title, Message, Link, IsRead, CreatedAt 
        FROM SystemNotifications 
        WHERE UserID = ? 
        ORDER BY CreatedAt DESC 
        LIMIT 20";

$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $uid);
$stmt->execute();
$result = $stmt->get_result();
$items = $result->fetch_all(MYSQLI_ASSOC);

foreach ($items as &$item) {
    $orderId = extract_order_id_from_notification_link($item['Link'] ?? '');
    $looksLikeOrderNotification = $orderId > 0 && (
        ($item['Type'] ?? '') === 'order' ||
        str_contains((string)($item['Link'] ?? ''), '/shopping/order_detail.php')
    );

    if ($looksLikeOrderNotification) {
        $detail = build_order_notification_message($conn, $orderId, (int)$uid);
        if ($detail) {
            $item['Title'] = $detail['Title'];
            $item['Message'] = $detail['Message'];
        }
    }
}
unset($item);

// Đếm số lượng chưa đọc
$cntSql = "SELECT COUNT(*) as unread FROM SystemNotifications WHERE UserID = ? AND IsRead = 0";
$cntStmt = $conn->prepare($cntSql);
$cntStmt->bind_param("i", $uid);
$cntStmt->execute();
$unread = $cntStmt->get_result()->fetch_assoc()['unread'] ?? 0;

echo json_encode([
    'success' => true,
    'items' => $items,
    'unread_count' => (int)$unread
]);
?>
