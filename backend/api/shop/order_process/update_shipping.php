<?php
// D:\Xampp\htdocs\HeThongChamSocCaKoi\backend\api\shop\order_process\update_shipping.php
require_once '../../../../includes/db.php';
require_once '../../../../includes/commerce_order_guards.php';
session_start();
require_once '../../../../includes/security/csrf.php';
header('Content-Type: application/json');
kcs_csrf_verify_request('commerce');

if (!isset($_SESSION['userid']) || !in_array($_SESSION['role'], ['Shop', 'Admin'])) {
    echo json_encode(['success' => false, 'error' => 'Không có quyền truy cập.']);
    exit;
}

$userId = $_SESSION['userid'];
$orderId = isset($_POST['order_id']) ? (int)$_POST['order_id'] : 0;
$carrier = trim($_POST['carrier'] ?? '');
$code    = trim($_POST['code'] ?? '');
$fee     = (float)($_POST['fee'] ?? 0);
$carrierContact = trim($_POST['carrier_contact'] ?? '');
$estimatedDate  = $_POST['estimated_date'] ?? null;
$shippingNote   = trim($_POST['shipping_note'] ?? '');

if ($orderId <= 0 || empty($carrier)) {
    echo json_encode(['success' => false, 'error' => 'Thiếu thông tin bắt buộc.']);
    exit;
}

// Upload ảnh
$evidencePath = null;
if (isset($_FILES['image']) && $_FILES['image']['error'] === UPLOAD_ERR_OK) {
    $uploadDir = '../../../../assets/uploads/shipping/';
    if (!is_dir($uploadDir)) mkdir($uploadDir, 0777, true);
    $ext = pathinfo($_FILES['image']['name'], PATHINFO_EXTENSION);
    $fileName = 'ship_' . $orderId . '_' . time() . '.' . $ext;
    if (move_uploaded_file($_FILES['image']['tmp_name'], $uploadDir . $fileName)) {
        $evidencePath = '/HeThongChamSocCaKoi/assets/uploads/shipping/' . $fileName;
    }
}

