<?php
require_once '../../../../includes/db.php';
header('Content-Type: application/json; charset=utf-8');
session_start();

$commentId = $_GET['comment_id'] ?? 0;
$type = $_GET['type'] ?? 'all';

$valid = ['all','like','love','care','haha','wow','sad','angry'];
if (!in_array($type, $valid, true)) {
    echo json_encode(['error' => 'Kiểu reaction không hợp lệ']);
    exit;
}

try {
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

    // Lấy danh sách user theo type
    if ($type === 'all') {
        $sql = "
            SELECT r.Type, u.UserID, u.Username, u.FullName, u.AvatarURL
            FROM CommunityCommentReaction r
            JOIN Users u ON r.UserID = u.UserID
            WHERE r.CommentID=?
            ORDER BY r.CreatedAt DESC
        ";
        $st = $conn->prepare($sql);
        $st->bind_param("i", $commentId);
    } else {
        $sql = "
            SELECT r.Type, u.UserID, u.Username, u.FullName, u.AvatarURL
            FROM CommunityCommentReaction r
            JOIN Users u ON r.UserID = u.UserID
            WHERE r.CommentID=? AND r.Type=?
            ORDER BY r.CreatedAt DESC
        ";
        $st = $conn->prepare($sql);
        $st->bind_param("is", $commentId, $type);
    }

    $st->execute();
    $rs = $st->get_result();

    $users = [];
    while ($row = $rs->fetch_assoc()) {
        $users[] = $row;
    }

    // Tổng số reaction
    $total = 0;
    $summary = [
        'like'=>0,'love'=>0,'care'=>0,'haha'=>0,'wow'=>0,'sad'=>0,'angry'=>0
    ];

    $sql2 = "SELECT Type, COUNT(*) AS Cnt
             FROM CommunityCommentReaction
             WHERE CommentID=?
             GROUP BY Type";
    $st2 = $conn->prepare($sql2);
    $st2->bind_param("i", $commentId);
    $st2->execute();
    $rs2 = $st2->get_result();

    while ($row = $rs2->fetch_assoc()) {
        $summary[$row['Type']] = intval($row['Cnt']);
        $total += intval($row['Cnt']);
    }

    // reaction của user
    $userReact = null;
    if (isset($_SESSION['user_id'])) {
        $sql3 = "SELECT Type FROM CommunityCommentReaction WHERE CommentID=? AND UserID=?";
        $st3 = $conn->prepare($sql3);
        $st3->bind_param("ii", $commentId, $_SESSION['user_id']);
        $st3->execute();
        $rs3 = $st3->get_result();
        if ($r3 = $rs3->fetch_assoc()) {
            $userReact = $r3['Type'];
        }
    }

    echo json_encode([
        'success' => true,
        'comment_id' => $commentId,
        'users' => $users,
        'summary' => $summary,
        'total' => $total,
        'userReact' => $userReact
    ]);

} catch (Throwable $e) {
    echo json_encode(['error' => $e->getMessage()]);
}
