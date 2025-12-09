<?php
// Đường dẫn: /HeThongChamSocCaKoi/backend/api/chat/get_messages.php
require_once '../../../includes/db.php';
session_start();
header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['userid']) || !isset($_GET['partner_id'])) { 
    echo json_encode([]); exit; 
}

$userId = $_SESSION['userid'];
$partnerId = (int)$_GET['partner_id'];
$role = isset($_SESSION['role']) ? $_SESSION['role'] : 'Customer';

// Xác định ShopID và CustomerID dựa trên role hiện tại
if ($role === 'Shop' || $role === 'Admin') {
    $shopId = $userId;
    $cusId  = $partnerId;
} else {
    $shopId = $partnerId;
    $cusId  = $userId;
}

// 1. Tìm ConversationID (Prepared Statement)
$stmt = $conn->prepare("SELECT ConversationID FROM Conversations WHERE ShopID = ? AND CustomerID = ? LIMIT 1");
$stmt->bind_param("ii", $shopId, $cusId);
$stmt->execute();
$res = $stmt->get_result();

if ($res->num_rows === 0) { 
    // Chưa có hội thoại -> Trả về mảng rỗng
    echo json_encode([]); 
    exit; 
}

$convId = $res->fetch_assoc()['ConversationID'];
$stmt->close();

// 2. Lấy danh sách tin nhắn
$stmtMsg = $conn->prepare("SELECT * FROM Messages WHERE ConversationID = ? ORDER BY CreatedAt ASC");
$stmtMsg->bind_param("i", $convId);
$stmtMsg->execute();
$result = $stmtMsg->get_result();

$messages = [];
while ($row = $result->fetch_assoc()) {
    $row['is_me'] = ($row['SenderID'] == $userId);
    $messages[] = $row;
}
$stmtMsg->close();

// 3. Đánh dấu đã đọc (Chạy ngầm, không cần chờ kết quả trả về cho client)
// Nếu mình là Shop -> Xóa UnreadCount của Shop
if ($role === 'Shop' || $role === 'Admin') {
    $conn->query("UPDATE Conversations SET UnreadCountShop = 0 WHERE ConversationID = $convId");
} else {
    $conn->query("UPDATE Conversations SET UnreadCountCus = 0 WHERE ConversationID = $convId");
}

echo json_encode($messages);
?>