<?php
require_once '../../../../../includes/db.php';
header('Content-Type: application/json; charset=utf-8');

$fish_id = intval($_POST['FishID'] ?? 0);
$length  = floatval($_POST['Length'] ?? 0);
$weight  = floatval($_POST['Weight'] ?? 0);
$note    = 'Cập nhật từ biểu đồ'; // Hoặc lấy từ POST nếu mở rộng form

if($fish_id > 0 && $length > 0) {
    // Insert lịch sử
    $stmt = $conn->prepare("INSERT INTO KoiGrowthHistory (FishID, MeasuredAt, Length, Weight, Note) VALUES (?, CURDATE(), ?, ?, ?)");
    $stmt->bind_param("idds", $fish_id, $length, $weight, $note);
    
    if($stmt->execute()) {
        // Trigger SQL sẽ tự động update bảng KoiFish, không cần query update ở đây nữa
        echo json_encode(['success' => true]);
    } else {
        echo json_encode(['success' => false, 'error' => $conn->error]);
    }
} else {
    echo json_encode(['success' => false, 'error' => 'Dữ liệu không hợp lệ']);
}
?>