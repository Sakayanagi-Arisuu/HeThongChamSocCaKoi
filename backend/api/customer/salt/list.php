<?php
require_once '../../../config/db.php';

$sql = "SELECT s.*, p.Name AS PondName
        FROM SaltCalculation s
        JOIN Pond p ON s.PondID = p.PondID
        ORDER BY s.DateCalculated DESC";
$result = $conn->query($sql);

$saltRecords = [];
while ($row = $result->fetch_assoc()) {
    $saltRecords[] = $row;
}
echo json_encode($saltRecords);
