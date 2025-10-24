<?php
require_once '../../../config/db.php';
$data = json_decode(file_get_contents("php://input"), true);

if (!isset($data['PondID']) || !isset($data['SaltRequired'])) {
    echo json_encode(["error" => "PondID and SaltRequired are required"]);
    exit;
}

$sql = "INSERT INTO SaltCalculation (PondID, SaltRequired, Note)
        VALUES (?, ?, ?)";
$stmt = $conn->prepare($sql);
$stmt->bind_param("ids", $data['PondID'], $data['SaltRequired'], $data['Note']);

if ($stmt->execute()) {
    echo json_encode(["message" => "Salt calculation added successfully"]);
} else {
    echo json_encode(["error" => "Failed to add salt calculation"]);
}
