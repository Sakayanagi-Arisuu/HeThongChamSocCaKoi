<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

$user = kcs_community_current_user($conn, true);
$userId = (int)$user['UserID'];

$scope = strtolower(trim((string)($_GET['scope'] ?? 'all')));
$query = trim((string)($_GET['q'] ?? ''));
$profileUsername = trim((string)($_GET['user'] ?? ''));
$postId = max(0, (int)($_GET['post_id'] ?? 0));
$page = max(1, (int)($_GET['page'] ?? 1));
$limit = min(20, max(5, (int)($_GET['limit'] ?? 10)));
$offset = ($page - 1) * $limit;

$where = [
    "p.Status = 'active'",
    "COALESCE(p.IsHiddenByAdmin, 0) = 0",
    "(p.UserID = ? OR p.Privacy = 'public' OR (p.Privacy = 'followers' AND EXISTS (
        SELECT 1 FROM CommunityFollow vf
        WHERE vf.FollowerID = ? AND vf.FollowingID = p.UserID
    )))",
];
$types = 'ii';
$params = [$userId, $userId];

if ($postId > 0) {
    $where[] = 'p.PostID = ?';
    $types .= 'i';
    $params[] = $postId;
}

if ($scope === 'following') {
    $where[] = 'EXISTS (SELECT 1 FROM CommunityFollow sf WHERE sf.FollowerID = ? AND sf.FollowingID = p.UserID)';
    $types .= 'i';
    $params[] = $userId;
} elseif ($scope === 'shops') {
    $where[] = "u.Role IN ('Shop', 'Admin') OR p.PostType IN ('shop_update', 'announcement')";
} elseif ($scope === 'mine') {
    $where[] = 'p.UserID = ?';
    $types .= 'i';
    $params[] = $userId;
} elseif ($scope === 'user' && $profileUsername !== '') {
    $where[] = 'u.Username = ?';
    $types .= 's';
    $params[] = $profileUsername;
}

if ($query !== '') {
    $like = '%' . $query . '%';
    $where[] = '(p.Title LIKE ? OR p.Content LIKE ? OR u.FullName LIKE ? OR u.Username LIKE ?)';
    $types .= 'ssss';
    array_push($params, $like, $like, $like, $like);
}

$sql = "
    SELECT
        p.PostID, p.UserID, p.Title, p.Content, p.Privacy, p.PostType, p.LinkURL,
        p.CommentCount, p.ReactionCount, p.ShareCount, p.IsLocked, p.IsPinned,
        p.CreatedAt, p.UpdatedAt,
        u.Username, u.FullName, u.AvatarURL, u.CoverURL, u.Role, u.Title AS UserTitle,
        (SELECT r.Type FROM CommunityReaction r WHERE r.PostID = p.PostID AND r.UserID = ? LIMIT 1) AS UserReaction,
        EXISTS(SELECT 1 FROM CommunityFollow f WHERE f.FollowerID = ? AND f.FollowingID = p.UserID) AS IsFollowing
    FROM CommunityPost p
    JOIN Users u ON u.UserID = p.UserID AND u.IsDeleted = 0
    WHERE " . implode(' AND ', $where) . "
    ORDER BY COALESCE(p.IsPinned, 0) DESC, p.PinnedAt DESC, p.CreatedAt DESC
    LIMIT ? OFFSET ?
";

$queryTypes = 'ii' . $types . 'ii';
$queryParams = array_merge([$userId, $userId], $params, [$limit, $offset]);
$stmt = $conn->prepare($sql);
kcs_community_bind_params($stmt, $queryTypes, $queryParams);
$stmt->execute();
$result = $stmt->get_result();
$posts = [];
$postIds = [];

