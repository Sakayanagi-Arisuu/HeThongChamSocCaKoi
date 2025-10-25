<?php
require_once '../../../config/db.php';

$sql = "SELECT w.*, p.Name AS PondName
        FROM WaterParameter w
        JOIN Pond p ON w.PondID = p.PondID
        ORDER BY w.RecordedAt DESC";
$result = $conn->query($sql);

$waterRecords = [];
while ($row = $result->fetch_assoc()) {
    $waterRecords[] = $row;
}
echo json_encode($waterRecords);
