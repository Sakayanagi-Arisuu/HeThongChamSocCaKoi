<?php
require_once '../../../includes/db.php';
session_start();
require_once '../../../includes/security/csrf.php';
header('Content-Type: application/json; charset=utf-8');

function chat_typing_json(bool $success, array $payload = [], int $status = 200): void
{
    http_response_code($status);
    echo json_encode(['success' => $success] + $payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if (!isset($_SESSION['userid'])) {
    chat_typing_json(false, ['error' => 'Unauthorized'], 401);
}
kcs_csrf_verify_request('chat');

$userId = (int)$_SESSION['userid'];
$role = (string)($_SESSION['role'] ?? 'Customer');
$isShopOrAdmin = strcasecmp($role, 'Shop') === 0 || strcasecmp($role, 'Admin') === 0;

$partnerId = (int)($_POST['partner_id'] ?? $_POST['receiver_id'] ?? 0);
$conversationId = (int)($_POST['conversation_id'] ?? 0);

if ($conversationId <= 0 && $partnerId > 0) {
    if ($isShopOrAdmin) {
        $shopId = $userId;
        $customerId = $partnerId;
    } else {
        $shopId = $partnerId;
        $customerId = $userId;
    }

    $stmt = $conn->prepare("SELECT ConversationID FROM Conversations WHERE ShopID = ? AND CustomerID = ? LIMIT 1");
    if ($stmt) {
        $stmt->bind_param("ii", $shopId, $customerId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        $conversationId = (int)($row['ConversationID'] ?? 0);
    }
}

if ($conversationId <= 0) {
    chat_typing_json(true, ['active' => false]);
}

$stmt = $conn->prepare("
    SELECT ConversationID
    FROM Conversations
    WHERE ConversationID = ?
      AND (ShopID = ? OR CustomerID = ?)
    LIMIT 1
");
if (!$stmt) {
    chat_typing_json(false, ['error' => 'Cannot prepare typing query'], 500);
}
$stmt->bind_param("iii", $conversationId, $userId, $userId);
$stmt->execute();
$canAccess = $stmt->get_result()->fetch_assoc();
$stmt->close();
if (!$canAccess) {
    chat_typing_json(false, ['error' => 'Forbidden'], 403);
}

$stmt = $conn->prepare("
    INSERT INTO ChatTypingStatus (ConversationID, UserID, UpdatedAt)
    VALUES (?, ?, NOW())
    ON DUPLICATE KEY UPDATE UpdatedAt = NOW()
");
if (!$stmt) {
    chat_typing_json(false, ['error' => 'Cannot prepare typing update'], 500);
}
$stmt->bind_param("ii", $conversationId, $userId);
$stmt->execute();
$stmt->close();

$conn->query("DELETE FROM ChatTypingStatus WHERE UpdatedAt < DATE_SUB(NOW(), INTERVAL 30 SECOND)");

chat_typing_json(true, ['active' => true]);
