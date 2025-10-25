<?php
include('../../../config/db.php');
$data = json_decode(file_get_contents('php://input'), true);
$stmt = $conn->prepare("INSERT INTO KoiFish (PondID, Name, Age, Length, Weight, Color, HealthStatus) VALUES (?, ?, ?, ?, ?, ?, ?)");
$stmt->bind_param('isiddss', $data['PondID'], $data['Name'], $data['Age'], $data['Length'], $data['Weight'], $data['Color'], $data['HealthStatus']);
echo json_encode(["success"=>$stmt->execute(), "err"=>$stmt->error]);