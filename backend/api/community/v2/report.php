<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

kcs_community_require_post();
kcs_community_verify_csrf();

$user = kcs_community_current_user($conn, true);
$userId = (int)$user['UserID'];
$data = kcs_community_request_data();

$postId = (int)($data['post_id'] ?? 0);
$commentId = (int)($data['comment_id'] ?? 0);
$reason = kcs_community_trim($data['reason'] ?? '', 1000);
$type = (string)($data['type'] ?? 'other');

if ($reason === '') {
    kcs_community_json(['success' => false, 'error' => 'Bạn cần nhập lý do báo cáo.'], 422);
}

if ($postId > 0) {
    if (!in_array($type, ['spam', 'abuse', 'inappropriate', 'copyright', 'other'], true)) {
        $type = 'other';
    }
    $stmt = $conn->prepare("
        INSERT INTO CommunityPostReport (PostID, ReporterID, Reason, ReportType, Status, CreatedAt)
        VALUES (?, ?, ?, ?, 'pending', NOW())
        ON DUPLICATE KEY UPDATE Reason = VALUES(Reason), ReportType = VALUES(ReportType), Status = 'pending', CreatedAt = NOW()
    ");
    $stmt->bind_param('iiss', $postId, $userId, $reason, $type);
    $stmt->execute();
    $stmt->close();

    $syncStmt = $conn->prepare("
        UPDATE CommunityPost
        SET IsReported = 1,
            ReportCount = (SELECT COUNT(*) FROM CommunityPostReport WHERE PostID = ? AND Status = 'pending')
        WHERE PostID = ?
    ");
    $syncStmt->bind_param('ii', $postId, $postId);
    $syncStmt->execute();
    $syncStmt->close();

    kcs_community_json(['success' => true, 'message' => 'Đã gửi báo cáo bài viết.']);
}

if ($commentId > 0) {
    if (!in_array($type, ['spam', 'abuse', 'inappropriate', 'other'], true)) {
        $type = 'other';
    }
    $stmt = $conn->prepare("
        INSERT INTO CommunityReport (CommentID, ReporterID, Reason, ReportType, Status, CreatedAt)
        VALUES (?, ?, ?, ?, 'pending', NOW())
    ");
    $stmt->bind_param('iiss', $commentId, $userId, $reason, $type);
    $stmt->execute();
    $stmt->close();
    kcs_community_json(['success' => true, 'message' => 'Đã gửi báo cáo bình luận.']);
}

kcs_community_json(['success' => false, 'error' => 'Thiếu nội dung cần báo cáo.'], 422);
