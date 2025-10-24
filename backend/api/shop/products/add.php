<?php
require_once '../../config/db.php';
$data = json_decode(file_get_contents("php://input"), true);

$sql = "INSERT INTO Product (CategoryID, Name, Description, Price, Stock, ImageURL)
        VALUES (?, ?, ?, ?, ?, ?)";
$stmt = $conn->prepare($sql);
$stmt->bind_param("issdis", 
    $data['CategoryID'], $data['Name'], $data['Description'], 
    $data['Price'], $data['Stock'], $data['ImageURL']
);

if ($stmt->execute()) {
    echo json_encode(["message" => "Product added successfully"]);
} else {
    echo json_encode(["error" => "Failed to add product"]);
}
