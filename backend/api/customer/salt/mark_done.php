<?php
header('Content-Type: application/json; charset=utf-8');
if (session_status()===PHP_SESSION_NONE) session_start();
require_once '../../../../includes/db.php';

function json_error($m,$c=400){ http_response_code($c); echo json_encode(['success'=>false,'error'=>$m], JSON_UNESCAPED_UNICODE); exit; }
function json_ok($m='OK',$extra=[]){ echo json_encode(array_merge(['success'=>true,'message'=>$m],$extra), JSON_UNESCAPED_UNICODE); exit; }
function need_login(){ if(empty($_SESSION['username'])) json_error('Unauthorized',401); }
function current_user_id($conn){
  $u=$_SESSION['username']??null; if(!$u) return null;
  $st=$conn->prepare("SELECT UserID FROM Users WHERE Username=?");
  $st->bind_param("s",$u); $st->execute();
  $r=$st->get_result()->fetch_assoc(); return $r['UserID']??null;
}

need_login();
$userId=current_user_id($conn);
if(!$userId) json_error('Unauthorized',401);

$id = (int)($_GET['id'] ?? 0);
if ($id<=0) json_error('Thiếu id kế hoạch');

$st = $conn->prepare("SELECT p.PondID, d.UserID FROM SaltPlan p JOIN Pond d ON p.PondID=d.PondID WHERE p.PlanID=?");
$st->bind_param("i",$id); $st->execute(); $r=$st->get_result()->fetch_assoc();
if(!$r) json_error('Không tìm thấy kế hoạch',404);
if((int)$r['UserID']!==(int)$userId) json_error('Không có quyền',403);

$upd = $conn->prepare("UPDATE SaltPlan SET Status='done', EndAt=NOW() WHERE PlanID=? AND Status!='done'");
$upd->bind_param("i",$id);
if(!$upd->execute()) json_error('Lỗi database: '.$upd->error,500);

json_ok('Đã đánh dấu hoàn tất kế hoạch',['PlanID'=>$id]);
