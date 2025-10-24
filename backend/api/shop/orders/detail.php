<?php
require_once '../../config/db.php';
$orderID = $_GET['OrderID'] ?? null;

if (!$orderID) {
    echo json_encode(["error" => "OrderID required"]);
    exit;
}

$sql = "SELECT o.*, u.FullName 
        FROM Orders o 
        JOIN Users u ON o.UserID = u.UserID 
        WHERE o.OrderID = ?";
$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $orderID);
$stmt->execute();
$order = $stmt->get_result()->fetch_assoc();

$sql2 = "SELECT d.*, p.Name AS ProductName
         FROM OrderDetail d
         JOIN Product p ON d.ProductID = p.ProductID
         WHERE d.OrderID = ?";
$stmt2 = $conn->prepare($sql2);
$stmt2->bind_param("i", $orderID);
$stmt2->execute();
$details = $stmt2->get_result()->fetch_all(MYSQLI_ASSOC);

echo json_encode(["Order" => $order, "Details" => $details]);
