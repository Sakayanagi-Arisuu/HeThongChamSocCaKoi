<?php
require_once '../../../includes/db.php';
session_start();
header('Content-Type: application/json');

if (!isset($_SESSION['username'])) {
  echo json_encode(['error' => 'Chưa đăng nhập']);
  exit;
}

$username = $_SESSION['username'];
$user = $conn->prepare("SELECT UserID FROM Users WHERE Username=?");
$user->bind_param("s", $username);
$user->execute();
$uid = $user->get_result()->fetch_assoc()['UserID'];

$data = json_decode(file_get_contents("php://input"), true);
$productID = intval($data['ProductID']);
$quantity = intval($data['Quantity'] ?? 1);

$stmt = $conn->prepare("SELECT * FROM Cart WHERE UserID=? AND ProductID=?");
$stmt->bind_param("ii", $uid, $productID);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows > 0) {
  $update = $conn->prepare("UPDATE Cart SET Quantity = Quantity + ? WHERE UserID=? AND ProductID=?");
  $update->bind_param("iii", $quantity, $uid, $productID);
  $update->execute();
} else {
  $insert = $conn->prepare("INSERT INTO Cart (UserID, ProductID, Quantity) VALUES (?, ?, ?)");
  $insert->bind_param("iii", $uid, $productID, $quantity);
  $insert->execute();
}

echo json_encode(['success' => true]);
