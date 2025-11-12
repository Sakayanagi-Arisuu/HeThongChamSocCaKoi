<?php
// /HeThongChamSocCaKoi/backend/api/customer/feeding/plan_detail.php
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

$planId=(int)($_GET['planId']??0);
if(!$planId) json_error('Thiếu planId');

$sql="SELECT fp.*,po.PondName FROM FeedingPlan fp 
      JOIN Pond po ON fp.PondID=po.PondID
      WHERE fp.PlanID=? AND po.UserID=?";
$st=$conn->prepare($sql);
$st->bind_param("ii",$planId,$uid);
$st->execute();
$plan=$st->get_result()->fetch_assoc();
if(!$plan) json_error('Không tìm thấy kế hoạch');

$st2=$conn->prepare("SELECT FeedIndex,ScheduledAt,AmountExpected,AmountGiven,ExecutedAt,Observation 
                     FROM FeedingEvent WHERE PlanID=? ORDER BY FeedIndex ASC");
$st2->bind_param("i",$planId);
$st2->execute(); $rs=$st2->get_result();
$events=[];
while($e=$rs->fetch_assoc()) $events[]=$e;

echo json_encode(['success'=>true,'plan'=>$plan,'events'=>$events], JSON_UNESCAPED_UNICODE);
