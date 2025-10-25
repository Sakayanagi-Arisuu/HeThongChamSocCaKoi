<?php
include('../../../config/db.php');
header('Content-Type: application/json; charset=UTF-8');

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        throw new Exception("Phương thức không hợp lệ");
    }

    // Lấy dữ liệu từ form
    $name = trim($_POST['Name'] ?? '');
    $volume = trim($_POST['Volume'] ?? '');
    $desc = trim($_POST['Description'] ?? '');
    $userId = $_POST['UserID'] ?? 1; // hoặc lấy từ session

    if ($name === '' || $volume === '') {
        throw new Exception("Thiếu thông tin hồ cá!");
    }

    // 🖼️ Xử lý upload ảnh
    $imageUrl = null;
    if (isset($_FILES['Image']) && $_FILES['Image']['error'] === UPLOAD_ERR_OK) {
        $uploadDir = '../../../uploads/ponds/';
        if (!is_dir($uploadDir)) mkdir($uploadDir, 0777, true);

        $ext = pathinfo($_FILES['Image']['name'], PATHINFO_EXTENSION);
        $fileName = uniqid("pond_") . "." . $ext;
        $targetFile = $uploadDir . $fileName;

        if (move_uploaded_file($_FILES['Image']['tmp_name'], $targetFile)) {
            // ✅ Đường dẫn tương đối từ thư mục gốc web (để hiển thị ảnh)
            $imageUrl = "uploads/ponds/" . $fileName;
        } else {
            throw new Exception("Tải ảnh lên thất bại!");
        }
    }

    // 🧩 Lưu vào DB
    $stmt = $conn->prepare("INSERT INTO Pond (UserID, Name, Volume, Description, ImageURL) VALUES (?, ?, ?, ?, ?)");
    $stmt->bind_param('isdss', $userId, $name, $volume, $desc, $imageUrl);

    if ($stmt->execute()) {
        echo json_encode(["status" => "success", "message" => "Thêm hồ cá thành công"]);
    } else {
        throw new Exception("Lỗi SQL: " . $stmt->error);
    }
} catch (Exception $e) {
    echo json_encode(["status" => "error", "message" => $e->getMessage()]);
}
?>
