<?php
require_once '../../../config/db.php';

$sql = "SELECT f.*, k.Name AS FishName 
        FROM FeedingSchedule f
        JOIN KoiFish k ON f.FishID = k.FishID";
$stmt = $conn->prepare($sql);
$stmt->execute();
$result = $stmt->get_result();

$feedings = [];
while ($row = $result->fetch_assoc()) {
    $feedings[] = $row;
}

echo json_encode($feedings);
