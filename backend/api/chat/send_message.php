<?php
// Đường dẫn: /HeThongChamSocCaKoi/backend/api/chat/send_message.php
require_once '../../../includes/db.php';
session_start();
header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['userid'])) { 
    echo json_encode(['success' => false, 'error' => 'Unauthorized']); 
    exit; 
}

$senderId = $_SESSION['userid'];
$receiverId = isset($_POST['receiver_id']) ? (int)$_POST['receiver_id'] : 0;
$content = isset($_POST['content']) ? trim($_POST['content']) : '';

if (empty($content) || $receiverId === 0) { 
    echo json_encode(['success' => false, 'error' => 'Invalid data']); 
    exit; 
}

$role = isset($_SESSION['role']) ? $_SESSION['role'] : 'Customer';

// Xác định ShopID và CustomerID
if ($role === 'Shop' || $role === 'Admin') {
    $shopId = $senderId;
    $cusId  = $receiverId;
} else {
    $shopId = $receiverId;
    $cusId  = $senderId;
}

// 1. Tìm hoặc Tạo hội thoại (Xử lý Race Condition)
$stmtCheck = $conn->prepare("SELECT ConversationID FROM Conversations WHERE ShopID = ? AND CustomerID = ?");
$stmtCheck->bind_param("ii", $shopId, $cusId);
$stmtCheck->execute();
$resCheck = $stmtCheck->get_result();

if ($resCheck->num_rows > 0) {
    $convId = $resCheck->fetch_assoc()['ConversationID'];
} else {
    // Chưa có -> Tạo mới
    $stmtInsert = $conn->prepare("INSERT INTO Conversations (ShopID, CustomerID) VALUES (?, ?)");
    $stmtInsert->bind_param("ii", $shopId, $cusId);
    
    try {
        if ($stmtInsert->execute()) {
            $convId = $stmtInsert->insert_id;
        } else {
            // Nếu insert thất bại (do Duplicate Key vì race condition), query lại lần nữa
            $stmtCheck->execute();
            $convId = $stmtCheck->get_result()->fetch_assoc()['ConversationID'];
        }
    } catch (Exception $e) {
        // Fallback an toàn
        $stmtCheck->execute();
        $convId = $stmtCheck->get_result()->fetch_assoc()['ConversationID'];
    }
}

// 2. Insert Tin nhắn mới
$stmtMsg = $conn->prepare("INSERT INTO Messages (ConversationID, SenderID, Content) VALUES (?, ?, ?)");
$stmtMsg->bind_param("iis", $convId, $senderId, $content);

if ($stmtMsg->execute()) {
    echo json_encode(['success' => true]);
} else {
    echo json_encode(['success' => false, 'error' => $conn->error]);
}
?>