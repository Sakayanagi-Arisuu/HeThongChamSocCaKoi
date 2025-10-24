<?php
require_once '../../config/db.php';
$data = json_decode(file_get_contents("php://input"), true);

$sql = "INSERT INTO Payment (UserID, OrderID, PaymentMethod, PaymentStatus, Amount)
        VALUES (?, ?, ?, ?, ?)";
$stmt = $conn->prepare($sql);
$stmt->bind_param("i ss sd", 
    $data['UserID'], $data['OrderID'], $data['PaymentMethod'], 
    $data['PaymentStatus'], $data['Amount']
);

if ($stmt->execute()) {
    echo json_encode(["message" => "Payment recorded"]);
} else {
    echo json_encode(["error" => "Failed to record payment"]);
}
