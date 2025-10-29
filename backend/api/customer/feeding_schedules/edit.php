<?php
// backend/api/customer/feeding_schedules/edit.php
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
  if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_fail('Phương thức không hợp lệ', 405);

  // user
  $st = $conn->prepare("SELECT UserID FROM Users WHERE Username=?");
  $st->bind_param("s", $_SESSION['username']);
  $st->execute();
  $u = $st->get_result()->fetch_assoc();
  if (!$u) json_fail('Không tìm thấy user', 404);
  $user_id = (int)$u['UserID'];

  // input
  $FeedID   = (int)($_POST['FeedID'] ?? 0);
  $FishID   = (int)($_POST['FishID'] ?? 0);
  $FeedTime = $_POST['FeedTime'] ?? null;
  $FoodType = $_POST['FoodType'] ?? null;
  $Amount   = ($_POST['Amount'] ?? '') === '' ? null : (float)$_POST['Amount'];

  if ($FeedID <= 0) json_fail('Thiếu FeedID');

  // quyền sở hữu: lịch này phải thuộc cá của user
  $q = "SELECT 1
        FROM FeedingSchedule FS
        JOIN KoiFish KF ON FS.FishID = KF.FishID
        JOIN Pond P ON KF.PondID = P.PondID
        WHERE FS.FeedID=? AND P.UserID=?";
  $st = $conn->prepare($q);
  $st->bind_param("ii", $FeedID, $user_id);
  $st->execute();
  if (!$st->get_result()->fetch_assoc()) json_fail('Không có quyền sửa lịch này', 403);

  // nếu đổi FishID thì kiểm tra cá mới có thuộc user không
  if ($FishID > 0) {
    $q2 = "SELECT 1
           FROM KoiFish KF
           JOIN Pond P ON KF.PondID = P.PondID
           WHERE KF.FishID=? AND P.UserID=?";
    $st = $conn->prepare($q2);
    $st->bind_param("ii", $FishID, $user_id);
    $st->execute();
    if (!$st->get_result()->fetch_assoc()) json_fail('Cá mới không thuộc tài khoản của bạn', 403);
  }

  $sql = "UPDATE FeedingSchedule
          SET FishID = ?, FeedTime = ?, FoodType = ?, Amount = ?
          WHERE FeedID = ?";
  $st = $conn->prepare($sql);
  $st->bind_param("issdi", $FishID, $FeedTime, $FoodType, $Amount, $FeedID);
  $st->execute();

  echo json_encode(['success' => true], JSON_UNESCAPED_UNICODE);

} catch (Throwable $e) {
  json_fail('Lỗi hệ thống: ' . $e->getMessage(), 500);
}
