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
  $st = $conn->prepare("SELECT UserID, FullName, Username, AvatarURL, Role FROM Users WHERE Username=?");
  $st->bind_param("s", $u);
  $st->execute();
  $user = $st->get_result()->fetch_assoc();
  if (!$user) fail('Không tìm thấy tài khoản', 404);
  $uid = (int)$user['UserID'];

  $postId = isset($_POST['post_id']) ? (int)$_POST['post_id'] : 0;
  $content = isset($_POST['content']) ? trim($_POST['content']) : '';
  $parentId = isset($_POST['parent_id']) ? (int)$_POST['parent_id'] : 0;

  if ($postId <= 0) fail('Thiếu post_id');
  if ($content === '') fail('Nội dung bình luận không được để trống.');

  // check post
  $st = $conn->prepare("SELECT PostID, UserID, Content FROM CommunityPost WHERE PostID=? AND Status='active'");
  $st->bind_param("i", $postId);
  $st->execute();
  $postRow = $st->get_result()->fetch_assoc();
  if (!$postRow) fail('Bài viết không tồn tại hoặc đã bị ẩn.', 404);
  $postOwnerId = (int)$postRow['UserID'];

  if ($parentId > 0) {
    $cst = $conn->prepare("SELECT CommentID, UserID FROM CommunityComment WHERE CommentID=? AND PostID=? AND Status='active'");
    $cst->bind_param("ii", $parentId, $postId);
    $cst->execute();
    $parentRow = $cst->get_result()->fetch_assoc();
    if (!$parentRow) {
      $parentId = 0; // tránh comment vào comment không hợp lệ
    }
  }

  $sql = "INSERT INTO CommunityComment (PostID, UserID, ParentCommentID, Content) VALUES (?, ?, ?, ?)";
  $st = $conn->prepare($sql);
  if ($parentId > 0) {
    $st->bind_param("iiis", $postId, $uid, $parentId, $content);
  } else {
    $null = null;
    $st->bind_param("iiis", $postId, $uid, $null, $content);
  }
  $st->execute();
  $cid = $st->insert_id;

  // cập nhật comment count
  $st = $conn->prepare("SELECT COUNT(*) AS Cnt FROM CommunityComment WHERE PostID=? AND Status='active'");
  $st->bind_param("i", $postId);
  $st->execute();
  $row = $st->get_result()->fetch_assoc();
  $total = (int)($row['Cnt'] ?? 0);

  $upd = $conn->prepare("UPDATE CommunityPost SET CommentCount=? WHERE PostID=?");
  $upd->bind_param("ii", $total, $postId);
  $upd->execute();

  // Notifications:
  if ($postOwnerId !== $uid) {
    $ins = $conn->prepare("INSERT INTO CommunityNotification (UserID, ActorID, Type, PostID, CommentID, IsRead)
                           VALUES (?, ?, 'comment', ?, ?, 0)");
    $ins->bind_param("iiii", $postOwnerId, $uid, $postId, $cid);
    $ins->execute();
  }

  if ($parentId > 0 && isset($parentRow) && (int)$parentRow['UserID'] !== $uid && (int)$parentRow['UserID'] !== $postOwnerId) {
    $targetUser = (int)$parentRow['UserID'];
    $ins2 = $conn->prepare("INSERT INTO CommunityNotification (UserID, ActorID, Type, PostID, CommentID, IsRead)
                            VALUES (?, ?, 'comment', ?, ?, 0)");
    $ins2->bind_param("iiii", $targetUser, $uid, $postId, $cid);
    $ins2->execute();
  }

  // Trả comment đầy đủ cho JS
  echo json_encode([
  'success' => true,
  'comment' => [
    'CommentID' => (int)$cid,
    'PostID' => $postId,
    'ParentCommentID' => $parentId ?: null,
    'Content' => $content,
    'CreatedAt' => date('Y-m-d H:i:s'),

    'user' => [
      'UserID' => (int)$user['UserID'],
      'FullName' => $user['FullName'] ?? '',
      'Username' => $user['Username'] ?? '',
      'AvatarURL' => $user['AvatarURL'] ?? '',
      'Role' => $user['Role'] ?? ''
    ],

    'reactions' => [
      'summary' => [],
      'total' => 0,
      'user' => null
    ],

    'ReplyCount' => 0
  ],

  'total' => $total
], JSON_UNESCAPED_UNICODE);

} catch (Throwable $e) {
  fail('Lỗi hệ thống: ' . $e->getMessage(), 500);
}
