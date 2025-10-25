<?php
require_once '../../../config/db.php';

$id = $_GET['FeedID'] ?? null;
if (!$id) {
    echo json_encode(["error" => "FeedID required"]);
    exit;
}

$sql = "DELETE FROM FeedingSchedule WHERE FeedID=?";
$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $id);

if ($stmt->execute()) {
    echo json_encode(["message" => "Feeding schedule deleted"]);
} else {
    echo json_encode(["error" => "Failed to delete feeding schedule"]);
}
