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
  if (empty($_SESSION['username'])) fail('Chưa đăng nhập', 401);

  $u = $_SESSION['username'];
  $st = $conn->prepare("SELECT UserID FROM Users WHERE Username=? LIMIT 1");
  $st->bind_param("s", $u);
  $st->execute();
  $user = $st->get_result()->fetch_assoc();
  if (!$user) fail('Không tìm thấy tài khoản', 404);

  $uid = (int)$user['UserID'];
  $targetId = isset($_POST['target_id']) ? (int)$_POST['target_id'] : 0;

  if ($targetId <= 0) fail('Thiếu target_id');
  if ($targetId === $uid) fail('Không thể theo dõi chính mình.');

  // kiểm tra người dùng mục tiêu có tồn tại không
  $st = $conn->prepare("SELECT UserID FROM Users WHERE UserID=? LIMIT 1");
  $st->bind_param("i", $targetId);
  $st->execute();
  if (!$st->get_result()->fetch_assoc()) fail('Người dùng không tồn tại.', 404);

  // kiểm tra trạng thái theo dõi hiện tại
  $check = $conn->prepare("SELECT 1 FROM CommunityFollow WHERE FollowerID=? AND FollowingID=? LIMIT 1");
  $check->bind_param("ii", $uid, $targetId);
  $check->execute();
  $exists = $check->get_result()->fetch_assoc();

  $isFollowingNow = false;

  if ($exists) {
    // Đang follow -> bỏ follow
    $del = $conn->prepare("DELETE FROM CommunityFollow WHERE FollowerID=? AND FollowingID=?");
    $del->bind_param("ii", $uid, $targetId);
    $del->execute();
    $isFollowingNow = false;
  } else {
    // Chưa follow -> thêm mới
    $ins = $conn->prepare("INSERT INTO CommunityFollow (FollowerID, FollowingID, CreatedAt) VALUES (?, ?, NOW())");
    $ins->bind_param("ii", $uid, $targetId);
    $ins->execute();
    $isFollowingNow = true;

    // Gửi thông báo tới người bị theo dõi
    $notify = $conn->prepare("
      INSERT INTO CommunityNotification (UserID, ActorID, Type, IsRead, CreatedAt)
      VALUES (?, ?, 'follow', 0, NOW())
    ");
    $notify->bind_param("ii", $targetId, $uid);
    $notify->execute();
  }

  echo json_encode([
    'success' => true,
    'isFollowing' => $isFollowingNow,
    'targetId' => $targetId
  ], JSON_UNESCAPED_UNICODE);

} catch (Throwable $e) {
  fail('Lỗi hệ thống: ' . $e->getMessage(), 500);
}
?>
