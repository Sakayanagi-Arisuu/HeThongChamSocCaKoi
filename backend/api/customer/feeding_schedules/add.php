<?php
// backend/api/customer/feeding_schedules/add.php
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
  $FishID   = (int)($_POST['FishID'] ?? 0);
  $FeedTime = $_POST['FeedTime'] ?? null;  // 'YYYY-mm-dd HH:ii:ss'
  $FoodType = $_POST['FoodType'] ?? null;
  $Amount   = ($_POST['Amount'] ?? '') === '' ? null : (float)$_POST['Amount'];

  if ($FishID <= 0 || empty($FeedTime)) json_fail('Thiếu FishID hoặc FeedTime');

  // quyền sở hữu: con cá thuộc hồ của user?
  $q = "SELECT 1
        FROM KoiFish KF
        JOIN Pond P ON KF.PondID = P.PondID
        WHERE KF.FishID=? AND P.UserID=?";
  $st = $conn->prepare($q);
  $st->bind_param("ii", $FishID, $user_id);
  $st->execute();
  if (!$st->get_result()->fetch_assoc()) json_fail('Không có quyền với cá này', 403);

  // insert
  $sql = "INSERT INTO FeedingSchedule (FishID, FeedTime, FoodType, Amount)
          VALUES (?,?,?,?)";
  $st = $conn->prepare($sql);
  $st->bind_param("issd", $FishID, $FeedTime, $FoodType, $Amount);
  $st->execute();

  echo json_encode(['success' => true], JSON_UNESCAPED_UNICODE);

} catch (Throwable $e) {
  json_fail('Lỗi hệ thống: ' . $e->getMessage(), 500);
}
