<?php
// /HeThongChamSocCaKoi/backend/api/customer/salt/list_plans.php
header('Content-Type: application/json; charset=utf-8');
if (session_status() === PHP_SESSION_NONE) session_start();

require_once '../../../../includes/db.php';

function json_error($msg,$code=400){
  http_response_code($code);
  echo json_encode(['success'=>false,'error'=>$msg], JSON_UNESCAPED_UNICODE);
  exit;
}
function need_login(){ if (empty($_SESSION['username'])) json_error('Unauthorized', 401); }
function current_user_id($conn){
  $u=$_SESSION['username']??null; if(!$u) return null;
  $st=$conn->prepare("SELECT UserID FROM Users WHERE Username=?");
  $st->bind_param("s",$u);
  $st->execute();
  $r=$st->get_result()->fetch_assoc();
  return $r['UserID']??null;
}
function assert_pond_owned($conn,$pondId,$userId){
  $st=$conn->prepare("SELECT PondID,PondName FROM Pond WHERE PondID=? AND UserID=?");
  $st->bind_param("ii",$pondId,$userId);
  $st->execute();
  $r=$st->get_result()->fetch_assoc();
  if(!$r) json_error('No permission',403);
  return $r['PondName'] ?? '';
}

need_login();
$userId = current_user_id($conn);
if(!$userId) json_error('Unauthorized', 401);

$pondId = (int)($_GET['pond'] ?? 0);
if ($pondId<=0) json_error('pond?');

$pondName = assert_pond_owned($conn,$pondId,$userId);

// params
$status = $_GET['status'] ?? 'active'; // active | history | all
$limit  = (int)($_GET['limit'] ?? 100);
if ($limit <= 0 || $limit > 500) $limit = 100;

$where = "PondID=? ";
if ($status === 'active') {
  $where .= "AND Status='active'";
} elseif ($status === 'history') {
  $where .= "AND Status IN ('done','cancelled')";
} else {
  // all: không lọc trạng thái
}

$sql = "SELECT PlanID, Mode, Purpose, VolumeLiters, StartPercent, TargetPercent, StepPercent, IntervalHours, Status, StartAt
        FROM SaltPlan
        WHERE $where
        ORDER BY StartAt DESC
        LIMIT ?";

$st = $conn->prepare($sql);
$st->bind_param("ii",$pondId,$limit);
$st->execute();
$rs = $st->get_result();

$out = [];
while($row = $rs->fetch_assoc()){
  $planId = (int)$row['PlanID'];
  $st2 = $conn->prepare("SELECT StepIndex, ExpectedSaltGrams, ExpectedPercentAfter 
                         FROM SaltDoseStep 
                         WHERE PlanID=? ORDER BY StepIndex ASC LIMIT 2");
  $st2->bind_param("i",$planId);
  $st2->execute();
  $r2 = $st2->get_result();
  $steps = [];
  while($s=$r2->fetch_assoc()){
    $steps[] = [
      'Index' => (int)$s['StepIndex'],
      'AddGrams' => (float)$s['ExpectedSaltGrams'],
      'EstSalinity' => (float)$s['ExpectedPercentAfter']
    ];
  }

  $out[] = [
    'PlanID' => $planId,
    'PondID' => $pondId,
    'PondName' => $pondName,
    'Status' => $row['Status'],
    'TargetSalinity' => (float)$row['TargetPercent'],
    'Volume' => (float)$row['VolumeLiters'],
    'StartDate' => $row['StartAt'],
    'Steps' => $steps
  ];
}

echo json_encode($out, JSON_UNESCAPED_UNICODE);
