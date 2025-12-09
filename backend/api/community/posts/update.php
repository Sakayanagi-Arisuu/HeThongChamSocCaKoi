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

    // 🆕 QUAN TRỌNG: KIỂM TRA BÀI VIẾT GỐC CÓ BỊ XÓA KHÔNG
    $originalPostExists = true;
    $originalPostDeleted = false;
    $originalPostContent = null;
    $originalPostUser = null;
    $originalPostMedia = [];
    
    if ($isShare) {
        $originalPostId = (int)$post["OriginalPostID"];
        
        if ($originalPostId > 0) {
            // 1. KIỂM TRA XEM BÀI VIẾT GỐC CÓ BỊ XÓA KHÔNG
            $checkStmt = $conn->prepare("
                SELECT 
                    cp.*,
                    u.UserID,
                    u.Username,
                    u.FullName,
                    u.AvatarURL
                FROM CommunityPost cp
                LEFT JOIN Users u ON cp.UserID = u.UserID
                WHERE cp.PostID = ? 
                AND cp.is_deleted = 0
            ");
            $checkStmt->bind_param("i", $originalPostId);
            $checkStmt->execute();
            $originalPostResult = $checkStmt->get_result();
            
            if ($originalPostRow = $originalPostResult->fetch_assoc()) {
                // Bài viết gốc TỒN TẠI VÀ CHƯA BỊ XÓA
                $originalPostDeleted = false;
                $originalPostExists = true;
                $originalPostContent = $originalPostRow["Content"];
                $originalPostUser = [
                    "user_id" => $originalPostRow["UserID"],
                    "username" => $originalPostRow["Username"],
                    "fullname" => $originalPostRow["FullName"],
                    "avatar" => $originalPostRow["AvatarURL"]
                ];
                
                // 2. Lấy media của bài gốc
                $mediaStmt = $conn->prepare("
                    SELECT MediaID, MediaType, FilePath 
                    FROM CommunityPostMedia 
                    WHERE PostID = ? 
                    ORDER BY MediaID
                ");
                $mediaStmt->bind_param("i", $originalPostId);
                $mediaStmt->execute();
                $mediaResult = $mediaStmt->get_result();
                while ($mediaRow = $mediaResult->fetch_assoc()) {
                    $originalPostMedia[] = $mediaRow;
                }
                $mediaStmt->close();
            } else {
                // Bài viết gốc ĐÃ BỊ XÓA HOẶC KHÔNG TỒN TẠI
                $originalPostExists = false;
                $originalPostDeleted = true;
                $originalPostContent = "⚠️ Bài viết gốc đã bị xóa hoặc không còn khả dụng";
                $originalPostUser = null;
                $originalPostMedia = [];
            }
            $checkStmt->close();
        } else {
            $originalPostExists = false;
            $originalPostDeleted = true;
            $originalPostContent = "⚠️ Bài viết gốc không tồn tại";
        }
    }

    // 🟦 Nếu là bài chia sẻ → chỉ cho sửa caption + privacy
    if ($isShare) {
        $conn->begin_transaction();
        
        $st = $conn->prepare("UPDATE CommunityPost SET Content=?, Privacy=?, UpdatedAt=NOW() WHERE PostID=?");
        $st->bind_param("ssi", $content, $privacy, $postId);
        $st->execute();
        
        $conn->commit();
        
        // Lấy dữ liệu cập nhật để trả về
        $st = $conn->prepare("SELECT * FROM CommunityPost WHERE PostID=?");
        $st->bind_param("i", $postId);
        $st->execute();
        $updatedPost = $st->get_result()->fetch_assoc();
        
        // Lấy thông tin user hiện tại
        $userStmt = $conn->prepare("
            SELECT u.UserID, u.Username, u.FullName, u.AvatarURL 
            FROM Users u 
            WHERE u.UserID = ?
        ");
        $userStmt->bind_param("i", $uid);
        $userStmt->execute();
        $userResult = $userStmt->get_result();
        $currentUser = $userResult->fetch_assoc();
        
        echo json_encode([
            "success" => true, 
            "message" => "Đã cập nhật bài chia sẻ.",
            "post" => [
                "PostID" => $updatedPost["PostID"],
                "Content" => $updatedPost["Content"],
                "Privacy" => $updatedPost["Privacy"],
                "UpdatedAt" => $updatedPost["UpdatedAt"],
                "OriginalPostID" => $updatedPost["OriginalPostID"],
                "IsSharedPost" => true
            ],
            "user" => $currentUser,
            // 🆕 THÔNG TIN CHI TIẾT VỀ BÀI GỐC
            "original_post" => [
                "exists" => $originalPostExists,
                "deleted" => $originalPostDeleted,
                "post_id" => $originalPostId,
                "content" => $originalPostContent,
                "user" => $originalPostUser,
                "media" => $originalPostMedia,
                "warning" => !$originalPostExists ? "Bài viết gốc không còn khả dụng" : null
            ]
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // 🟥 Nếu là bài thường → xử lý đầy đủ
    $conn->begin_transaction();

    // Cập nhật nội dung + quyền riêng tư
    $st = $conn->prepare("UPDATE CommunityPost SET Content=?, Privacy=?, UpdatedAt=NOW() WHERE PostID=?");
    $st->bind_param("ssi", $content, $privacy, $postId);
    $st->execute();

    // 🗑️ XÓA MEDIA CŨ
    $removedMediaIds = [];
    if (!empty($_POST["remove_media"])) {
        $remove = json_decode($_POST["remove_media"], true);
        if (is_array($remove) && !empty($remove)) {
            $removedMediaIds = array_map('intval', $remove);
            
            $placeholders = implode(',', array_fill(0, count($remove), '?'));
            $checkStmt = $conn->prepare("SELECT MediaID FROM CommunityPostMedia WHERE MediaID IN ($placeholders) AND PostID = ?");
            $checkParams = array_merge($remove, [$postId]);
            $checkStmt->bind_param(str_repeat('i', count($remove)) . 'i', ...$checkParams);
            $checkStmt->execute();
            $validMediaIds = array_column($checkStmt->get_result()->fetch_all(MYSQLI_ASSOC), 'MediaID');
            $checkStmt->close();
            
            if (!empty($validMediaIds)) {
                $placeholders = implode(',', array_fill(0, count($validMediaIds), '?'));
                $delStmt = $conn->prepare("DELETE FROM CommunityPostMedia WHERE MediaID IN ($placeholders)");
                $delStmt->bind_param(str_repeat('i', count($validMediaIds)), ...$validMediaIds);
                $delStmt->execute();
                $delStmt->close();
            }
        }
    }

    // ➕ THÊM MEDIA MỚI
    $newMedia = [];
    if (!empty($_FILES["add_media"]["name"][0])) {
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

            if (move_uploaded_file($tmp, $filePath)) {
                $mediaType = (strpos($type, "video") !== false) ? "video" : "image";
                $url = "/HeThongChamSocCaKoi/uploads/community/" . $fileName;

                $ins = $conn->prepare("INSERT INTO CommunityPostMedia (PostID, MediaType, FilePath) VALUES (?, ?, ?)");
                $ins->bind_param("iss", $postId, $mediaType, $url);
                $ins->execute();
                $newMediaId = $conn->insert_id;
                $ins->close();
                
                $newMedia[] = [
                    "MediaID" => $newMediaId,
                    "MediaType" => $mediaType,
                    "FilePath" => $url,
                    "PostID" => $postId
                ];
            }
        }
    }

    $conn->commit();

    // LẤY DỮ LIỆU CẬP NHẬT ĐỂ TRẢ VỀ CLIENT
    // 1. Lấy thông tin bài viết
    $st = $conn->prepare("SELECT * FROM CommunityPost WHERE PostID=?");
    $st->bind_param("i", $postId);
    $st->execute();
    $updatedPost = $st->get_result()->fetch_assoc();
    
    // 2. Lấy danh sách media hiện tại
    $st = $conn->prepare("SELECT MediaID, MediaType, FilePath FROM CommunityPostMedia WHERE PostID=? ORDER BY MediaID");
    $st->bind_param("i", $postId);
    $st->execute();
    $mediaResult = $st->get_result();
    $currentMedia = [];
    while ($row = $mediaResult->fetch_assoc()) {
        $currentMedia[] = $row;
    }
    
    // 3. Lấy thông tin user
    $st = $conn->prepare("
        SELECT u.UserID, u.Username, u.FullName, u.AvatarURL, u.Role 
        FROM Users u 
        WHERE u.UserID = ?
    ");
    $st->bind_param("i", $uid);
    $st->execute();
    $userResult = $st->get_result();
    $user = $userResult->fetch_assoc();
    
    // 4. Trả về tất cả dữ liệu cần thiết cho client
    $response = [
        "success" => true,
        "message" => "Đã cập nhật bài viết.",
        "post" => [
            "PostID" => $updatedPost["PostID"],
            "Content" => $updatedPost["Content"],
            "Privacy" => $updatedPost["Privacy"],
            "CreatedAt" => $updatedPost["CreatedAt"],
            "UpdatedAt" => $updatedPost["UpdatedAt"],
            "UserID" => $updatedPost["UserID"],
            "OriginalPostID" => $updatedPost["OriginalPostID"] ?? 0,
            "IsSharedPost" => $isShare
        ],
        "user" => $user,
        "media" => $currentMedia,
        "removed_media" => $removedMediaIds,
        "new_media" => $newMedia,
        "privacy" => $privacy
    ];

    // 🆕 THÊM THÔNG TIN BÀI GỐC VÀO RESPONSE (nếu là bài chia sẻ)
    if ($isShare) {
        $response["original_post"] = [
            "exists" => $originalPostExists,
            "deleted" => $originalPostDeleted,
            "post_id" => $originalPostId,
            "content" => $originalPostContent,
            "user" => $originalPostUser,
            "media" => $originalPostMedia,
            "warning" => !$originalPostExists ? "Bài viết gốc không còn khả dụng" : null
        ];
    }

    echo json_encode($response, JSON_UNESCAPED_UNICODE);

} catch (Throwable $e) {
    if (isset($conn) && $conn->errno) {
        $conn->rollback();
    }
    
    error_log("Update Post Error: " . $e->getMessage() . " at " . $e->getFile() . ":" . $e->getLine());
    fail("Lỗi hệ thống: " . $e->getMessage(), 500);
}
?>