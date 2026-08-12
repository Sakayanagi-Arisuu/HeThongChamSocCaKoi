<?php
// Đường dẫn: /HeThongChamSocCaKoi/backend/api/chat/get_messages.php
require_once '../../../includes/db.php';
session_start();
header('Content-Type: application/json; charset=utf-8');

function chat_extract_product_id_from_content($content) {
    if (!is_string($content) || trim($content) === '') return 0;

    $decoded = json_decode($content, true);
    if (is_array($decoded) && !empty($decoded['productId'])) {
        return max(0, (int)$decoded['productId']);
    }

    if (preg_match('/product_detail\.php\?[^\\s"\'<>]*\\bid=(\\d+)/i', $content, $matches)) {
        return max(0, (int)$matches[1]);
    }
    if (preg_match('/[?&]id=(\\d+)/i', $content, $matches)) {
        return max(0, (int)$matches[1]);
    }

    return 0;
}

function chat_normalize_media_url($url) {
    $url = trim((string)$url);
    if ($url === '') return '';
    if (preg_match('/^(https?:)?\\/\\//i', $url) || strpos($url, 'data:') === 0) return $url;
    if (strpos($url, '/HeThongChamSocCaKoi/') === 0) return $url;
    if (strpos($url, '/uploads/') === 0) return '/HeThongChamSocCaKoi' . $url;
    if ($url[0] === '/') return $url;
    return '/HeThongChamSocCaKoi/' . ltrim($url, '/');
}

function chat_format_vnd($amount) {
    return number_format((float)$amount, 0, ',', '.') . ' đ';
}

if (!isset($_SESSION['userid']) || !isset($_GET['partner_id'])) { 
    echo json_encode([]); 
    exit; 
}

$userId = (int)$_SESSION['userid'];
$partnerId = (int)$_GET['partner_id'];

// --- FIX LOGIC ROLE ---
$role = isset($_SESSION['role']) ? $_SESSION['role'] : 'Customer';
$isShopOrAdmin = (strcasecmp($role, 'Shop') === 0 || strcasecmp($role, 'Admin') === 0);

if ($isShopOrAdmin) {
    $shopId = $userId;
    $cusId  = $partnerId;
    $myUnreadCol = 'UnreadCountShop';
} else {
    $shopId = $partnerId;
    $cusId  = $userId;
    $myUnreadCol = 'UnreadCountCus';
}

// 1. Tìm ConversationID
$stmt = $conn->prepare("SELECT ConversationID FROM Conversations WHERE ShopID = ? AND CustomerID = ? LIMIT 1");
$stmt->bind_param("ii", $shopId, $cusId);
$stmt->execute();
$res = $stmt->get_result();

