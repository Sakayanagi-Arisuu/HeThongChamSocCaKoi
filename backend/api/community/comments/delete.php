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

  $username = $_SESSION['username'];
  
  // Lấy thông tin user
  $stmt = $conn->prepare("SELECT UserID, Role FROM Users WHERE Username = ?");
  $stmt->bind_param("s", $username);
  $stmt->execute();
  $user = $stmt->get_result()->fetch_assoc();
  
  if (!$user) fail('Không tìm thấy tài khoản', 404);
  
  $currentUserId = (int)$user['UserID'];
  $currentUserRole = $user['Role'] ?? 'user';

  // Lấy comment_id
  $commentId = isset($_POST['comment_id']) ? (int)$_POST['comment_id'] : 0;
  if ($commentId <= 0) fail('Thiếu comment_id');

  // Kiểm tra comment
  $stmt = $conn->prepare("
    SELECT c.CommentID, c.UserID, c.PostID, 
           p.UserID AS PostOwnerID
    FROM CommunityComment c
    JOIN CommunityPost p ON c.PostID = p.PostID
    WHERE c.CommentID = ?
  ");
  $stmt->bind_param("i", $commentId);
  $stmt->execute();
  $comment = $stmt->get_result()->fetch_assoc();
  
  if (!$comment) fail('Bình luận không tồn tại', 404);

  $commentUserId = (int)$comment['UserID'];
  $postId = (int)$comment['PostID'];
  $postOwnerId = (int)$comment['PostOwnerID'];

  // Kiểm tra quyền
  $canDelete = false;
  
  if ($commentUserId === $currentUserId) {
    $canDelete = true;
  } elseif ($postOwnerId === $currentUserId) {
    $canDelete = true;
  } elseif ($currentUserRole === 'admin') {
    $canDelete = true;
  }
  
  if (!$canDelete) {
    fail('Bạn không có quyền xóa bình luận này', 403);
  }

  // XÓA VĨNH VIỄN
  // 1. Xóa comment
  $stmt = $conn->prepare("DELETE FROM CommunityComment WHERE CommentID = ?");
  $stmt->bind_param("i", $commentId);
  $stmt->execute();

  // 2. Xóa các reaction của comment (nếu có bảng này)
  $stmt = $conn->prepare("DELETE FROM CommunityCommentReaction WHERE CommentID = ?");
  $stmt->bind_param("i", $commentId);
  $stmt->execute();

  // 3. Cập nhật số lượng comment của bài viết
  $stmt = $conn->prepare("SELECT COUNT(*) AS Cnt FROM CommunityComment WHERE PostID = ?");
  $stmt->bind_param("i", $postId);
  $stmt->execute();
  $row = $stmt->get_result()->fetch_assoc();
  $totalComments = (int)($row['Cnt'] ?? 0);

  $updateStmt = $conn->prepare("UPDATE CommunityPost SET CommentCount = ? WHERE PostID = ?");
  $updateStmt->bind_param("ii", $totalComments, $postId);
  $updateStmt->execute();

  // 4. Trả kết quả
  echo json_encode([
    'success' => true,
    'message' => 'Đã xóa bình luận thành công',
    'post_id' => $postId,
    'total_comments' => $totalComments,
    'comment_id' => $commentId
  ], JSON_UNESCAPED_UNICODE);

} catch (Throwable $e) {
  error_log("Delete comment error: " . $e->getMessage());
  fail('Lỗi hệ thống: ' . $e->getMessage(), 500);
}
?>