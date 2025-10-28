<?php
error_reporting(E_ALL);
ini_set('display_errors', '0');

require_once '../../../../includes/db.php';
header('Content-Type: application/json; charset=utf-8');
session_start();
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

function json_fail($msg, $code = 400) {
  http_response_code($code);
  echo json_encode(['success' => false, 'error' => $msg], JSON_UNESCAPED_UNICODE);
  exit;
}

try {
  if (!isset($_SESSION['username'])) json_fail('Chưa đăng nhập!', 401);

  $username = $_SESSION['username'];
  $st = $conn->prepare("SELECT UserID FROM Users WHERE Username=?");
  $st->bind_param("s", $username);
  $st->execute();
  $user = $st->get_result()->fetch_assoc();
  if (!$user) json_fail('Không tìm thấy user', 404);
  $user_id = (int)$user['UserID'];

  if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_fail('Phương thức không hợp lệ', 405);

  $FishID       = (int)($_POST['FishID'] ?? 0);
  $PondID       = (int)($_POST['PondID'] ?? 0);
  $Name         = $_POST['Name'] ?? '';
  $Age          = ($_POST['Age'] ?? '') === '' ? null : (int)$_POST['Age'];
  $Length       = ($_POST['Length'] ?? '') === '' ? null : (float)$_POST['Length'];
  $Weight       = ($_POST['Weight'] ?? '') === '' ? null : (float)$_POST['Weight'];
  $Color        = $_POST['Color'] ?? null;
  $HealthStatus = $_POST['HealthStatus'] ?? null;
  $CurrentImage = $_POST['CurrentImageURL'] ?? null;

  // xác nhận con cá thuộc hồ thuộc user
  $q = "SELECT KF.ImageURL
        FROM KoiFish KF
        JOIN Pond P ON KF.PondID = P.PondID
        WHERE KF.FishID=? AND P.UserID=?";
  $st = $conn->prepare($q);
  $st->bind_param("ii", $FishID, $user_id);
  $st->execute();
  $own = $st->get_result()->fetch_assoc();
  if (!$own) json_fail('Không tìm thấy cá hoặc không có quyền', 403);

  // nếu đổi PondID, xác nhận hồ mới cũng thuộc user
  $chk = $conn->prepare("SELECT PondID FROM Pond WHERE PondID=? AND UserID=?");
  $chk->bind_param("ii", $PondID, $user_id);
  $chk->execute();
  if (!$chk->get_result()->fetch_assoc()) json_fail('Hồ được chọn không thuộc tài khoản của bạn', 403);

  $ImageURL = $CurrentImage;
  if (!empty($_FILES['ImageFile']['name'])) {
    $uploadDir = __DIR__ . '/../../../../uploads/kois/';
    if (!is_dir($uploadDir)) @mkdir($uploadDir, 0777, true);
    $ext = strtolower(pathinfo($_FILES['ImageFile']['name'], PATHINFO_EXTENSION));
    $allowed = ['jpg','jpeg','png','gif','webp'];
    if (!in_array($ext, $allowed)) json_fail('Định dạng ảnh không hợp lệ');
    if (!empty($_FILES['ImageFile']['size']) && $_FILES['ImageFile']['size'] > 5*1024*1024) json_fail('Ảnh vượt quá 5MB');
    $newName = 'koi_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
    $dest = $uploadDir . $newName;
    if (!move_uploaded_file($_FILES['ImageFile']['tmp_name'], $dest)) json_fail('Không thể lưu ảnh lên server');
    $ImageURL = '/HeThongChamSocCaKoi/uploads/kois/' . $newName;
  }

  $sql = "UPDATE `KoiFish`
          SET `PondID`=?, `Name`=?, `Age`=?, `Length`=?, `Weight`=?, `Color`=?, `HealthStatus`=?, `ImageURL`=?
          WHERE `FishID`=? AND `PondID` IN (SELECT PondID FROM Pond WHERE UserID=?)";
  $st = $conn->prepare($sql);
  // i s i d d s s s i i
  $st->bind_param("isiddsssii", $PondID, $Name, $Age, $Length, $Weight, $Color, $HealthStatus, $ImageURL, $FishID, $user_id);
  $st->execute();

  echo json_encode(['success' => true], JSON_UNESCAPED_UNICODE);

} catch (Throwable $e) {
  json_fail('Lỗi hệ thống: ' . $e->getMessage(), 500);
}
