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

$Phone = trim($data['Phone'] ?? '');
$Address = trim($data['Address'] ?? '');

// ✅ Lấy FullName hiện tại để không ghi đè nếu không gửi
$stmt_user = $conn->prepare("SELECT FullName FROM Users WHERE Username=?");
$stmt_user->bind_param("s", $username);
$stmt_user->execute();
$current = $stmt_user->get_result()->fetch_assoc();
$FullName = $current['FullName'] ?? '';

$stmt = $conn->prepare("UPDATE Users SET FullName=?, Phone=?, Address=? WHERE Username=?");
$stmt->bind_param("ssss", $FullName, $Phone, $Address, $username);

if ($stmt->execute()) {
  echo json_encode(['success' => true]);
} else {
  http_response_code(500);
  echo json_encode(['error' => 'Không thể cập nhật thông tin']);
}
