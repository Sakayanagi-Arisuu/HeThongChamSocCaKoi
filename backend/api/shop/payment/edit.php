<?php
require_once '../../config/db.php';
$data = json_decode(file_get_contents("php://input"), true);

$sql = "UPDATE Payment 
        SET PaymentMethod=?, PaymentStatus=?, Amount=? 
        WHERE PaymentID=?";
$stmt = $conn->prepare($sql);
$stmt->bind_param("ssdi", 
    $data['PaymentMethod'], $data['PaymentStatus'], 
    $data['Amount'], $data['PaymentID']
);

if ($stmt->execute()) {
    echo json_encode(["message" => "Payment updated"]);
} else {
    echo json_encode(["error" => "Failed to update payment"]);
}
