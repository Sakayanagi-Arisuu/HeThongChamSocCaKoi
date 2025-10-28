<?php
require_once '../../../../includes/db.php';
session_start();

if (!isset($_SESSION['username'])) {
  header("Location: /HeThongChamSocCaKoi/frontend/auth/login.php");
  exit;
}

$FishID = (int)($_GET['id'] ?? 0);

// chỉ xoá nếu cá thuộc hồ của user
$username = $_SESSION['username'];
$st = $conn->prepare("SELECT UserID FROM Users WHERE Username=?");
$st->bind_param("s", $username);
$st->execute();
$user = $st->get_result()->fetch_assoc();
if (!$user) {
  echo "<script>alert('Không tìm thấy user'); history.back();</script>";
  exit;
}
$user_id = (int)$user['UserID'];

$q = "SELECT 1
      FROM KoiFish KF
      JOIN Pond P ON KF.PondID = P.PondID
      WHERE KF.FishID=? AND P.UserID=?";
$st = $conn->prepare($q);
$st->bind_param("ii", $FishID, $user_id);
$st->execute();
if (!$st->get_result()->fetch_assoc()) {
  echo "<script>alert('Không có quyền xoá cá này'); window.location.href='/HeThongChamSocCaKoi/frontend/customer/kois.php';</script>";
  exit;
}

$conn->query("DELETE FROM KoiFish WHERE FishID = $FishID");
header("Location: /HeThongChamSocCaKoi/frontend/customer/kois.php");
exit;
