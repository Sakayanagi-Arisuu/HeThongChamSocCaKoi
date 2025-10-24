<?php
require_once '../../../config/db.php';

$data = json_decode(file_get_contents("php://input"), true);

$sql = "UPDATE FeedingSchedule 
        SET FishID=?, FeedTime=?, FoodType=?, Amount=? 
        WHERE FeedID=?";
$stmt = $conn->prepare($sql);
$stmt->bind_param("issdi", $data['FishID'], $data['FeedTime'], $data['FoodType'], $data['Amount'], $data['FeedID']);

if ($stmt->execute()) {
    echo json_encode(["message" => "Feeding schedule updated successfully"]);
} else {
    echo json_encode(["error" => "Failed to update feeding schedule"]);
}
