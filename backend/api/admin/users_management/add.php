<?php
include('../../includes/db.php');

$data = json_decode(file_get_contents("php://input"), true);

$FullName = $data['FullName'];
$Email = $data['Email'];
$Username = $data['Username'];
$PasswordHash = password_hash($data['Password'], PASSWORD_BCRYPT);
$Phone = $data['Phone'];
$Address = $data['Address'];
$Role = $data['Role'];

$sql = "INSERT INTO Users (FullName, Email, Username, PasswordHash, Phone, Address, Role) 
        VALUES (?, ?, ?, ?, ?, ?, ?)";
$stmt = $conn->prepare($sql);
$stmt->bind_param("sssssss", $FullName, $Email, $Username, $PasswordHash, $Phone, $Address, $Role);

echo json_encode(["success" => $stmt->execute()]);
?>
