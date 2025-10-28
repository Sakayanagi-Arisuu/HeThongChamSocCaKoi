<?php
error_reporting(E_ALL); ini_set('display_errors','0');
require_once '../../../../includes/db.php';
header('Content-Type: application/json; charset=utf-8');
session_start(); mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

function fail($m,$c=400){ http_response_code($c); echo json_encode(['success'=>false,'error'=>$m],JSON_UNESCAPED_UNICODE); exit; }

try{
  if(!isset($_SESSION['username'])) fail('Chưa đăng nhập!',401);
  $u=$_SESSION['username'];
  $st=$conn->prepare("SELECT UserID FROM Users WHERE Username=?");
  $st->bind_param("s",$u); $st->execute();
  $user=$st->get_result()->fetch_assoc(); if(!$user) fail('Không tìm thấy tài khoản',404);
  $uid=(int)$user['UserID'];

  if($_SERVER['REQUEST_METHOD']!=='POST') fail('Phương thức không hợp lệ',405);

  $PondID=(int)($_POST['PondID']??0);
  $pH = ($_POST['pH']??'')===''?null:(float)$_POST['pH'];
  $Temperature = ($_POST['Temperature']??'')===''?null:(float)$_POST['Temperature'];
  $Ammonia = ($_POST['Ammonia']??'')===''?null:(float)$_POST['Ammonia'];
  $Nitrate = ($_POST['Nitrate']??'')===''?null:(float)$_POST['Nitrate'];
  $RecordedAt = ($_POST['RecordedAt']??'')===''? null : $_POST['RecordedAt'];

  // hồ phải thuộc user
  $c=$conn->prepare("SELECT 1 FROM Pond WHERE PondID=? AND UserID=?");
  $c->bind_param("ii",$PondID,$uid); $c->execute();
  if(!$c->get_result()->fetch_assoc()) fail('Hồ không thuộc tài khoản của bạn',403);

  if($RecordedAt===null) $RecordedAt = date('Y-m-d H:i:s');

  $sql="INSERT INTO WaterParameter (PondID, RecordedAt, pH, Temperature, Ammonia, Nitrate)
        VALUES (?,?,?,?,?,?)";
  $st=$conn->prepare($sql);
  $st->bind_param("issddd",$PondID,$RecordedAt,$pH,$Temperature,$Ammonia,$Nitrate);
  $st->execute();

  echo json_encode(['success'=>true],JSON_UNESCAPED_UNICODE);
}catch(Throwable $e){ fail('Lỗi hệ thống: '.$e->getMessage(),500); }
