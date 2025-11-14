<?php
// /HeThongChamSocCaKoi/backend/api/customer/salt/create_plan.php
header('Content-Type: application/json; charset=utf-8');
if (session_status() === PHP_SESSION_NONE) session_start();

require_once '../../../../includes/db.php'; // $conn (mysqli)

function json_error($msg, $code=400){
  http_response_code($code);
  echo json_encode(['success'=>false,'error'=>$msg], JSON_UNESCAPED_UNICODE);
  exit;
}
function need_login(){
  if (empty($_SESSION['username'])) json_error('Unauthorized', 401);
}
function current_user_id($conn){
  $u = $_SESSION['username'] ?? null;
  if (!$u) return null;
  $stmt = $conn->prepare("SELECT UserID FROM Users WHERE Username=?");
  $stmt->bind_param("s",$u);
  $stmt->execute();
  $res = $stmt->get_result()->fetch_assoc();
  return $res['UserID'] ?? null;
}
function assert_pond_owned($conn,$pondId,$userId){
  $stmt = $conn->prepare("SELECT PondID FROM Pond WHERE PondID=? AND UserID=?");
  $stmt->bind_param("ii",$pondId,$userId);
  $stmt->execute();
  $res = $stmt->get_result()->fetch_assoc();
  if (!$res) json_error('Bạn không có quyền với hồ này', 403);
}

need_login();
$userId = current_user_id($conn);
if(!$userId) json_error('Unauthorized', 401);

$raw = file_get_contents('php://input');
$in = json_decode($raw, true);
if (!$in) json_error('Payload không hợp lệ');

// ==== Nhận dữ liệu ====
$PondID = (int)($in['PondID'] ?? 0);
$Mode   = $in['Mode']   ?? 'main';        // 'main'|'hospital'|'dip'
$Purpose= $in['Purpose']?? 'stabilize';   // 'stabilize'|'nitrite'|'treat'|'prophylaxis'|'dip'
$HasFry = !empty($in['HasFry']) ? 1 : 0;
$HasPlants = !empty($in['HasPlants']) ? 1 : 0;
$VolumeLiters = (float)($in['VolumeLiters'] ?? $in['Volume'] ?? 0);
$StartPercent = (float)($in['StartPercent'] ?? $in['CurrentSalinity'] ?? 0);
$TargetPercent= (float)($in['TargetPercent'] ?? $in['TargetSalinity'] ?? 0);
$StepPercent  = (float)($in['StepPercent'] ?? $in['summary']['step'] ?? 0.10);
$IntervalHours= (int)($in['IntervalHours'] ?? 12);
$Note         = trim($in['Note'] ?? '');
$ReduceByWaterChange = !empty($in['ReduceByWaterChange']) ? 1 : 0;
$WaterChange  = $in['WaterChange'] ?? null; // {Fraction, Liters}
$Steps        = $in['Steps'] ?? [];

if ($PondID<=0 || $VolumeLiters<=0 || $TargetPercent<=0){
  json_error('Thiếu dữ liệu bắt buộc (PondID, VolumeLiters, TargetPercent)');
}
assert_pond_owned($conn, $PondID, $userId);

// ==== Tạo SaltPlan ====
$stmt = $conn->prepare("INSERT INTO SaltPlan
  (PondID, Mode, Purpose, HasFry, HasPlants, VolumeLiters, StartPercent, TargetPercent, StepPercent, IntervalHours, Status, StartAt, Note)
  VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'active', NOW(), ?)");
$stmt->bind_param(
  "issiiddddis",
  $PondID, $Mode, $Purpose, $HasFry, $HasPlants,
  $VolumeLiters, $StartPercent, $TargetPercent,
  $StepPercent, $IntervalHours, $Note
);
if(!$stmt->execute()) json_error('DB error (plan): '.$stmt->error, 500);

$planId = $stmt->insert_id;

// ==== Nếu là giảm muối => lưu đầy đủ các bước thay nước ====
if ($ReduceByWaterChange && is_array($Steps) && count($Steps)) {
  $stmt2 = $conn->prepare("INSERT INTO SaltDoseStep
    (PlanID, StepIndex, ScheduledAt, DeltaPercent, ExpectedSaltGrams, ExpectedPercentAfter, WaterChangeLiters)
    VALUES (?, ?, ?, 0, 0, ?, ?)");
  foreach ($Steps as $s) {
    $idx = (int)($s['StepIndex'] ?? 1);
    $scheduledAt = $s['ScheduledAt'] ?? date('Y-m-d H:i:s');
    $after = (float)($s['ExpectedPercentAfter'] ?? null);
    $liters = (float)($s['WaterChangeLiters'] ?? 0);
    if ($idx<=0) continue;
    $stmt2->bind_param("iisdd", $planId, $idx, $scheduledAt, $after, $liters);
    if(!$stmt2->execute()) json_error('DB error (step-reduce): '.$stmt2->error, 500);
  }
}
else {
  // ==== Chèn các step tăng muối ====
  if (!empty($Steps) && is_array($Steps)) {
    $stmt2 = $conn->prepare("INSERT INTO SaltDoseStep
      (PlanID, StepIndex, ScheduledAt, DeltaPercent, ExpectedSaltGrams, ExpectedPercentAfter)
      VALUES (?, ?, ?, ?, ?, ?)");
    foreach ($Steps as $s) {
      $idx = (int)($s['StepIndex'] ?? $s['Day'] ?? 0);
      $scheduledAt = $s['ScheduledAt'] ?? date('Y-m-d H:i:s');
      $dPct = (float)($s['DeltaPercent'] ?? $s['AddPercent'] ?? 0);
      $grams = (float)($s['ExpectedSaltGrams'] ?? $s['AddGrams'] ?? 0);
      $estPct= (float)($s['ExpectedPercentAfter'] ?? $s['EstSalinity'] ?? 0);
      if ($idx<=0) continue;
      $stmt2->bind_param("iisddd", $planId, $idx, $scheduledAt, $dPct, $grams, $estPct);
      if(!$stmt2->execute()) json_error('DB error (step): '.$stmt2->error, 500);
    }
  }
}

echo json_encode(['success'=>true,'PlanID'=>$planId], JSON_UNESCAPED_UNICODE);