while ($row = $result->fetch_assoc()) {
    $id = (int)$row['PostID'];
    $postIds[] = $id;
    $posts[$id] = [
        'id' => $id,
        'title' => (string)($row['Title'] ?? ''),
        'content' => (string)($row['Content'] ?? ''),
        'privacy' => (string)$row['Privacy'],
        'post_type' => (string)$row['PostType'],
        'link_url' => (string)($row['LinkURL'] ?? ''),
        'comment_count' => (int)$row['CommentCount'],
        'reaction_count' => (int)$row['ReactionCount'],
        'share_count' => (int)$row['ShareCount'],
        'is_locked' => (bool)$row['IsLocked'],
        'is_pinned' => (bool)$row['IsPinned'],
        'created_at' => (string)$row['CreatedAt'],
        'updated_at' => (string)($row['UpdatedAt'] ?? ''),
        'user_reaction' => $row['UserReaction'] ?: '',
        'is_owner' => (int)$row['UserID'] === $userId,
        'is_following' => (bool)$row['IsFollowing'],
        'author' => [
            'id' => (int)$row['UserID'],
            'username' => (string)$row['Username'],
            'name' => (string)($row['FullName'] ?: $row['Username']),
            'role' => (string)$row['Role'],
            'title' => (string)($row['UserTitle'] ?? ''),
            'avatar' => kcs_community_asset_url($row['AvatarURL'] ?? ''),
            'cover' => kcs_community_asset_url($row['CoverURL'] ?? ''),
        ],
        'media' => [],
        'reactions' => [],
    ];
}
$stmt->close();

if (!empty($postIds)) {
    $idList = implode(',', array_map('intval', $postIds));

    $mediaResult = $conn->query("
        SELECT PostID, MediaType, FilePath, ThumbnailPath
        FROM CommunityPostMedia
        WHERE PostID IN ($idList)
        ORDER BY PostID, SortOrder, MediaID
    ");
    while ($media = $mediaResult->fetch_assoc()) {
        $pid = (int)$media['PostID'];
        if (!isset($posts[$pid])) {
            continue;
        }
        $posts[$pid]['media'][] = [
            'type' => (string)$media['MediaType'],
            'url' => kcs_community_asset_url($media['FilePath'] ?? ''),
            'thumbnail' => kcs_community_asset_url($media['ThumbnailPath'] ?? ''),
        ];
    }

    $reactionResult = $conn->query("
        SELECT PostID, Type, COUNT(*) AS total
        FROM CommunityReaction
        WHERE PostID IN ($idList)
        GROUP BY PostID, Type
    ");
    while ($reaction = $reactionResult->fetch_assoc()) {
        $pid = (int)$reaction['PostID'];
        if (isset($posts[$pid])) {
            $posts[$pid]['reactions'][(string)$reaction['Type']] = (int)$reaction['total'];
        }
    }
}

$profile = null;
if ($profileUsername !== '') {
    $profileStmt = $conn->prepare("
        SELECT UserID, Username, FullName, AvatarURL, CoverURL, Role, Bio, Title
        FROM Users
        WHERE Username = ? AND IsDeleted = 0
        LIMIT 1
    ");
    $profileStmt->bind_param('s', $profileUsername);
    $profileStmt->execute();
    $profileRow = $profileStmt->get_result()->fetch_assoc();
    $profileStmt->close();
    if ($profileRow) {
        $profile = [
            'id' => (int)$profileRow['UserID'],
            'username' => (string)$profileRow['Username'],
            'name' => (string)($profileRow['FullName'] ?: $profileRow['Username']),
            'role' => (string)$profileRow['Role'],
            'bio' => (string)($profileRow['Bio'] ?? ''),
            'title' => (string)($profileRow['Title'] ?? ''),
            'avatar' => kcs_community_asset_url($profileRow['AvatarURL'] ?? ''),
            'cover' => kcs_community_asset_url($profileRow['CoverURL'] ?? ''),
            'is_owner' => (int)$profileRow['UserID'] === $userId,
        ];
    }
}

kcs_community_json([
    'success' => true,
    'posts' => array_values($posts),
    'profile' => $profile,
    'page' => $page,
    'has_more' => count($posts) === $limit,
]);
