<?php
require_once '../../../../includes/db.php';
session_start();
header('Content-Type: application/json; charset=utf-8');

if (empty($_SESSION['userid']) || !in_array($_SESSION['role'] ?? '', ['Shop', 'Admin'], true)) {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'Không có quyền truy cập.']);
    exit;
}

$userId = (int)$_SESSION['userid'];
$role = $_SESSION['role'] ?? '';
$orderId = (int)($_GET['order_id'] ?? 0);

if ($orderId <= 0) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Thiếu mã đơn hàng.']);
    exit;
}

if ($role !== 'Admin') {
    $ownStmt = $conn->prepare("
        SELECT 1
        FROM OrderDetail od
        JOIN Product p ON p.ProductID = od.ProductID
        WHERE od.OrderID = ? AND p.ShopID = ?
        LIMIT 1
    ");
    $ownStmt->bind_param("ii", $orderId, $userId);
    $ownStmt->execute();
    $hasAccess = (bool)$ownStmt->get_result()->fetch_row();
    $ownStmt->close();

    if (!$hasAccess) {
        http_response_code(403);
        echo json_encode(['success' => false, 'error' => 'Bạn không có quyền xem tracking đơn này.']);
        exit;
    }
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
