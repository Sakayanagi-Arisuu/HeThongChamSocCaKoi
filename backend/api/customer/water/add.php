<?php
require_once '../../../config/db.php';
$data = json_decode(file_get_contents("php://input"), true);

$sql = "INSERT INTO WaterParameter (PondID, pH, Temperature, Ammonia, Nitrate)
        VALUES (?, ?, ?, ?, ?)";
$stmt = $conn->prepare($sql);
$stmt->bind_param("idddd", $data['PondID'], $data['pH'], $data['Temperature'], $data['Ammonia'], $data['Nitrate']);

if ($stmt->execute()) {
    echo json_encode(["message" => "Water parameter added successfully"]);
} else {
    echo json_encode(["error" => "Failed to add record"]);
}
