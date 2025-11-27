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
  $st = $conn->prepare("SELECT UserID, FullName, Username, AvatarURL, Role 
                        FROM Users WHERE Username=? LIMIT 1");
  $st->bind_param("s", $u);
  $st->execute();
  $user = $st->get_result()->fetch_assoc();
  if (!$user) fail('Không tìm thấy tài khoản', 404);

  $uid = (int)$user['UserID'];

  /* ====================== PAGINATION ====================== */
  $page  = max(1, (int)($_GET['page'] ?? 1));
  $limit = max(5, min(20, (int)($_GET['limit'] ?? 10)));
  $offset = ($page - 1) * $limit;

  /* ====================== SCOPE ====================== */
  $scope = $_GET['scope'] ?? 'all';
  if (!in_array($scope, ['all','following','user'], true)) $scope = 'all';

  /* ====================== QUERY PHẠM VI BÀI VIẾT ====================== */

  if ($scope === 'user' && !empty($_GET['username'])) {
      // trang cá nhân
      $targetUsername = $_GET['username'];
      $sql = "SELECT p.*,
                     u.FullName, u.Username, u.AvatarURL, u.Role,
                     (SELECT 1 FROM CommunityFollow f 
                      WHERE f.FollowerID=? AND f.FollowingID=u.UserID LIMIT 1) AS IsFollowing
              FROM CommunityPost p
              JOIN Users u ON p.UserID = u.UserID
              WHERE u.Username = ?
                AND (p.Status IS NULL OR p.Status IN ('active','public','approved'))
                AND (
                    p.Privacy='public'
                    OR p.UserID = ?
                    OR (p.Privacy='followers' AND EXISTS (
                        SELECT 1 FROM CommunityFollow f2 
                        WHERE f2.FollowerID=? AND f2.FollowingID=u.UserID
                    ))
                )
              ORDER BY p.CreatedAt DESC
              LIMIT ?, ?";
      $st = $conn->prepare($sql);
      $st->bind_param("ssiiii", $uid, $targetUsername, $uid, $uid, $offset, $limit);
  }
  elseif ($scope === 'following') {
      // bài từ người đang theo dõi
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
      // feed bình thường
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
      echo json_encode(['posts'=>[], 'page'=>$page, 'hasMore'=>false]);
      exit;
  }

  /* ====================== STATEMENTS PHỤ ====================== */

  $stMedia = $conn->prepare("
      SELECT MediaID, MediaType, FilePath, ThumbnailPath, SortOrder 
      FROM CommunityPostMedia 
      WHERE PostID=? 
      ORDER BY SortOrder ASC, MediaID ASC
  ");

  $stReactSummary = $conn->prepare("
      SELECT Type, COUNT(*) AS Cnt 
      FROM CommunityReaction 
      WHERE PostID=? 
      GROUP BY Type
  ");

  $stReactUser = $conn->prepare("
      SELECT Type FROM CommunityReaction 
      WHERE PostID=? AND UserID=? LIMIT 1
  ");

  $stCommentCount = $conn->prepare("
      SELECT COUNT(*) AS Cnt 
      FROM CommunityComment 
      WHERE PostID=? AND Status='active'
  ");

  $stOriginal = $conn->prepare("
      SELECT p.PostID, p.Content, p.CreatedAt, p.Status, p.Privacy,
             u.FullName, u.Username, u.AvatarURL, u.Role
      FROM CommunityPost p
      JOIN Users u ON p.UserID = u.UserID
      WHERE p.PostID = ?
        AND (p.Status IS NULL OR p.Status IN ('active','public','approved'))
        AND (p.Privacy IN ('public','followers') OR p.UserID = ?)
  ");

  /* ====================== HÀM FIX PATH MEDIA ====================== */
  function fix_path($path) {
      if (!$path) return $path;

      // Nếu đã đúng dạng: /HeThongChamSocCaKoi/uploads/...
      if (strpos($path, "/HeThongChamSocCaKoi/") === 0) return $path;

      // Nếu dạng /uploads/...
      if (strpos($path, "/uploads/") === 0) {
          return "/HeThongChamSocCaKoi" . $path;
      }

      // Nếu chỉ là tên file
      if ($path[0] !== "/") {
          return "/HeThongChamSocCaKoi/uploads/community/" . $path;
      }

      return $path;
  }

  /* ====================== BUILD OUTPUT ====================== */

  $out = [];

  foreach ($posts as $p) {

      $postId = (int)$p['PostID'];

      /* --- USER INFO --- */
      $userInfo = [
          'UserID'    => (int)$p['UserID'],
          'FullName'  => $p['FullName'],
          'Username'  => $p['Username'],
          'AvatarURL' => $p['AvatarURL'],
          'Role'      => $p['Role']
      ];

      /* --- MEDIA LIST --- */
      $media = [];
      $stMedia->bind_param("i", $postId);
      $stMedia->execute();
      $mrs = $stMedia->get_result();

      while ($m = $mrs->fetch_assoc()) {
          $m['FilePath'] = fix_path($m['FilePath']);
          $media[] = $m;
      }

      /* --- REACTIONS (SUMMARY) --- */
      $summary = [];
      $totalReact = 0;

      $stReactSummary->bind_param("i", $postId);
      $stReactSummary->execute();
      $rrs = $stReactSummary->get_result();

      while ($r = $rrs->fetch_assoc()) {
          $summary[$r['Type']] = (int)$r['Cnt'];
          $totalReact += (int)$r['Cnt'];
      }

      /* --- USER REACTION --- */
      $userReact = null;
      $stReactUser->bind_param("ii", $postId, $uid);
      $stReactUser->execute();
      $urs = $stReactUser->get_result();
      if ($row = $urs->fetch_assoc()) $userReact = $row['Type'];

      /* --- COMMENT COUNT --- */
      $totalComment = 0;
      $stCommentCount->bind_param("i", $postId);
      $stCommentCount->execute();
      $crs = $stCommentCount->get_result();
      if ($row = $crs->fetch_assoc()) $totalComment = (int)$row['Cnt'];

      /* --- ORIGINAL POST (SHARE) --- */
      $originalPost = null;

      if (!empty($p['OriginalPostID'])) {

          $oid = (int)$p['OriginalPostID'];

          $stOriginal->bind_param("ii", $oid, $uid);
          $stOriginal->execute();
          $ors = $stOriginal->get_result();

          if ($orig = $ors->fetch_assoc()) {

              /* MEDIA CỦA BÀI GỐC */
              $origMedia = [];
              $stMedia->bind_param("i", $oid);
              $stMedia->execute();
              $mres = $stMedia->get_result();

              while ($mrow = $mres->fetch_assoc()) {
                  $mrow['FilePath'] = fix_path($mrow['FilePath']);
                  $origMedia[] = $mrow;
              }

              /* REACTIONS BÀI GỐC */
              $sum2 = [];
              $total2 = 0;

              $stReactSummary->bind_param("i", $oid);
              $stReactSummary->execute();
              $rrs2 = $stReactSummary->get_result();

              while ($r2 = $rrs2->fetch_assoc()) {
                  $sum2[$r2['Type']] = (int)$r2['Cnt'];
                  $total2 += (int)$r2['Cnt'];
              }

              $userReact2 = null;
              $stReactUser->bind_param("ii", $oid, $uid);
              $stReactUser->execute();
              $urs2 = $stReactUser->get_result();
              if ($row2 = $urs2->fetch_assoc()) $userReact2 = $row2['Type'];

              $orig['media'] = $origMedia;
              $orig['reactions'] = [
                  'summary' => $sum2,
                  'total'   => $total2,
                  'user'    => $userReact2
              ];

              $originalPost = $orig;
          }
      }

      /* BUILD FINAL OBJECT */

      $out[] = [
          'PostID'   => $postId,
          'UserID'   => (int)$p['UserID'],
          'Content'  => $p['Content'],
          'Privacy'  => $p['Privacy'],
          'Status'   => $p['Status'],
          'OriginalPostID' => $p['OriginalPostID'] ? (int)$p['OriginalPostID'] : null,
          'OriginalPost'   => $originalPost,
          'CreatedAt'      => $p['CreatedAt'],
          'UpdatedAt'      => $p['UpdatedAt'],
          'isOwner'        => ($uid === (int)$p['UserID']),
          'isFollowing'    => !empty($p['IsFollowing']),
          'user'           => $userInfo,
          'media'          => $media,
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
      'posts' => $out,
      'page'  => $page,
      'hasMore' => count($out) === $limit
  ], JSON_UNESCAPED_UNICODE);

} catch (Throwable $e) {
  fail('Lỗi hệ thống: ' . $e->getMessage(), 500);
}
?>
