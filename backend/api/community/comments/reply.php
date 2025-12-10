<?php
error_reporting(E_ALL);
ini_set('display_errors', 0);
require_once '../../../../includes/db.php';
header('Content-Type: application/json; charset=utf-8');
session_start();
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

function fail($msg, $code = 400){
    http_response_code($code);
    echo json_encode(['success' => false, 'error' => $msg], JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    if (!isset($_SESSION['userid'])) fail("Chưa đăng nhập", 401);

    $uid = (int)$_SESSION['userid'];
    $postId = isset($_POST['post_id']) ? (int)$_POST['post_id'] : 0;
    $parentId = isset($_POST['parent_id']) ? (int)$_POST['parent_id'] : 0;
    $content = trim($_POST['content'] ?? "");
    $mentioned_user_id = isset($_POST['mentioned_user_id']) ? (int)$_POST['mentioned_user_id'] : 0;
    $mentioned_username = trim($_POST['mentioned_username'] ?? "");

    if ($postId <= 0) fail("Thiếu post_id");
    if ($parentId <= 0) fail("Thiếu parent_id");
    if ($content === "" && empty($_FILES['image']['name'])) fail("Nội dung trống hoặc chưa chọn ảnh");

    // 🟢 XỬ LÝ UPLOAD ẢNH NẾU CÓ
    $imageURL = '';
    $hasImage = 0;
    $imageFileName = '';
    $imageWidth = 0;
    $imageHeight = 0;
    
    if (isset($_FILES['image']) && $_FILES['image']['error'] === 0) {
        $allowedTypes = ['image/jpeg', 'image/jpg', 'image/png', 'image/gif', 'image/webp'];
        $fileType = $_FILES['image']['type'];
        
        if (!in_array($fileType, $allowedTypes)) {
            fail("Chỉ chấp nhận file ảnh (JPEG, PNG, GIF, WebP)");
        }
        
        // Kiểm tra kích thước file (tối đa 5MB)
        $maxSize = 5 * 1024 * 1024; // 5MB
        if ($_FILES['image']['size'] > $maxSize) {
            fail("Kích thước ảnh tối đa 5MB");
        }
        
        // Tạo tên file an toàn
        $originalName = $_FILES['image']['name'];
        $extension = pathinfo($originalName, PATHINFO_EXTENSION);
        $safeFileName = time() . '_' . $uid . '_' . uniqid() . '.' . $extension;
        
        // Đường dẫn upload
        $uploadDir = '../../../../uploads/comments/';
        if (!file_exists($uploadDir)) {
            mkdir($uploadDir, 0777, true);
        }
        
        $uploadPath = $uploadDir . $safeFileName;
        
        if (move_uploaded_file($_FILES['image']['tmp_name'], $uploadPath)) {
            $imageURL = '/uploads/comments/' . $safeFileName;
            $imageFileName = $originalName;
            $hasImage = 1;
            
            // Lấy kích thước ảnh
            $imageInfo = getimagesize($uploadPath);
            if ($imageInfo) {
                $imageWidth = $imageInfo[0];
                $imageHeight = $imageInfo[1];
            }
        } else {
            fail("Không thể upload ảnh");
        }
    }

    // 1. Lấy thông tin comment cha
    $sql = "SELECT c.CommentID, c.UserID, u.Username, u.FullName 
            FROM CommunityComment c 
            JOIN Users u ON c.UserID = u.UserID 
            WHERE c.CommentID = ? AND c.Status = 'active'";
    $st = $conn->prepare($sql);
    $st->bind_param("i", $parentId);
    $st->execute();
    $parent = $st->get_result()->fetch_assoc();
    
    if (!$parent) fail("Comment cha không tồn tại", 404);
    
    $parentUserId = $parent['UserID'];
    $parentUsername = $parent['Username'];
    $parentFullName = $parent['FullName'];
    
    // 2. Xử lý nội dung theo Facebook style
    $processedContent = $content;
    $taggedUsers = [];
    
    // Nếu có mentioned user, thêm tag vào đầu nội dung
    if ($mentioned_user_id > 0 && $mentioned_user_id !== $uid) {
        // Format: <span class="user-mention" data-user-id="X" data-username="username">@FullName</span>
        $mentionHtml = '<span class="user-mention" data-user-id="' . $mentioned_user_id . '" data-username="' . $mentioned_username . '">@' . $parentFullName . '</span> ';
        
        // Kiểm tra xem đã có tag chưa
        if (!str_contains($processedContent, $mentionHtml)) {
            $processedContent = $mentionHtml . $processedContent;
        }
        
        $taggedUsers[] = [
            'user_id' => $mentioned_user_id,
            'username' => $mentioned_username,
            'full_name' => $parentFullName
        ];
    }
    
    // 3. Thêm comment mới (CÓ ẢNH)
    $ins = $conn->prepare("
        INSERT INTO CommunityComment 
        (PostID, UserID, ParentCommentID, Content, ImageURL, HasImage, ImageFileName, ImageWidth, ImageHeight)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");
    $ins->bind_param("iiissisii", 
        $postId, 
        $uid, 
        $parentId, 
        $processedContent, 
        $imageURL, 
        $hasImage, 
        $imageFileName,
        $imageWidth,
        $imageHeight
    );
    
    if (!$ins->execute()) {
        fail("Không thể thêm comment: " . $conn->error);
    }
    
    $newId = $ins->insert_id;
    
    // 4. Cập nhật số comment trong post
    $conn->query("UPDATE CommunityPost SET CommentCount = CommentCount + 1 WHERE PostID = $postId");
    
    // 5. Gửi thông báo Facebook style
    // 5.1. Thông báo cho người được tag/mention
    foreach ($taggedUsers as $tagged) {
        if ($tagged['user_id'] !== $uid) {
            // Kiểm tra xem đã có thông báo mention chưa
            $checkNotif = $conn->prepare("
                SELECT NotificationID FROM CommunityNotification 
                WHERE UserID = ? AND ActorID = ? AND PostID = ? AND CommentID = ? AND Type = 'comment_mention'
            ");
            $checkNotif->bind_param("iiii", $tagged['user_id'], $uid, $postId, $newId);
            $checkNotif->execute();
            
            if ($checkNotif->get_result()->num_rows === 0) {
                // Thêm thông báo mention
                $notifSql = $conn->prepare("
                    INSERT INTO CommunityNotification 
                    (UserID, ActorID, Type, PostID, CommentID, IsRead, CreatedAt) 
                    VALUES (?, ?, 'comment_mention', ?, ?, 0, NOW())
                ");
                $notifSql->bind_param("iiii", $tagged['user_id'], $uid, $postId, $newId);
                $notifSql->execute();
            }
        }
    }
    
    // 5.2. Thông báo cho tác giả comment cha (reply)
    if ($parentUserId !== $uid) {
        $alreadyMentioned = false;
        foreach ($taggedUsers as $tagged) {
            if ($tagged['user_id'] == $parentUserId) {
                $alreadyMentioned = true;
                break;
            }
        }
        
        if (!$alreadyMentioned) {
            // Thêm thông báo reply
            $replyNotif = $conn->prepare("
                INSERT INTO CommunityNotification 
                (UserID, ActorID, Type, PostID, CommentID, IsRead, CreatedAt) 
                VALUES (?, ?, 'comment_reply', ?, ?, 0, NOW())
            ");
            $replyNotif->bind_param("iiii", $parentUserId, $uid, $postId, $newId);
            $replyNotif->execute();
        }
    }
    
    // 6. Lấy thông tin user hiện tại
    $usr = $conn->prepare("
        SELECT UserID, FullName, Username, AvatarURL, Role 
        FROM Users WHERE UserID = ?
    ");
    $usr->bind_param("i", $uid);
    $usr->execute();
    $u = $usr->get_result()->fetch_assoc();
    
    // 7. Lấy thông tin đầy đủ của comment mới
    $commentSql = $conn->prepare("
        SELECT CreatedAt, ImageURL, HasImage, ImageFileName, ImageWidth, ImageHeight
        FROM CommunityComment 
        WHERE CommentID = ?
    ");
    $commentSql->bind_param("i", $newId);
    $commentSql->execute();
    $commentRow = $commentSql->get_result()->fetch_assoc();
    
    $createdAt = $commentRow['CreatedAt'] ?? date("Y-m-d H:i:s");
    
    // 8. Trả kết quả với thông tin ảnh
    $response = [
        "success" => true,
        "comment" => [
            "CommentID" => $newId,
            "PostID" => $postId,
            "ParentCommentID" => $parentId,
            "Content" => $processedContent,
            "CreatedAt" => $createdAt,
            "ImageURL" => $commentRow['ImageURL'] ?? '',
            "HasImage" => (int)($commentRow['HasImage'] ?? 0),
            "ImageFileName" => $commentRow['ImageFileName'] ?? '',
            "ImageWidth" => (int)($commentRow['ImageWidth'] ?? 0),
            "ImageHeight" => (int)($commentRow['ImageHeight'] ?? 0),
            "user" => [
                "UserID" => (int)$u['UserID'],
                "FullName" => $u['FullName'],
                "Username" => $u['Username'],
                "AvatarURL" => $u['AvatarURL'],
                "Role" => $u['Role']
            ],
            "reactions" => [
                "summary" => [],
                "total" => 0,
                "user" => null
            ],
            "ReplyCount" => 0,
            "mentioned_user" => $taggedUsers[0] ?? null
        ]
    ];
    
    echo json_encode($response, JSON_UNESCAPED_UNICODE);
    
} catch (Throwable $e) {
    error_log("Reply error: " . $e->getMessage());
    fail("Lỗi hệ thống: " . $e->getMessage(), 500);
}
?>