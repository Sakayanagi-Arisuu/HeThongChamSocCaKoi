<?php
error_reporting(E_ALL);
ini_set('display_errors', '0');

require_once '../../../../includes/db.php';
session_start();
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

// --- Kiểm tra đăng nhập ---
if (!isset($_SESSION['username'])) {
  header("Location: /HeThongChamSocCaKoi/frontend/auth/login.php");
  exit;
}

try {
  $FishID = (int)($_GET['id'] ?? 0);
  if ($FishID <= 0) {
    echo "<script>alert('ID cá không hợp lệ'); history.back();</script>";
    exit;
  }

  // Lấy user ID
  $username = $_SESSION['username'];
  $st = $conn->prepare("SELECT UserID FROM Users WHERE Username=?");
  $st->bind_param("s", $username);
  $st->execute();
  $user = $st->get_result()->fetch_assoc();
  if (!$user) {
    echo "<script>alert('Không tìm thấy tài khoản người dùng'); history.back();</script>";
    exit;
  }
  $user_id = (int)$user['UserID'];

  // Kiểm tra quyền sở hữu cá
  $q = "SELECT KF.FishID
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

  // Xoá ảnh (nếu có)
  $getImg = $conn->prepare("SELECT ImageURL FROM KoiFish WHERE FishID=?");
  $getImg->bind_param("i", $FishID);
  $getImg->execute();
  $img = $getImg->get_result()->fetch_assoc();
  if ($img && !empty($img['ImageURL'])) {
    $path = $_SERVER['DOCUMENT_ROOT'] . parse_url($img['ImageURL'], PHP_URL_PATH);
    if (file_exists($path)) @unlink($path);
  }

  // Xoá cá khỏi DB
  $del = $conn->prepare("DELETE FROM KoiFish WHERE FishID=?");
  $del->bind_param("i", $FishID);
  $del->execute();

  // Redirect
  header("Location: /HeThongChamSocCaKoi/frontend/customer/kois.php");
  exit;

} catch (Throwable $e) {
  echo "<script>alert('Lỗi hệ thống: " . addslashes($e->getMessage()) . "'); history.back();</script>";
  exit;
}
?>
