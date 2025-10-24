<?php
require_once '../../config/db.php';

$sql = "SELECT p.*, c.CategoryName 
        FROM Product p 
        LEFT JOIN Category c ON p.CategoryID = c.CategoryID
        ORDER BY ProductID DESC";
$result = $conn->query($sql);

$products = [];
while ($row = $result->fetch_assoc()) {
    $products[] = $row;
}

echo json_encode($products);
