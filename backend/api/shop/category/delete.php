<?php
require_once '../../config/db.php';

$id = $_GET['CategoryID'] ?? null;
if (!$id) {
    echo json_encode(["error" => "CategoryID required"]);
    exit;
}

$sql = "DELETE FROM Category WHERE CategoryID=?";
$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $id);

if ($stmt->execute()) {
    echo json_encode(["message" => "Category deleted"]);
} else {
    echo json_encode(["error" => "Failed to delete category"]);
}
