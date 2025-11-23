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

  $scope = isset($_GET['scope']) ? $_GET['scope'] : 'all';
  if (!in_array($scope, ['all','following'], true)) $scope = 'all';

  if ($scope === 'following') {
    $sql = "SELECT p.PostID, p.UserID, p.Content, p.Privacy, p.Status,
                   p.OriginalPostID, p.CommentCount, p.ReactionCount, p.ShareCount,
                   p.CreatedAt, p.UpdatedAt,
                   u.FullName, u.Username, u.AvatarURL, u.Role,
                   f.FollowerID AS IsFollowing
            FROM CommunityPost p
            JOIN Users u ON p.UserID = u.UserID
            LEFT JOIN CommunityFollow f
              ON f.FollowerID = ? AND f.FollowingID = p.UserID
            WHERE p.Status='active'
              AND (
                p.UserID = ?
                OR (f.FollowerID IS NOT NULL AND (p.Privacy='public' OR p.Privacy='followers'))
              )
            ORDER BY p.CreatedAt DESC
            LIMIT ?, ?";
  } else {
    $sql = "SELECT p.PostID, p.UserID, p.Content, p.Privacy, p.Status,
                   p.OriginalPostID, p.CommentCount, p.ReactionCount, p.ShareCount,
                   p.CreatedAt, p.UpdatedAt,
                   u.FullName, u.Username, u.AvatarURL, u.Role,
                   f.FollowerID AS IsFollowing
            FROM CommunityPost p
            JOIN Users u ON p.UserID = u.UserID
            LEFT JOIN CommunityFollow f
              ON f.FollowerID = ? AND f.FollowingID = p.UserID
            WHERE p.Status='active'
              AND (
                p.Privacy='public'
                OR p.UserID = ?
                OR (p.Privacy='followers' AND f.FollowerID IS NOT NULL)
              )
            ORDER BY p.CreatedAt DESC
            LIMIT ?, ?";
  }

  $st = $conn->prepare($sql);
  $st->bind_param("iiii", $uid, $uid, $offset, $limit);
  $st->execute();
  $rs = $st->get_result();

  $posts = [];
  while ($row = $rs->fetch_assoc()) {
    $posts[] = $row;
  }

  if (!$posts) {
    echo json_encode([
      'posts' => [],
      'page' => $page,
      'hasMore' => false
    ], JSON_UNESCAPED_UNICODE);
    exit;
  }

  // MEDIA
  $stMedia = $conn->prepare(
    "SELECT MediaID, MediaType, FilePath, ThumbnailPath, SortOrder
     FROM CommunityPostMedia
     WHERE PostID=?
     ORDER BY SortOrder ASC, MediaID ASC"
  );

  // POST REACTION SUMMARY
  $stReactSummary = $conn->prepare(
    "SELECT Type, COUNT(*) AS Cnt
     FROM CommunityReaction
     WHERE PostID=?
     GROUP BY Type"
  );

  // USER REACTION FOR POST
  $stReactUser = $conn->prepare(
    "SELECT Type
     FROM CommunityReaction
     WHERE PostID=? AND UserID=?
     LIMIT 1"
  );

  // COMMENT COUNT
  $stCommentCount = $conn->prepare("
    SELECT COUNT(*) AS Cnt
    FROM CommunityComment
    WHERE PostID=? AND Status='active'
  ");

  // ⭐ COMMENT REACTION SUMMARY (BẠN BỊ THIẾU)
  $stCmtReactSummary = $conn->prepare("
      SELECT Type, COUNT(*) AS Cnt
      FROM CommunityCommentReaction
      WHERE CommentID=?
      GROUP BY Type
  ");

  // COMMENT USER REACTION
  $stCmtReactUser = $conn->prepare("
      SELECT Type
      FROM CommunityCommentReaction
      WHERE CommentID=? AND UserID=?
      LIMIT 1
  ");

  // COMMENT LIST
  $stCommentList = $conn->prepare("
    SELECT c.CommentID, c.Content, c.CreatedAt, c.ParentCommentID,
           u.UserID, u.FullName, u.Username, u.AvatarURL, u.Role,
           (SELECT COUNT(*) FROM CommunityComment r WHERE r.ParentCommentID = c.CommentID AND r.Status='active') AS ReplyCount
    FROM CommunityComment c
    JOIN Users u ON c.UserID = u.UserID
    WHERE c.PostID=? AND c.Status='active' AND c.ParentCommentID IS NULL
    ORDER BY c.CreatedAt DESC
    LIMIT 3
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

    // MEDIA
    $mediaList = [];
    $stMedia->bind_param("i", $postId);
    $stMedia->execute();
    $mrs = $stMedia->get_result();
    while ($m = $mrs->fetch_assoc()) {
      $mediaList[] = $m;
    }

    // POST REACTION SUMMARY
    $summary = [];
    $totalReact = 0;
    $stReactSummary->bind_param("i", $postId);
    $stReactSummary->execute();
    $rrs = $stReactSummary->get_result();
    while ($r = $rrs->fetch_assoc()) {
      $validTypes = ['like','love','care','haha','wow','sad','angry'];
      $type = $r['Type'];
      if (!in_array($type, $validTypes, true)) continue;

      $summary[$type] = (int)$r['Cnt'];
      $totalReact += (int)$r['Cnt'];
    }

    // USER REACTION FOR POST
    $userReact = null;
    $stReactUser->bind_param("ii", $postId, $uid);
    $stReactUser->execute();
    $urs = $stReactUser->get_result();
    if ($rowA = $urs->fetch_assoc()) {
      $userReact = $rowA['Type'];
    }

    // COMMENT COUNT
    $totalComment = 0;
    $stCommentCount->bind_param("i", $postId);
    $stCommentCount->execute();
    $crs = $stCommentCount->get_result();
    if ($rowB = $crs->fetch_assoc()) {
      $totalComment = (int)$rowB['Cnt'];
    }

    // COMMENT LIST
    $commentItems = [];
    $stCommentList->bind_param("i", $postId);
    $stCommentList->execute();
    $lrs = $stCommentList->get_result();

    while ($c = $lrs->fetch_assoc()) {

      // COMMENT SUMMARY
      $cmtSummary = [];
      $totalCmtReact = 0;
      $stCmtReactSummary->bind_param("i", $c['CommentID']);
      $stCmtReactSummary->execute();
      $cmtrs = $stCmtReactSummary->get_result();
      while ($rr = $cmtrs->fetch_assoc()) {
        $cmtSummary[$rr['Type']] = (int)$rr['Cnt'];
        $totalCmtReact += (int)$rr['Cnt'];
      }

      // USER REACTION FOR COMMENT
      $userCmtReact = null;
      $stCmtReactUser->bind_param("ii", $c['CommentID'], $uid);
      $stCmtReactUser->execute();
      $ucmr = $stCmtReactUser->get_result();
      if ($rowC = $ucmr->fetch_assoc()) {
        $userCmtReact = $rowC['Type'];
      }

      // COMMENT ITEM
      $commentItems[] = [
        'CommentID' => (int)$c['CommentID'],
        'Content'   => $c['Content'],
        'CreatedAt' => $c['CreatedAt'],
        'ReplyCount'=> (int)$c['ReplyCount'],

        'reactions' => [
          'summary' => $cmtSummary,
          'total'   => $totalCmtReact,
          'user'    => $userCmtReact
        ],

        'user' => [
          'UserID'    => (int)$c['UserID'],
          'FullName'  => $c['FullName'],
          'Username'  => $c['Username'],
          'AvatarURL' => $c['AvatarURL'],
          'Role'      => $c['Role'],
        ]
      ];
    }

    $out[] = [
      'PostID'   => $postId,
      'UserID'   => (int)$p['UserID'],
      'Content'  => $p['Content'],
      'Privacy'  => $p['Privacy'],
      'Status'   => $p['Status'],
      'OriginalPostID' => $p['OriginalPostID'] !== null ? (int)$p['OriginalPostID'] : null,
      'CommentCount'   => (int)$p['CommentCount'],
      'ReactionCount'  => (int)$p['ReactionCount'],
      'ShareCount'     => (int)$p['ShareCount'],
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
        'items' => $commentItems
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
