<?php
require_once '../../../../includes/db.php';
session_start();
header('Content-Type: application/json; charset=utf-8');

function fail($msg,$code=400){ http_response_code($code); echo json_encode(['success'=>false,'error'=>$msg],JSON_UNESCAPED_UNICODE); exit; }

if (!isset($_SESSION['username'])) fail('Chưa đăng nhập', 401);
$st = $conn->prepare("SELECT Role FROM Users WHERE Username=?");
$st->bind_param("s", $_SESSION['username']);
$st->execute();
$role = $st->get_result()->fetch_assoc()['Role'] ?? 'Customer';
if (!in_array($role, ['Admin','Shop'])) fail('Không có quyền', 403);

$ProductID  = (int)($_POST['ProductID'] ?? 0);
$CategoryID = (int)($_POST['CategoryID'] ?? 0);
$Name       = trim($_POST['Name'] ?? '');
$Description= trim($_POST['Description'] ?? '');
$Price      = (float)($_POST['Price'] ?? 0);
$Stock      = (int)($_POST['Stock'] ?? 0);
$CurrentImg = $_POST['CurrentImageURL'] ?? null;

if ($ProductID<=0 || $Name==='' || $CategoryID<=0) fail('Thiếu dữ liệu');

$ImageURL = $CurrentImg;
if (!empty($_FILES['ImageFile']['name'])) {
  $uploadDir = '../../../../uploads/products/';
  if (!is_dir($uploadDir)) @mkdir($uploadDir, 0777, true);
  $ext = strtolower(pathinfo($_FILES['ImageFile']['name'], PATHINFO_EXTENSION));
  $allowed = ['jpg','jpeg','png','gif','webp'];
  if (!in_array($ext,$allowed)) fail('Định dạng ảnh không hợp lệ');
  if (!empty($_FILES['ImageFile']['size']) && $_FILES['ImageFile']['size'] > 5*1024*1024) fail('Ảnh quá 5MB');
  $newName = 'product_'.time().'_'.bin2hex(random_bytes(3)).'.'.$ext;
  if (!move_uploaded_file($_FILES['ImageFile']['tmp_name'], $uploadDir.$newName)) fail('Không lưu được ảnh');
  $ImageURL = '/HeThongChamSocCaKoi/uploads/products/'.$newName;
}

$st = $conn->prepare("UPDATE Product SET CategoryID=?, Name=?, Description=?, Price=?, Stock=?, ImageURL=? WHERE ProductID=?");
$st->bind_param("issdisi", $CategoryID, $Name, $Description, $Price, $Stock, $ImageURL, $ProductID);
$st->execute();

echo json_encode(['success'=>true], JSON_UNESCAPED_UNICODE);
