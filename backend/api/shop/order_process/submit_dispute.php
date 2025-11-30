<?php
// D:\Xampp\htdocs\HeThongChamSocCaKoi\backend\api\shop\order_process\submit_dispute.php

require_once '../../../../includes/db.php';
session_start();
header('Content-Type: application/json; charset=utf-8');

// ===== 1. Kiểm tra đăng nhập =====
if (!isset($_SESSION['userid'])) {
    echo json_encode(['success' => false, 'error' => 'Chưa đăng nhập.'], JSON_UNESCAPED_UNICODE);
    exit;
}
$userId = (int)$_SESSION['userid'];

// ===== 2. Lấy dữ liệu POST =====
$orderId = (int)($_POST['order_id'] ?? 0);
$reason  = trim($_POST['reason'] ?? '');

if ($orderId <= 0 || $reason === '') {
    echo json_encode(['success' => false, 'error' => 'Vui lòng nhập lý do khiếu nại.'], JSON_UNESCAPED_UNICODE);
    exit;
}

// ===== 3. Xử lý upload nhiều file evidence[] =====
$uploadedFiles = [];
$uploadDir = '../../../../assets/uploads/disputes/';

if (!is_dir($uploadDir)) {
    @mkdir($uploadDir, 0777, true);
}

if (isset($_FILES['evidence']) && is_array($_FILES['evidence']['name'])) {
    $count = count($_FILES['evidence']['name']);

    for ($i = 0; $i < $count; $i++) {
        if ($_FILES['evidence']['error'][$i] === UPLOAD_ERR_OK) {
            $ext = strtolower(pathinfo($_FILES['evidence']['name'][$i], PATHINFO_EXTENSION));
            $allowed = ['jpg', 'jpeg', 'png', 'gif', 'mp4', 'mov', 'avi'];

            if (in_array($ext, $allowed, true)) {
                $fileName   = 'dispute_' . $orderId . '_' . time() . '_' . $i . '.' . $ext;
                $targetPath = $uploadDir . $fileName;

                if (move_uploaded_file($_FILES['evidence']['tmp_name'][$i], $targetPath)) {
                    // Đường dẫn dùng trên web
                    $uploadedFiles[] = '/HeThongChamSocCaKoi/assets/uploads/disputes/' . $fileName;
                }
            }
        }
    }
}

if (empty($uploadedFiles)) {
    echo json_encode([
        'success' => false,
        'error'   => 'Bắt buộc phải có ít nhất 1 ảnh/video bằng chứng.'
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// Chuỗi JSON lưu trong DB (mảng các URL)
$evidenceJson = json_encode($uploadedFiles, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

try {
    // ===== 4. Kiểm tra trạng thái đơn hàng thuộc về user & đang Shipped =====
    $stmt = $conn->prepare("
        SELECT Status 
        FROM Orders 
        WHERE OrderID = ? AND UserID = ?
        LIMIT 1
    ");
    $stmt->bind_param("ii", $orderId, $userId);
    $stmt->execute();
    $order = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$order || $order['Status'] !== 'Shipped') {
        throw new Exception("Đơn hàng không hợp lệ hoặc không còn ở trạng thái 'Đang vận chuyển'.");
    }

    // ===== 5. Cập nhật đơn hàng sang trạng thái Dispute =====
    $newStatus = 'Dispute';
    $upd = $conn->prepare("
        UPDATE Orders 
        SET Status = ?, DisputeReason = ?, DisputeEvidence = ?
        WHERE OrderID = ? AND UserID = ?
    ");
    $upd->bind_param("sssii", $newStatus, $reason, $evidenceJson, $orderId, $userId);

    if (!$upd->execute()) {
        throw new Exception("Lỗi database khi cập nhật đơn hàng.");
    }
    $upd->close();

    // ===== 6. Thêm lịch sử trạng thái =====
    $oldStatus = 'Shipped';
    $note      = "Customer dispute: " . $reason;

    $hist = $conn->prepare("
        INSERT INTO OrderStatusHistory (OrderID, OldStatus, NewStatus, Note, ChangedByUserID)
        VALUES (?, ?, ?, ?, ?)
    ");
    $hist->bind_param("isssi", $orderId, $oldStatus, $newStatus, $note, $userId);
    $hist->execute();
    $hist->close();

    // ===== 7. Trả kết quả =====
    echo json_encode([
        'success' => true,
        'message' => 'Đã gửi yêu cầu khiếu nại / hoàn tiền thành công.'
    ], JSON_UNESCAPED_UNICODE);

} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'error'   => $e->getMessage()
    ], JSON_UNESCAPED_UNICODE);
}
