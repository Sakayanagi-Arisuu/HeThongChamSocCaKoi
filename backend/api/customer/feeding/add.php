<?php
require_once '../../../config/db.php';

$data = json_decode(file_get_contents("php://input"), true);

$sql = "INSERT INTO FeedingSchedule (FishID, FeedTime, FoodType, Amount)
        VALUES (?, ?, ?, ?)";
$stmt = $conn->prepare($sql);
$stmt->bind_param("issd", $data['FishID'], $data['FeedTime'], $data['FoodType'], $data['Amount']);

if ($stmt->execute()) {
    echo json_encode(["message" => "Feeding schedule added successfully"]);
} else {
    echo json_encode(["error" => "Failed to add feeding schedule"]);
}