try {
    $conn->begin_transaction();

    // Check Status & Payment
    $stmt = $conn->prepare("SELECT Status, PaymentStatus, UserID, ReceiverAddress FROM Orders WHERE OrderID = ? FOR UPDATE");
    $stmt->bind_param("i", $orderId);
    $stmt->execute();
    $order = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (($_SESSION['role'] ?? '') !== 'Admin') {
        kcs_order_assert_shop_owns_entire_order($conn, $orderId, (int)$userId);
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
            throw new Exception("Bạn không có quyền cập nhật vận chuyển cho đơn này.");
        }
    }

    if (!$order) throw new Exception("Đơn hàng không tồn tại.");
    
    // 🔥 FIX: Chặn giao hàng nếu chưa thanh toán (Trừ khi bạn muốn hỗ trợ COD thì bỏ check PaymentStatus)
    if ($order['Status'] !== 'Processing') {
        throw new Exception("Trạng thái đơn hàng không hợp lệ.");
    }
    if ($order['PaymentStatus'] !== 'PAID') {
        throw new Exception("Đơn hàng chưa được thanh toán (PaymentStatus: " . $order['PaymentStatus'] . "). Không thể giao hàng.");
    }

    $sql = "UPDATE Orders SET Status = 'Shipped', ShippingCarrier=?, ShippingCode=?, ShippingFeeEstimate=?, CarrierContact=?, EstimatedArrival=?, ShippingNote=?";
    if ($evidencePath) $sql .= ", DeliveryImage=?";
    $sql .= " WHERE OrderID=?";

    $stmt = $conn->prepare($sql);
    if ($evidencePath) {
        $stmt->bind_param("ssdssssi", $carrier, $code, $fee, $carrierContact, $estimatedDate, $shippingNote, $evidencePath, $orderId);
    } else {
        $stmt->bind_param("ssdsssi", $carrier, $code, $fee, $carrierContact, $estimatedDate, $shippingNote, $orderId);
    }
    $stmt->execute();

    // Log
    $note = "Shop đã bàn giao đơn cho đơn vị vận chuyển ($carrier - $code).";
    $hist = $conn->prepare("
        INSERT INTO OrderStatusHistory (OrderID, OldStatus, NewStatus, Note, ChangedByUserID)
        VALUES (?, 'Processing', 'Shipped', ?, ?)
    ");
    $hist->bind_param("isi", $orderId, $note, $userId);
    $hist->execute();
    $hist->close();

    $koiStmt = $conn->prepare("
        SELECT 1
        FROM OrderDetail od
        JOIN Product p ON p.ProductID = od.ProductID
        LEFT JOIN Category c ON c.CategoryID = p.CategoryID
        WHERE od.OrderID = ?
          AND (LOWER(p.Name) LIKE '%koi%' OR LOWER(COALESCE(c.CategoryName, '')) LIKE '%koi%')
        LIMIT 1
    ");
    $koiStmt->bind_param("i", $orderId);
    $koiStmt->execute();
    $isKoiOrder = (bool)$koiStmt->get_result()->fetch_row();
    $koiStmt->close();

    $precheckTitle = $isKoiOrder ? 'Đã kiểm tra sức khỏe cá trước khi vận chuyển' : 'Shop đã đóng gói và kiểm tra đơn hàng';
    $precheckDescription = $isKoiOrder
        ? 'Shop xác nhận cá khỏe, đã chuẩn bị oxy/nước vận chuyển trước khi bàn giao.'
        : 'Shop xác nhận sản phẩm đã được đóng gói và sẵn sàng bàn giao vận chuyển.';
    $precheckType = $isKoiOrder ? 'koi_care' : 'fulfillment';
    $precheckStatus = $isKoiOrder ? 'koi_health_checked' : 'packed';
    $precheckTime = date('Y-m-d H:i:s', time() - 120);
    $handoverTime = date('Y-m-d H:i:s');
    $handoverTitle = 'Đã bàn giao cho đơn vị vận chuyển';
    $handoverDescription = "Đơn vị vận chuyển: {$carrier}" . ($code !== '' ? " - Mã vận đơn: {$code}" : '') . ($shippingNote !== '' ? ". Ghi chú: {$shippingNote}" : '');

    $track = $conn->prepare("
        INSERT INTO OrderTrackingEvent (
            OrderID, EventType, StatusCode, Title, Description, LocationName,
            EvidenceURL, OxygenNote, HandlerName, EventTime, CreatedByUserID
        )
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");

    $precheckLocation = null;
    $precheckEvidence = null;
    $oxygenNote = $isKoiOrder ? 'Đã chuẩn bị oxy/túi hoặc phương án vận chuyển chuyên dụng.' : null;
    $handler = null;
    $track->bind_param(
        "isssssssssi",
        $orderId,
        $precheckType,
        $precheckStatus,
        $precheckTitle,
        $precheckDescription,
        $precheckLocation,
        $precheckEvidence,
        $oxygenNote,
        $handler,
        $precheckTime,
        $userId
    );
    $track->execute();

    $handoverType = 'shipping';
    $handoverStatus = 'handover';
    $handoverLocation = $carrier;
    $handoverOxygen = null;
    $track->bind_param(
        "isssssssssi",
        $orderId,
        $handoverType,
        $handoverStatus,
        $handoverTitle,
        $handoverDescription,
        $handoverLocation,
        $evidencePath,
        $handoverOxygen,
        $carrierContact,
        $handoverTime,
        $userId
    );
    $track->execute();
    $track->close();

    $productStmt = $conn->prepare("
        SELECT p.Name, od.Quantity
        FROM OrderDetail od
        JOIN Product p ON p.ProductID = od.ProductID
        WHERE od.OrderID = ?
        ORDER BY od.OrderDetailID ASC
    ");
    $productStmt->bind_param("i", $orderId);
    $productStmt->execute();
    $productResult = $productStmt->get_result();
    $productParts = [];
    while ($productRow = $productResult->fetch_assoc()) {
        $productParts[] = $productRow['Name'] . ' x' . (int)$productRow['Quantity'];
    }
    $productStmt->close();

    $productSummary = implode(', ', array_slice($productParts, 0, 2));
    if (count($productParts) > 2) {
        $productSummary .= ' và ' . (count($productParts) - 2) . ' sản phẩm khác';
    }

    $notiStmt = $conn->prepare("
        INSERT INTO SystemNotifications (UserID, Type, Title, Message, Link, IsRead, CreatedAt)
        VALUES (?, 'info', ?, ?, ?, 0, NOW())
    ");
    if ($notiStmt) {
        $customerId = (int)$order['UserID'];
        $notiTitle = 'Đơn #' . $orderId . ' đã bàn giao cho đơn vị vận chuyển';
        $estimateText = $estimatedDate ? ' Dự kiến đến: ' . date('H:i d/m/Y', strtotime($estimatedDate)) . '.' : '';
        $productText = $productSummary !== '' ? ' gồm ' . $productSummary : '';
        $notiMessage = 'Shop đã bàn giao đơn #' . $orderId . $productText . ' cho ' . $carrier . ($code !== '' ? ' - mã ' . $code : '') . '.' . $estimateText . ' Bạn có thể theo dõi chi tiết trong trang đơn hàng.';
        $notiLink = '/HeThongChamSocCaKoi/frontend/customer/shopping/order_detail.php?id=' . $orderId;
        $notiStmt->bind_param("isss", $customerId, $notiTitle, $notiMessage, $notiLink);
        $notiStmt->execute();
        $notiStmt->close();
    }

    $conn->commit();
    echo json_encode(['success' => true, 'message' => 'Đã bàn giao đơn cho đơn vị vận chuyển!']);

} catch (Exception $e) {
    $conn->rollback();
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
?>
