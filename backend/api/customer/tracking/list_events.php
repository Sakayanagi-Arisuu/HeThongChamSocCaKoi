<?php
require_once '../../../../includes/db.php';
session_start();
header('Content-Type: application/json; charset=utf-8');

if (empty($_SESSION['userid'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'Bạn chưa đăng nhập.']);
    exit;
}

$userId = (int)$_SESSION['userid'];
$orderId = (int)($_GET['order_id'] ?? 0);

if ($orderId <= 0) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Thiếu mã đơn hàng.']);
    exit;
}

$orderStmt = $conn->prepare("SELECT OrderID FROM Orders WHERE OrderID = ? AND UserID = ? LIMIT 1");
$orderStmt->bind_param("ii", $orderId, $userId);
$orderStmt->execute();
$order = $orderStmt->get_result()->fetch_assoc();
$orderStmt->close();

if (!$order) {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'Bạn không có quyền xem tracking đơn này.']);
    exit;
}

$stmt = $conn->prepare("
    SELECT TrackingEventID, EventType, StatusCode, Title, Description, LocationName,
           Latitude, Longitude, EvidenceURL, WaterTempC, OxygenNote, HandlerName,
           EventTime, CreatedAt
    FROM OrderTrackingEvent
    WHERE OrderID = ?
    ORDER BY EventTime ASC, TrackingEventID ASC
");
$stmt->bind_param("i", $orderId);
$stmt->execute();
$items = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

echo json_encode(['success' => true, 'items' => $items]);
?>
