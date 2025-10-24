<?php
require_once '../../config/db.php';

$id = $_GET['ProductID'] ?? null;
if (!$id) {
    echo json_encode(["error" => "ProductID required"]);
    exit;
}

$sql = "DELETE FROM Product WHERE ProductID=?";
$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $id);

if ($stmt->execute()) {
    echo json_encode(["message" => "Product deleted"]);
} else {
    echo json_encode(["error" => "Failed to delete product"]);
}
