<?php
// backend/api/customer/feeding_schedules/delete.php
require_once '../../../../includes/db.php';
session_start();
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

$redirect = (int)($_GET['redirect'] ?? 1);

function out_json($ok, $msg='') {
  header('Content-Type: application/json; charset=utf-8');
  echo json_encode($ok ? ['success'=>true] : ['success'=>false,'error'=>$msg], JSON_UNESCAPED_UNICODE);
  exit;
}

try {
  if (!isset($_SESSION['username'])) {
    if ($redirect) { header("Location: /HeThongChamSocCaKoi/frontend/auth/login.php"); exit; }
    out_json(false, 'Unauthorized');
  }

  $FeedID = (int)($_GET['id'] ?? 0);
  if ($FeedID <= 0) { if ($redirect) { header("Location: /HeThongChamSocCaKoi/frontend/customer/feeding_schedules.php"); exit; } out_json(false, 'Thiếu FeedID'); }

  // user
  $st = $conn->prepare("SELECT UserID FROM Users WHERE Username=?");
  $st->bind_param("s", $_SESSION['username']);
  $st->execute();
  $u = $st->get_result()->fetch_assoc();
  if (!$u) { if ($redirect) { header("Location: /HeThongChamSocCaKoi/frontend/customer/feeding_schedules.php"); exit; } out_json(false, 'Không tìm thấy user'); }
  $user_id = (int)$u['UserID'];

  // quyền sở hữu
  $q = "SELECT 1
        FROM FeedingSchedule FS
        JOIN KoiFish KF ON FS.FishID = KF.FishID
        JOIN Pond P ON KF.PondID = P.PondID
        WHERE FS.FeedID=? AND P.UserID=?";
  $st = $conn->prepare($q);
  $st->bind_param("ii", $FeedID, $user_id);
  $st->execute();
  if (!$st->get_result()->fetch_assoc()) {
    if ($redirect) { header("Location: /HeThongChamSocCaKoi/frontend/customer/feeding_schedules.php"); exit; }
    out_json(false, 'Không có quyền xoá lịch này');
  }

  $st = $conn->prepare("DELETE FROM FeedingSchedule WHERE FeedID=?");
  $st->bind_param("i", $FeedID);
  $st->execute();

  if ($redirect) {
    header("Location: /HeThongChamSocCaKoi/frontend/customer/feeding_schedules.php"); exit;
  } else {
    out_json(true);
  }

} catch (Throwable $e) {
  if ($redirect) {
    header("Location: /HeThongChamSocCaKoi/frontend/customer/feeding_schedules.php"); exit;
  } else {
    out_json(false, 'Lỗi hệ thống: '.$e->getMessage());
  }
}
