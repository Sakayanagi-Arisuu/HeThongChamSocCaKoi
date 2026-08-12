<?php
declare(strict_types=1);

require_once __DIR__ . '/admin_bootstrap.php';

$admin = kcs_community_require_admin($conn);

function kcs_admin_scalar(mysqli $conn, string $sql): int
{
    $result = $conn->query($sql);
    if (!$result) {
        return 0;
    }
    $row = $result->fetch_assoc();
    return (int)array_values($row ?: [0])[0];
}

$summary = [
    'active_posts' => kcs_admin_scalar($conn, "SELECT COUNT(*) FROM CommunityPost WHERE Status = 'active'"),
    'pending_post_reports' => kcs_admin_scalar($conn, "SELECT COUNT(*) FROM CommunityPostReport WHERE Status = 'pending'"),
    'pending_comment_reports' => kcs_admin_scalar($conn, "SELECT COUNT(*) FROM CommunityReport WHERE Status = 'pending'"),
    'hidden_posts' => kcs_admin_scalar($conn, "SELECT COUNT(*) FROM CommunityPost WHERE COALESCE(IsHiddenByAdmin, 0) = 1"),
    'locked_posts' => kcs_admin_scalar($conn, "SELECT COUNT(*) FROM CommunityPost WHERE COALESCE(IsLocked, 0) = 1"),
    'active_bans' => kcs_admin_scalar($conn, "SELECT COUNT(*) FROM UserBan WHERE IsActive = 1 AND Scope IN ('community', 'all') AND (IsTemporary = 0 OR ExpiresAt IS NULL OR ExpiresAt > NOW())"),
];

$postReports = [];
$postReportSql = "
    SELECT r.ReportID, r.PostID, r.ReporterID, r.Reason, r.ReportType, r.Status, r.CreatedAt,
           p.Title, p.Content, p.UserID AS AuthorID, p.Status AS PostStatus, p.IsHiddenByAdmin, p.IsLocked, p.IsPinned,
           au.Username AS AuthorUsername, au.FullName AS AuthorName, au.Role AS AuthorRole, au.AvatarURL AS AuthorAvatar,
           ru.Username AS ReporterUsername, ru.FullName AS ReporterName
    FROM CommunityPostReport r
    JOIN CommunityPost p ON p.PostID = r.PostID
    JOIN Users au ON au.UserID = p.UserID
    JOIN Users ru ON ru.UserID = r.ReporterID
    ORDER BY FIELD(r.Status, 'pending', 'reviewed', 'dismissed'), r.CreatedAt DESC
    LIMIT 30
";
$postReportResult = $conn->query($postReportSql);
while ($row = $postReportResult && ($row = $postReportResult->fetch_assoc()) ? $row : null) {
    $postReports[] = [
        'id' => (int)$row['ReportID'],
        'post_id' => (int)$row['PostID'],
        'reason' => (string)$row['Reason'],
        'type' => (string)$row['ReportType'],
        'status' => (string)$row['Status'],
        'created_at' => (string)$row['CreatedAt'],
        'post' => [
            'title' => (string)($row['Title'] ?? ''),
            'content' => kcs_community_excerpt($row['Content'] ?? ''),
            'status' => (string)$row['PostStatus'],
            'hidden' => (bool)$row['IsHiddenByAdmin'],
            'locked' => (bool)$row['IsLocked'],
            'pinned' => (bool)$row['IsPinned'],
        ],
        'author' => [
            'id' => (int)$row['AuthorID'],
            'username' => (string)$row['AuthorUsername'],
            'name' => (string)($row['AuthorName'] ?: $row['AuthorUsername']),
            'role' => (string)$row['AuthorRole'],
            'avatar' => kcs_community_asset_url($row['AuthorAvatar'] ?? ''),
        ],
        'reporter' => [
            'id' => (int)$row['ReporterID'],
            'username' => (string)$row['ReporterUsername'],
            'name' => (string)($row['ReporterName'] ?: $row['ReporterUsername']),
        ],
    ];
}

$commentReports = [];
$commentReportSql = "
    SELECT r.ReportID, r.CommentID, r.ReporterID, r.Reason, r.ReportType, r.Status, r.CreatedAt,
           c.PostID, c.Content AS CommentContent, c.Status AS CommentStatus, c.UserID AS AuthorID,
           au.Username AS AuthorUsername, au.FullName AS AuthorName, au.Role AS AuthorRole, au.AvatarURL AS AuthorAvatar,
           ru.Username AS ReporterUsername, ru.FullName AS ReporterName
    FROM CommunityReport r
    JOIN CommunityComment c ON c.CommentID = r.CommentID
    JOIN Users au ON au.UserID = c.UserID
    JOIN Users ru ON ru.UserID = r.ReporterID
    ORDER BY FIELD(r.Status, 'pending', 'reviewed', 'dismissed'), r.CreatedAt DESC
    LIMIT 30
