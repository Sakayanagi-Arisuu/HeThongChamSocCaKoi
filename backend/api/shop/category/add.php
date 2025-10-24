<?php
require_once '../../config/db.php';
$data = json_decode(file_get_contents("php://input"), true);

$sql = "INSERT INTO Category (CategoryName) VALUES (?)";
$stmt = $conn->prepare($sql);
$stmt->bind_param("s", $data['CategoryName']);

if ($stmt->execute()) {
    echo json_encode(["message" => "Category added successfully"]);
} else {
    echo json_encode(["error" => "Failed to add category"]);
}
