<?php
// D:\Xampp\htdocs\HeThongChamSocCaKoi\backend\api\shop\order_process\update_shipping.php

require_once '../../../../includes/db.php';
session_start();
header('Content-Type: application/json');

// 1. Kiểm tra quyền
if (!isset($_SESSION['userid'])) {
    echo json_encode(['success' => false, 'error' => 'Chưa đăng nhập.']);
    exit;
}

$userId = $_SESSION['userid'];
$role = $_SESSION['role'] ?? '';

if ($role !== 'Shop' && $role !== 'Admin') {
    echo json_encode(['success' => false, 'error' => 'Bạn không có quyền thực hiện thao tác này.']);
    exit;
}

// 2. Lấy dữ liệu
$orderId = isset($_POST['order_id']) ? (int)$_POST['order_id'] : 0;
$carrier = isset($_POST['carrier']) ? trim($_POST['carrier']) : '';
$code    = isset($_POST['code']) ? trim($_POST['code']) : '';
$fee     = isset($_POST['fee']) ? (float)$_POST['fee'] : 0;

// Các trường mới bổ sung
$carrierContact = isset($_POST['carrier_contact']) ? trim($_POST['carrier_contact']) : '';
$estimatedDate  = !empty($_POST['estimated_date']) ? $_POST['estimated_date'] : null;
$shippingNote   = isset($_POST['shipping_note']) ? trim($_POST['shipping_note']) : '';

if ($orderId <= 0 || empty($carrier)) {
    echo json_encode(['success' => false, 'error' => 'Vui lòng nhập OrderID và Tên đơn vị vận chuyển.']);
    exit;
}

// 3. Upload ảnh (nếu có)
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
    // 4. Check Status
    $checkStmt = $conn->prepare("SELECT Status FROM Orders WHERE OrderID = ?");
    $checkStmt->bind_param("i", $orderId);
    $checkStmt->execute();
    $order = $checkStmt->get_result()->fetch_assoc();
    $checkStmt->close();

    if (!$order || $order['Status'] !== 'Processing') {
        throw new Exception("Chỉ có thể giao hàng cho đơn ở trạng thái 'Processing'.");
    }

    // 5. Update DB
    $sql = "UPDATE Orders 
            SET Status = 'Shipped', 
                ShippingCarrier = ?, 
                ShippingCode = ?, 
                ShippingFeeEstimate = ?,
                CarrierContact = ?,
                EstimatedArrival = ?,
                ShippingNote = ?";

    if ($evidencePath) {
        $sql .= ", DeliveryImage = ?";
    }
    $sql .= " WHERE OrderID = ?";

    $stmt = $conn->prepare($sql);

    // ========================================================
    // SỬA LỖI Ở ĐÂY: Xóa bớt 1 chữ 's' trong chuỗi định dạng
    // ========================================================
    if ($evidencePath) {
        // Cũ (Sai): "ssdsssssi" (9 ký tự)
        // Mới (Đúng): "ssdssssi" (8 ký tự: carrier, code, fee, contact, date, note, image, id)
        $stmt->bind_param("ssdssssi", $carrier, $code, $fee, $carrierContact, $estimatedDate, $shippingNote, $evidencePath, $orderId);
    } else {
        // "ssdsssi" (7 ký tự: carrier, code, fee, contact, date, note, id)
        $stmt->bind_param("ssdsssi", $carrier, $code, $fee, $carrierContact, $estimatedDate, $shippingNote, $orderId);
    }

    if ($stmt->execute()) {
        // Ghi log
        $note = "Shop đã gửi hàng ($carrier - $code). Note: $shippingNote";
        $conn->query("INSERT INTO OrderStatusHistory (OrderID, OldStatus, NewStatus, Note, ChangedByUserID) VALUES ($orderId, 'Processing', 'Shipped', '$note', $userId)");
        
        echo json_encode(['success' => true, 'message' => 'Cập nhật giao hàng thành công!']);
    } else {
        throw new Exception("Lỗi Database: " . $stmt->error);
    }

} catch (Exception $e) {
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
?>