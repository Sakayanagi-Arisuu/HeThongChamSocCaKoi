<?php
error_reporting(E_ALL);
ini_set('display_errors', '0');
require_once '../../../../includes/db.php';
header('Content-Type: application/json; charset=utf-8');
session_start();
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

function fail($message, $code = 400) {
    http_response_code($code);
    echo json_encode(['error' => $message], JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    // Kiểm tra đăng nhập
    if (!isset($_SESSION['username'])) {
        fail('Chưa đăng nhập', 401);
    }

    $username = $_SESSION['username'];
    
    // Lấy thông tin user
    $stmt = $conn->prepare("SELECT UserID, FullName, Username, AvatarURL, Role 
                           FROM Users WHERE Username = ? LIMIT 1");
    $stmt->bind_param("s", $username);
    $stmt->execute();
    $user = $stmt->get_result()->fetch_assoc();
    
    if (!$user) {
        fail('Không tìm thấy tài khoản', 404);
    }

    $currentUserId = (int)$user['UserID'];

    /* ====================== PAGINATION ====================== */
    $page = max(1, (int)($_GET['page'] ?? 1));
    $limit = max(5, min(20, (int)($_GET['limit'] ?? 10)));
    $offset = ($page - 1) * $limit;

    /* ====================== SCOPE ====================== */
    $scope = $_GET['scope'] ?? 'all';
    if (!in_array($scope, ['all', 'following', 'user'], true)) {
        $scope = 'all';
    }

    /* ====================== QUERY PHẠM VI BÀI VIẾT ====================== */
    
    // Kiểm tra xem cột IsPinned có tồn tại trong bảng không
    $checkColumn = $conn->query("SHOW COLUMNS FROM CommunityPost LIKE 'IsPinned'");
    $hasIsPinned = $checkColumn->num_rows > 0;
    
    $orderByClause = $hasIsPinned ? "ORDER BY p.IsPinned DESC, p.PinnedAt DESC, p.CreatedAt DESC" : "ORDER BY p.CreatedAt DESC";
    
    if ($scope === 'user' && !empty($_GET['username'])) {
        // Trang cá nhân
        $targetUsername = $_GET['username'];
        $sql = "SELECT p.*,
                       u.FullName, u.Username, u.AvatarURL, u.Role,
                       (SELECT 1 FROM CommunityFollow f 
                        WHERE f.FollowerID = ? AND f.FollowingID = u.UserID LIMIT 1) AS IsFollowing
                FROM CommunityPost p
                JOIN Users u ON p.UserID = u.UserID
                WHERE u.Username = ?
                  AND (p.Status IS NULL OR p.Status IN ('active', 'public', 'approved'))
                  AND (
                      p.Privacy = 'public'
                      OR p.UserID = ?
                      OR (p.Privacy = 'followers' AND EXISTS (
                          SELECT 1 FROM CommunityFollow f2 
                          WHERE f2.FollowerID = ? AND f.FollowingID = u.UserID
                      ))
                  )
                $orderByClause
                LIMIT ?, ?";
        
        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            fail('Lỗi chuẩn bị truy vấn: ' . $conn->error, 500);
        }
        $stmt->bind_param("ssiiii", $currentUserId, $targetUsername, $currentUserId, $currentUserId, $offset, $limit);
    } 
    elseif ($scope === 'following') {
        // Bài từ người đang theo dõi
        $sql = "SELECT p.*,
                       u.FullName, u.Username, u.AvatarURL, u.Role,
                       f.FollowerID AS IsFollowing
                FROM CommunityPost p
                JOIN Users u ON p.UserID = u.UserID
                LEFT JOIN CommunityFollow f
                       ON f.FollowerID = ? AND f.FollowingID = p.UserID
                WHERE (p.Status IS NULL OR p.Status IN ('active', 'public', 'approved'))
                  AND (
                      p.UserID = ?
                      OR (f.FollowerID IS NOT NULL AND (p.Privacy = 'public' OR p.Privacy = 'followers'))
                  )
                $orderByClause
                LIMIT ?, ?";
        
        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            fail('Lỗi chuẩn bị truy vấn: ' . $conn->error, 500);
        }
        $stmt->bind_param("iiii", $currentUserId, $currentUserId, $offset, $limit);
    } 
    else {
        // Feed bình thường
        $sql = "SELECT p.*,
                       u.FullName, u.Username, u.AvatarURL, u.Role,
                       f.FollowerID AS IsFollowing
                FROM CommunityPost p
                JOIN Users u ON p.UserID = u.UserID
                LEFT JOIN CommunityFollow f
                       ON f.FollowerID = ? AND f.FollowingID = p.UserID
                WHERE (p.Status IS NULL OR p.Status IN ('active', 'public', 'approved'))
                  AND (
                      p.Privacy = 'public'
                      OR p.UserID = ?
                      OR (p.Privacy = 'followers' AND f.FollowerID IS NOT NULL)
                  )
                $orderByClause
                LIMIT ?, ?";
        
        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            fail('Lỗi chuẩn bị truy vấn: ' . $conn->error, 500);
        }
        $stmt->bind_param("iiii", $currentUserId, $currentUserId, $offset, $limit);
    }

    $stmt->execute();
    $result = $stmt->get_result();
    $posts = $result->fetch_all(MYSQLI_ASSOC);

    if (empty($posts)) {
        echo json_encode(['posts' => [], 'page' => $page, 'hasMore' => false]);
        exit;
    }

    /* ====================== STATEMENTS PHỤ ====================== */

    $stmtMedia = $conn->prepare("
        SELECT MediaID, MediaType, FilePath, ThumbnailPath, SortOrder 
        FROM CommunityPostMedia 
        WHERE PostID = ? 
        ORDER BY SortOrder ASC, MediaID ASC
    ");

    $stmtReactSummary = $conn->prepare("
        SELECT Type, COUNT(*) AS Cnt 
        FROM CommunityReaction 
        WHERE PostID = ? 
        GROUP BY Type
    ");

    $stmtReactUser = $conn->prepare("
        SELECT Type FROM CommunityReaction 
        WHERE PostID = ? AND UserID = ? LIMIT 1
    ");

    $stmtCommentCount = $conn->prepare("
        SELECT COUNT(*) AS Cnt 
        FROM CommunityComment 
        WHERE PostID = ? AND Status = 'active'
    ");

    $stmtOriginal = $conn->prepare("
        SELECT p.PostID, p.Content, p.CreatedAt, p.Status, p.Privacy,
               u.FullName, u.Username, u.AvatarURL, u.Role
        FROM CommunityPost p
        JOIN Users u ON p.UserID = u.UserID
        WHERE p.PostID = ?
          AND (p.Status IS NULL OR p.Status IN ('active', 'public', 'approved'))
          AND (p.Privacy IN ('public', 'followers') OR p.UserID = ?)
    ");

    /* ====================== HÀM FIX PATH MEDIA ====================== */
    function fix_path($path) {
        if (!$path) {
            return $path;
        }

        // Nếu đã đúng dạng: /HeThongChamSocCaKoi/uploads/...
        if (strpos($path, "/HeThongChamSocCaKoi/") === 0) {
            return $path;
        }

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

    $output = [];

    foreach ($posts as $post) {
        $postId = (int)$post['PostID'];

        /* --- USER INFO --- */
        $userInfo = [
            'UserID'    => (int)$post['UserID'],
            'FullName'  => $post['FullName'],
            'Username'  => $post['Username'],
            'AvatarURL' => $post['AvatarURL'],
            'Role'      => $post['Role']
        ];

        /* --- MEDIA LIST --- */
        $media = [];
        $stmtMedia->bind_param("i", $postId);
        $stmtMedia->execute();
        $mediaResult = $stmtMedia->get_result();

        while ($mediaItem = $mediaResult->fetch_assoc()) {
            $mediaItem['FilePath'] = fix_path($mediaItem['FilePath']);
            $media[] = $mediaItem;
        }

        /* --- REACTIONS (SUMMARY) --- */
        $summary = [];
        $totalReact = 0;

        $stmtReactSummary->bind_param("i", $postId);
        $stmtReactSummary->execute();
        $reactSummaryResult = $stmtReactSummary->get_result();

        while ($react = $reactSummaryResult->fetch_assoc()) {
            $summary[$react['Type']] = (int)$react['Cnt'];
            $totalReact += (int)$react['Cnt'];
        }

        /* --- USER REACTION --- */
        $userReact = null;
        $stmtReactUser->bind_param("ii", $postId, $currentUserId);
        $stmtReactUser->execute();
        $userReactResult = $stmtReactUser->get_result();
        if ($row = $userReactResult->fetch_assoc()) {
            $userReact = $row['Type'];
        }

        /* --- COMMENT COUNT --- */
        $totalComment = 0;
        $stmtCommentCount->bind_param("i", $postId);
        $stmtCommentCount->execute();
        $commentCountResult = $stmtCommentCount->get_result();
        if ($row = $commentCountResult->fetch_assoc()) {
            $totalComment = (int)$row['Cnt'];
        }

        /* --- ORIGINAL POST (SHARE) --- */
        $originalPost = null;

        if (!empty($post['OriginalPostID'])) {
            $originalPostId = (int)$post['OriginalPostID'];

            $stmtOriginal->bind_param("ii", $originalPostId, $currentUserId);
            $stmtOriginal->execute();
            $originalResult = $stmtOriginal->get_result();

            if ($original = $originalResult->fetch_assoc()) {
                /* MEDIA CỦA BÀI GỐC */
                $originalMedia = [];
                $stmtMedia->bind_param("i", $originalPostId);
                $stmtMedia->execute();
                $originalMediaResult = $stmtMedia->get_result();

                while ($originalMediaItem = $originalMediaResult->fetch_assoc()) {
                    $originalMediaItem['FilePath'] = fix_path($originalMediaItem['FilePath']);
                    $originalMedia[] = $originalMediaItem;
                }

                /* REACTIONS BÀI GỐC */
                $originalSummary = [];
                $originalTotalReact = 0;

                $stmtReactSummary->bind_param("i", $originalPostId);
                $stmtReactSummary->execute();
                $originalReactResult = $stmtReactSummary->get_result();

                while ($react = $originalReactResult->fetch_assoc()) {
                    $originalSummary[$react['Type']] = (int)$react['Cnt'];
                    $originalTotalReact += (int)$react['Cnt'];
                }

                $originalUserReact = null;
                $stmtReactUser->bind_param("ii", $originalPostId, $currentUserId);
                $stmtReactUser->execute();
                $originalUserReactResult = $stmtReactUser->get_result();
                if ($row = $originalUserReactResult->fetch_assoc()) {
                    $originalUserReact = $row['Type'];
                }

                $original['media'] = $originalMedia;
                $original['reactions'] = [
                    'summary' => $originalSummary,
                    'total'   => $originalTotalReact,
                    'user'    => $originalUserReact
                ];

                $originalPost = $original;
            }
        }

        /* BUILD FINAL OBJECT */
        $output[] = [
            'PostID'           => $postId,
            'UserID'           => (int)$post['UserID'],
            'Content'          => $post['Content'],
            'Privacy'          => $post['Privacy'],
            'Status'           => $post['Status'],
            'OriginalPostID'   => $post['OriginalPostID'] ? (int)$post['OriginalPostID'] : null,
            'OriginalPost'     => $originalPost,
            'CreatedAt'        => $post['CreatedAt'],
            'UpdatedAt'        => $post['UpdatedAt'],
            'IsPinned'         => isset($post['IsPinned']) ? (int)$post['IsPinned'] : 0, // Sử dụng 0 nếu không có cột
            'isOwner'          => ($currentUserId === (int)$post['UserID']),
            'isFollowing'      => !empty($post['IsFollowing']),
            'user'             => $userInfo,
            'media'            => $media,
            'reactions'        => [
                'summary' => $summary,
                'total'   => $totalReact,
                'user'    => $userReact
            ],
            'comments'         => [
                'total' => $totalComment,
                'items' => []
            ]
        ];
    }

    echo json_encode([
        'posts'   => $output,
        'page'    => $page,
        'hasMore' => count($output) === $limit
    ], JSON_UNESCAPED_UNICODE);

} catch (Throwable $e) {
    // Ghi log lỗi
    error_log("Error in list.php: " . $e->getMessage() . "\n" . $e->getTraceAsString());
    
    // Trả về lỗi chi tiết hơn trong môi trường development
    if (ini_get('display_errors')) {
        fail('Lỗi hệ thống: ' . $e->getMessage() . ' tại dòng ' . $e->getLine(), 500);
    } else {
        fail('Lỗi hệ thống, vui lòng thử lại sau.', 500);
    }
}
?>