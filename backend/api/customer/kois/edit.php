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

  // ===== Lấy dữ liệu =====
  $FishID        = (int)($_POST['FishID'] ?? 0);
  $PondID        = (int)($_POST['PondID'] ?? 0);
  $Name          = trim($_POST['Name'] ?? '');
  $Age           = ($_POST['Age'] ?? '') === '' ? null : (int)$_POST['Age'];
  $Length        = ($_POST['Length'] ?? '') === '' ? null : (float)$_POST['Length'];
  $Weight        = ($_POST['Weight'] ?? '') === '' ? null : (float)$_POST['Weight'];
  $Color         = $_POST['Color'] ?? null;
  $HealthStatus  = $_POST['HealthStatus'] ?? null;

  // Map giới tính về đúng ENUM trong DB
  $SexInput = $_POST['Sex'] ?? '';
  $Sex = match ($SexInput) {
    'Đực' => 'Male',
    'Cái' => 'Female',
    'Male', 'Female', 'Unknown' => $SexInput,
    default => 'Unknown',
  };

  $Variety       = $_POST['Variety'] ?? null;
  $PondSince     = $_POST['PondSince'] ?? date('Y-m-d');
  $Breeder       = $_POST['Breeder'] ?? null;
  $PurchasePrice = ($_POST['PurchasePrice'] ?? '') === '' ? null : (float)$_POST['PurchasePrice'];
  $Remarks       = $_POST['Remarks'] ?? null;
  $CurrentImage  = $_POST['CurrentImageURL'] ?? null;

  if ($Name === '') json_fail('Tên cá không được để trống!');

  // ===== Kiểm tra quyền sở hữu cá =====
  $q = "SELECT KF.ImageURL, KF.Length AS OldLength, KF.Weight AS OldWeight
        FROM KoiFish KF
        JOIN Pond P ON KF.PondID = P.PondID
        WHERE KF.FishID=? AND P.UserID=?";
  $st = $conn->prepare($q);
  $st->bind_param("ii", $FishID, $user_id);
  $st->execute();
  $own = $st->get_result()->fetch_assoc();
  if (!$own) json_fail('Không tìm thấy cá hoặc không có quyền', 403);

  $OldLength = $own['OldLength'];
  $OldWeight = $own['OldWeight'];

  // ===== Nếu đổi hồ, xác nhận hồ mới vẫn thuộc user =====
  $chk = $conn->prepare("SELECT PondID FROM Pond WHERE PondID=? AND UserID=?");
  $chk->bind_param("ii", $PondID, $user_id);
  $chk->execute();
  if (!$chk->get_result()->fetch_assoc()) json_fail('Hồ được chọn không thuộc tài khoản của bạn', 403);

  // ===== Upload ảnh mới (nếu có) =====
  $ImageURL = $CurrentImage ?: $own['ImageURL'];
  if (!empty($_FILES['ImageFile']['name'])) {
    $uploadDir = __DIR__ . '/../../../../uploads/kois/';
    if (!is_dir($uploadDir)) @mkdir($uploadDir, 0777, true);
    $ext = strtolower(pathinfo($_FILES['ImageFile']['name'], PATHINFO_EXTENSION));
    $allowed = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
    if (!in_array($ext, $allowed)) json_fail('Định dạng ảnh không hợp lệ');
    if (!empty($_FILES['ImageFile']['size']) && $_FILES['ImageFile']['size'] > 5 * 1024 * 1024)
      json_fail('Ảnh vượt quá 5MB');
    $newName = 'koi_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
    $dest = $uploadDir . $newName;
    if (!move_uploaded_file($_FILES['ImageFile']['tmp_name'], $dest))
      json_fail('Không thể lưu ảnh lên server');
    $ImageURL = '/HeThongChamSocCaKoi/uploads/kois/' . $newName;
  }

  // ===== Cập nhật dữ liệu =====
  $sql = "UPDATE `KoiFish`
          SET `PondID`=?, `Name`=?, `Age`=?, `Length`=?, `Weight`=?, `Color`=?, 
              `HealthStatus`=?, `Sex`=?, `Variety`=?, `PondSince`=?, 
              `Breeder`=?, `PurchasePrice`=?, `Remarks`=?, `ImageURL`=?
          WHERE `FishID`=? AND `PondID` IN (SELECT PondID FROM Pond WHERE UserID=?)";

  $st = $conn->prepare($sql);
  $st->bind_param(
    "isiddsssssssdsii",
    $PondID, $Name, $Age, $Length, $Weight, $Color,
    $HealthStatus, $Sex, $Variety, $PondSince,
    $Breeder, $PurchasePrice, $Remarks, $ImageURL,
    $FishID, $user_id
  );
  $st->execute();

  // ===== Nếu có thay đổi về chiều dài hoặc cân nặng → lưu lịch sử tăng trưởng =====
  if (!is_null($Length) && !is_null($Weight) && ($Length != $OldLength || $Weight != $OldWeight)) {
    $note = "Cập nhật tăng trưởng";
    $st2 = $conn->prepare("INSERT INTO `KoiGrowthHistory`
                           (`FishID`, `MeasuredAt`, `Length`, `Weight`, `Note`)
                           VALUES (?, CURDATE(), ?, ?, ?)");
    $st2->bind_param("idds", $FishID, $Length, $Weight, $note);
    $st2->execute();
  }

  echo json_encode(['success' => true, 'image' => $ImageURL, 'sex' => $Sex], JSON_UNESCAPED_UNICODE);

} catch (Throwable $e) {
  json_fail('Lỗi hệ thống: ' . $e->getMessage(), 500);
}
?>