";
$commentReportResult = $conn->query($commentReportSql);
while ($row = $commentReportResult && ($row = $commentReportResult->fetch_assoc()) ? $row : null) {
    $commentReports[] = [
        'id' => (int)$row['ReportID'],
        'comment_id' => (int)$row['CommentID'],
        'post_id' => (int)$row['PostID'],
        'reason' => (string)$row['Reason'],
        'type' => (string)$row['ReportType'],
        'status' => (string)$row['Status'],
        'created_at' => (string)$row['CreatedAt'],
        'comment' => [
            'content' => kcs_community_excerpt($row['CommentContent'] ?? ''),
            'status' => (string)$row['CommentStatus'],
        ],
        'author' => [
            'id' => (int)$row['AuthorID'],
            'username' => (string)$row['AuthorUsername'],
            'name' => (string)($row['AuthorName'] ?: $row['AuthorUsername']),
            'role' => (string)$row['AuthorRole'],
            'avatar' => kcs_community_asset_url($row['AuthorAvatar'] ?? ''),
        ],
        'reporter' => [
            'id' => (int)$row['ReporterID'],
            'username' => (string)$row['ReporterUsername'],
            'name' => (string)($row['ReporterName'] ?: $row['ReporterUsername']),
        ],
    ];
}

$posts = [];
$postsSql = "
    SELECT p.PostID, p.UserID, p.Title, p.Content, p.PostType, p.Status, p.IsHiddenByAdmin, p.IsLocked, p.IsPinned,
           p.ReportCount, p.ReactionCount, p.CommentCount, p.CreatedAt,
           u.Username, u.FullName, u.Role, u.AvatarURL
    FROM CommunityPost p
    JOIN Users u ON u.UserID = p.UserID
    WHERE p.Status IN ('active', 'hidden', 'deleted')
    ORDER BY COALESCE(p.IsPinned, 0) DESC, p.CreatedAt DESC
    LIMIT 40
";
$postsResult = $conn->query($postsSql);
while ($row = $postsResult && ($row = $postsResult->fetch_assoc()) ? $row : null) {
    $posts[] = [
        'id' => (int)$row['PostID'],
        'title' => (string)($row['Title'] ?? ''),
        'content' => kcs_community_excerpt($row['Content'] ?? ''),
        'post_type' => (string)$row['PostType'],
        'status' => (string)$row['Status'],
        'hidden' => (bool)$row['IsHiddenByAdmin'],
        'locked' => (bool)$row['IsLocked'],
        'pinned' => (bool)$row['IsPinned'],
        'report_count' => (int)$row['ReportCount'],
        'reaction_count' => (int)$row['ReactionCount'],
        'comment_count' => (int)$row['CommentCount'],
        'created_at' => (string)$row['CreatedAt'],
        'author' => [
            'id' => (int)$row['UserID'],
            'username' => (string)$row['Username'],
            'name' => (string)($row['FullName'] ?: $row['Username']),
            'role' => (string)$row['Role'],
            'avatar' => kcs_community_asset_url($row['AvatarURL'] ?? ''),
        ],
    ];
}

$bans = [];
$bansSql = "
    SELECT b.BanID, b.UserID, b.Reason, b.BanType, b.Scope, b.BanDuration, b.IsTemporary, b.ExpiresAt, b.BannedAt,
           u.Username, u.FullName, u.Role, u.AvatarURL,
           a.Username AS AdminUsername, a.FullName AS AdminName
    FROM UserBan b
    JOIN Users u ON u.UserID = b.UserID
    JOIN Users a ON a.UserID = b.BannedBy
    WHERE b.IsActive = 1
      AND b.Scope IN ('community', 'all')
      AND (b.IsTemporary = 0 OR b.ExpiresAt IS NULL OR b.ExpiresAt > NOW())
    ORDER BY b.BannedAt DESC
    LIMIT 20
";
$bansResult = $conn->query($bansSql);
while ($row = $bansResult && ($row = $bansResult->fetch_assoc()) ? $row : null) {
    $bans[] = [
        'id' => (int)$row['BanID'],
        'reason' => (string)$row['Reason'],
        'ban_type' => (string)$row['BanType'],
        'scope' => (string)$row['Scope'],
        'duration' => (int)$row['BanDuration'],
        'is_temporary' => (bool)$row['IsTemporary'],
        'expires_at' => (string)($row['ExpiresAt'] ?? ''),
        'banned_at' => (string)$row['BannedAt'],
        'user' => [
            'id' => (int)$row['UserID'],
            'username' => (string)$row['Username'],
            'name' => (string)($row['FullName'] ?: $row['Username']),
            'role' => (string)$row['Role'],
            'avatar' => kcs_community_asset_url($row['AvatarURL'] ?? ''),
        ],
        'admin' => [
            'username' => (string)$row['AdminUsername'],
            'name' => (string)($row['AdminName'] ?: $row['AdminUsername']),
        ],
    ];
}

kcs_community_json([
    'success' => true,
    'summary' => $summary,
    'post_reports' => $postReports,
    'comment_reports' => $commentReports,
    'posts' => $posts,
    'bans' => $bans,
]);
