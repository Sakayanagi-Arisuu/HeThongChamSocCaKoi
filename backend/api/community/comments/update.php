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
  // 1. Kiểm tra đăng nhập
  if (!isset($_SESSION['username'])) {
    fail('Chưa đăng nhập', 401);
  }

  $username = $_SESSION['username'];
  
  // 2. Lấy thông tin user
  $stmt = $conn->prepare("SELECT UserID, FullName, Username, AvatarURL, Role FROM Users WHERE Username = ?");
  $stmt->bind_param("s", $username);
  $stmt->execute();
  $user = $stmt->get_result()->fetch_assoc();
  
  if (!$user) {
    fail('Không tìm thấy tài khoản', 404);
  }
  
  $currentUserId = (int)$user['UserID'];

  // 3. Lấy dữ liệu từ request
  $commentId = isset($_POST['comment_id']) ? (int)$_POST['comment_id'] : 0;
  $content = isset($_POST['content']) ? trim($_POST['content']) : '';
  
  if ($commentId <= 0) {
    fail('Thiếu comment_id hoặc comment_id không hợp lệ');
  }
  
  if ($content === '') {
    fail('Nội dung bình luận không được để trống');
  }

  // 4. Kiểm tra comment có tồn tại và user có quyền chỉnh sửa không
  $stmt = $conn->prepare("
    SELECT CommentID, UserID, PostID, Content
    FROM CommunityComment 
    WHERE CommentID = ? 
  ");
  $stmt->bind_param("i", $commentId);
  $stmt->execute();
  $comment = $stmt->get_result()->fetch_assoc();
  
  if (!$comment) {
    fail('Bình luận không tồn tại', 404);
  }

  // Kiểm tra quyền - chỉ chủ comment mới được chỉnh sửa
  $commentUserId = (int)$comment['UserID'];
  if ($commentUserId !== $currentUserId) {
    fail('Bạn không có quyền chỉnh sửa bình luận này', 403);
  }

  // 5. Cập nhật comment - KIỂM TRA CÁC CỘT CÓ TỒN TẠI KHÔNG
  // Kiểm tra xem bảng có cột UpdatedAt không
  $checkColumn = $conn->query("SHOW COLUMNS FROM CommunityComment LIKE 'UpdatedAt'");
  $hasUpdatedAt = $checkColumn && $checkColumn->num_rows > 0;
  
  if ($hasUpdatedAt) {
    // Nếu có cột UpdatedAt
    $stmt = $conn->prepare("
      UPDATE CommunityComment 
      SET Content = ?, 
          UpdatedAt = NOW()
      WHERE CommentID = ?
    ");
  } else {
    // Nếu không có cột UpdatedAt, chỉ update Content
    $stmt = $conn->prepare("
      UPDATE CommunityComment 
      SET Content = ?
      WHERE CommentID = ?
    ");
  }
  
  if ($hasUpdatedAt) {
    $stmt->bind_param("si", $content, $commentId);
  } else {
    $stmt->bind_param("si", $content, $commentId);
  }
  
  if (!$stmt->execute()) {
    fail('Không thể cập nhật bình luận', 500);
  }

  // 6. Lấy lại thông tin comment sau khi update
  $stmt = $conn->prepare("
    SELECT 
      c.CommentID,
      c.PostID,
      c.ParentCommentID,
      c.Content,
      c.CreatedAt,
      u.UserID,
      u.FullName,
      u.Username,
      u.AvatarURL,
      u.Role
    FROM CommunityComment c
    JOIN Users u ON c.UserID = u.UserID
    WHERE c.CommentID = ?
  ");
  $stmt->bind_param("i", $commentId);
  $stmt->execute();
  $updatedComment = $stmt->get_result()->fetch_assoc();

  if (!$updatedComment) {
    fail('Không thể lấy thông tin bình luận sau khi cập nhật', 500);
  }

  // 7. Trả về kết quả
  echo json_encode([
    'success' => true,
    'message' => 'Đã cập nhật bình luận thành công',
    'comment' => [
      'CommentID' => (int)$updatedComment['CommentID'],
      'PostID' => (int)$updatedComment['PostID'],
      'ParentCommentID' => isset($updatedComment['ParentCommentID']) ? (int)$updatedComment['ParentCommentID'] : null,
      'Content' => $updatedComment['Content'],
      'CreatedAt' => $updatedComment['CreatedAt'],
      
      'user' => [
        'UserID' => (int)$updatedComment['UserID'],
        'FullName' => $updatedComment['FullName'] ?? '',
        'Username' => $updatedComment['Username'] ?? '',
        'AvatarURL' => $updatedComment['AvatarURL'] ?? '',
        'Role' => $updatedComment['Role'] ?? ''
      ],
      
      'reactions' => [
        'summary' => [],
        'total' => 0,
        'user' => null
      ],
      
      'ReplyCount' => 0
    ]
  ], JSON_UNESCAPED_UNICODE);

} catch (Throwable $e) {
  error_log("Update comment error: " . $e->getMessage());
  fail('Lỗi hệ thống: ' . $e->getMessage(), 500);
}
?>