if ($res->num_rows === 0) { 
    echo json_encode([
        'messages' => [],
        'meta' => [
            'conversation_id' => 0,
            'partner_online' => false,
            'partner_status_text' => 'Chưa có hội thoại',
            'typing_users' => [],
        ],
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit; 
}

$convId = $res->fetch_assoc()['ConversationID'];
$stmt->close();

// 2. Reset Unread
$conn->query("UPDATE Conversations SET $myUnreadCol = 0 WHERE ConversationID = $convId");

// 3. Lấy tin nhắn (Kèm Attachment)
$sql = "SELECT m.*, 
        a.AttachmentID, a.FileName, a.FilePath, a.FileType,
        s.FullName AS SenderName, s.AvatarURL AS SenderAvatar, s.Role AS SenderRole
        FROM Messages m
        JOIN Users s ON s.UserID = m.SenderID
        LEFT JOIN Attachments a ON m.MessageID = a.MessageID
        WHERE m.ConversationID = ? 
        ORDER BY m.CreatedAt ASC, a.AttachmentID ASC";

$stmtMsg = $conn->prepare($sql);
$stmtMsg->bind_param("i", $convId);
$stmtMsg->execute();
$result = $stmtMsg->get_result();

$messages = [];
$tempMsgMap = [];

while ($row = $result->fetch_assoc()) {
    $msgId = $row['MessageID'];
    
    if (!isset($tempMsgMap[$msgId])) {
        $tempMsgMap[$msgId] = [
            'MessageID' => $row['MessageID'],
            'SenderID' => $row['SenderID'],
            'Content' => $row['Content'],
            'CreatedAt' => $row['CreatedAt'],
            'is_me' => ($row['SenderID'] == $userId),
            'IsRecalled' => $row['IsRecalled'] ?? 0,
            'MsgType' => $row['MsgType'],
            'SenderName' => $row['SenderName'] ?? '',
            'SenderAvatar' => chat_normalize_media_url($row['SenderAvatar'] ?? '/HeThongChamSocCaKoi/assets/images/logo_koi6.png'),
            'SenderRole' => $row['SenderRole'] ?? '',
            'IsAutoReply' => (strpos((string)$row['Content'], '[AUTO_REPLY]') === 0) ? 1 : 0,
            'Attachments' => []
        ];
    }

    if ($row['AttachmentID']) {
        $tempMsgMap[$msgId]['Attachments'][] = [
            'id' => $row['AttachmentID'],
            'name' => $row['FileName'],
            'url' => $row['FilePath'],
            'type' => $row['FileType']
        ];
    }
}

// 4. Hydrate product preview cho tin nhắn sản phẩm, gồm cả tin cũ chỉ có text + URL.
$productIdsByMessage = [];
$productIds = [];
foreach ($tempMsgMap as $msgId => $msg) {
    $productId = chat_extract_product_id_from_content($msg['Content'] ?? '');
    if ($productId > 0) {
        $productIdsByMessage[$msgId] = $productId;
        $productIds[$productId] = $productId;
    }
}

if (!empty($productIds)) {
    $safeIds = implode(',', array_map('intval', array_values($productIds)));
    $productSql = "
        SELECT
            p.ProductID,
            p.ShopID,
            p.Name,
            p.Price,
            p.Stock,
            p.ImageURL,
            c.CategoryName,
            u.FullName AS ShopName,
            (
                SELECT pi.ImageURL
                FROM ProductImage pi
                WHERE pi.ProductID = p.ProductID AND pi.MediaType = 'image'
                ORDER BY pi.IsPrimary DESC, pi.SortOrder ASC, pi.ProductImageID ASC
                LIMIT 1
            ) AS GalleryImage,
            (
                SELECT pv.ImageURL
                FROM ProductVariant pv
                WHERE pv.ProductID = p.ProductID
                  AND pv.Status = 'active'
                  AND pv.ImageURL IS NOT NULL
                  AND pv.ImageURL <> ''
                ORDER BY pv.IsDefault DESC, pv.VariantID ASC
                LIMIT 1
            ) AS VariantImage,
            (
                SELECT MIN(pv.Price)
                FROM ProductVariant pv
                WHERE pv.ProductID = p.ProductID AND pv.Status = 'active'
            ) AS MinVariantPrice,
            (
                SELECT SUM(pv.Stock)
                FROM ProductVariant pv
                WHERE pv.ProductID = p.ProductID AND pv.Status = 'active'
            ) AS VariantStock
        FROM Product p
        LEFT JOIN Category c ON c.CategoryID = p.CategoryID
        LEFT JOIN Users u ON u.UserID = p.ShopID
        WHERE p.ProductID IN ($safeIds)";

    $productRows = $conn->query($productSql);
    $previews = [];
    if ($productRows) {
        while ($product = $productRows->fetch_assoc()) {
            $imageUrl = $product['ImageURL'] ?: ($product['GalleryImage'] ?: ($product['VariantImage'] ?: ''));
            $displayPrice = $product['MinVariantPrice'] !== null ? $product['MinVariantPrice'] : $product['Price'];
            $displayStock = $product['VariantStock'] !== null ? (int)$product['VariantStock'] : (int)$product['Stock'];
            $shopId = isset($product['ShopID']) ? (int)$product['ShopID'] : 0;

            $previews[(int)$product['ProductID']] = [
                'type' => 'product',
                'productId' => (int)$product['ProductID'],
                'productName' => (string)$product['Name'],
                'productUrl' => '/HeThongChamSocCaKoi/frontend/customer/shopping/product_detail.php?id=' . (int)$product['ProductID'],
                'imageUrl' => chat_normalize_media_url($imageUrl),
                'price' => chat_format_vnd($displayPrice),
                'stock' => $displayStock,
                'stockStatus' => $displayStock > 0 ? 'Còn hàng' : 'Hết hàng',
                'shopName' => $product['ShopName'] ?: 'KoiCareS Shop',
                'sourceShopId' => $shopId,
                'categoryName' => $product['CategoryName'] ?: ''
            ];
        }
    }

    foreach ($productIdsByMessage as $msgId => $productId) {
        if (isset($previews[$productId])) {
            $tempMsgMap[$msgId]['ProductPreview'] = $previews[$productId];
        }
    }
}

$partnerMeta = [
    'conversation_id' => (int)$convId,
    'partner_online' => false,
    'partner_status_text' => 'Chưa có trạng thái',
    'typing_users' => [],
];

$stmtPartner = $conn->prepare("SELECT LastSeen FROM Users WHERE UserID = ? LIMIT 1");
if ($stmtPartner) {
    $stmtPartner->bind_param("i", $partnerId);
    $stmtPartner->execute();
    $partner = $stmtPartner->get_result()->fetch_assoc();
    $stmtPartner->close();
    $lastSeen = !empty($partner['LastSeen']) ? strtotime((string)$partner['LastSeen']) : 0;
    $partnerMeta['partner_online'] = $lastSeen > 0 && (time() - $lastSeen) <= 90;
    $partnerMeta['partner_status_text'] = $partnerMeta['partner_online']
        ? 'Đang online'
        : ($lastSeen > 0 ? 'Hoạt động ' . date('H:i d/m', $lastSeen) : 'Chưa có trạng thái');
}

$stmtTyping = $conn->prepare("
    SELECT ts.UserID, u.FullName
    FROM ChatTypingStatus ts
    JOIN Users u ON u.UserID = ts.UserID
    WHERE ts.ConversationID = ?
      AND ts.UserID <> ?
      AND ts.UpdatedAt >= DATE_SUB(NOW(), INTERVAL 5 SECOND)
    ORDER BY ts.UpdatedAt DESC
");
if ($stmtTyping) {
    $stmtTyping->bind_param("ii", $convId, $userId);
    $stmtTyping->execute();
    $typingRows = $stmtTyping->get_result();
    while ($typing = $typingRows->fetch_assoc()) {
        $partnerMeta['typing_users'][] = [
            'user_id' => (int)$typing['UserID'],
            'name' => (string)($typing['FullName'] ?: 'Người dùng'),
        ];
    }
    $stmtTyping->close();
}

echo json_encode([
    'messages' => array_values($tempMsgMap),
    'meta' => $partnerMeta,
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
?>
