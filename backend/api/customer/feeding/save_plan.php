<?php
// /HeThongChamSocCaKoi/backend/api/customer/feeding/save_plan.php
header('Content-Type: application/json; charset=utf-8');
if (session_status()===PHP_SESSION_NONE) session_start();
require_once '../../../../includes/db.php';

function json_error($m,$c=400){ http_response_code($c); echo json_encode(['success'=>false,'error'=>$m], JSON_UNESCAPED_UNICODE); exit; }
function need_login(){ if (empty($_SESSION['username'])) json_error('Unauthorized',401); }
function current_user_id($conn){ $u=$_SESSION['username']??null; if(!$u)return null;
  $st=$conn->prepare("SELECT UserID FROM Users WHERE Username=?"); $st->bind_param("s",$u);
  $st->execute(); $r=$st->get_result()->fetch_assoc(); return $r['UserID']??null;
}
need_login(); $uid=current_user_id($conn);
if(!$uid) json_error('Unauthorized',401);

$data=json_decode(file_get_contents("php://input"),true);
$plan=$data['plan']??null;
if(!$plan) json_error('Thiếu dữ liệu kế hoạch');

// Insert FeedingPlan
$sql="INSERT INTO FeedingPlan (PondID,Objective,FeedRatePct,DailyFeedGrams,FishCount,AvgWeight,ProteinPct,WaterTemp,Note)
      VALUES (?,?,?,?,?,?,?,?,?)";
$st=$conn->prepare($sql);
$st->bind_param("isddiddds",
  $plan['pondId'],$plan['objective'],$plan['feedRate'],$plan['totalFeed'],
  $plan['count'],$plan['weight'],$plan['protein'],$plan['temp'],$plan['note']
);
if(!$st->execute()) json_error('Không thể lưu kế hoạch');

$planId=$st->insert_id;

// Insert FeedingEvent
foreach($plan['meals'] as $i=>$m){
  $st2=$conn->prepare("INSERT INTO FeedingEvent (PlanID,FeedIndex,ScheduledAt,AmountExpected)
                       VALUES (?,?,?,?)");
  $st2->bind_param("iisd",$planId,$i+1,$m['time'],$m['amount']);
  $st2->execute();
}

echo json_encode(['success'=>true,'PlanID'=>$planId], JSON_UNESCAPED_UNICODE);
