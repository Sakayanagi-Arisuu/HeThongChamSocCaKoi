<?php
error_reporting(E_ALL);
ini_set('display_errors', 0);
require_once '../../../../includes/db.php';
header('Content-Type: application/json; charset=utf-8');
session_start();
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

function fail($msg, $code = 400) {
    http_response_code($code);
    echo json_encode(['success' => false, 'error' => $msg], JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    if (!isset($_SESSION['userid'])) fail("Chưa đăng nhập", 401);
    $currentUser = (int)$_SESSION['userid'];

    $postId = isset($_GET['post_id']) ? (int)$_GET['post_id'] : 0;
    if ($postId <= 0) fail("Thiếu post_id");

    // ==============================
    // LẤY COMMENT + THÊM IsFollowed
    // ==============================
    $sql = "
        SELECT 
            c.CommentID,
            c.PostID,
            c.ParentCommentID,
            c.Content,
            c.CreatedAt,

            u.UserID,
            u.FullName,
            u.Username,
            u.AvatarURL,
            u.Role,

            /* Reply count */
            ( SELECT COUNT(*) 
              FROM CommunityComment cc 
              WHERE cc.ParentCommentID = c.CommentID 
                AND cc.Status='active'
            ) AS ReplyCount,

            /* Người đăng có được currentUser theo dõi không */
            ( SELECT COUNT(*) 
              FROM CommunityFollow f 
              WHERE f.FollowerID = ? AND f.FollowingID = u.UserID
            ) AS IsFollowed

        FROM CommunityComment c
        JOIN Users u ON c.UserID = u.UserID
        WHERE c.PostID=? AND c.Status='active'
        ORDER BY c.CreatedAt ASC
    ";

    $st = $conn->prepare($sql);
    $st->bind_param("ii", $currentUser, $postId);
    $st->execute();
    $rs = $st->get_result();

    $flat = [];

    while ($row = $rs->fetch_assoc()) {
        $cid = (int)$row['CommentID'];

        // ==============================
        // LẤY TỔNG REACTION
        // ==============================
        $sumSql = "
            SELECT Type, COUNT(*) AS cnt
            FROM CommunityCommentReaction
            WHERE CommentID=?
            GROUP BY Type
        ";
        $st2 = $conn->prepare($sumSql);
        $st2->bind_param("i", $cid);
        $st2->execute();
        $rs2 = $st2->get_result();

        $summary = [];
        $total = 0;
        while ($r = $rs2->fetch_assoc()) {
            $type = strtolower($r['Type']);
            $summary[$type] = (int)$r['cnt'];
            $total += (int)$r['cnt'];
        }

        // ==============================
        // REACTION của currentUser
        // ==============================
        $mySql = "
            SELECT Type FROM CommunityCommentReaction
            WHERE CommentID=? AND UserID=?
        ";
        $st3 = $conn->prepare($mySql);
        $st3->bind_param("ii", $cid, $currentUser);
        $st3->execute();
        $rs3 = $st3->get_result();
        $myReact = $rs3->fetch_assoc()['Type'] ?? null;

        // ==============================
        // PUSH COMMENT
        // ==============================
        $flat[$cid] = [
            "CommentID" => $cid,
            "PostID" => (int)$row["PostID"],
            "ParentCommentID" => $row["ParentCommentID"] ? (int)$row["ParentCommentID"] : null,
            "Content" => $row["Content"],
            "CreatedAt" => $row["CreatedAt"],
            "ReplyCount" => (int)$row["ReplyCount"],

            "user" => [
                "UserID" => (int)$row["UserID"],
                "FullName" => $row["FullName"] ?? "",
                "Username" => $row["Username"] ?? "",
                "AvatarURL" => $row["AvatarURL"] ?? "",
                "Role" => $row["Role"] ?? "",
                "IsFollowed" => ((int)$row["IsFollowed"] > 0) // ✅ thêm flag người theo dõi
            ],

            "reactions" => [
                "summary" => $summary,
                "total" => $total,
                "user" => $myReact
            ],

            "children" => []
        ];
    }

    // ==============================
    // BUILD TREE
    // ==============================
    $tree = [];
    foreach ($flat as $id => &$node) {
        $pid = $node["ParentCommentID"];
        if ($pid === null) {
            $tree[] = &$node;
        } else if (isset($flat[$pid])) {
            $flat[$pid]["children"][] = &$node;
        }
    }
    unset($node);

    echo json_encode([
        "success" => true,
        "comments" => $tree
    ], JSON_UNESCAPED_UNICODE);

} catch (Throwable $e) {
    fail("Lỗi hệ thống: " . $e->getMessage(), 500);
}
?>
