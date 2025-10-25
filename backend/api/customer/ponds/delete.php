<?php
ini_set('display_errors', 1);
error_reporting(E_ALL);

include('../../../config/db.php');
header('Content-Type: application/json; charset=utf-8');

try {
    if (!isset($_GET['id']) || empty($_GET['id'])) {
        echo json_encode(['success' => false, 'err' => 'Thiếu ID hồ cá!']);
        exit;
    }

    $pondId = intval($_GET['id']);

    // Xóa ảnh nếu có
    $res = $conn->query("SELECT ImageURL FROM Pond WHERE PondID = $pondId");
    if ($res && $res->num_rows > 0) {
        $pond = $res->fetch_assoc();
        if (!empty($pond['ImageURL'])) {
            $imgPath = "../../../" . $pond['ImageURL'];
            if (file_exists($imgPath)) unlink($imgPath);
        }
    }

    // Xóa hồ cá
    $stmt = $conn->prepare("DELETE FROM Pond WHERE PondID = ?");
    $stmt->bind_param("i", $pondId);
    $ok = $stmt->execute();

    echo json_encode([
        'success' => $ok,
        'message' => $ok ? 'Đã xóa hồ cá' : 'Không thể xóa',
        'err' => $stmt->error
    ]);
} catch (Exception $e) {
    echo json_encode(['success' => false, 'err' => $e->getMessage()]);
}
?>
