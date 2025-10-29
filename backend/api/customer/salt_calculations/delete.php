<?php
// backend/api/customer/salt_calculations/delete.php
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

  $SaltID = (int)($_GET['id'] ?? 0);
  if ($SaltID <= 0) { if ($redirect) { header("Location: /HeThongChamSocCaKoi/frontend/customer/salt_calculations.php"); exit; } out_json(false, 'Thiếu SaltID'); }

  // user
  $st = $conn->prepare("SELECT UserID FROM Users WHERE Username=?");
  $st->bind_param("s", $_SESSION['username']);
  $st->execute();
  $u = $st->get_result()->fetch_assoc();
  if (!$u) { if ($redirect) { header("Location: /HeThongChamSocCaKoi/frontend/customer/salt_calculations.php"); exit; } out_json(false, 'Không tìm thấy user'); }
  $user_id = (int)$u['UserID'];

  // quyền sở hữu
  $q = "SELECT 1
        FROM SaltCalculation SC
        JOIN Pond P ON SC.PondID = P.PondID
        WHERE SC.SaltID=? AND P.UserID=?";
  $st = $conn->prepare($q);
  $st->bind_param("ii", $SaltID, $user_id);
  $st->execute();
  if (!$st->get_result()->fetch_assoc()) {
    if ($redirect) { header("Location: /HeThongChamSocCaKoi/frontend/customer/salt_calculations.php"); exit; }
    out_json(false, 'Không có quyền xoá bản ghi này');
  }

  $st = $conn->prepare("DELETE FROM SaltCalculation WHERE SaltID=?");
  $st->bind_param("i", $SaltID);
  $st->execute();

  if ($redirect) {
    header("Location: /HeThongChamSocCaKoi/frontend/customer/salt_calculations.php"); exit;
  } else {
    out_json(true);
  }

} catch (Throwable $e) {
  if ($redirect) {
    header("Location: /HeThongChamSocCaKoi/frontend/customer/salt_calculations.php"); exit;
  } else {
    out_json(false, 'Lỗi hệ thống: '.$e->getMessage());
  }
}
