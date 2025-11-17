<?php
error_reporting(E_ALL);
ini_set('display_errors', '0');
require_once '../../../../includes/db.php';
header('Content-Type: application/json; charset=utf-8');
session_start();
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

function fail($m, $c = 400) {
  http_response_code($c);
  echo json_encode(['success' => false, 'error' => $m], JSON_UNESCAPED_UNICODE);
  exit;
}

try {
  if (!isset($_SESSION['username'])) fail('Chưa đăng nhập', 401);

  $u = $_SESSION['username'];
  $st = $conn->prepare("SELECT UserID FROM Users WHERE Username=?");
  $st->bind_param("s", $u);
  $st->execute();
  $user = $st->get_result()->fetch_assoc();
  if (!$user) fail('Không tìm thấy tài khoản', 404);
  $uid = (int)$user['UserID'];

  if (isset($_POST['all']) && (int)$_POST['all'] === 1) {
    $upd = $conn->prepare("UPDATE CommunityNotification SET IsRead=1 WHERE UserID=? AND IsRead=0");
    $upd->bind_param("i", $uid);
    $upd->execute();
  } else {
    $id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
    if ($id <= 0) fail('Thiếu id');
    $upd = $conn->prepare("UPDATE CommunityNotification SET IsRead=1 WHERE NotificationID=? AND UserID=?");
    $upd->bind_param("ii", $id, $uid);
    $upd->execute();
  }

  echo json_encode(['success' => true], JSON_UNESCAPED_UNICODE);

} catch (Throwable $e) {
  fail('Lỗi hệ thống: ' . $e->getMessage(), 500);
}
