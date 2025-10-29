<?php
// backend/api/customer/feeding_schedules/list.php
error_reporting(E_ALL);
ini_set('display_errors', '0');

require_once '../../../../includes/db.php';
header('Content-Type: application/json; charset=utf-8');
session_start();
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

function json_fail($msg, $code = 400) {
  http_response_code($code);
  echo json_encode(['error' => $msg], JSON_UNESCAPED_UNICODE);
  exit;
}

try {
  if (!isset($_SESSION['username'])) json_fail('Unauthorized', 401);

  $st = $conn->prepare("SELECT UserID FROM Users WHERE Username=?");
  $st->bind_param("s", $_SESSION['username']);
  $st->execute();
  $u = $st->get_result()->fetch_assoc();
  if (!$u) json_fail('Không tìm thấy user', 404);
  $user_id = (int)$u['UserID'];

  // Lấy lịch cho ăn cho tất cả cá thuộc hồ của user
  $sql = "SELECT FS.*, KF.Name AS FishName, P.PondName
          FROM FeedingSchedule FS
          JOIN KoiFish KF ON FS.FishID = KF.FishID
          JOIN Pond P ON KF.PondID = P.PondID
          WHERE P.UserID = ?
          ORDER BY FS.FeedTime DESC, FS.FeedID DESC";
  $st = $conn->prepare($sql);
  $st->bind_param("i", $user_id);
  $st->execute();
  $res = $st->get_result();

  $data = [];
  while ($row = $res->fetch_assoc()) $data[] = $row;

  echo json_encode($data, JSON_UNESCAPED_UNICODE);

} catch (Throwable $e) {
  json_fail('Lỗi hệ thống: ' . $e->getMessage(), 500);
}
