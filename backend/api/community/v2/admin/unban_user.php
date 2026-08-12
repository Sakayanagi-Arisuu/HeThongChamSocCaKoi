<?php
declare(strict_types=1);

require_once __DIR__ . '/admin_bootstrap.php';

kcs_community_require_post();
kcs_community_verify_csrf();
$admin = kcs_community_require_admin($conn);
$adminId = (int)$admin['UserID'];
$data = kcs_community_request_data();

$targetUserId = (int)($data['target_user_id'] ?? 0);
if ($targetUserId <= 0) {
    kcs_community_json(['success' => false, 'error' => 'Thiếu tài khoản cần mở hạn chế.'], 422);
}

$stmt = $conn->prepare("UPDATE UserBan SET IsActive = 0 WHERE UserID = ? AND Scope IN ('community', 'all') AND IsActive = 1");
$stmt->bind_param('i', $targetUserId);
$stmt->execute();
$affected = $stmt->affected_rows;
$stmt->close();

if ($affected > 0) {
    kcs_community_notify($conn, $targetUserId, $adminId, 'user_warned', null, null, 'Tài khoản của bạn đã được mở hạn chế cộng đồng.');
}

kcs_community_json(['success' => true, 'message' => 'Đã mở hạn chế tài khoản.', 'affected' => $affected]);
