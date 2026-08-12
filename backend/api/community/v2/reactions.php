<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

$user = kcs_community_current_user($conn, true);
$userId = (int)$user['UserID'];
$postId = max(0, (int)($_GET['post_id'] ?? 0));
$type = strtolower(trim((string)($_GET['type'] ?? 'all')));
$allowedTypes = ['like', 'love', 'care', 'haha', 'wow', 'sad', 'angry'];

if ($postId <= 0) {
    kcs_community_json(['success' => false, 'error' => 'Bài viết không hợp lệ.'], 422);
}

if ($type !== 'all' && !in_array($type, $allowedTypes, true)) {
    kcs_community_json(['success' => false, 'error' => 'Loại cảm xúc không hợp lệ.'], 422);
}

$postStmt = $conn->prepare("
    SELECT p.PostID
    FROM CommunityPost p
    WHERE p.PostID = ?
      AND p.Status = 'active'
      AND COALESCE(p.IsHiddenByAdmin, 0) = 0
      AND (
          p.UserID = ?
          OR p.Privacy = 'public'
          OR (
              p.Privacy = 'followers'
              AND EXISTS (
                  SELECT 1
                  FROM CommunityFollow vf
                  WHERE vf.FollowerID = ? AND vf.FollowingID = p.UserID
              )
          )
      )
    LIMIT 1
");
$postStmt->bind_param('iii', $postId, $userId, $userId);
$postStmt->execute();
$post = $postStmt->get_result()->fetch_assoc();
$postStmt->close();

if (!$post) {
    kcs_community_json(['success' => false, 'error' => 'Bài viết không tồn tại hoặc bạn không có quyền xem.'], 404);
}

$counts = array_fill_keys($allowedTypes, 0);
$countStmt = $conn->prepare("
    SELECT Type, COUNT(*) AS total
    FROM CommunityReaction
    WHERE PostID = ?
    GROUP BY Type
");
$countStmt->bind_param('i', $postId);
$countStmt->execute();
$countResult = $countStmt->get_result();
while ($row = $countResult->fetch_assoc()) {
    $reactionType = (string)$row['Type'];
    if (array_key_exists($reactionType, $counts)) {
        $counts[$reactionType] = (int)$row['total'];
    }
}
$countStmt->close();

$listSql = "
    SELECT
        r.Type,
        r.CreatedAt,
        u.UserID,
        u.Username,
        u.FullName,
        u.AvatarURL,
        u.CoverURL,
        u.Role,
        u.Title,
        EXISTS (
            SELECT 1
            FROM CommunityFollow f
            WHERE f.FollowerID = ? AND f.FollowingID = u.UserID
        ) AS IsFollowing
    FROM CommunityReaction r
    JOIN Users u ON u.UserID = r.UserID AND u.IsDeleted = 0
    WHERE r.PostID = ?
";
$types = 'ii';
$params = [$userId, $postId];
if ($type !== 'all') {
    $listSql .= " AND r.Type = ?";
    $types .= 's';
    $params[] = $type;
}
$listSql .= " ORDER BY r.CreatedAt DESC LIMIT 120";

$listStmt = $conn->prepare($listSql);
kcs_community_bind_params($listStmt, $types, $params);
$listStmt->execute();
$listResult = $listStmt->get_result();
$items = [];
while ($row = $listResult->fetch_assoc()) {
    $items[] = [
        'type' => (string)$row['Type'],
        'created_at' => (string)$row['CreatedAt'],
        'is_following' => (bool)$row['IsFollowing'],
        'user' => [
            'id' => (int)$row['UserID'],
            'username' => (string)$row['Username'],
            'name' => (string)($row['FullName'] ?: $row['Username']),
            'role' => (string)$row['Role'],
            'title' => (string)($row['Title'] ?? ''),
            'avatar' => kcs_community_asset_url($row['AvatarURL'] ?? ''),
            'cover' => kcs_community_asset_url($row['CoverURL'] ?? ''),
        ],
    ];
}
$listStmt->close();

kcs_community_json([
    'success' => true,
    'post_id' => $postId,
    'counts' => $counts,
    'total' => array_sum($counts),
    'reactions' => $items,
]);
