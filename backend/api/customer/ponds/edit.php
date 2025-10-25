<?php
include('../../../config/db.php');
header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'err' => 'Invalid request']);
    exit;
}

try {
    $pondId = $_POST['PondID'] ?? null;
    $name = trim($_POST['Name'] ?? '');
    $volume = trim($_POST['Volume'] ?? '');
    $desc = trim($_POST['Description'] ?? '');

    if (!$pondId || $name === '' || $volume === '') {
        echo json_encode(['success' => false, 'err' => 'Thiếu thông tin cần thiết']);
        exit;
    }

    // 🖼️ Upload ảnh nếu có
    $imagePath = null;
    if (isset($_FILES['Image']) && $_FILES['Image']['error'] === UPLOAD_ERR_OK) {
        $targetDir = "../../../uploads/ponds/";
        if (!is_dir($targetDir)) mkdir($targetDir, 0777, true);

        $ext = pathinfo($_FILES['Image']['name'], PATHINFO_EXTENSION);
        $fileName = uniqid("pond_") . "." . $ext;
        $targetFile = $targetDir . $fileName;

        if (move_uploaded_file($_FILES['Image']['tmp_name'], $targetFile)) {
            $imagePath = "uploads/ponds/" . $fileName;
        }
    }

    // 🧩 Cập nhật DB
    if ($imagePath) {
        $stmt = $conn->prepare("UPDATE Pond SET Name=?, Volume=?, Description=?, ImageURL=? WHERE PondID=?");
        $stmt->bind_param("sdssi", $name, $volume, $desc, $imagePath, $pondId);
    } else {
        $stmt = $conn->prepare("UPDATE Pond SET Name=?, Volume=?, Description=? WHERE PondID=?");
        $stmt->bind_param("sdsi", $name, $volume, $desc, $pondId);
    }

    $ok = $stmt->execute();

    echo json_encode([
        'success' => $ok,
        'message' => $ok ? 'Cập nhật thành công' : 'Lỗi khi cập nhật',
        'err' => $stmt->error
    ]);
} catch (Exception $e) {
    echo json_encode(['success' => false, 'err' => $e->getMessage()]);
}
?>
