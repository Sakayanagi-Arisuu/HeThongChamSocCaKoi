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
    if ($content === "") fail("Nội dung trống");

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
    
    // 3. Thêm comment mới
    $ins = $conn->prepare("
        INSERT INTO CommunityComment (PostID, UserID, ParentCommentID, Content)
        VALUES (?, ?, ?, ?)
    ");
    $ins->bind_param("iiis", $postId, $uid, $parentId, $processedContent);
    $ins->execute();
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
    
    // 7. Lấy thời gian tạo
    $timeSql = $conn->prepare("SELECT CreatedAt FROM CommunityComment WHERE CommentID = ?");
    $timeSql->bind_param("i", $newId);
    $timeSql->execute();
    $rowTime = $timeSql->get_result()->fetch_assoc();
    $createdAt = $rowTime['CreatedAt'] ?? date("Y-m-d H:i:s");
    
    // 8. Trả kết quả
    echo json_encode([
        "success" => true,
        "comment" => [
            "CommentID" => $newId,
            "PostID" => $postId,
            "ParentCommentID" => $parentId,
            "Content" => $processedContent,
            "CreatedAt" => $createdAt,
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
    ], JSON_UNESCAPED_UNICODE);
    
} catch (Throwable $e) {
    error_log("Reply error: " . $e->getMessage());
    fail("Lỗi hệ thống: " . $e->getMessage(), 500);
}