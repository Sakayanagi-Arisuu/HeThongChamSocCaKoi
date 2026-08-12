<?php
declare(strict_types=1);

require_once __DIR__ . '/admin_bootstrap.php';

kcs_community_require_post();
kcs_community_verify_csrf();
$admin = kcs_community_require_admin($conn);
$adminId = (int)$admin['UserID'];
$data = kcs_community_request_data();

$targetUserId = (int)($data['target_user_id'] ?? 0);
$banType = (string)($data['ban_type'] ?? 'comment_only');
$scope = (string)($data['scope'] ?? 'community');
$duration = max(0, min(365, (int)($data['duration_days'] ?? 7)));
$reason = kcs_community_trim($data['reason'] ?? '', 1000);
$postId = isset($data['post_id']) ? max(0, (int)$data['post_id']) : 0;
$commentId = isset($data['comment_id']) ? max(0, (int)$data['comment_id']) : 0;

if ($targetUserId <= 0 || $targetUserId === $adminId) {
    kcs_community_json(['success' => false, 'error' => 'Không thể hạn chế tài khoản này.'], 422);
}
if (!in_array($banType, ['comment_only', 'post_only', 'full_ban'], true)) {
    $banType = 'comment_only';
}
if (!in_array($scope, ['community', 'chat', 'all'], true)) {
    $scope = 'community';
}
if ($reason === '') {
    kcs_community_json(['success' => false, 'error' => 'Cần nhập lý do hạn chế tài khoản.'], 422);
}

$targetStmt = $conn->prepare("SELECT UserID, Role FROM Users WHERE UserID = ? AND IsDeleted = 0 LIMIT 1");
$targetStmt->bind_param('i', $targetUserId);
$targetStmt->execute();
$target = $targetStmt->get_result()->fetch_assoc();
$targetStmt->close();
if (!$target) {
    kcs_community_json(['success' => false, 'error' => 'Không tìm thấy tài khoản cần hạn chế.'], 404);
}
if (($target['Role'] ?? '') === 'Admin') {
    kcs_community_json(['success' => false, 'error' => 'Không thể hạn chế tài khoản Admin bằng công cụ này.'], 403);
}

$deactivateStmt = $conn->prepare("UPDATE UserBan SET IsActive = 0 WHERE UserID = ? AND Scope IN ('community', 'all') AND IsActive = 1");
$deactivateStmt->bind_param('i', $targetUserId);
$deactivateStmt->execute();
$deactivateStmt->close();

$isTemporary = $duration > 0 ? 1 : 0;
$expiresAt = $duration > 0 ? date('Y-m-d H:i:s', time() + $duration * 86400) : null;
$postIdParam = $postId > 0 ? $postId : null;
$commentIdParam = $commentId > 0 ? $commentId : null;

$insertStmt = $conn->prepare("
    INSERT INTO UserBan (UserID, BannedBy, Reason, BanType, BanDuration, Scope, IsTemporary, IsActive, PostID, CommentID, ExpiresAt, BannedAt, CreatedAt)
    VALUES (?, ?, ?, ?, ?, ?, ?, 1, ?, ?, ?, NOW(), NOW())
");
$insertStmt->bind_param('iissisiiis', $targetUserId, $adminId, $reason, $banType, $duration, $scope, $isTemporary, $postIdParam, $commentIdParam, $expiresAt);
$insertStmt->execute();
$banId = (int)$insertStmt->insert_id;
$insertStmt->close();

kcs_community_notify($conn, $targetUserId, $adminId, 'user_banned', $postIdParam, $commentIdParam, 'Tài khoản của bạn đã bị hạn chế trong cộng đồng. Lý do: ' . $reason);

kcs_community_json(['success' => true, 'message' => 'Đã hạn chế tài khoản.', 'ban_id' => $banId]);
