<?php
declare(strict_types=1);

require_once __DIR__ . '/admin_bootstrap.php';

kcs_community_require_post();
kcs_community_verify_csrf();
$admin = kcs_community_require_admin($conn);
$adminId = (int)$admin['UserID'];
$data = kcs_community_request_data();

$reportKind = (string)($data['report_kind'] ?? 'post');
$reportId = (int)($data['report_id'] ?? 0);
$status = (string)($data['status'] ?? 'reviewed');
$adminNotes = kcs_community_trim($data['admin_notes'] ?? '', 1000);
$applyAction = (string)($data['apply_action'] ?? 'none');

if ($reportId <= 0 || !in_array($status, ['reviewed', 'dismissed'], true)) {
    kcs_community_json(['success' => false, 'error' => 'Dữ liệu xử lý báo cáo không hợp lệ.'], 422);
}

if ($reportKind === 'comment') {
    $stmt = $conn->prepare("
        SELECT r.CommentID, c.PostID, c.UserID
        FROM CommunityReport r
        JOIN CommunityComment c ON c.CommentID = r.CommentID
        WHERE r.ReportID = ?
        LIMIT 1
    ");
    $stmt->bind_param('i', $reportId);
    $stmt->execute();
    $report = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$report) {
        kcs_community_json(['success' => false, 'error' => 'Không tìm thấy báo cáo bình luận.'], 404);
    }

    if ($applyAction === 'hide_comment') {
        $hideStmt = $conn->prepare("UPDATE CommunityComment SET Status = 'hidden' WHERE CommentID = ?");
        $hideStmt->bind_param('i', $report['CommentID']);
        $hideStmt->execute();
        $hideStmt->close();
        kcs_community_notify($conn, (int)$report['UserID'], $adminId, 'user_warned', (int)$report['PostID'], (int)$report['CommentID'], 'Bình luận của bạn đã bị ẩn khỏi cộng đồng.');
    } elseif ($applyAction === 'delete_comment') {
        $deleteStmt = $conn->prepare("UPDATE CommunityComment SET Status = 'deleted' WHERE CommentID = ?");
        $deleteStmt->bind_param('i', $report['CommentID']);
        $deleteStmt->execute();
        $deleteStmt->close();
        kcs_community_notify($conn, (int)$report['UserID'], $adminId, 'user_warned', (int)$report['PostID'], (int)$report['CommentID'], 'Bình luận của bạn đã bị gỡ khỏi cộng đồng.');
    }

    $updateStmt = $conn->prepare("UPDATE CommunityReport SET Status = ?, AdminNotes = ?, ReviewedBy = ?, ReviewedAt = NOW() WHERE ReportID = ?");
    $updateStmt->bind_param('ssii', $status, $adminNotes, $adminId, $reportId);
    $updateStmt->execute();
    $updateStmt->close();
    kcs_community_json(['success' => true, 'message' => 'Đã xử lý báo cáo bình luận.']);
}

$stmt = $conn->prepare("
    SELECT r.PostID, p.UserID
    FROM CommunityPostReport r
    JOIN CommunityPost p ON p.PostID = r.PostID
    WHERE r.ReportID = ?
    LIMIT 1
");
$stmt->bind_param('i', $reportId);
$stmt->execute();
$report = $stmt->get_result()->fetch_assoc();
$stmt->close();
if (!$report) {
    kcs_community_json(['success' => false, 'error' => 'Không tìm thấy báo cáo bài viết.'], 404);
}

if ($applyAction === 'hide_post') {
    $hideStmt = $conn->prepare("UPDATE CommunityPost SET IsHiddenByAdmin = 1, HiddenByAdminID = ?, HiddenReason = ?, HiddenAt = NOW(), UpdatedAt = NOW() WHERE PostID = ?");
    $hideStmt->bind_param('isi', $adminId, $adminNotes, $report['PostID']);
    $hideStmt->execute();
    $hideStmt->close();
    kcs_community_notify($conn, (int)$report['UserID'], $adminId, 'user_warned', (int)$report['PostID'], null, 'Bài viết của bạn đã bị ẩn sau khi admin xử lý báo cáo.');
} elseif ($applyAction === 'delete_post') {
    $deleteStmt = $conn->prepare("UPDATE CommunityPost SET Status = 'deleted', IsHiddenByAdmin = 1, HiddenByAdminID = ?, HiddenReason = ?, HiddenAt = NOW(), UpdatedAt = NOW() WHERE PostID = ?");
    $deleteStmt->bind_param('isi', $adminId, $adminNotes, $report['PostID']);
    $deleteStmt->execute();
    $deleteStmt->close();
    kcs_community_notify($conn, (int)$report['UserID'], $adminId, 'user_warned', (int)$report['PostID'], null, 'Bài viết của bạn đã bị gỡ sau khi admin xử lý báo cáo.');
}

$updateStmt = $conn->prepare("UPDATE CommunityPostReport SET Status = ?, AdminNotes = ?, ReviewedBy = ?, ReviewedAt = NOW() WHERE ReportID = ?");
$updateStmt->bind_param('ssii', $status, $adminNotes, $adminId, $reportId);
$updateStmt->execute();
$updateStmt->close();

kcs_community_json(['success' => true, 'message' => 'Đã xử lý báo cáo bài viết.']);
