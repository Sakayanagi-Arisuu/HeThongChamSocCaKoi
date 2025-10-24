<?php
require_once '../../config/db.php';
$data = json_decode(file_get_contents("php://input"), true);

$sql = "UPDATE Category SET CategoryName=? WHERE CategoryID=?";
$stmt = $conn->prepare($sql);
$stmt->bind_param("si", $data['CategoryName'], $data['CategoryID']);

if ($stmt->execute()) {
    echo json_encode(["message" => "Category updated"]);
} else {
    echo json_encode(["error" => "Failed to update category"]);
}
