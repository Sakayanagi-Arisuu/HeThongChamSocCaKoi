<?php
require_once '../../../config/db.php';

$id = $_GET['SaltID'] ?? null;
if (!$id) {
    echo json_encode(["error" => "SaltID required"]);
    exit;
}

$sql = "DELETE FROM SaltCalculation WHERE SaltID=?";
$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $id);

if ($stmt->execute()) {
    echo json_encode(["message" => "Salt record deleted"]);
} else {
    echo json_encode(["error" => "Failed to delete record"]);
}
