<?php
error_reporting(E_ALL);
ini_set('display_errors', 0);
require_once '../../../../includes/db.php';
header('Content-Type: application/json; charset=utf-8');
session_start();

function fail($m, $c = 400) {
  http_response_code($c);
  echo json_encode(['success' => false, 'error' => $m], JSON_UNESCAPED_UNICODE);
  exit;
}

try {
  if (empty($_SESSION['username'])) fail('Chưa đăng nhập', 401);

  $postId = isset($_POST['post_id']) ? (int)$_POST['post_id'] : 0;
  if ($postId <= 0) fail('Thiếu post_id');

  // Lấy user hiện tại
  $u = $_SESSION['username'];
  $st = $conn->prepare("SELECT UserID FROM Users WHERE Username=? LIMIT 1");
  $st->bind_param("s", $u);
  $st->execute();
  $user = $st->get_result()->fetch_assoc();
  if (!$user) fail('Không tìm thấy người dùng', 404);
  $uid = (int)$user['UserID'];

  // Kiểm tra bài viết có tồn tại và thuộc về user không
  $check = $conn->prepare("SELECT UserID FROM CommunityPost WHERE PostID=? LIMIT 1");
  $check->bind_param("i", $postId);
  $check->execute();
  $post = $check->get_result()->fetch_assoc();
  if (!$post) fail('Bài viết không tồn tại', 404);
  if ((int)$post['UserID'] !== $uid) fail('Không có quyền xóa bài này', 403);

  // =============================
  // XÓA TẤT CẢ LIÊN QUAN
  // =============================

  // Media
  $conn->query("DELETE FROM CommunityPostMedia WHERE PostID = $postId");

  // Reaction (bảng đúng là CommunityReaction)
  $conn->query("DELETE FROM CommunityReaction WHERE PostID = $postId");

  // Comment
  $conn->query("DELETE FROM CommunityComment WHERE PostID = $postId");

  // Notification
  $conn->query("DELETE FROM CommunityNotification WHERE PostID = $postId");

  // =============================
  // XÓA BÀI VIẾT CHÍNH
  // =============================

  $del = $conn->prepare("DELETE FROM CommunityPost WHERE PostID=?");
  $del->bind_param("i", $postId);
  $del->execute();

  echo json_encode(['success' => true, 'message' => 'Đã xóa bài viết.'], JSON_UNESCAPED_UNICODE);

} catch (Throwable $e) {
  fail('Lỗi hệ thống: ' . $e->getMessage(), 500);
}
?>
