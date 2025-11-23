<?php
error_reporting(E_ALL);
ini_set('display_errors', 0);
require_once '../../../../includes/db.php';
header('Content-Type: application/json; charset=utf-8');
session_start();
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

function fail($msg, $code = 400){
    http_response_code($code);
    echo json_encode(['success' => false, 'error' => $msg], JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    if (!isset($_SESSION['userid'])) fail("Chưa đăng nhập", 401);

    $uid = (int)$_SESSION['userid'];

    $postId   = isset($_POST['post_id']) ? (int)$_POST['post_id'] : 0;
    $parentId = isset($_POST['parent_id']) ? (int)$_POST['parent_id'] : 0;
    $content  = trim($_POST['content'] ?? "");

    if ($postId <= 0) fail("Thiếu post_id");
    if ($parentId <= 0) fail("Thiếu parent_id");
    if ($content === "") fail("Nội dung trống");

    /* ============================
        KIỂM TRA COMMENT CHA
       ============================ */
    $sql = "SELECT CommentID FROM CommunityComment WHERE CommentID=? AND Status='active'";
    $st = $conn->prepare($sql);
    $st->bind_param("i", $parentId);
    $st->execute();
    if (!$st->get_result()->fetch_assoc()) fail("Comment cha không tồn tại", 404);

    /* ============================
        INSERT COMMENT MỚI
       ============================ */
    $ins = $conn->prepare("
        INSERT INTO CommunityComment (PostID, UserID, ParentCommentID, Content)
        VALUES (?, ?, ?, ?)
    ");
    $ins->bind_param("iiis", $postId, $uid, $parentId, $content);
    $ins->execute();
    $newId = $ins->insert_id;

    /* ============================
        LẤY THÔNG TIN USER
       ============================ */
    $usr = $conn->prepare("SELECT UserID, FullName, Username, AvatarURL, Role FROM Users WHERE UserID=?");
    $usr->bind_param("i", $uid);
    $usr->execute();
    $u = $usr->get_result()->fetch_assoc();

    /* ============================
        LẤY THỜI GIAN VỪA TẠO
       ============================ */
    $timeSql = $conn->prepare("SELECT CreatedAt FROM CommunityComment WHERE CommentID=?");
    $timeSql->bind_param("i", $newId);
    $timeSql->execute();
    $rowTime = $timeSql->get_result()->fetch_assoc();
    $createdAt = $rowTime['CreatedAt'] ?? date("Y-m-d H:i:s");

    /* ============================
        TRẢ FULL NODE
       ============================ */
    $node = [
        "CommentID" => $newId,
        "PostID" => $postId,
        "ParentCommentID" => $parentId,
        "Content" => $content,
        "CreatedAt" => $createdAt,

        "user" => [
            "UserID" => (int)$u['UserID'],
            "FullName" => $u['FullName'],
            "Username" => $u['Username'],
            "AvatarURL" => $u['AvatarURL'],
            "Role" => $u['Role']
        ],

        "reactions" => [
            "summary" => [],
            "total" => 0,
            "user" => null
        ],

        "children" => []
    ];

    echo json_encode([
        "success" => true,
        "reply" => $node
    ], JSON_UNESCAPED_UNICODE);

} catch (Throwable $e) {
    fail("Lỗi hệ thống: " . $e->getMessage(), 500);
}
