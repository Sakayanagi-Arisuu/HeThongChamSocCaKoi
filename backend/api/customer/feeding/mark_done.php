<?php
// /HeThongChamSocCaKoi/backend/api/customer/feeding/mark_done.php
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
$planId=(int)($data['planId']??0);
$eventId=(int)($data['eventId']??0);
$all=(bool)($data['all']??false);
if(!$planId) json_error('Thiếu planId');

if($all){
  $conn->query("UPDATE FeedingEvent SET ExecutedAt=NOW() WHERE PlanID=$planId AND ExecutedAt IS NULL");
  $conn->query("UPDATE FeedingPlan SET Status='done', EndAt=NOW() WHERE PlanID=$planId");
}else{
  if(!$eventId) json_error('Thiếu eventId');
  $conn->query("UPDATE FeedingEvent SET ExecutedAt=NOW() WHERE EventID=$eventId");
}
echo json_encode(['success'=>true], JSON_UNESCAPED_UNICODE);
