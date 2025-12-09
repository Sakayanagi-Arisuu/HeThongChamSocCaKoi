<?php
error_reporting(E_ALL);
ini_set('display_errors', 0);
header("Content-Type: application/json; charset=utf-8");

session_start();
require_once "../../../../includes/db.php";

function fail($m, $c = 400) {
    http_response_code($c);
    echo json_encode(["success" => false, "error" => $m], JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    if (!isset($_GET['id'])) fail("Thiếu ID bài viết", 400);

    $postId = intval($_GET["id"]);
    if ($postId <= 0) fail("ID không hợp lệ", 400);

    // Lấy bài viết
    $st = $conn->prepare("
        SELECT 
            cp.*,
            u.UserID,
            u.Username,
            u.FullName,
            u.AvatarURL
        FROM CommunityPost cp
        LEFT JOIN Users u ON cp.UserID = u.UserID
        WHERE cp.PostID = ? 
        LIMIT 1
    ");
    $st->bind_param("i", $postId);
    $st->execute();
    $result = $st->get_result();
    $post = $result->fetch_assoc();

    if (!$post) {
        fail("Không tìm thấy bài viết", 404);
    }

    // Kiểm tra nếu là bài chia sẻ và bài gốc đã bị xóa
    $isSharedPost = !empty($post["OriginalPostID"]);
    $originalPostInfo = null;
    
    if ($isSharedPost) {
        $originalPostId = (int)$post["OriginalPostID"];
        
        // 🟢 QUAN TRỌNG: Kiểm tra bài gốc có tồn tại không
        $checkStmt = $conn->prepare("
            SELECT 
                PostID, 
                Content, 
                UserID,
                (SELECT Username FROM Users WHERE UserID = cp.UserID) as Username
            FROM CommunityPost cp
            WHERE PostID = ? 
            AND (is_deleted = 0 OR is_deleted IS NULL)
        ");
        $checkStmt->bind_param("i", $originalPostId);
        $checkStmt->execute();
        $originalResult = $checkStmt->get_result();
        
        if ($originalRow = $originalResult->fetch_assoc()) {
            // Bài gốc còn tồn tại
            $originalPostInfo = [
                "exists" => true,
                "deleted" => false,
                "post_id" => $originalRow["PostID"],
                "content" => $originalRow["Content"],
                "user_id" => $originalRow["UserID"],
                "username" => $originalRow["Username"]
            ];
        } else {
            // Bài gốc không tồn tại hoặc đã bị xóa
            $originalPostInfo = [
                "exists" => false,
                "deleted" => true,
                "post_id" => $originalPostId,
                "content" => "⚠️ Bài viết gốc không còn khả dụng",
                "warning" => "Bài viết gốc đã bị xóa"
            ];
        }
        $checkStmt->close();
    }

    // Lấy media
    $media = [];
    $st2 = $conn->prepare("SELECT * FROM CommunityPostMedia WHERE PostID=?");
    $st2->bind_param("i", $postId);
    $st2->execute();
    $mediaResult = $st2->get_result();
    while ($row = $mediaResult->fetch_assoc()) {
        $media[] = $row;
    }

    echo json_encode([
        "success" => true,
        "post" => [
            "PostID" => $post["PostID"],
            "Content" => $post["Content"],
            "Privacy" => $post["Privacy"],
            "CreatedAt" => $post["CreatedAt"],
            "UpdatedAt" => $post["UpdatedAt"],
            "UserID" => $post["UserID"],
            "OriginalPostID" => $post["OriginalPostID"] ?? 0,
            "IsSharedPost" => $isSharedPost,
            "is_original_deleted" => $post["is_original_deleted"] ?? 0
        ],
        "user" => [
            "user_id" => $post["UserID"],
            "username" => $post["Username"],
            "fullname" => $post["FullName"],
            "avatar" => $post["AvatarURL"]
        ],
        "media" => $media,
        "original_post" => $originalPostInfo
    ], JSON_UNESCAPED_UNICODE);

} catch (Throwable $e) {
    error_log("Get Post Error: " . $e->getMessage());
    
    http_response_code(500);
    echo json_encode([
        "success" => false,
        "error" => "Lỗi hệ thống"
    ], JSON_UNESCAPED_UNICODE);
}
?>