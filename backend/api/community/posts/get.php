<?php
error_reporting(E_ALL);
ini_set('display_errors', 0);
header("Content-Type: application/json; charset=utf-8");

session_start();
require_once "../../../../includes/db.php"; // giống update.php

function fail($m, $c = 400) {
    http_response_code($c);
    echo json_encode(["success" => false, "error" => $m], JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    if (!isset($_GET['id'])) fail("Thiếu ID bài viết", 400);

    $postId = intval($_GET["id"]);
    if ($postId <= 0) fail("ID không hợp lệ", 400);

    // 🟢 Lấy bài viết
    $st = $conn->prepare("SELECT * FROM CommunityPost WHERE PostID=? LIMIT 1");
    $st->bind_param("i", $postId);
    $st->execute();
    $post = $st->get_result()->fetch_assoc();

    if (!$post) fail("Không tìm thấy bài viết", 404);

    // 🟢 Lấy media
    $st2 = $conn->prepare("SELECT * FROM CommunityPostMedia WHERE PostID=?");
    $st2->bind_param("i", $postId);
    $st2->execute();
    $media = $st2->get_result()->fetch_all(MYSQLI_ASSOC);

    echo json_encode([
        "success" => true,
        "post" => $post,
        "media" => $media
    ], JSON_UNESCAPED_UNICODE);

} catch (Throwable $e) {
    fail("Lỗi hệ thống: " . $e->getMessage(), 500);
}
?>
