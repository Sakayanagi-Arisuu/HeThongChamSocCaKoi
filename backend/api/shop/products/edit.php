<?php
require_once '../../config/db.php';
$data = json_decode(file_get_contents("php://input"), true);

$sql = "UPDATE Product 
        SET CategoryID=?, Name=?, Description=?, Price=?, Stock=?, ImageURL=? 
        WHERE ProductID=?";
$stmt = $conn->prepare($sql);
$stmt->bind_param("issdisi", 
    $data['CategoryID'], $data['Name'], $data['Description'], 
    $data['Price'], $data['Stock'], $data['ImageURL'], $data['ProductID']
);

if ($stmt->execute()) {
    echo json_encode(["message" => "Product updated"]);
} else {
    echo json_encode(["error" => "Failed to update product"]);
}
