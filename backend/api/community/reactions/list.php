<?php
require_once '../../../../includes/db.php';
header('Content-Type: application/json; charset=utf-8');
session_start();

if (!isset($_SESSION['username'])) {
    echo json_encode(['error' => 'Chưa đăng nhập']);
    exit;
}

$postId = intval($_GET['post_id'] ?? 0);

/* ======================================================
   TH1: ?all=1 → LẤY SUMMARY + FULL USER LIST (CHUẨN FB)
   ====================================================== */
if (isset($_GET['all'])) {

    // Lấy summary
    $sqlSum = "SELECT Type, COUNT(*) AS Total
               FROM CommunityReaction
               WHERE PostID = ?
               GROUP BY Type";

    $stSum = $conn->prepare($sqlSum);
    $stSum->bind_param("i", $postId);
    $stSum->execute();
    $rsSum = $stSum->get_result();

    $summary = [];
    while ($row = $rsSum->fetch_assoc()) {
        $summary[$row['Type']] = intval($row['Total']);
    }

    // Lấy danh sách user
    $sqlUsers = "SELECT r.Type, r.UserID, r.CreatedAt,
                        u.FullName, u.Username, u.AvatarURL
                 FROM CommunityReaction r
                 JOIN Users u ON r.UserID = u.UserID
                 WHERE r.PostID = ?
                 ORDER BY r.CreatedAt DESC";

    $stUsers = $conn->prepare($sqlUsers);
    $stUsers->bind_param("i", $postId);
    $stUsers->execute();
    $rsUsers = $stUsers->get_result();

    $users = [];
    while ($row = $rsUsers->fetch_assoc()) {
        $users[] = [
            'Type'      => $row['Type'],
            'UserID'    => $row['UserID'],
            'FullName'  => $row['FullName'],
            'Username'  => $row['Username'],
            'AvatarURL' => $row['AvatarURL'], // luôn chỉ file name!
            'Time'      => $row['CreatedAt']
        ];
    }

    echo json_encode([
        'summary' => $summary,
        'users'   => $users
    ], JSON_UNESCAPED_UNICODE);
    exit;
}


/* ======================================================
   TH2: type=all → LẤY FULL USER LIST (KHÔNG SUMMARY)
   ====================================================== */
$type = $_GET['type'] ?? '';
$valid = ['like','love','care','haha','wow','sad','angry','all'];

if (!in_array($type, $valid, true)) {
    echo json_encode(['error' => 'Loại cảm xúc không hợp lệ']);
    exit;
}

if ($type === 'all') {

    $sql = "SELECT r.Type, r.UserID, r.CreatedAt,
                   u.FullName, u.Username, u.AvatarURL
            FROM CommunityReaction r
            JOIN Users u ON r.UserID = u.UserID
            WHERE r.PostID = ?
            ORDER BY r.CreatedAt DESC";

    $st = $conn->prepare($sql);
    $st->bind_param("i", $postId);
    $st->execute();
    $rs = $st->get_result();

    $list = [];
    while ($row = $rs->fetch_assoc()) {
        $list[] = [
            'Type'      => $row['Type'],
            'UserID'    => $row['UserID'],
            'FullName'  => $row['FullName'],
            'Username'  => $row['Username'],
            'AvatarURL' => $row['AvatarURL'], // luôn chỉ file name!
            'Time'      => $row['CreatedAt']
        ];
    }

    echo json_encode(['users' => $list], JSON_UNESCAPED_UNICODE);
    exit;
}


/* ======================================================
   TH3: type=like/love/... → LẤY THEO MỖI TYPE
   ====================================================== */
$sql = "SELECT r.Type, r.UserID, r.CreatedAt,
               u.FullName, u.Username, u.AvatarURL
        FROM CommunityReaction r
        JOIN Users u ON r.UserID = u.UserID
        WHERE r.PostID = ? AND r.Type = ?
        ORDER BY r.CreatedAt DESC";

$st = $conn->prepare($sql);
$st->bind_param("is", $postId, $type);
$st->execute();
$rs = $st->get_result();

$list = [];
while ($row = $rs->fetch_assoc()) {
    $list[] = [
        'Type'      => $row['Type'],
        'UserID'    => $row['UserID'],
        'FullName'  => $row['FullName'],
        'Username'  => $row['Username'],
        'AvatarURL' => $row['AvatarURL'], // luôn chỉ file name!
        'Time'      => $row['CreatedAt']
    ];
}

echo json_encode(['users' => $list], JSON_UNESCAPED_UNICODE);
