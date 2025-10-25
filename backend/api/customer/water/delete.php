<?php
require_once '../../../config/db.php';

$id = $_GET['ParameterID'] ?? null;
if (!$id) {
    echo json_encode(["error" => "ParameterID required"]);
    exit;
}

$sql = "DELETE FROM WaterParameter WHERE ParameterID=?";
$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $id);

if ($stmt->execute()) {
    echo json_encode(["message" => "Water parameter deleted"]);
} else {
    echo json_encode(["error" => "Failed to delete record"]);
}
