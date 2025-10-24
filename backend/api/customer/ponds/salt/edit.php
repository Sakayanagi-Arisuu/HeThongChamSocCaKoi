<?php
require_once '../../../config/db.php';
$data = json_decode(file_get_contents("php://input"), true);

$sql = "UPDATE SaltCalculation 
        SET PondID=?, SaltRequired=?, Note=? 
        WHERE SaltID=?";
$stmt = $conn->prepare($sql);
$stmt->bind_param("idsi", $data['PondID'], $data['SaltRequired'], $data['Note'], $data['SaltID']);

if ($stmt->execute()) {
    echo json_encode(["message" => "Salt calculation updated"]);
} else {
    echo json_encode(["error" => "Failed to update record"]);
}
