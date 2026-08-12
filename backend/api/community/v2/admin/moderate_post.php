<?php
declare(strict_types=1);

require_once __DIR__ . '/admin_bootstrap.php';

kcs_community_require_post();
kcs_community_verify_csrf();
$admin = kcs_community_require_admin($conn);
$adminId = (int)$admin['UserID'];
$data = kcs_community_request_data();

$postId = (int)($data['post_id'] ?? 0);
$action = (string)($data['action'] ?? '');
$reason = kcs_community_trim($data['reason'] ?? '', 1000);

if ($postId <= 0) {
    kcs_community_json(['success' => false, 'error' => 'Thiếu bài viết cần xử lý.'], 422);
}

$postStmt = $conn->prepare("SELECT PostID, UserID, Status FROM CommunityPost WHERE PostID = ? LIMIT 1");
$postStmt->bind_param('i', $postId);
$postStmt->execute();
$post = $postStmt->get_result()->fetch_assoc();
$postStmt->close();

if (!$post) {
    kcs_community_json(['success' => false, 'error' => 'Không tìm thấy bài viết.'], 404);
}

$message = 'Đã cập nhật bài viết.';
$notifyType = 'user_warned';
$notifyMessage = null;

switch ($action) {
    case 'hide':
        $stmt = $conn->prepare("UPDATE CommunityPost SET IsHiddenByAdmin = 1, HiddenByAdminID = ?, HiddenReason = ?, HiddenAt = NOW(), UpdatedAt = NOW() WHERE PostID = ?");
        $stmt->bind_param('isi', $adminId, $reason, $postId);
        $message = 'Đã ẩn bài viết khỏi bảng tin.';
        $notifyMessage = 'Bài viết của bạn đã bị ẩn khỏi cộng đồng. Lý do: ' . ($reason ?: 'Nội dung cần được kiểm tra.');
        break;
    case 'unhide':
        $stmt = $conn->prepare("UPDATE CommunityPost SET IsHiddenByAdmin = 0, HiddenByAdminID = NULL, HiddenReason = NULL, HiddenAt = NULL, UpdatedAt = NOW() WHERE PostID = ?");
        $stmt->bind_param('i', $postId);
        $message = 'Đã bỏ ẩn bài viết.';
        $notifyMessage = 'Bài viết của bạn đã được mở hiển thị lại.';
        break;
    case 'lock':
        $stmt = $conn->prepare("UPDATE CommunityPost SET IsLocked = 1, LockedByAdminID = ?, LockReason = ?, LockedAt = NOW(), UpdatedAt = NOW() WHERE PostID = ?");
        $stmt->bind_param('isi', $adminId, $reason, $postId);
        $message = 'Đã khóa bình luận bài viết.';
        $notifyMessage = 'Bài viết của bạn đã bị khóa bình luận. Lý do: ' . ($reason ?: 'Cần giảm tranh luận không phù hợp.');
        break;
    case 'unlock':
        $stmt = $conn->prepare("UPDATE CommunityPost SET IsLocked = 0, LockedByAdminID = NULL, LockReason = NULL, LockedAt = NULL, UpdatedAt = NOW() WHERE PostID = ?");
        $stmt->bind_param('i', $postId);
        $message = 'Đã mở bình luận bài viết.';
        $notifyMessage = 'Bài viết của bạn đã được mở bình luận lại.';
        break;
    case 'pin':
        $stmt = $conn->prepare("UPDATE CommunityPost SET IsPinned = 1, PinnedByAdminID = ?, PinReason = ?, PinnedAt = NOW(), UnpinnedAt = NULL, UpdatedAt = NOW() WHERE PostID = ?");
        $stmt->bind_param('isi', $adminId, $reason, $postId);
        $message = 'Đã ghim bài viết.';
        $notifyType = 'post_pinned';
        $notifyMessage = 'Bài viết của bạn đã được ghim trong cộng đồng.';
        break;
    case 'unpin':
        $stmt = $conn->prepare("UPDATE CommunityPost SET IsPinned = 0, PinnedByAdminID = NULL, PinReason = NULL, UnpinnedAt = NOW(), UpdatedAt = NOW() WHERE PostID = ?");
        $stmt->bind_param('i', $postId);
        $message = 'Đã bỏ ghim bài viết.';
        $notifyType = 'post_unpinned';
        $notifyMessage = 'Bài viết của bạn đã được bỏ ghim.';
        break;
    case 'delete':
        $stmt = $conn->prepare("UPDATE CommunityPost SET Status = 'deleted', IsHiddenByAdmin = 1, HiddenByAdminID = ?, HiddenReason = ?, HiddenAt = NOW(), UpdatedAt = NOW() WHERE PostID = ?");
        $stmt->bind_param('isi', $adminId, $reason, $postId);
        $message = 'Đã xóa mềm bài viết.';
        $notifyMessage = 'Bài viết của bạn đã bị gỡ khỏi cộng đồng. Lý do: ' . ($reason ?: 'Vi phạm quy tắc cộng đồng.');
        break;
    case 'restore':
        $stmt = $conn->prepare("UPDATE CommunityPost SET Status = 'active', IsHiddenByAdmin = 0, HiddenByAdminID = NULL, HiddenReason = NULL, HiddenAt = NULL, UpdatedAt = NOW() WHERE PostID = ?");
        $stmt->bind_param('i', $postId);
        $message = 'Đã khôi phục bài viết.';
        $notifyMessage = 'Bài viết của bạn đã được khôi phục.';
        break;
    default:
        kcs_community_json(['success' => false, 'error' => 'Hành động moderation không hợp lệ.'], 422);
}

$stmt->execute();
$stmt->close();

if (in_array($action, ['hide', 'delete', 'restore'], true)) {
    $reviewStmt = $conn->prepare("UPDATE CommunityPostReport SET Status = 'reviewed', ReviewedBy = ?, ReviewedAt = NOW(), AdminNotes = ? WHERE PostID = ? AND Status = 'pending'");
    $reviewStmt->bind_param('isi', $adminId, $reason, $postId);
    $reviewStmt->execute();
    $reviewStmt->close();
}

if ($notifyMessage) {
    kcs_community_notify($conn, (int)$post['UserID'], $adminId, $notifyType, $postId, null, $notifyMessage);
}

kcs_community_json(['success' => true, 'message' => $message]);
