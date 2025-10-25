<?php
include('../../../config/db.php');
$data = json_decode(file_get_contents('php://input'), true);
$id = intval($data['FishID']);
$stmt = $conn->prepare("UPDATE KoiFish SET Name=?, Age=?, Length=?, Weight=?, Color=?, HealthStatus=? WHERE FishID=?");
$stmt->bind_param('siddssi', $data['Name'], $data['Age'], $data['Length'], $data['Weight'], $data['Color'], $data['HealthStatus'], $id);
echo json_encode(["success"=>$stmt->execute(), "err"=>$stmt->error]);