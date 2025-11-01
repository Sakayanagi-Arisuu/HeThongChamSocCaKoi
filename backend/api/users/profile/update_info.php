<?php
require_once '../../../../includes/db.php';
session_start();
header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['username'])) {
  http_response_code(401);
  echo json_encode(['error' => 'Unauthorized']);
  exit;
}

$username = $_SESSION['username'];
$data = json_decode(file_get_contents("php://input"), true);

$FullName = trim($data['FullName'] ?? '');
$Phone = trim($data['Phone'] ?? '');
$Address = trim($data['Address'] ?? '');

$stmt = $conn->prepare("UPDATE Users SET FullName=?, Phone=?, Address=? WHERE Username=?");
$stmt->bind_param("ssss", $FullName, $Phone, $Address, $username);
if ($stmt->execute()) {
  echo json_encode(['success' => true]);
} else {
  http_response_code(500);
  echo json_encode(['error' => 'Không thể cập nhật thông tin']);
}
