<?php
// Đường dẫn: /HeThongChamSocCaKoi/backend/api/chat/get_conversations.php
require_once '../../../includes/db.php';
session_start();
header('Content-Type: application/json; charset=utf-8');

function chat_normalize_media_url($url) {
    $url = trim((string)$url);
    if ($url === '') return '';
    if (preg_match('/^(https?:)?\\/\\//i', $url) || strpos($url, 'data:') === 0) return $url;
    if (strpos($url, '/HeThongChamSocCaKoi/') === 0) return $url;
    if (strpos($url, '/uploads/') === 0) return '/HeThongChamSocCaKoi' . $url;
    if ($url[0] === '/') return $url;
    return '/HeThongChamSocCaKoi/' . ltrim($url, '/');
}

if (!isset($_SESSION['userid'])) {
    echo json_encode([]);
    exit; 
}

$userId = (int)$_SESSION['userid'];
$role = isset($_SESSION['role']) ? $_SESSION['role'] : 'Customer';
$isShopOrAdmin = (strcasecmp($role, 'Shop') === 0 || strcasecmp($role, 'Admin') === 0);

// Query linh động theo Role
if ($isShopOrAdmin) {
    $sql = "SELECT c.ConversationID, c.CustomerID AS PartnerID, c.LastMessage, c.LastMessageAt, c.UnreadCountShop AS UnreadCount,
            u.FullName AS PartnerName, u.AvatarURL AS PartnerAvatar, u.LastSeen AS PartnerLastSeen
            FROM Conversations c
            JOIN Users u ON c.CustomerID = u.UserID
            WHERE c.ShopID = ?
            ORDER BY c.LastMessageAt DESC";
} else {
    $sql = "SELECT c.ConversationID, c.ShopID AS PartnerID, c.LastMessage, c.LastMessageAt, c.UnreadCountCus AS UnreadCount,
            u.FullName AS PartnerName, u.AvatarURL AS PartnerAvatar, u.LastSeen AS PartnerLastSeen
            FROM Conversations c
            JOIN Users u ON c.ShopID = u.UserID
            WHERE c.CustomerID = ?
            ORDER BY c.LastMessageAt DESC";
}

try {
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $result = $stmt->get_result();

    $data = [];
    $now = new DateTime();

    while ($row = $result->fetch_assoc()) {
        // Xử lý hiển thị thời gian
        $msgTime = new DateTime($row['LastMessageAt']);
        $diff = $now->diff($msgTime);
        
        if ($diff->d > 0) $row['TimeAgo'] = $diff->d . ' ngày trước';
        else if ($diff->h > 0) $row['TimeAgo'] = $diff->h . ' giờ trước';
        else if ($diff->i > 0) $row['TimeAgo'] = $diff->i . ' phút trước';
        else $row['TimeAgo'] = 'Vừa xong';

        $lastSeen = !empty($row['PartnerLastSeen']) ? strtotime((string)$row['PartnerLastSeen']) : 0;
        $row['PartnerOnline'] = $lastSeen > 0 && (time() - $lastSeen) <= 90;
        $row['PartnerStatusText'] = $row['PartnerOnline'] ? 'Đang online' : ($lastSeen > 0 ? 'Hoạt động ' . date('H:i d/m', $lastSeen) : 'Chưa có trạng thái');

        // --- FIX LỖI AVATAR 404 ---
        // Nếu có Avatar nhưng đường dẫn không bắt đầu bằng 'http' (link ngoài) hoặc '/' (tuyệt đối)
        $row['PartnerAvatar'] = chat_normalize_media_url($row['PartnerAvatar'] ?? '') ?: '/HeThongChamSocCaKoi/assets/images/logo_koi6.png';

        $data[] = $row;
    }
    
    echo json_encode($data);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()]);
}
?>
