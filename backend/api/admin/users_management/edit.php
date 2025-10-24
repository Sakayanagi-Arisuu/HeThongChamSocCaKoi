<?php
include('../../includes/db.php');

$data = json_decode(file_get_contents("php://input"), true);
$UserID = $data['UserID'];

$sql = "UPDATE Users SET FullName=?, Email=?, Username=?, Phone=?, Address=?, Role=? WHERE UserID=?";
$stmt = $conn->prepare($sql);
$stmt->bind_param("ssssssi", $data['FullName'], $data['Email'], $data['Username'], $data['Phone'], $data['Address'], $data['Role'], $UserID);

echo json_encode(["success" => $stmt->execute()]);
?>
