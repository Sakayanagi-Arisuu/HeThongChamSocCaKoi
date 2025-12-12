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

function buildImageUrl($imagePath) {
    if (!$imagePath || $imagePath === '') return null;
    
    $base_url = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? "https://" : "http://";
    $base_url .= $_SERVER['HTTP_HOST'];
    
    if (strpos($imagePath, 'http://') === 0 || strpos($imagePath, 'https://') === 0) {
        return $imagePath;
    }
    
    if (strpos($imagePath, '/') === 0) {
        return $base_url . $imagePath;
    }
    
    return $base_url . '/uploads/comments/' . $imagePath;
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
  $action = isset($_POST['action']) ? $_POST['action'] : 'keep'; // replace, remove, keep
  
  if ($commentId <= 0) {
    fail('Thiếu comment_id hoặc comment_id không hợp lệ');
  }
  
  if ($content === '') {
    fail('Nội dung bình luận không được để trống');
  }

  // 4. Kiểm tra comment có tồn tại và user có quyền chỉnh sửa không
  $stmt = $conn->prepare("
    SELECT CommentID, UserID, PostID, Content, ImageURL, HasImage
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

  // 5. XỬ LÝ ẢNH
  $image_url = $comment['ImageURL'];
  $has_image = (int)$comment['HasImage'];
  $image_removed = false;
  
  // Đường dẫn ảnh cũ
  $old_image_path = null;
  if (!empty($comment['ImageURL'])) {
    $old_image_path = '../../../' . $comment['ImageURL'];
  }

  // 🟢 XỬ LÝ THEO ACTION
  switch ($action) {
    case 'replace':
      // 🟢 UPLOAD ẢNH MỚI
      if (isset($_FILES['image']) && $_FILES['image']['error'] == 0) {
        $upload_dir = '../../../uploads/comments/';
        if (!file_exists($upload_dir)) {
          mkdir($upload_dir, 0777, true);
        }
        
        // Kiểm tra loại file
        $allowed_types = ['image/jpeg', 'image/jpg', 'image/png', 'image/gif', 'image/webp'];
        $file_type = mime_content_type($_FILES['image']['tmp_name']);
        
        if (!in_array($file_type, $allowed_types)) {
          fail('Chỉ chấp nhận file ảnh (JPEG, PNG, GIF, WebP)');
        }
        
        // Kiểm tra kích thước (5MB)
        if ($_FILES['image']['size'] > 5 * 1024 * 1024) {
          fail('Kích thước ảnh tối đa 5MB');
        }
        
        // Tạo tên file
        $file_extension = pathinfo($_FILES['image']['name'], PATHINFO_EXTENSION);
        $file_name = time() . '_' . uniqid() . '.' . $file_extension;
        $file_path = $upload_dir . $file_name;
        
        // Di chuyển file
        if (move_uploaded_file($_FILES['image']['tmp_name'], $file_path)) {
          $image_url = 'uploads/comments/' . $file_name;
          $has_image = 1;
          
          // 🟢 XÓA ẢNH CŨ NẾU CÓ
          if ($old_image_path && file_exists($old_image_path)) {
            unlink($old_image_path);
          }
        } else {
          fail('Không thể upload ảnh');
        }
      } else {
        fail('Không có file ảnh mới');
      }
      break;
      
    case 'remove':
      // 🟢 XÓA ẢNH CŨ
      if ($old_image_path && file_exists($old_image_path)) {
        unlink($old_image_path);
      }
      $has_image = 0;
      $image_url = null;
      $image_removed = true;
      break;
      
    case 'keep':
    default:
      // 🟢 GIỮ NGUYÊN ẢNH CŨ
      if (!empty($comment['ImageURL'])) {
        $image_url = $comment['ImageURL'];
        $has_image = 1;
      }
      break;
  }

  // 6. Cập nhật comment
  // Kiểm tra xem bảng có cột UpdatedAt không
  $checkColumn = $conn->query("SHOW COLUMNS FROM CommunityComment LIKE 'UpdatedAt'");
  $hasUpdatedAt = $checkColumn && $checkColumn->num_rows > 0;
  
  if ($hasUpdatedAt) {
    $stmt = $conn->prepare("
      UPDATE CommunityComment 
      SET Content = ?, 
          ImageURL = ?,
          HasImage = ?,
          UpdatedAt = NOW()
      WHERE CommentID = ?
    ");
    $stmt->bind_param("ssii", $content, $image_url, $has_image, $commentId);
  } else {
    $stmt = $conn->prepare("
      UPDATE CommunityComment 
      SET Content = ?, 
          ImageURL = ?,
          HasImage = ?
      WHERE CommentID = ?
    ");
    $stmt->bind_param("ssii", $content, $image_url, $has_image, $commentId);
  }
  
  if (!$stmt->execute()) {
    fail('Không thể cập nhật bình luận: ' . $conn->error, 500);
  }

  // 7. Lấy lại thông tin comment sau khi update
  $stmt = $conn->prepare("
    SELECT 
      c.CommentID,
      c.PostID,
      c.ParentCommentID,
      c.Content,
      c.CreatedAt,
      c.ImageURL,
      c.HasImage,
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

  // 8. Lấy thông tin reactions từ bảng CommunityCommentReaction
  $reactions_summary = [];
  $reactions_total = 0;
  $user_reaction = null;
  
  try {
    // Lấy tổng hợp reactions
    $reaction_stmt = $conn->prepare("
      SELECT Type, COUNT(*) as count 
      FROM CommunityCommentReaction 
      WHERE CommentID = ? 
      GROUP BY Type
    ");
    $reaction_stmt->bind_param("i", $commentId);
    $reaction_stmt->execute();
    $reactions_result = $reaction_stmt->get_result();
    
    while ($row = $reactions_result->fetch_assoc()) {
      $reactions_summary[$row['Type']] = (int)$row['count'];
      $reactions_total += (int)$row['count'];
    }
    
    // Lấy reaction của user hiện tại
    $user_reaction_stmt = $conn->prepare("
      SELECT Type FROM CommunityCommentReaction 
      WHERE CommentID = ? AND UserID = ?
    ");
    $user_reaction_stmt->bind_param("ii", $commentId, $currentUserId);
    $user_reaction_stmt->execute();
    $user_reaction_result = $user_reaction_stmt->get_result();
    
    if ($user_reaction_row = $user_reaction_result->fetch_assoc()) {
      $user_reaction = $user_reaction_row['Type'];
    }
  } catch (Exception $e) {
    // Bỏ qua lỗi nếu không có dữ liệu
    error_log("Reaction query error: " . $e->getMessage());
  }

  // 9. Lấy số lượng reply
  $reply_count = 0;
  try {
    $reply_stmt = $conn->prepare("
      SELECT COUNT(*) as count FROM CommunityComment 
      WHERE ParentCommentID = ?
    ");
    $reply_stmt->bind_param("i", $commentId);
    $reply_stmt->execute();
    $reply_result = $reply_stmt->get_result();
    
    if ($reply_row = $reply_result->fetch_assoc()) {
      $reply_count = (int)$reply_row['count'];
    }
  } catch (Exception $e) {
    error_log("Reply count error: " . $e->getMessage());
  }

  // 10. Trả về kết quả
  $response = [
    'success' => true,
    'message' => 'Đã cập nhật bình luận thành công',
    'comment' => [
      'CommentID' => (int)$updatedComment['CommentID'],
      'PostID' => (int)$updatedComment['PostID'],
      'ParentCommentID' => isset($updatedComment['ParentCommentID']) ? (int)$updatedComment['ParentCommentID'] : null,
      'Content' => $updatedComment['Content'],
      'CreatedAt' => $updatedComment['CreatedAt'],
      'ImageURL' => $updatedComment['ImageURL'],
      'HasImage' => (int)$updatedComment['HasImage'],
      
      'user' => [
        'UserID' => (int)$updatedComment['UserID'],
        'FullName' => $updatedComment['FullName'] ?? '',
        'Username' => $updatedComment['Username'] ?? '',
        'AvatarURL' => $updatedComment['AvatarURL'] ?? '',
        'Role' => $updatedComment['Role'] ?? ''
      ],
      
      'reactions' => [
        'summary' => $reactions_summary,
        'total' => $reactions_total,
        'user' => $user_reaction
      ],
      
      'ReplyCount' => $reply_count
    ]
  ];
  
  // Thêm thông tin ảnh nếu có
  if ($image_removed) {
    $response['image_removed'] = true;
  }
  
  if ($updatedComment['ImageURL']) {
    $response['comment']['image_url_full'] = buildImageUrl($updatedComment['ImageURL']);
  }

  echo json_encode($response, JSON_UNESCAPED_UNICODE);

} catch (Throwable $e) {
  error_log("Update comment error: " . $e->getMessage());
  fail('Lỗi hệ thống: ' . $e->getMessage(), 500);
}
?>