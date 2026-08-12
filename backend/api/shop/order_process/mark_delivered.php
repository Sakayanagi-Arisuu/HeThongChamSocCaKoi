<?php
// D:\Xampp\htdocs\HeThongChamSocCaKoi\backend\api\shop\order_process\mark_delivered.php
require_once '../../../../includes/db.php';
require_once '../../../../includes/commerce_order_guards.php';
session_start();
require_once '../../../../includes/security/csrf.php';
header('Content-Type: application/json; charset=utf-8');
kcs_csrf_verify_request('commerce');

function delivered_response(array $payload, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

if (empty($_SESSION['userid']) || !in_array($_SESSION['role'] ?? '', ['Shop', 'Admin'], true)) {
    delivered_response(['success' => false, 'error' => 'Không có quyền cập nhật đơn hàng.'], 403);
}

$userId = (int)$_SESSION['userid'];
$role = $_SESSION['role'] ?? '';
$data = json_decode(file_get_contents('php://input'), true);
if (!is_array($data)) {
    $data = $_POST;
}

$orderId = (int)($data['order_id'] ?? 0);
if ($orderId <= 0) {
    delivered_response(['success' => false, 'error' => 'Thiếu mã đơn hàng.'], 400);
}

try {
    $conn->begin_transaction();

    $stmt = $conn->prepare("
        SELECT OrderID, UserID, Status, PaymentStatus, ReceiverAddress, ShippingCarrier, ShippingCode
        FROM Orders
        WHERE OrderID = ?
        LIMIT 1
        FOR UPDATE
    ");
    $stmt->bind_param("i", $orderId);
    $stmt->execute();
    $order = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$order) {
        throw new Exception('Không tìm thấy đơn hàng.');
    }
    if ($order['Status'] !== 'Shipped') {
        throw new Exception('Chỉ có thể đánh dấu đã giao khi đơn đang vận chuyển.');
    }
    if ($order['PaymentStatus'] !== 'PAID') {
        throw new Exception('Đơn chưa thanh toán nên không thể hoàn tất giao hàng.');
    }

    if ($role !== 'Admin') {
        kcs_order_assert_shop_owns_entire_order($conn, $orderId, $userId);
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
            throw new Exception('Bạn không có quyền cập nhật đơn này.');
        }
    }

    $update = $conn->prepare("UPDATE Orders SET Status = 'Delivered' WHERE OrderID = ? AND Status = 'Shipped'");
    $update->bind_param("i", $orderId);
    $update->execute();
    if ($update->affected_rows === 0) {
        throw new Exception('Trạng thái đơn đã thay đổi, vui lòng tải lại.');
    }
    $update->close();

    $note = 'Shop ghi nhận nhà xe/đơn vị vận chuyển báo đã giao tới khách. Đang chờ khách kiểm tra và xác nhận nhận hàng.';
    $hist = $conn->prepare("
        INSERT INTO OrderStatusHistory (OrderID, OldStatus, NewStatus, Note, ChangedByUserID)
        VALUES (?, 'Shipped', 'Delivered', ?, ?)
    ");
    $hist->bind_param("isi", $orderId, $note, $userId);
    $hist->execute();
    $hist->close();

    $eventType = 'shipping';
    $statusCode = 'delivered';
    $title = 'Nhà xe báo đã giao tới người nhận';
    $description = 'Theo thông tin từ đơn vị vận chuyển, đơn đã tới địa chỉ nhận hàng. Khách vui lòng kiểm tra sản phẩm/cá Koi trước khi xác nhận đã nhận.';
    $location = $order['ReceiverAddress'] ?: null;
    $eventTime = date('Y-m-d H:i:s');
    $track = $conn->prepare("
        INSERT INTO OrderTrackingEvent (
            OrderID, EventType, StatusCode, Title, Description, LocationName, EventTime, CreatedByUserID
        )
        VALUES (?, ?, ?, ?, ?, ?, ?, ?)
    ");
    $track->bind_param("issssssi", $orderId, $eventType, $statusCode, $title, $description, $location, $eventTime, $userId);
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

    $visibleProducts = array_slice($productParts, 0, 2);
    $productSummary = implode(', ', $visibleProducts);
    if (count($productParts) > 2) {
        $productSummary .= ' và ' . (count($productParts) - 2) . ' sản phẩm khác';
    }

    $notiStmt = $conn->prepare("
        INSERT INTO SystemNotifications (UserID, Type, Title, Message, Link, IsRead, CreatedAt)
        VALUES (?, 'info', ?, ?, ?, 0, NOW())
    ");
    if ($notiStmt) {
        $notiTitle = 'Nhà xe báo đã giao đơn #' . $orderId;
        $carrierText = trim((string)($order['ShippingCarrier'] ?? ''));
        $codeText = trim((string)($order['ShippingCode'] ?? ''));
        $shippingText = $carrierText !== ''
            ? ' Đơn vị vận chuyển: ' . $carrierText . ($codeText !== '' ? ' - mã ' . $codeText . '.' : '.')
            : '';
        $productText = $productSummary !== '' ? ' gồm ' . $productSummary : '';
        $notiMessage = 'Đơn #' . $orderId . $productText . ' được nhà xe/đơn vị vận chuyển báo đã giao tới địa chỉ nhận hàng.' . $shippingText . ' Nếu bạn đã nhận, hãy kiểm tra sản phẩm trước khi xác nhận. Nếu chưa nhận, hãy liên hệ shop hoặc gửi khiếu nại khi cần.';
        $notiLink = '/HeThongChamSocCaKoi/frontend/customer/shopping/order_detail.php?id=' . $orderId;
        $customerId = (int)$order['UserID'];
        $notiStmt->bind_param("isss", $customerId, $notiTitle, $notiMessage, $notiLink);
        $notiStmt->execute();
        $notiStmt->close();
    }

    $conn->commit();
    delivered_response(['success' => true, 'message' => 'Đã ghi nhận nhà xe báo giao đơn tới khách.']);
} catch (Throwable $e) {
    $conn->rollback();
    delivered_response(['success' => false, 'error' => $e->getMessage()], 400);
}
