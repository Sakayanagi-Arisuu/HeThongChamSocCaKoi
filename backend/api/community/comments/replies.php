<?php
error_reporting(E_ALL);
ini_set('display_errors', '0');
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
    if (!isset($_SESSION['username']) || !isset($_SESSION['userid'])) {
        fail("Chưa đăng nhập", 401);
    }

    $userId = (int)$_SESSION['userid'];
    $commentId = isset($_GET['comment_id']) ? (int)$_GET['comment_id'] : 0;

    if ($commentId <= 0) fail("Thiếu comment_id");

    /* ============================
       LẤY DANH SÁCH REPLY CẤP 1
    ============================ */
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
            (
                SELECT COUNT(*) 
                FROM CommunityComment r2 
                WHERE r2.ParentCommentID = c.CommentID AND r2.Status='active'
            ) AS ReplyCount
        FROM CommunityComment c
        JOIN Users u ON c.UserID = u.UserID
        WHERE c.ParentCommentID=? AND c.Status='active'
        ORDER BY c.CreatedAt ASC
    ";

    $st = $conn->prepare($sql);
    $st->bind_param("i", $commentId);
    $st->execute();
    $rs = $st->get_result();

    $list = [];

    while ($row = $rs->fetch_assoc()) {

        $replyId = (int)$row['CommentID'];

        /* ============================
           LẤY REACTION SUMMARY
        ============================ */
        $sumSql = "
            SELECT Type, COUNT(*) AS cnt
            FROM CommunityCommentReaction
            WHERE CommentID=?
            GROUP BY Type
        ";
        $st2 = $conn->prepare($sumSql);
        $st2->bind_param("i", $replyId);
        $st2->execute();
        $rs2 = $st2->get_result();

        $summary = [];
        $total = 0;

        while ($r = $rs2->fetch_assoc()) {
            $type = strtolower($r['Type']);
            $count = (int)$r['cnt'];
            $summary[$type] = $count;
            $total += $count;
        }

        /* ============================
           LẤY REACTION CỦA USER
        ============================ */
        $userReactSql = "
            SELECT Type 
            FROM CommunityCommentReaction
            WHERE CommentID=? AND UserID=?
        ";
        $st3 = $conn->prepare($userReactSql);
        $st3->bind_param("ii", $replyId, $userId);
        $st3->execute();
        $rs3 = $st3->get_result();
        $userReact = $rs3->fetch_assoc()['Type'] ?? null;

        /* ============================
           THÊM VÀO DANH SÁCH
        ============================ */
        $list[] = [
            'CommentID' => $replyId,
            'PostID' => (int)$row['PostID'],
            'ParentCommentID' => (int)$row['ParentCommentID'],
            'Content' => $row['Content'],
            'CreatedAt' => $row['CreatedAt'],

            'ReplyCount' => (int)$row['ReplyCount'],

            'user' => [
                'UserID' => (int)$row['UserID'],
                'FullName' => $row['FullName'],
                'Username' => $row['Username'],
                'AvatarURL' => $row['AvatarURL'],
                'Role' => $row['Role']
            ],

            'reactions' => [
                'summary' => $summary,
                'total' => $total,
                'user' => $userReact
            ]
        ];
    }

    echo json_encode([
        'success' => true,
        'replies' => $list
    ], JSON_UNESCAPED_UNICODE);

} catch (Throwable $e) {
    fail("Lỗi hệ thống: " . $e->getMessage(), 500);
}
