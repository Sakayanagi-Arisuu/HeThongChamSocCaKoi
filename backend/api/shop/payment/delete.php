<?php
require_once '../../config/db.php';

$id = $_GET['PaymentID'] ?? null;
if (!$id) {
    echo json_encode(["error" => "PaymentID required"]);
    exit;
}

$sql = "DELETE FROM Payment WHERE PaymentID=?";
$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $id);

if ($stmt->execute()) {
    echo json_encode(["message" => "Payment deleted"]);
} else {
    echo json_encode(["error" => "Failed to delete record"]);
}
