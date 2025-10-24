<?php
include('../../../config/db.php');
$data = json_decode(file_get_contents('php://input'), true);
$id = intval($data['PondID']);
$stmt = $conn->prepare("UPDATE Pond SET Name=?, Volume=?, Description=? WHERE PondID=?");
$stmt->bind_param('sdis', $data['Name'], $data['Volume'], $data['Description'], $id);
echo json_encode(["success"=>$stmt->execute(), "err"=>$stmt->error]);