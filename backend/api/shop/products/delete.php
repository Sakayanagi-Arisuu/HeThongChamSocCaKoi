<?php
require_once '../../../../includes/db.php';
session_start();

if (!isset($_SESSION['username'])) {
  header("Location: /HeThongChamSocCaKoi/frontend/auth/login.php"); exit;
}
$st = $conn->prepare("SELECT Role FROM Users WHERE Username=?");
$st->bind_param("s", $_SESSION['username']);
$st->execute();
$role = $st->get_result()->fetch_assoc()['Role'] ?? 'Customer';
if (!in_array($role, ['Admin','Shop'])) {
  echo "<script>alert('Không có quyền xóa'); history.back();</script>"; exit;
}

$ProductID = (int)($_GET['id'] ?? 0);
if ($ProductID <= 0) { header("Location: /HeThongChamSocCaKoi/frontend/shop/products.php"); exit; }

$conn->query("DELETE FROM Product WHERE ProductID = ".$ProductID);
header("Location: /HeThongChamSocCaKoi/frontend/shop/products.php");
exit;
