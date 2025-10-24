<?php
include('../../../config/db.php');
$data = json_decode(file_get_contents('php://input'), true);
$stmt = $conn->prepare("INSERT INTO Pond (UserID, Name, Volume, Description) VALUES (?, ?, ?, ?)");
$stmt->bind_param('isds', $data['UserID'], $data['Name'], $data['Volume'], $data['Description']);
echo json_encode(["success"=>$stmt->execute(), "err"=>$stmt->error]);