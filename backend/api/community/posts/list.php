<?php
error_reporting(E_ALL);
ini_set('display_errors', '0');
require_once '../../../../includes/db.php';
header('Content-Type: application/json; charset=utf-8');
session_start();
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

function fail($m, $c = 400) {
  http_response_code($c);
  echo json_encode(['error' => $m], JSON_UNESCAPED_UNICODE);
  exit;
}

try {
  if (!isset($_SESSION['username'])) fail('Chưa đăng nhập', 401);

  $u = $_SESSION['username'];
  $st = $conn->prepare("SELECT UserID, FullName, Username, AvatarURL, Role FROM Users WHERE Username=?");
  $st->bind_param("s", $u);
  $st->execute();
  $user = $st->get_result()->fetch_assoc();
  if (!$user) fail('Không tìm thấy tài khoản', 404);
  $uid = (int)$user['UserID'];

  $page  = isset($_GET['page'])  ? max(1, (int)$_GET['page']) : 1;
  $limit = isset($_GET['limit']) ? max(5, min(20, (int)$_GET['limit'])) : 10;
  $offset = ($page - 1) * $limit;

  $scope = $_GET['scope'] ?? 'all';
  if (!in_array($scope, ['all','following','user'], true)) $scope = 'all';

  // 🟢 Lấy bài viết theo từng phạm vi
  if ($scope === 'user' && !empty($_GET['username'])) {
    $targetUsername = $_GET['username'];
    $sql = "SELECT p.*, 
                   u.FullName, u.Username, u.AvatarURL, u.Role,
                   (SELECT 1 FROM CommunityFollow f WHERE f.FollowerID=? AND f.FollowingID=u.UserID LIMIT 1) AS IsFollowing
            FROM CommunityPost p
            JOIN Users u ON p.UserID = u.UserID
            WHERE u.Username = ?
              AND (p.Status IS NULL OR p.Status IN ('active','public','approved'))
              AND (
                p.Privacy='public'
                OR p.UserID = ?
                OR (p.Privacy='followers' AND EXISTS (
                    SELECT 1 FROM CommunityFollow f2 WHERE f2.FollowerID=? AND f2.FollowingID=u.UserID
                ))
              )
            ORDER BY p.CreatedAt DESC
            LIMIT ?, ?";
    $st = $conn->prepare($sql);
    $st->bind_param("ssiiii", $uid, $targetUsername, $uid, $uid, $offset, $limit);
  } 
  elseif ($scope === 'following') {
    $sql = "SELECT p.*, 
                   u.FullName, u.Username, u.AvatarURL, u.Role,
                   f.FollowerID AS IsFollowing
            FROM CommunityPost p
            JOIN Users u ON p.UserID = u.UserID
            LEFT JOIN CommunityFollow f
              ON f.FollowerID = ? AND f.FollowingID = p.UserID
            WHERE (p.Status IS NULL OR p.Status IN ('active','public','approved'))
              AND (
                p.UserID = ?
                OR (f.FollowerID IS NOT NULL AND (p.Privacy='public' OR p.Privacy='followers'))
              )
            ORDER BY p.CreatedAt DESC
            LIMIT ?, ?";
    $st = $conn->prepare($sql);
    $st->bind_param("iiii", $uid, $uid, $offset, $limit);
  } 
  else {
    $sql = "SELECT p.*, 
                   u.FullName, u.Username, u.AvatarURL, u.Role,
                   f.FollowerID AS IsFollowing
            FROM CommunityPost p
            JOIN Users u ON p.UserID = u.UserID
            LEFT JOIN CommunityFollow f
              ON f.FollowerID = ? AND f.FollowingID = p.UserID
            WHERE (p.Status IS NULL OR p.Status IN ('active','public','approved'))
              AND (
                p.Privacy='public'
                OR p.UserID = ?
                OR (p.Privacy='followers' AND f.FollowerID IS NOT NULL)
              )
            ORDER BY p.CreatedAt DESC
            LIMIT ?, ?";
    $st = $conn->prepare($sql);
    $st->bind_param("iiii", $uid, $uid, $offset, $limit);
  }

  $st->execute();
  $rs = $st->get_result();
  $posts = $rs->fetch_all(MYSQLI_ASSOC);

  if (!$posts) {
    echo json_encode(['posts' => [], 'page' => $page, 'hasMore' => false], JSON_UNESCAPED_UNICODE);
    exit;
  }

  // ========= Truy vấn phụ =========
  $stMedia = $conn->prepare("SELECT MediaID, MediaType, FilePath, ThumbnailPath, SortOrder FROM CommunityPostMedia WHERE PostID=? ORDER BY SortOrder ASC, MediaID ASC");
  $stReactSummary = $conn->prepare("SELECT Type, COUNT(*) AS Cnt FROM CommunityReaction WHERE PostID=? GROUP BY Type");
  $stReactUser = $conn->prepare("SELECT Type FROM CommunityReaction WHERE PostID=? AND UserID=? LIMIT 1");
  $stCommentCount = $conn->prepare("SELECT COUNT(*) AS Cnt FROM CommunityComment WHERE PostID=? AND Status='active'");

  $stOriginal = $conn->prepare("
      SELECT p.PostID, p.Content, p.CreatedAt, p.Status, p.Privacy,
             u.FullName, u.Username, u.AvatarURL, u.Role
      FROM CommunityPost p
      JOIN Users u ON p.UserID = u.UserID
      WHERE p.PostID = ?
        AND (p.Status IS NULL OR p.Status IN ('active','public','approved'))
        AND (p.Privacy IN ('public','followers') OR p.UserID = ?)
  ");

  $out = [];

  foreach ($posts as $p) {
    $postId = (int)$p['PostID'];

    $userInfo = [
      'UserID'    => (int)$p['UserID'],
      'FullName'  => $p['FullName'],
      'Username'  => $p['Username'],
      'AvatarURL' => $p['AvatarURL'],
      'Role'      => $p['Role'],
    ];

    // Media
    $mediaList = [];
    $stMedia->bind_param("i", $postId);
    $stMedia->execute();
    $mrs = $stMedia->get_result();
    while ($m = $mrs->fetch_assoc()) $mediaList[] = $m;

    // Reaction tổng
    $summary = [];
    $totalReact = 0;
    $stReactSummary->bind_param("i", $postId);
    $stReactSummary->execute();
    $rrs = $stReactSummary->get_result();
    while ($r = $rrs->fetch_assoc()) {
      $summary[$r['Type']] = (int)$r['Cnt'];
      $totalReact += (int)$r['Cnt'];
    }

    // Reaction user
    $userReact = null;
    $stReactUser->bind_param("ii", $postId, $uid);
    $stReactUser->execute();
    $urs = $stReactUser->get_result();
    if ($row = $urs->fetch_assoc()) $userReact = $row['Type'];

    // Comment count
    $totalComment = 0;
    $stCommentCount->bind_param("i", $postId);
    $stCommentCount->execute();
    $crs = $stCommentCount->get_result();
    if ($row = $crs->fetch_assoc()) $totalComment = (int)$row['Cnt'];

    // 🟢 Nếu là bài chia sẻ
    $originalPost = null;
    if (!empty($p['OriginalPostID'])) {
      $oid = (int)$p['OriginalPostID'];
      $stOriginal->bind_param("ii", $oid, $uid);
      $stOriginal->execute();
      $ors = $stOriginal->get_result();
      if ($orig = $ors->fetch_assoc()) {
        $stMedia->bind_param("i", $oid);
        $stMedia->execute();
        $mres = $stMedia->get_result();
        $mediaOrig = [];
        while ($mrow = $mres->fetch_assoc()) $mediaOrig[] = $mrow;
        $orig['media'] = $mediaOrig;

        $summaryOrig = [];
        $totalOrigReact = 0;
        $stReactSummary->bind_param("i", $oid);
        $stReactSummary->execute();
        $rrs2 = $stReactSummary->get_result();
        while ($r2 = $rrs2->fetch_assoc()) {
          $summaryOrig[$r2['Type']] = (int)$r2['Cnt'];
          $totalOrigReact += (int)$r2['Cnt'];
        }

        // 🔹 Lấy cảm xúc người dùng cho bài gốc
        $userReactOrig = null;
        $stReactUser->bind_param("ii", $oid, $uid);
        $stReactUser->execute();
        $urs2 = $stReactUser->get_result();
        if ($row2 = $urs2->fetch_assoc()) $userReactOrig = $row2['Type'];

        $orig['reactions'] = [
          'summary' => $summaryOrig,
          'total'   => $totalOrigReact,
          'user'    => $userReactOrig
        ];
        $originalPost = $orig;
      }
    }

    $out[] = [
      'PostID'   => $postId,
      'UserID'   => (int)$p['UserID'],
      'Content'  => $p['Content'],
      'Privacy'  => $p['Privacy'],
      'Status'   => $p['Status'],
      'OriginalPostID' => $p['OriginalPostID'] !== null ? (int)$p['OriginalPostID'] : null,
      'OriginalPost'   => $originalPost,
      'CreatedAt'      => $p['CreatedAt'],
      'UpdatedAt'      => $p['UpdatedAt'],
      'isOwner'        => ((int)$p['UserID'] === $uid),
      'isFollowing'    => !empty($p['IsFollowing']),
      'user'           => $userInfo,
      'media'          => $mediaList,
      'reactions'      => [
        'summary' => $summary,
        'total'   => $totalReact,
        'user'    => $userReact
      ],
      'comments'       => [
        'total' => $totalComment,
        'items' => []
      ]
    ];
  }

  echo json_encode([
    'posts'   => $out,
    'page'    => $page,
    'hasMore' => count($out) === $limit
  ], JSON_UNESCAPED_UNICODE);

} catch (Throwable $e) {
  fail('Lỗi hệ thống: ' . $e->getMessage(), 500);
}
?>
