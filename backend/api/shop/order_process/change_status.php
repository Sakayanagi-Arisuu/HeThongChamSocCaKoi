<?php
require_once '../../../../includes/db.php';
require_once '../../../../includes/commerce_order_guards.php';
session_start();
require_once '../../../../includes/security/csrf.php';
header('Content-Type: application/json; charset=utf-8');
kcs_csrf_verify_request('commerce');

if (empty($_SESSION['userid']) || !in_array($_SESSION['role'] ?? '', ['Shop', 'Admin'], true)) {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'Không có quyền truy cập.'], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Phương thức không hợp lệ.'], JSON_UNESCAPED_UNICODE);
    exit;
}

$data = json_decode(file_get_contents('php://input'), true);
$orderId = (int)($data['order_id'] ?? 0);
$newStatus = trim((string)($data['status'] ?? ''));
$reason = trim((string)($data['reason'] ?? ''));
$actorId = (int)$_SESSION['userid'];
$role = (string)$_SESSION['role'];

if ($orderId <= 0 || $newStatus !== 'Processing') {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Chuyển trạng thái không hợp lệ.'], JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    $conn->begin_transaction();

    $stmt = $conn->prepare("
        SELECT OrderID, UserID, Status, PaymentStatus
        FROM Orders
        WHERE OrderID = ?
        FOR UPDATE
    ");
    $stmt->bind_param('i', $orderId);
    $stmt->execute();
    $order = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$order) {
        throw new RuntimeException('Đơn hàng không tồn tại.');
    }

    if ($role === 'Shop') {
        kcs_order_assert_shop_owns_entire_order($conn, $orderId, $actorId);
        $accessStmt = $conn->prepare("
            SELECT 1
            FROM OrderDetail od
            JOIN Product p ON p.ProductID = od.ProductID
            WHERE od.OrderID = ? AND p.ShopID = ?
            LIMIT 1
        ");
        $accessStmt->bind_param('ii', $orderId, $actorId);
        $accessStmt->execute();
        $hasAccess = (bool)$accessStmt->get_result()->fetch_row();
        $accessStmt->close();

        if (!$hasAccess) {
            throw new RuntimeException('Bạn không có quyền xử lý đơn hàng này.');
        }
    }

    if ($order['Status'] !== 'Pending') {
        throw new RuntimeException('Đơn hàng không còn ở trạng thái chờ xác nhận.');
    }
    if (($order['PaymentStatus'] ?? '') !== 'PAID') {
        throw new RuntimeException('Đơn hàng chưa thanh toán, không thể chuyển sang chuẩn bị hàng.');
    }

    $update = $conn->prepare("
        UPDATE Orders
        SET Status = 'Processing'
        WHERE OrderID = ? AND Status = 'Pending' AND PaymentStatus = 'PAID'
    ");
    $update->bind_param('i', $orderId);
    $update->execute();
    if ($update->affected_rows !== 1) {
        $update->close();
        throw new RuntimeException('Trạng thái đơn đã thay đổi, vui lòng tải lại.');
    }
    $update->close();

    $note = $reason !== '' ? $reason : 'Shop đã xác nhận và bắt đầu chuẩn bị đơn hàng.';
    $history = $conn->prepare("
        INSERT INTO OrderStatusHistory (OrderID, OldStatus, NewStatus, Note, ChangedByUserID)
        VALUES (?, 'Pending', 'Processing', ?, ?)
    ");
    $history->bind_param('isi', $orderId, $note, $actorId);
    $history->execute();
    $history->close();

    $notification = $conn->prepare("
        INSERT INTO SystemNotifications (UserID, Type, Title, Message, Link, IsRead, CreatedAt)
        VALUES (?, 'info', ?, ?, ?, 0, NOW())
    ");
    if ($notification) {
        $customerId = (int)$order['UserID'];
        $title = "Đơn #{$orderId} đang được chuẩn bị";
        $message = "Shop đã xác nhận đơn #{$orderId} và đang chuẩn bị hàng.";
        $link = "/HeThongChamSocCaKoi/frontend/customer/shopping/order_detail.php?id={$orderId}";
        $notification->bind_param('isss', $customerId, $title, $message, $link);
        $notification->execute();
        $notification->close();
    }

    $conn->commit();
    echo json_encode(['success' => true, 'order_id' => $orderId, 'status' => 'Processing'], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    $conn->rollback();
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
}
