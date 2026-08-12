<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

kcs_community_require_post();
kcs_community_verify_csrf();

$user = kcs_community_current_user($conn, true);
$userId = (int)$user['UserID'];
$data = kcs_community_request_data();

$targetId = (int)($data['target_user_id'] ?? 0);
$targetUsername = trim((string)($data['target_username'] ?? ''));

if ($targetId <= 0 && $targetUsername !== '') {
    $targetStmt = $conn->prepare("SELECT UserID FROM Users WHERE Username = ? AND IsDeleted = 0 LIMIT 1");
    $targetStmt->bind_param('s', $targetUsername);
    $targetStmt->execute();
    $targetRow = $targetStmt->get_result()->fetch_assoc();
    $targetStmt->close();
    $targetId = $targetRow ? (int)$targetRow['UserID'] : 0;
}

if ($targetId <= 0 || $targetId === $userId) {
    kcs_community_json(['success' => false, 'error' => 'Không thể theo dõi tài khoản này.'], 422);
}

$existsStmt = $conn->prepare("SELECT 1 FROM CommunityFollow WHERE FollowerID = ? AND FollowingID = ? LIMIT 1");
$existsStmt->bind_param('ii', $userId, $targetId);
$existsStmt->execute();
$exists = (bool)$existsStmt->get_result()->fetch_assoc();
$existsStmt->close();

if ($exists) {
    $deleteStmt = $conn->prepare("DELETE FROM CommunityFollow WHERE FollowerID = ? AND FollowingID = ?");
    $deleteStmt->bind_param('ii', $userId, $targetId);
    $deleteStmt->execute();
    $deleteStmt->close();
    $following = false;
} else {
    $insertStmt = $conn->prepare("INSERT IGNORE INTO CommunityFollow (FollowerID, FollowingID, CreatedAt) VALUES (?, ?, NOW())");
    $insertStmt->bind_param('ii', $userId, $targetId);
    $insertStmt->execute();
    $insertStmt->close();
    $following = true;
    kcs_community_notify($conn, $targetId, $userId, 'follow', null, null, 'đã theo dõi bạn trong cộng đồng.');
}

kcs_community_json(['success' => true, 'is_following' => $following]);
