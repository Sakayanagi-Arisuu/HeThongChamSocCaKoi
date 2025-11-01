<?php
require_once '../../../../includes/db.php';
header('Content-Type: application/json; charset=utf-8');

$id = intval($_GET['id'] ?? 0);
if ($id <= 0) {
  echo json_encode(['error' => 'Thiếu ID sản phẩm']);
  exit;
}

$stmt = $conn->prepare("SELECT p.*, c.CategoryName FROM Product p 
  LEFT JOIN Category c ON p.CategoryID = c.CategoryID WHERE p.ProductID=?");
$stmt->bind_param("i", $id);
$stmt->execute();
$product = $stmt->get_result()->fetch_assoc();

if (!$product) {
  echo json_encode(['error' => 'Không tìm thấy sản phẩm']);
  exit;
}

$product['ImageURL'] = '/' . ltrim($product['ImageURL'], '/');
echo json_encode($product, JSON_UNESCAPED_UNICODE);
