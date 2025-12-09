<?php
// Đường dẫn: /HeThongChamSocCaKoi/backend/api/chat/get_conversations.php
require_once '../../../includes/db.php';
session_start();
header('Content-Type: application/json; charset=utf-8');

// 1. Kiểm tra đăng nhập
if (!isset($_SESSION['userid'])) { 
    echo json_encode(['status' => 'error', 'message' => 'Unauthorized']); 
    exit; 
}

$userId = $_SESSION['userid'];
$role   = isset($_SESSION['role']) ? $_SESSION['role'] : 'Customer';

// 2. Chuẩn bị câu SQL dựa trên Role (Bảo mật: Prepared Statement)
// Nếu là Shop: Lấy danh sách Khách hàng đã chat
if ($role === 'Shop' || $role === 'Admin') {
    $sql = "SELECT c.*, u.FullName AS PartnerName, u.AvatarURL AS PartnerAvatar, u.UserID AS PartnerID
            FROM Conversations c
            JOIN Users u ON c.CustomerID = u.UserID
            WHERE c.ShopID = ?
            ORDER BY c.LastMessageAt DESC";
} else {
    // Nếu là Khách: Lấy danh sách Shop đã chat
    $sql = "SELECT c.*, u.FullName AS PartnerName, u.AvatarURL AS PartnerAvatar, u.UserID AS PartnerID
            FROM Conversations c
            JOIN Users u ON c.ShopID = u.UserID
            WHERE c.CustomerID = ?
            ORDER BY c.LastMessageAt DESC";
}

try {
    $stmt = $conn->prepare($sql);
    if (!$stmt) { throw new Exception("Prepare failed: " . $conn->error); }
    
    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $result = $stmt->get_result();

    $data = [];
    while ($row = $result->fetch_assoc()) {
        // Xử lý hiển thị thời gian
        $row['TimeAgo'] = time_elapsed_string($row['LastMessageAt']);
        // Xử lý avatar mặc định nếu null
        if (empty($row['PartnerAvatar'])) {
            $row['PartnerAvatar'] = '/HeThongChamSocCaKoi/assets/images/default-avatar.png';
        }
        $data[] = $row;
    }
    
    echo json_encode($data);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()]);
}

// Helper function: Tính thời gian trôi qua
function time_elapsed_string($datetime, $full = false) {
    if (!$datetime) return '';
    $now = new DateTime;
    $ago = new DateTime($datetime);
    $diff = $now->diff($ago);

    if ($diff->d > 0) return $diff->d . ' ngày trước';
    if ($diff->h > 0) return $diff->h . ' giờ trước';
    if ($diff->i > 0) return $diff->i . ' phút trước';
    return 'Vừa xong';
}
?>