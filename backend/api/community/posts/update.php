<?php
error_reporting(E_ALL);
ini_set('display_errors', 0);
header("Content-Type: application/json; charset=utf-8");

session_start();
require_once "../../../../includes/db.php";

function fail($m, $c = 400) {
    http_response_code($c);
    echo json_encode(["success" => false, "error" => $m], JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    if (!isset($_SESSION['username'])) fail("Bạn chưa đăng nhập.", 401);

    // Lấy UserID
    $u = $_SESSION['username'];
    $st = $conn->prepare("SELECT UserID FROM Users WHERE Username=? LIMIT 1");
    $st->bind_param("s", $u);
    $st->execute();
    $row = $st->get_result()->fetch_assoc();
    if (!$row) fail("Không tìm thấy tài khoản.", 404);

    $uid = (int)$row["UserID"];

    // Kiểm tra dữ liệu
    $postId = isset($_POST["post_id"]) ? (int)$_POST["post_id"] : 0;
    if (!$postId) fail("Thiếu ID bài viết");

    $content = trim($_POST["content"] ?? "");
    $privacy = $_POST["privacy"] ?? "public";

    // Lấy bài viết
    $st = $conn->prepare("SELECT * FROM CommunityPost WHERE PostID=? LIMIT 1");
    $st->bind_param("i", $postId);
    $st->execute();
    $post = $st->get_result()->fetch_assoc();
    if (!$post) fail("Không tìm thấy bài viết.", 404);

    // Kiểm tra quyền sở hữu
    if ((int)$post["UserID"] !== $uid) fail("Bạn không có quyền chỉnh sửa bài viết này.", 403);

    $isShare = !empty($post["OriginalPostID"]);

    // 🟦 Nếu là bài chia sẻ → chỉ cho sửa caption + privacy
    if ($isShare) {
        $st = $conn->prepare("UPDATE CommunityPost SET Content=?, Privacy=?, UpdatedAt=NOW() WHERE PostID=?");
        $st->bind_param("ssi", $content, $privacy, $postId);
        $st->execute();

        echo json_encode(["success" => true, "message" => "Đã cập nhật bài chia sẻ."], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // 🟥 Nếu là bài thường → xử lý đầy đủ
    $conn->begin_transaction();

    // Cập nhật nội dung + quyền riêng tư
    $st = $conn->prepare("UPDATE CommunityPost SET Content=?, Privacy=?, UpdatedAt=NOW() WHERE PostID=?");
    $st->bind_param("ssi", $content, $privacy, $postId);
    $st->execute();

    // 🗑️ XÓA MEDIA CŨ (dựa vào MediaID)
    if (!empty($_POST["remove_media"])) {
        $remove = json_decode($_POST["remove_media"], true);
        if (is_array($remove)) {
            $del = $conn->prepare("DELETE FROM CommunityPostMedia WHERE MediaID=? AND PostID=?");
            foreach ($remove as $mediaId) {
                $id = (int)$mediaId;
                $del->bind_param("ii", $id, $postId);
                $del->execute();
            }
        }
    }

    // ➕ THÊM MEDIA MỚI
    if (!empty($_FILES["add_media"]["name"][0])) {

        // THƯ MỤC THẬT TRÊN XAMPP → KHÔNG DÙNG ../../../ nữa
        $uploadDir = $_SERVER["DOCUMENT_ROOT"] . "/HeThongChamSocCaKoi/uploads/community/";

        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0777, true);
        }

        foreach ($_FILES["add_media"]["name"] as $i => $name) {

            $tmp = $_FILES["add_media"]["tmp_name"][$i];
            $type = $_FILES["add_media"]["type"][$i];
            $ext = pathinfo($name, PATHINFO_EXTENSION);

            $fileName = "post_" . $postId . "_" . time() . "_" . rand(1000,9999) . "." . $ext;
            $filePath = $uploadDir . $fileName;

            move_uploaded_file($tmp, $filePath);

            $mediaType = (strpos($type, "video") !== false) ? "video" : "image";

            // ĐƯỜNG DẪN WEB (frontend load từ đây)
            $url = "/HeThongChamSocCaKoi/uploads/community/" . $fileName;

            $ins = $conn->prepare("INSERT INTO CommunityPostMedia (PostID, MediaType, FilePath) VALUES (?, ?, ?)");
            $ins->bind_param("iss", $postId, $mediaType, $url);
            $ins->execute();
        }
    }

    $conn->commit();

    echo json_encode(["success" => true, "message" => "Đã cập nhật bài viết."], JSON_UNESCAPED_UNICODE);

} catch (Throwable $e) {
    if ($conn->errno) $conn->rollback();
    fail("Lỗi hệ thống: " . $e->getMessage(), 500);
}
?>
