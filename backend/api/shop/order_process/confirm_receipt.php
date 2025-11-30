<?php
// D:\Xampp\htdocs\HeThongChamSocCaKoi\backend\api\shop\order_process\confirm_receipt.php

require_once '../../../../includes/db.php';
require_once '../../utils/fee_calculator.php'; // Import hàm tính phí
session_start();
header('Content-Type: application/json');

// 1. Kiểm tra đăng nhập
if (!isset($_SESSION['userid'])) {
    echo json_encode(['success' => false, 'error' => 'Chưa đăng nhập.']);
    exit;
}
$userId = $_SESSION['userid'];

// 2. Lấy OrderID
$data = json_decode(file_get_contents('php://input'), true);
$orderId = isset($data['order_id']) ? (int)$data['order_id'] : 0;

if ($orderId <= 0) {
    echo json_encode(['success' => false, 'error' => 'Thiếu OrderID.']);
    exit;
}

try {
    $conn->begin_transaction();

    // 3. Lấy thông tin đơn hàng và xác thực người dùng
    // Chỉ lấy đơn đang ở trạng thái 'Shipped' (Đang vận chuyển)
    $stmt = $conn->prepare("SELECT UserID, TotalAmount, Status FROM Orders WHERE OrderID = ?");
    $stmt->bind_param("i", $orderId);
    $stmt->execute();
    $order = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$order) {
        throw new Exception("Đơn hàng không tồn tại.");
    }
    if ($order['UserID'] != $userId) {
        throw new Exception("Bạn không có quyền thao tác trên đơn hàng này.");
    }
    if ($order['Status'] !== 'Shipped') {
        throw new Exception("Chỉ có thể xác nhận khi đơn hàng đang vận chuyển (Shipped).");
    }

    // 4. Tìm ShopID (Chủ sở hữu sản phẩm trong đơn)
    // Giả sử 1 đơn hàng chỉ mua của 1 Shop (theo logic tách đơn)
    $shopQuery = $conn->prepare("
        SELECT p.ShopID 
        FROM OrderDetail od 
        JOIN Product p ON od.ProductID = p.ProductID 
        WHERE od.OrderID = ? 
        LIMIT 1
    ");
    $shopQuery->bind_param("i", $orderId);
    $shopQuery->execute();
    $shopRes = $shopQuery->get_result()->fetch_assoc();
    $shopQuery->close();

    if (!$shopRes || empty($shopRes['ShopID'])) {
        throw new Exception("Không tìm thấy thông tin Shop bán hàng.");
    }
    $shopId = $shopRes['ShopID'];

    // 5. TÍNH TOÁN TIỀN
    $totalAmount = (float)$order['TotalAmount'];
    $platformFee = calculatePlatformFee($totalAmount); // Hàm từ file helper
    $netEarnings = $totalAmount - $platformFee;

    // 6. CẬP NHẬT ĐƠN HÀNG (Completed)
    $updateOrder = $conn->prepare("
        UPDATE Orders 
        SET Status = 'Completed', 
            CompletedAt = NOW(),
            PlatformFee = ?,
            NetEarnings = ?
        WHERE OrderID = ?
    ");
    $updateOrder->bind_param("ddi", $platformFee, $netEarnings, $orderId);
    $updateOrder->execute();

    // 7. CỘNG TIỀN VÀO VÍ SHOP
    $updateWallet = $conn->prepare("UPDATE Users SET AccountBalance = AccountBalance + ? WHERE UserID = ?");
    $updateWallet->bind_param("di", $netEarnings, $shopId);
    $updateWallet->execute();

    // 8. GHI LỊCH SỬ GIAO DỊCH (TRANSACTIONS)
    // 8.1 Ghi nhận doanh thu (Income)
    $transIncome = $conn->prepare("
        INSERT INTO ShopTransactions (UserID, OrderID, Type, Amount, Description) 
        VALUES (?, ?, 'income', ?, ?)
    ");
    $descInc = "Doanh thu từ đơn hàng #$orderId";
    $transIncome->bind_param("iids", $shopId, $orderId, $totalAmount, $descInc);
    $transIncome->execute();

    // 8.2 Ghi nhận trừ phí sàn (Fee)
    $transFee = $conn->prepare("
        INSERT INTO ShopTransactions (UserID, OrderID, Type, Amount, Description) 
        VALUES (?, ?, 'fee', ?, ?)
    ");
    $descFee = "Phí sàn (commission) đơn hàng #$orderId";
    // Lưu ý: Lưu số âm hoặc dương tùy quy ước, ở đây mình lưu số dương vào cột Amount nhưng Type là 'fee'
    $transFee->bind_param("iids", $shopId, $orderId, $platformFee, $descFee);
    $transFee->execute();

    // 9. Ghi lịch sử trạng thái đơn
    $hist = $conn->prepare("INSERT INTO OrderStatusHistory (OrderID, OldStatus, NewStatus, Note, ChangedByUserID) VALUES (?, 'Shipped', 'Completed', 'Khách hàng xác nhận đã nhận cá khỏe mạnh.', ?)");
    $hist->bind_param("ii", $orderId, $userId);
    $hist->execute();

    $conn->commit();
    echo json_encode(['success' => true, 'message' => 'Đã xác nhận nhận hàng! Shop đã nhận được tiền.']);

} catch (Exception $e) {
    $conn->rollback();
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
?>