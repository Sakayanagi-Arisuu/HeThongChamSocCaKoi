<?php
// D:\Xampp\htdocs\HeThongChamSocCaKoi\backend\api\admin\auto_cancel_overdue.php
require_once '../../../includes/db.php';
header('Content-Type: application/json');

// Script này quét đơn Processing quá 3 ngày -> Hủy & Hoàn tiền
try {
    $days = 3;
    $sql = "SELECT OrderID, UserID, TotalAmount, PaymentStatus FROM Orders WHERE Status = 'Processing' AND OrderDate < DATE_SUB(NOW(), INTERVAL ? DAY)";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $days);
    $stmt->execute();
    $res = $stmt->get_result();
    
    $count = 0;
    while ($row = $res->fetch_assoc()) {
        $conn->begin_transaction();
        try {
            if ($row['PaymentStatus'] === 'PAID') {
                $uid = $row['UserID'];
                $amt = $row['TotalAmount'];
                $conn->query("UPDATE Users SET AccountBalance = AccountBalance + $amt WHERE UserID = $uid");
                $conn->query("INSERT INTO CustomerTransactions (UserID, OrderID, Type, Amount, Description) VALUES ($uid, {$row['OrderID']}, 'refund', $amt, 'Auto Refund Overdue')");
            }
            
            $conn->query("UPDATE Orders SET Status = 'Cancelled', Note = CONCAT(COALESCE(Note,''), ' [System Auto Cancel]') WHERE OrderID = {$row['OrderID']}");
            $conn->commit();
            $count++;
        } catch (Exception $e) {
            $conn->rollback();
        }
    }
    echo json_encode(['success' => true, 'processed' => $count]);
} catch (Exception $e) {
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
?>