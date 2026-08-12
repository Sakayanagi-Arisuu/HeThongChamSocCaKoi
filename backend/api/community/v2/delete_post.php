<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

kcs_community_require_post();
kcs_community_verify_csrf();

$user = kcs_community_current_user($conn, true);
$userId = (int)$user['UserID'];
$data = kcs_community_request_data();
$postId = (int)($data['post_id'] ?? 0);

if ($postId <= 0) {
    kcs_community_json(['success' => false, 'error' => 'Thiếu bài viết cần xóa.'], 422);
}

$stmt = $conn->prepare("
    SELECT UserID
    FROM CommunityPost
    WHERE PostID = ? AND Status = 'active'
    LIMIT 1
");
$stmt->bind_param('i', $postId);
$stmt->execute();
$post = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$post) {
    kcs_community_json(['success' => false, 'error' => 'Bài viết không tồn tại hoặc đã được xóa.'], 404);
}

$isOwner = (int)$post['UserID'] === $userId;
$isAdmin = (string)$user['Role'] === 'Admin';
if (!$isOwner && !$isAdmin) {
    kcs_community_json(['success' => false, 'error' => 'Bạn không có quyền xóa bài viết này.'], 403);
}

$deleteStmt = $conn->prepare("UPDATE CommunityPost SET Status = 'deleted', UpdatedAt = NOW() WHERE PostID = ?");
$deleteStmt->bind_param('i', $postId);
$deleteStmt->execute();
$deleteStmt->close();

kcs_community_json(['success' => true, 'message' => 'Đã xóa bài viết.']);
