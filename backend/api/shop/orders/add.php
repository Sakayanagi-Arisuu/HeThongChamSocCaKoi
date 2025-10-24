<?php
require_once '../../config/db.php';
$data = json_decode(file_get_contents("php://input"), true);

// 1. Thêm đơn hàng
$sql = "INSERT INTO Orders (UserID, TotalAmount, Status) VALUES (?, ?, ?)";
$stmt = $conn->prepare($sql);
$stmt->bind_param("ids", $data['UserID'], $data['TotalAmount'], $data['Status']);
$stmt->execute();
$orderID = $conn->insert_id;

// 2. Thêm chi tiết đơn hàng
foreach ($data['Items'] as $item) {
    $sql2 = "INSERT INTO OrderDetail (OrderID, ProductID, Quantity, UnitPrice)
             VALUES (?, ?, ?, ?)";
    $stmt2 = $conn->prepare($sql2);
    $stmt2->bind_param("iiid", $orderID, $item['ProductID'], $item['Quantity'], $item['UnitPrice']);
    $stmt2->execute();
}

echo json_encode(["message" => "Order created", "OrderID" => $orderID]);
