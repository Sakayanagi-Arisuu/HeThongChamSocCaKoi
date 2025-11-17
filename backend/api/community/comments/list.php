<?php
error_reporting(E_ALL);
ini_set('display_errors', '0');
require_once '../../../../includes/db.php';
header('Content-Type: application/json; charset=utf-8');
session_start();
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

function fail($m, $c = 400) {
  http_response_code($c);
  echo json_encode(['error' => $m], JSON_UNESCAPED_UNICODE);
  exit;
}

try {
  if (!isset($_SESSION['username'])) fail('Chưa đăng nhập', 401);

  $postId = isset($_GET['post_id']) ? (int)$_GET['post_id'] : 0;
  if ($postId <= 0) fail('Thiếu post_id');

  // check post tồn tại (có thể private/followers nhưng đã lọc ở feed rồi)
  $st = $conn->prepare("SELECT PostID FROM CommunityPost WHERE PostID=? AND Status='active'");
  $st->bind_param("i", $postId);
  $st->execute();
  if (!$st->get_result()->fetch_assoc()) fail('Bài viết không tồn tại hoặc đã bị ẩn.', 404);

  $sql = "SELECT c.CommentID, c.PostID, c.ParentCommentID, c.Content, c.CreatedAt,
                 u.UserID, u.FullName, u.Username, u.AvatarURL, u.Role
          FROM CommunityComment c
          JOIN Users u ON c.UserID = u.UserID
          WHERE c.PostID=? AND c.Status='active'
          ORDER BY c.CreatedAt ASC";
  $st = $conn->prepare($sql);
  $st->bind_param("i", $postId);
  $st->execute();
  $rs = $st->get_result();

  $list = [];
  while ($row = $rs->fetch_assoc()) {
    $list[] = [
      'CommentID'       => (int)$row['CommentID'],
      'PostID'          => (int)$row['PostID'],
      'ParentCommentID' => $row['ParentCommentID'] !== null ? (int)$row['ParentCommentID'] : null,
      'Content'         => $row['Content'],
      'CreatedAt'       => $row['CreatedAt'],
      'user' => [
        'UserID'    => (int)$row['UserID'],
        'FullName'  => $row['FullName'],
        'Username'  => $row['Username'],
        'AvatarURL' => $row['AvatarURL'],
        'Role'      => $row['Role']
      ]
    ];
  }

  echo json_encode(['comments' => $list], JSON_UNESCAPED_UNICODE);

} catch (Throwable $e) {
  fail('Lỗi hệ thống: ' . $e->getMessage(), 500);
}
