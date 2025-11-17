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

  $targetId = isset($_POST['target_id']) ? (int)$_POST['target_id'] : 0;
  if ($targetId <= 0) fail('Thiếu target_id');
  if ($targetId === $uid) fail('Không thể theo dõi chính mình.');

  // check target user tồn tại
  $st = $conn->prepare("SELECT UserID FROM Users WHERE UserID=?");
  $st->bind_param("i", $targetId);
  $st->execute();
  if (!$st->get_result()->fetch_assoc()) fail('Người dùng không tồn tại.', 404);

  // kiểm tra follow hiện tại
  $st = $conn->prepare("SELECT FollowerID FROM CommunityFollow WHERE FollowerID=? AND FollowingID=?");
  $st->bind_param("ii", $uid, $targetId);
  $st->execute();
  $row = $st->get_result()->fetch_assoc();

  $isFollowing = false;

  if ($row) {
    // đang follow -> unfollow
    $del = $conn->prepare("DELETE FROM CommunityFollow WHERE FollowerID=? AND FollowingID=?");
    $del->bind_param("ii", $uid, $targetId);
    $del->execute();
    $isFollowing = false;
  } else {
    // chưa -> follow
    $ins = $conn->prepare("INSERT INTO CommunityFollow (FollowerID, FollowingID) VALUES (?, ?)");
    $ins->bind_param("ii", $uid, $targetId);
    $ins->execute();
    $isFollowing = true;

    // Notification cho người bị follow
    $ins2 = $conn->prepare("INSERT INTO CommunityNotification (UserID, ActorID, Type, IsRead)
                            VALUES (?, ?, 'follow', 0)");
    $ins2->bind_param("ii", $targetId, $uid);
    $ins2->execute();
  }

  echo json_encode([
    'success' => true,
    'isFollowing' => $isFollowing
  ], JSON_UNESCAPED_UNICODE);

} catch (Throwable $e) {
  fail('Lỗi hệ thống: ' . $e->getMessage(), 500);
}
