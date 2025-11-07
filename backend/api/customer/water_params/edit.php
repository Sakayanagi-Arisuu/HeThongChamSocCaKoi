<?php
error_reporting(E_ALL);
ini_set('display_errors','0');
require_once '../../../../includes/db.php';
header('Content-Type: application/json; charset=utf-8');
session_start();
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

function fail($m,$c=400){
  http_response_code($c);
  echo json_encode(['success'=>false,'error'=>$m],JSON_UNESCAPED_UNICODE);
  exit;
}

try {
  if(!isset($_SESSION['username'])) fail('Chưa đăng nhập!',401);
  $u=$_SESSION['username'];
  $st=$conn->prepare("SELECT UserID FROM Users WHERE Username=?");
  $st->bind_param("s",$u);
  $st->execute();
  $user=$st->get_result()->fetch_assoc();
  if(!$user) fail('Không tìm thấy user',404);
  $uid=(int)$user['UserID'];

  if($_SERVER['REQUEST_METHOD']!=='POST') fail('Phương thức không hợp lệ',405);

  $ParameterID=(int)($_POST['ParameterID']??0);
  $PondID=(int)($_POST['PondID']??0);
  $pH = ($_POST['pH']??'')===''?null:(float)$_POST['pH'];
  $Temperature = ($_POST['Temperature']??'')===''?null:(float)$_POST['Temperature'];
  $Ammonia = ($_POST['Ammonia']??'')===''?null:(float)$_POST['Ammonia'];
  $Nitrite = ($_POST['Nitrite']??'')===''?null:(float)$_POST['Nitrite'];
  $Nitrate = ($_POST['Nitrate']??'')===''?null:(float)$_POST['Nitrate'];
  $Phosphate = ($_POST['Phosphate']??'')===''?null:(float)$_POST['Phosphate'];
  $Hardness = ($_POST['Hardness']??'')===''?null:(float)$_POST['Hardness'];
  $Salt = ($_POST['Salt']??'')===''?null:(float)$_POST['Salt'];
  $Oxygen = ($_POST['Oxygen']??'')===''?null:(float)$_POST['Oxygen'];
  $CO2 = ($_POST['CO2']??'')===''?null:(float)$_POST['CO2'];
  $CH = ($_POST['CH']??'')===''?null:(float)$_POST['CH'];
  $GH = ($_POST['GH']??'')===''?null:(float)$_POST['GH'];
  $Note = ($_POST['Note']??'')===''?null:trim($_POST['Note']);
  $RecordedAt = ($_POST['RecordedAt']??'')===''? null : $_POST['RecordedAt'];

  // kiểm tra record thuộc user
  $q="SELECT WP.PondID FROM WaterParameter WP 
      JOIN Pond P ON WP.PondID=P.PondID
      WHERE WP.ParameterID=? AND P.UserID=?";
  $st=$conn->prepare($q);
  $st->bind_param("ii",$ParameterID,$uid);
  $st->execute();
  $own=$st->get_result()->fetch_assoc();
  if(!$own) fail('Không tìm thấy bản ghi hoặc không có quyền',403);

  // nếu đổi hồ, kiểm tra hồ mới cũng thuộc user
  $c=$conn->prepare("SELECT 1 FROM Pond WHERE PondID=? AND UserID=?");
  $c->bind_param("ii",$PondID,$uid);
  $c->execute();
  if(!$c->get_result()->fetch_assoc()) fail('Hồ được chọn không thuộc tài khoản của bạn',403);

  if($RecordedAt===null) $RecordedAt = date('Y-m-d H:i:s');

  $sql="UPDATE WaterParameter SET 
          PondID=?, RecordedAt=?, pH=?, Temperature=?, Ammonia=?, 
          Nitrite=?, Nitrate=?, Phosphate=?, Hardness=?, Salt=?, 
          Oxygen=?, CO2=?, CH=?, GH=?, Note=? 
        WHERE ParameterID=?";
  $st=$conn->prepare($sql);
  // 🟩 CHUỖI BIND ĐÃ FIX CHÍNH XÁC
  $st->bind_param(
    "isddddddddddddsi",
    $PondID, $RecordedAt, $pH, $Temperature, $Ammonia,
    $Nitrite, $Nitrate, $Phosphate, $Hardness, $Salt,
    $Oxygen, $CO2, $CH, $GH, $Note, $ParameterID
  );
  $st->execute();

  echo json_encode(['success'=>true],JSON_UNESCAPED_UNICODE);

} catch(Throwable $e) {
  fail('Lỗi hệ thống: '.$e->getMessage(),500);
}
