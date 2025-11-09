<?php
// /HeThongChamSocCaKoi/backend/api/customer/salt/list_plans.php
// Trả danh sách kế hoạch theo trạng thái CHO TẤT CẢ hồ của user
header('Content-Type: application/json; charset=utf-8');
if (session_status()===PHP_SESSION_NONE) session_start();
require_once '../../../../includes/db.php';

function json_error($m,$c=400){ http_response_code($c); echo json_encode(['success'=>false,'error'=>$m], JSON_UNESCAPED_UNICODE); exit; }
function need_login(){ if (empty($_SESSION['username'])) json_error('Unauthorized', 401); }
function current_user_id($conn){
  $u=$_SESSION['username']??null; if(!$u) return null;
  $st=$conn->prepare("SELECT UserID FROM Users WHERE Username=?");
  $st->bind_param("s",$u); $st->execute();
  $r=$st->get_result()->fetch_assoc();
  return $r['UserID']??null;
}
need_login();
$userId = current_user_id($conn);
if(!$userId) json_error('Unauthorized', 401);

$status = $_GET['status'] ?? 'active'; // active | history | all
$limit  = (int)($_GET['limit'] ?? 300);
if ($limit <= 0 || $limit > 1000) $limit = 300;

$where = "po.UserID=?";
if ($status === 'active') {
  $where .= " AND sp.Status='active'";
} elseif ($status === 'history') {
  $where .= " AND sp.Status IN ('done','cancelled')";
} // else: all

$sql = "SELECT sp.PlanID, sp.PondID, po.PondName, sp.Status, sp.TargetPercent, sp.VolumeLiters, sp.StartAt
        FROM SaltPlan sp
        JOIN Pond po ON sp.PondID=po.PondID
        WHERE $where
        ORDER BY sp.StartAt DESC
        LIMIT ?";
$st = $conn->prepare($sql);
$st->bind_param("ii",$userId,$limit);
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
    'PondID' => (int)$row['PondID'],
    'PondName' => $row['PondName'],
    'Status' => $row['Status'],
    'TargetSalinity' => (float)$row['TargetPercent'],
    'Volume' => (float)$row['VolumeLiters'],
    'StartDate' => $row['StartAt'],
    'Steps' => $steps
  ];
}
echo json_encode($out, JSON_UNESCAPED_UNICODE);
