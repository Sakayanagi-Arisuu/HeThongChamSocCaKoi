<?php
require_once '../../config/db.php';

$sql = "SELECT p.*, u.FullName, o.OrderDate
        FROM Payment p
        JOIN Users u ON p.UserID = u.UserID
        JOIN Orders o ON p.OrderID = o.OrderID
        ORDER BY p.PaymentDate DESC";
$result = $conn->query($sql);

$payments = [];
while ($row = $result->fetch_assoc()) {
    $payments[] = $row;
}
echo json_encode($payments);
