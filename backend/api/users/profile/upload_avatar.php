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

if (!isset($_FILES['avatar'])) {
  http_response_code(400);
  echo json_encode(['error' => 'Không có file tải lên']);
  exit;
}

$uploadDir = '../../../../uploads/avatars/';
if (!is_dir($uploadDir)) mkdir($uploadDir, 0777, true);

$file = $_FILES['avatar'];
$ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
$allowed = ['jpg','jpeg','png','gif','webp'];

if (!in_array($ext, $allowed)) {
  http_response_code(400);
  echo json_encode(['error' => 'Định dạng ảnh không hợp lệ']);
  exit;
}

$newName = $username . '_' . time() . '.' . $ext;
$path = $uploadDir . $newName;

if (!move_uploaded_file($file['tmp_name'], $path)) {
  http_response_code(500);
  echo json_encode(['error' => 'Không thể lưu ảnh']);
  exit;
}

/* SAVE INTO DB — ONLY SAVE FILE NAME */
$stmt = $conn->prepare("UPDATE Users SET AvatarURL=? WHERE Username=?");
$stmt->bind_param("ss", $newName, $username);
$stmt->execute();

/* UPDATE SESSION */
$_SESSION['avatarurl'] = $newName;

/* RETURN FULL URL */
echo json_encode([
  'success' => true,
  'avatar' => '/HeThongChamSocCaKoi/uploads/avatars/' . $newName
]);
