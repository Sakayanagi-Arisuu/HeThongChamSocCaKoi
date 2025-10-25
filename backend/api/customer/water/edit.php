<?php
require_once '../../../config/db.php';
$data = json_decode(file_get_contents("php://input"), true);

$sql = "UPDATE WaterParameter 
        SET PondID=?, pH=?, Temperature=?, Ammonia=?, Nitrate=? 
        WHERE ParameterID=?";
$stmt = $conn->prepare($sql);
$stmt->bind_param("iddddi", $data['PondID'], $data['pH'], $data['Temperature'], 
                  $data['Ammonia'], $data['Nitrate'], $data['ParameterID']);

if ($stmt->execute()) {
    echo json_encode(["message" => "Water parameter updated"]);
} else {
    echo json_encode(["error" => "Failed to update record"]);
}
