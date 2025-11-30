<?php
// D:\Xampp\htdocs\HeThongChamSocCaKoi\backend\api\shop\order_process\resolve_dispute.php

require_once '../../../../includes/db.php';
// Lưu ý: Không cần fee_calculator nữa vì việc tính phí nền tảng do Admin xử lý riêng
session_start();
header('Content-Type: application/json');

// 1. Kiểm tra quyền Shop
if (!isset($_SESSION['userid']) || $_SESSION['role'] !== 'Shop') {
    echo json_encode(['success' => false, 'error' => 'Không có quyền truy cập.']);
    exit;
}

$shopId = (int)$_SESSION['userid'];
$data   = json_decode(file_get_contents('php://input'), true);

$orderId = isset($data['order_id']) ? (int)$data['order_id'] : 0;
$action  = isset($data['action']) ? $data['action'] : ''; // 'refund' hoặc 'reject'
$reply   = isset($data['reply']) ? trim($data['reply']) : ''; // Lời nhắn của Shop

if ($orderId <= 0 || !in_array($action, ['refund', 'reject'], true)) {
    echo json_encode(['success' => false, 'error' => 'Dữ liệu không hợp lệ.']);
    exit;
}

try {
    $conn->begin_transaction();

    // 2. Kiểm tra đơn hàng (Phải là của Shop này và đang ở trạng thái Dispute)
    // Lấy thêm TotalAmount + CustomerID để dùng cho hoàn tiền
    $checkSql = "
        SELECT 
            o.OrderID, 
            o.Status, 
            o.TotalAmount,
            o.UserID AS CustomerID
        FROM Orders o
        JOIN OrderDetail od ON o.OrderID = od.OrderID
        JOIN Product p ON od.ProductID = p.ProductID
        WHERE o.OrderID = ? 
          AND p.ShopID = ? 
          AND o.Status = 'Dispute'
        LIMIT 1
    ";
    $stmt = $conn->prepare($checkSql);
    $stmt->bind_param("ii", $orderId, $shopId);
    $stmt->execute();
    $order = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$order) {
        throw new Exception("Đơn hàng không tồn tại hoặc không ở trạng thái khiếu nại.");
    }

    $totalAmount = (float)$order['TotalAmount'];
    $customerId  = (int)$order['CustomerID'];

    // 3. XỬ LÝ THEO HÀNH ĐỘNG
    if ($action === 'refund') {
        // --- TRƯỜNG HỢP 1: SHOP CHẤP NHẬN HOÀN TIỀN (SHOP THUA) ---
        // Y HỆT LOGIC Admin -> customer_win trong final_verdict.php

        // 1) Cập nhật trạng thái đơn -> Refunded
        $upd = $conn->prepare("UPDATE Orders SET Status = 'Refunded' WHERE OrderID = ?");
        $upd->bind_param("i", $orderId);
        $upd->execute();
        $upd->close();

        // 2) Hoàn 100% tiền cho khách (về ví KoiPay)
        $stmtRefundCus = $conn->prepare("
            UPDATE Users 
            SET AccountBalance = AccountBalance + ? 
            WHERE UserID = ?
        ");
        $stmtRefundCus->bind_param("di", $totalAmount, $customerId);
        $stmtRefundCus->execute();
        $stmtRefundCus->close();

        // 3) Tính phí phạt cho Shop (bù phí cổng thanh toán) – giống Admin
        $penaltyRate   = 0.02; // 2%
        $penaltyAmount = $totalAmount * $penaltyRate;

        $stmtPenalty = $conn->prepare("
            UPDATE Users
            SET AccountBalance = AccountBalance - ?
            WHERE UserID = ?
        ");
        $stmtPenalty->bind_param("di", $penaltyAmount, $shopId);
        $stmtPenalty->execute();
        $stmtPenalty->close();

        // 4) Ghi log giao dịch (nếu có bảng tương ứng)

        // 4a. Log vào ShopTransactions: phí phạt
        $checkShopTrans = $conn->query("SHOW TABLES LIKE 'ShopTransactions'");
        if ($checkShopTrans && $checkShopTrans->num_rows > 0) {
            $descPenalty = "Phạt thua kiện đơn #$orderId (Shop tự chấp nhận hoàn tiền)";
            $stmtLogShop = $conn->prepare("
                INSERT INTO ShopTransactions (UserID, OrderID, Type, Amount, Description)
                VALUES (?, ?, 'fee', ?, ?)
            ");
            $stmtLogShop->bind_param("iids", $shopId, $orderId, $penaltyAmount, $descPenalty);
            $stmtLogShop->execute();
            $stmtLogShop->close();
        }

        // 4b. Log vào CustomerTransactions: hoàn tiền
        $checkCusTrans = $conn->query("SHOW TABLES LIKE 'CustomerTransactions'");
        if ($checkCusTrans && $checkCusTrans->num_rows > 0) {
            $descRefund = "Hoàn tiền đơn #$orderId (Shop chấp nhận khiếu nại)";
            $stmtLogCus = $conn->prepare("
                INSERT INTO CustomerTransactions (UserID, OrderID, Type, Amount, Description)
                VALUES (?, ?, 'refund', ?, ?)
            ");
            $stmtLogCus->bind_param("iids", $customerId, $orderId, $totalAmount, $descRefund);
            $stmtLogCus->execute();
            $stmtLogCus->close();
        }

        // 5) Ghi log lịch sử trạng thái đơn
        $note = "Shop chấp nhận hoàn tiền cho khách. Lời nhắn: " . ($reply ?: '[Không có]');
        $stmtHist = $conn->prepare("
            INSERT INTO OrderStatusHistory (OrderID, OldStatus, NewStatus, Note, ChangedByUserID)
            VALUES (?, 'Dispute', 'Refunded', ?, ?)
        ");
        $stmtHist->bind_param("isi", $orderId, $note, $shopId);
        $stmtHist->execute();
        $stmtHist->close();

        $msg = "Đã chấp nhận hoàn tiền, tiền sẽ được hoàn vào ví khách. Đơn hàng đóng lại.";

    } else {
        // --- TRƯỜNG HỢP 2: SHOP TỪ CHỐI (GỬI LÊN ADMIN) ---
        // Tiền VẪN ĐANG GIỮ Ở SÀN, chưa về ví Shop hay ví Khách.

        // Cập nhật trạng thái AdminReview (Chờ Admin xử lý)
        $upd = $conn->prepare("UPDATE Orders SET Status = 'AdminReview' WHERE OrderID = ?");
        $upd->bind_param("i", $orderId);
        $upd->execute();
        $upd->close();

        // Ghi log lịch sử
        $note = "Shop từ chối khiếu nại. Chờ Admin phán quyết. Lý do từ chối: " . ($reply ?: '[Không có]');
        $stmtHist = $conn->prepare("
            INSERT INTO OrderStatusHistory (OrderID, OldStatus, NewStatus, Note, ChangedByUserID)
            VALUES (?, 'Dispute', 'AdminReview', ?, ?)
        ");
        $stmtHist->bind_param("isi", $orderId, $note, $shopId);
        $stmtHist->execute();
        $stmtHist->close();

        $msg = "Đã gửi phản hồi từ chối. Admin sẽ xem xét bằng chứng và đưa ra phán quyết cuối cùng.";
    }

    $conn->commit();
    echo json_encode(['success' => true, 'message' => $msg]);

} catch (Exception $e) {
    $conn->rollback();
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
?>
