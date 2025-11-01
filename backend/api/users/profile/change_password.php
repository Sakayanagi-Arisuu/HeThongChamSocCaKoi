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

$current = $data['current_password'] ?? '';
$new = $data['new_password'] ?? '';
$confirm = $data['confirm_password'] ?? '';

$stmt = $conn->prepare("SELECT PasswordHash FROM Users WHERE Username=?");
$stmt->bind_param("s", $username);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();

if (!$user || !password_verify($current, $user['PasswordHash'])) {
  http_response_code(400);
  echo json_encode(['error' => 'Mật khẩu hiện tại không đúng']);
  exit;
}

if ($new !== $confirm) {
  http_response_code(400);
  echo json_encode(['error' => 'Mật khẩu xác nhận không khớp']);
  exit;
}

$newHash = password_hash($new, PASSWORD_DEFAULT);
$st = $conn->prepare("UPDATE Users SET PasswordHash=? WHERE Username=?");
$st->bind_param("ss", $newHash, $username);
$st->execute();

echo json_encode(['success' => true]);
