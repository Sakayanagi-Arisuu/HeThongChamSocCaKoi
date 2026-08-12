<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

$user = kcs_community_current_user($conn, true);
$userId = (int)$user['UserID'];

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
    $postId = (int)($_GET['post_id'] ?? 0);
    if ($postId <= 0) {
        kcs_community_json(['success' => false, 'error' => 'Thiếu bài viết.'], 422);
    }

    $stmt = $conn->prepare("
        SELECT c.CommentID, c.PostID, c.ParentCommentID, c.Content, c.ImageURL, c.CreatedAt,
               u.UserID, u.Username, u.FullName, u.AvatarURL, u.Role
        FROM CommunityComment c
        JOIN Users u ON u.UserID = c.UserID AND u.IsDeleted = 0
        WHERE c.PostID = ? AND c.Status = 'active'
        ORDER BY c.CreatedAt ASC, c.CommentID ASC
        LIMIT 100
    ");
    $stmt->bind_param('i', $postId);
    $stmt->execute();
    $result = $stmt->get_result();
    $comments = [];
    while ($row = $result->fetch_assoc()) {
        $comments[] = [
            'id' => (int)$row['CommentID'],
            'post_id' => (int)$row['PostID'],
            'parent_id' => $row['ParentCommentID'] !== null ? (int)$row['ParentCommentID'] : null,
            'content' => (string)$row['Content'],
            'image' => kcs_community_asset_url($row['ImageURL'] ?? ''),
            'created_at' => (string)$row['CreatedAt'],
            'is_owner' => (int)$row['UserID'] === $userId,
            'author' => [
                'id' => (int)$row['UserID'],
                'username' => (string)$row['Username'],
                'name' => (string)($row['FullName'] ?: $row['Username']),
                'role' => (string)$row['Role'],
                'avatar' => kcs_community_asset_url($row['AvatarURL'] ?? ''),
            ],
        ];
    }
    $stmt->close();
    kcs_community_json(['success' => true, 'comments' => $comments]);
}

kcs_community_require_post();
kcs_community_verify_csrf();

$ban = kcs_community_is_banned($conn, $userId, ['comment_only', 'full_ban']);
if ($ban) {
    kcs_community_json(['success' => false, 'error' => 'Tài khoản đang bị hạn chế bình luận trong cộng đồng.'], 403);
}

$data = kcs_community_request_data();
$postId = (int)($data['post_id'] ?? 0);
$content = kcs_community_trim($data['content'] ?? '', 1500);

if ($postId <= 0 || $content === '') {
    kcs_community_json(['success' => false, 'error' => 'Bình luận chưa có nội dung.'], 422);
}

$postStmt = $conn->prepare("
    SELECT PostID, UserID, IsLocked
    FROM CommunityPost
    WHERE PostID = ? AND Status = 'active' AND COALESCE(IsHiddenByAdmin, 0) = 0
    LIMIT 1
");
$postStmt->bind_param('i', $postId);
$postStmt->execute();
$post = $postStmt->get_result()->fetch_assoc();
$postStmt->close();

if (!$post) {
    kcs_community_json(['success' => false, 'error' => 'Bài viết không tồn tại hoặc đã bị ẩn.'], 404);
}
if ((int)$post['IsLocked'] === 1) {
    kcs_community_json(['success' => false, 'error' => 'Bài viết đã khóa bình luận.'], 403);
}

$insertStmt = $conn->prepare("
    INSERT INTO CommunityComment (PostID, UserID, Content, Status, CreatedAt)
    VALUES (?, ?, ?, 'active', NOW())
");
$insertStmt->bind_param('iis', $postId, $userId, $content);
$insertStmt->execute();
$commentId = (int)$insertStmt->insert_id;
$insertStmt->close();

$countStmt = $conn->prepare("SELECT COUNT(*) AS total FROM CommunityComment WHERE PostID = ? AND Status = 'active'");
$countStmt->bind_param('i', $postId);
$countStmt->execute();
$total = (int)($countStmt->get_result()->fetch_assoc()['total'] ?? 0);
$countStmt->close();

$syncStmt = $conn->prepare("UPDATE CommunityPost SET CommentCount = ? WHERE PostID = ?");
$syncStmt->bind_param('ii', $total, $postId);
$syncStmt->execute();
$syncStmt->close();

kcs_community_notify($conn, (int)$post['UserID'], $userId, 'comment', $postId, $commentId, 'đã bình luận trong bài viết của bạn.');

kcs_community_json(['success' => true, 'comment_id' => $commentId, 'comment_count' => $total]);
