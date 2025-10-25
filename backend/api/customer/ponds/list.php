<?php
include('../../../config/db.php');
header('Content-Type: application/json; charset=utf-8');

try {
    $sql = "SELECT PondID, UserID, Name, Volume, Description, ImageURL FROM Pond ORDER BY PondID DESC";
    $result = $conn->query($sql);

    $ponds = [];
    while ($row = $result->fetch_assoc()) {
        // Đảm bảo trả về đường dẫn ảnh đầy đủ
        if (!empty($row['ImageURL']) && !str_starts_with($row['ImageURL'], 'http')) {
            $row['ImageURL'] = "../../backend/" . $row['ImageURL'];
        }
        $ponds[] = $row;
    }

    echo json_encode($ponds);
} catch (Exception $e) {
    echo json_encode(['error' => $e->getMessage()]);
}
?>
