<?php
require_once '../../../../includes/db.php';
session_start();
require_once '../../../../includes/security/csrf.php';
header('Content-Type: application/json; charset=utf-8');
kcs_csrf_verify_request('commerce');

if (empty($_SESSION['userid']) || !in_array($_SESSION['role'] ?? '', ['Shop', 'Admin'], true)) {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'Không có quyền truy cập.']);
    exit;
}

$userId = (int)$_SESSION['userid'];
$role = $_SESSION['role'] ?? '';
$orderId = (int)($_POST['order_id'] ?? 0);
$eventType = trim($_POST['event_type'] ?? 'general');
$statusCode = trim($_POST['status_code'] ?? '');
$title = trim($_POST['title'] ?? '');
$description = trim($_POST['description'] ?? '');
$locationName = trim($_POST['location_name'] ?? '');
$latitudeRaw = trim($_POST['latitude'] ?? '');
$longitudeRaw = trim($_POST['longitude'] ?? '');
$waterTempRaw = trim($_POST['water_temp_c'] ?? '');
$oxygenNote = trim($_POST['oxygen_note'] ?? '');
$handlerName = trim($_POST['handler_name'] ?? '');
$eventTime = trim($_POST['event_time'] ?? '');

if ($orderId <= 0 || $title === '') {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Thiếu mã đơn hoặc tiêu đề tracking.']);
    exit;
}

$latitude = $latitudeRaw !== '' ? (float)$latitudeRaw : null;
$longitude = $longitudeRaw !== '' ? (float)$longitudeRaw : null;
$waterTemp = $waterTempRaw !== '' ? (float)$waterTempRaw : null;
$eventTimeSql = $eventTime !== '' ? date('Y-m-d H:i:s', strtotime($eventTime)) : date('Y-m-d H:i:s');
$evidencePath = null;

if (isset($_FILES['evidence']) && $_FILES['evidence']['error'] === UPLOAD_ERR_OK) {
    $allowed = ['jpg', 'jpeg', 'png', 'webp'];
    $ext = strtolower(pathinfo($_FILES['evidence']['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, $allowed, true)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Ảnh bằng chứng chỉ hỗ trợ JPG, PNG hoặc WEBP.']);
        exit;
    }

    $uploadDir = '../../../../assets/uploads/tracking/';
    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0777, true);
    }

    $fileName = 'tracking_' . $orderId . '_' . time() . '_' . random_int(1000, 9999) . '.' . $ext;
    if (move_uploaded_file($_FILES['evidence']['tmp_name'], $uploadDir . $fileName)) {
        $evidencePath = '/HeThongChamSocCaKoi/assets/uploads/tracking/' . $fileName;
    }
}

try {
    $conn->begin_transaction();

    $orderStmt = $conn->prepare("SELECT OrderID, UserID, Status FROM Orders WHERE OrderID = ? LIMIT 1");
    $orderStmt->bind_param("i", $orderId);
    $orderStmt->execute();
    $order = $orderStmt->get_result()->fetch_assoc();
    $orderStmt->close();

    if (!$order) {
        throw new Exception('Không tìm thấy đơn hàng.');
    }

    $editableStatuses = ['Processing', 'Shipped', 'Delivered'];
    $orderStatus = (string)($order['Status'] ?? '');
    if (!in_array($orderStatus, $editableStatuses, true)) {
        if (in_array($orderStatus, ['Dispute', 'AdminReview'], true)) {
            throw new Exception('Đơn đang khiếu nại nên tracking đã được khóa để giữ nguyên bằng chứng.');
        }
        throw new Exception('Đơn ở trạng thái ' . $orderStatus . ' không thể thêm mốc tracking mới.');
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
            throw new Exception('Bạn không có quyền cập nhật tracking cho đơn này.');
        }
    }

    $stmt = $conn->prepare("
        INSERT INTO OrderTrackingEvent (
            OrderID, EventType, StatusCode, Title, Description, LocationName,
            Latitude, Longitude, EvidenceURL, WaterTempC, OxygenNote, HandlerName,
            EventTime, CreatedByUserID
        )
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");
    $statusValue = $statusCode !== '' ? $statusCode : null;
    $descriptionValue = $description !== '' ? $description : null;
    $locationValue = $locationName !== '' ? $locationName : null;
    $oxygenValue = $oxygenNote !== '' ? $oxygenNote : null;
    $handlerValue = $handlerName !== '' ? $handlerName : null;
    $stmt->bind_param(
        "isssssddsdsssi",
        $orderId,
        $eventType,
        $statusValue,
        $title,
        $descriptionValue,
        $locationValue,
        $latitude,
        $longitude,
        $evidencePath,
        $waterTemp,
        $oxygenValue,
        $handlerValue,
        $eventTimeSql,
        $userId
    );
    $stmt->execute();
    $trackingId = $stmt->insert_id;
    $stmt->close();

    $customerId = (int)$order['UserID'];
    $notiTitle = 'Cập nhật vận chuyển đơn #' . $orderId;
    $notiMessage = htmlspecialchars($title, ENT_QUOTES, 'UTF-8');
    $notiLink = '/HeThongChamSocCaKoi/frontend/customer/shopping/order_detail.php?id=' . $orderId;
    $notiType = 'info';

    $notiStmt = $conn->prepare("
        INSERT INTO SystemNotifications (UserID, Type, Title, Message, Link, IsRead, CreatedAt)
        VALUES (?, ?, ?, ?, ?, 0, NOW())
    ");
    if ($notiStmt) {
        $notiStmt->bind_param("issss", $customerId, $notiType, $notiTitle, $notiMessage, $notiLink);
        $notiStmt->execute();
        $notiStmt->close();
    }

    $conn->commit();
    echo json_encode(['success' => true, 'tracking_event_id' => $trackingId]);
} catch (Throwable $e) {
    $conn->rollback();
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
?>
