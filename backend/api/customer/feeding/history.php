<?php
// /HeThongChamSocCaKoi/backend/api/customer/feeding/history.php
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

$pondId=(int)($_GET['pondId']??0);
$where="po.UserID=? AND fp.Status IN ('done','cancelled')";
$params=[$uid];
if($pondId>0){ $where.=" AND fp.PondID=?"; $params[]=$pondId; }

$sql="SELECT fp.PlanID,fp.PondID,po.PondName,fp.Objective,fp.FeedRatePct,fp.DailyFeedGrams,
             fp.FishCount,fp.AvgWeight,fp.ProteinPct,fp.WaterTemp,fp.Status,fp.CreatedAt,fp.EndAt
      FROM FeedingPlan fp
      JOIN Pond po ON fp.PondID=po.PondID
      WHERE $where ORDER BY fp.EndAt DESC LIMIT 50";
$st=$conn->prepare($sql);
if(count($params)==2) $st->bind_param("ii",$params[0],$params[1]); else $st->bind_param("i",$params[0]);
$st->execute(); $rs=$st->get_result();

$out=[]; while($r=$rs->fetch_assoc()) $out[]=$r;
echo json_encode(['success'=>true,'plans'=>$out], JSON_UNESCAPED_UNICODE);
