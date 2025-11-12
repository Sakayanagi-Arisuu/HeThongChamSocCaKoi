<?php
// /HeThongChamSocCaKoi/backend/api/customer/feeding/list_plans.php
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

$status=$_GET['status']??'active';
$limit=(int)($_GET['limit']??300);
if($limit<=0||$limit>1000)$limit=300;

$where="po.UserID=?";
if($status==='active') $where.=" AND fp.Status='active'";
elseif($status==='history') $where.=" AND fp.Status IN ('done','cancelled')";

$sql="SELECT fp.PlanID,fp.PondID,po.PondName,fp.Status,fp.Objective,fp.DailyFeedGrams,
             fp.FeedRatePct,fp.CreatedAt,fp.EndAt
      FROM FeedingPlan fp
      JOIN Pond po ON fp.PondID=po.PondID
      WHERE $where ORDER BY fp.CreatedAt DESC LIMIT ?";
$st=$conn->prepare($sql);
$st->bind_param("ii",$uid,$limit);
$st->execute(); $rs=$st->get_result();

$out=[];
while($r=$rs->fetch_assoc()){
  $planId=(int)$r['PlanID'];
  $st2=$conn->prepare("SELECT FeedIndex,ScheduledAt,AmountExpected 
                       FROM FeedingEvent WHERE PlanID=? ORDER BY FeedIndex ASC LIMIT 2");
  $st2->bind_param("i",$planId);
  $st2->execute(); $r2=$st2->get_result();
  $events=[];
  while($ev=$r2->fetch_assoc()){
    $events[]=['Index'=>(int)$ev['FeedIndex'],'Time'=>$ev['ScheduledAt'],'Amount'=>(float)$ev['AmountExpected']];
  }
  $out[]=[
    'PlanID'=>$planId,'PondName'=>$r['PondName'],'Status'=>$r['Status'],
    'Objective'=>$r['Objective'],'FeedRate'=>(float)$r['FeedRatePct'],
    'DailyFeed'=>(float)$r['DailyFeedGrams'],'StartDate'=>$r['CreatedAt'],
    'Events'=>$events
  ];
}
echo json_encode($out, JSON_UNESCAPED_UNICODE);
