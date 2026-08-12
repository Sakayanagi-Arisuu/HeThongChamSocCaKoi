<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

kcs_community_require_post();
kcs_community_verify_csrf();

$user = kcs_community_current_user($conn, true);
$userId = (int)$user['UserID'];
$data = kcs_community_request_data();

$postId = (int)($data['post_id'] ?? 0);
$type = (string)($data['type'] ?? 'like');
if ($postId <= 0 || !in_array($type, ['like', 'love', 'care', 'haha', 'wow', 'sad', 'angry'], true)) {
    kcs_community_json(['success' => false, 'error' => 'Dữ liệu cảm xúc không hợp lệ.'], 422);
}

$postStmt = $conn->prepare("
    SELECT PostID, UserID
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

$existingStmt = $conn->prepare("SELECT Type FROM CommunityReaction WHERE PostID = ? AND UserID = ? LIMIT 1");
$existingStmt->bind_param('ii', $postId, $userId);
$existingStmt->execute();
$existing = $existingStmt->get_result()->fetch_assoc();
$existingStmt->close();

$activeType = '';
if ($existing && $existing['Type'] === $type) {
    $deleteStmt = $conn->prepare("DELETE FROM CommunityReaction WHERE PostID = ? AND UserID = ?");
    $deleteStmt->bind_param('ii', $postId, $userId);
    $deleteStmt->execute();
    $deleteStmt->close();
} elseif ($existing) {
    $updateStmt = $conn->prepare("UPDATE CommunityReaction SET Type = ?, CreatedAt = NOW() WHERE PostID = ? AND UserID = ?");
    $updateStmt->bind_param('sii', $type, $postId, $userId);
    $updateStmt->execute();
    $updateStmt->close();
    $activeType = $type;
} else {
    $insertStmt = $conn->prepare("INSERT INTO CommunityReaction (PostID, UserID, Type, CreatedAt) VALUES (?, ?, ?, NOW())");
    $insertStmt->bind_param('iis', $postId, $userId, $type);
    $insertStmt->execute();
    $insertStmt->close();
    $activeType = $type;
    kcs_community_notify($conn, (int)$post['UserID'], $userId, 'post_reaction', $postId, null, 'đã bày tỏ cảm xúc với bài viết của bạn.');
}

$countStmt = $conn->prepare("SELECT COUNT(*) AS total FROM CommunityReaction WHERE PostID = ?");
$countStmt->bind_param('i', $postId);
$countStmt->execute();
$total = (int)($countStmt->get_result()->fetch_assoc()['total'] ?? 0);
$countStmt->close();

$syncStmt = $conn->prepare("UPDATE CommunityPost SET ReactionCount = ? WHERE PostID = ?");
$syncStmt->bind_param('ii', $total, $postId);
$syncStmt->execute();
$syncStmt->close();

$reactions = array_fill_keys(['like', 'love', 'care', 'haha', 'wow', 'sad', 'angry'], 0);
$breakdownStmt = $conn->prepare("
    SELECT Type, COUNT(*) AS total
    FROM CommunityReaction
    WHERE PostID = ?
    GROUP BY Type
");
$breakdownStmt->bind_param('i', $postId);
$breakdownStmt->execute();
$breakdownResult = $breakdownStmt->get_result();
while ($row = $breakdownResult->fetch_assoc()) {
    $reactionType = (string)$row['Type'];
    if (array_key_exists($reactionType, $reactions)) {
        $reactions[$reactionType] = (int)$row['total'];
    }
}
$breakdownStmt->close();

kcs_community_json([
    'success' => true,
    'reaction_count' => $total,
    'user_reaction' => $activeType,
    'reactions' => $reactions,
]);
