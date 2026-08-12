<?php
// Đường dẫn: /HeThongChamSocCaKoi/backend/api/chat/send_message.php
require_once '../../../includes/db.php';
session_start();
require_once '../../../includes/security/csrf.php';
header('Content-Type: application/json; charset=utf-8');

$UPLOAD_BASE_DIR = realpath(__DIR__ . '/../../../uploads');
if (!$UPLOAD_BASE_DIR) $UPLOAD_BASE_DIR = 'D:/Xampp/htdocs/HeThongChamSocCaKoi/uploads'; 
$UPLOAD_DIR = $UPLOAD_BASE_DIR . '/chat_attachments';
if (!file_exists($UPLOAD_DIR)) mkdir($UPLOAD_DIR, 0777, true);
$BASE_URL_UPLOADS = '/HeThongChamSocCaKoi/uploads/chat_attachments/';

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

function chat_format_vnd($amount) {
    return number_format((float)$amount, 0, ',', '.') . ' đ';
}

function chat_fetch_product_quick_info($conn, $productId) {
    $productId = (int)$productId;
    if ($productId <= 0) return null;

    $sql = "
        SELECT
            p.ProductID,
            p.Name,
            p.Price,
            p.Stock,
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
        WHERE p.ProductID = ?
        LIMIT 1";
    $stmt = $conn->prepare($sql);
    if (!$stmt) return null;
    $stmt->bind_param("i", $productId);
    $stmt->execute();
    $product = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$product) return null;

    $product['DisplayPrice'] = $product['MinVariantPrice'] !== null ? $product['MinVariantPrice'] : $product['Price'];
    $product['DisplayStock'] = $product['VariantStock'] !== null ? (int)$product['VariantStock'] : (int)$product['Stock'];
    return $product;
}

function chat_fetch_shop_chat_settings($conn, $shopId) {
    $defaults = [
        'AutoReplyEnabled' => 1,
        'GreetingMessage' => 'Shop đã nhận tin nhắn của bạn. Mình kiểm tra và phản hồi ngay nhé.',
        'StockTemplate' => 'Shop đã nhận câu hỏi về tồn kho. Mình kiểm tra số lượng thực tế và phản hồi ngay.',
        'ShippingTemplate' => 'Shop đã nhận câu hỏi về vận chuyển. Mình sẽ xác nhận thời gian giao theo địa chỉ của bạn.',
        'PromoTemplate' => 'Shop đã nhận câu hỏi về ưu đãi. Bạn gửi thêm số lượng cần mua để shop kiểm tra giá tốt nhé.',
    ];
    $shopId = (int)$shopId;
    if ($shopId <= 0) return $defaults;

    $stmt = $conn->prepare("
        SELECT AutoReplyEnabled, GreetingMessage, StockTemplate, ShippingTemplate, PromoTemplate
        FROM ShopChatSettings
        WHERE ShopID = ?
        LIMIT 1
    ");
    if (!$stmt) return $defaults;
    $stmt->bind_param("i", $shopId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$row) return $defaults;

    foreach ($defaults as $key => $value) {
        if (array_key_exists($key, $row) && $row[$key] !== null && trim((string)$row[$key]) !== '') {
            $defaults[$key] = $row[$key];
        }
    }
    $defaults['AutoReplyEnabled'] = (int)($row['AutoReplyEnabled'] ?? 1);
    return $defaults;
}

function chat_apply_auto_reply_template($template, $product = null) {
    $template = trim((string)$template);
    if ($template === '') return '';
    $replacements = [
        '{product}' => $product['Name'] ?? 'sản phẩm',
        '{price}' => isset($product['DisplayPrice']) ? chat_format_vnd($product['DisplayPrice']) : '',
        '{stock}' => isset($product['DisplayStock']) ? (string)(int)$product['DisplayStock'] : '',
    ];
    return strtr($template, $replacements);
}

function chat_build_auto_reply($conn, $content, $msgType, array $settings = []) {
    $plain = mb_strtolower((string)$content, 'UTF-8');
    $productId = chat_extract_product_id_from_content((string)$content);
    $product = chat_fetch_product_quick_info($conn, $productId);
    $lines = [];

    if ($msgType === 'product_link' || $product) {
        if ($product) {
            $stockText = ((int)$product['DisplayStock'] > 0)
                ? 'hiện còn ' . (int)$product['DisplayStock'] . ' sản phẩm'
                : 'hiện đang hết hàng';
            $lines[] = 'Shop đã nhận sản phẩm "' . $product['Name'] . '".';
            $lines[] = 'Giá tham khảo: ' . chat_format_vnd($product['DisplayPrice']) . ', ' . $stockText . '.';
        } else {
            $lines[] = 'Shop đã nhận thông tin sản phẩm bạn gửi.';
        }
        $lines[] = 'Nhân viên shop sẽ kiểm tra chi tiết và phản hồi thêm trong ít phút.';
    } elseif (preg_match('/c[oóòỏõọ]n\\s+h[aàáảãạ]ng|c[oóòỏõọ]\\s+h[aàáảãạ]ng|con hang|co hang|h[eếềểễệ]t\\s+h[aàáảãạ]ng|het hang|stock|ton kho|t[oồ]n kho/u', $plain)) {
        $template = chat_apply_auto_reply_template($settings['StockTemplate'] ?? '', $product);
        if ($template !== '') {
            $lines[] = $template;
        } else {
            $lines[] = 'Cảm ơn bạn đã hỏi tình trạng hàng.';
            $lines[] = 'Shop sẽ kiểm tra tồn kho thực tế và phản hồi ngay trong cuộc trò chuyện này.';
        }
    } elseif (preg_match('/giao|ship|v[aậ]n chuy[eể]n|bao l[aâ]u|ph[ií]\\s*ship/u', $plain)) {
        $template = chat_apply_auto_reply_template($settings['ShippingTemplate'] ?? '', $product);
        if ($template !== '') {
            $lines[] = $template;
        } else {
            $lines[] = 'Shop đã nhận câu hỏi về giao hàng.';
            $lines[] = 'Thời gian giao dự kiến sẽ phụ thuộc địa chỉ nhận hàng và loại sản phẩm. Shop sẽ xác nhận chi tiết trước khi bạn đặt.';
        }
    } elseif (preg_match('/gi[aá]|khuy[eế]n m[aã]i|voucher|gi[aả]m gi[aá]/u', $plain)) {
        $template = chat_apply_auto_reply_template($settings['PromoTemplate'] ?? '', $product);
        if ($template !== '') {
            $lines[] = $template;
        } else {
            $lines[] = 'Shop đã nhận câu hỏi về giá/ưu đãi.';
            $lines[] = 'Bạn có thể gửi thêm số lượng cần mua, shop sẽ kiểm tra giá tốt và voucher phù hợp nếu có.';
        }
    } elseif (preg_match('/t[uư] v[aấ]n|ph[uù] h[oợ]p|lo[aạ]i n[aà]o|n[eê]n mua/u', $plain)) {
        $lines[] = 'Shop đã nhận yêu cầu tư vấn.';
        $lines[] = 'Bạn cho shop biết thể tích hồ, số lượng cá và mục tiêu sử dụng để được gợi ý đúng hơn.';
    } else {
        return null;
    }

    return "[AUTO_REPLY]\n" . implode("\n", $lines);
}

if (!isset($_SESSION['userid'])) { 
    echo json_encode(['success' => false, 'error' => 'Unauthorized']); 
    exit; 
}
kcs_csrf_verify_request('chat');

$senderId = (int)$_SESSION['userid'];
$receiverId = isset($_POST['receiver_id']) ? (int)$_POST['receiver_id'] : 0;
$content = isset($_POST['content']) ? trim($_POST['content']) : '';
$requestedMsgType = isset($_POST['msg_type']) ? strtolower(trim($_POST['msg_type'])) : 'text';
$files = isset($_FILES['files']) ? $_FILES['files'] : null;

if (empty($content) && (empty($files) || empty($files['name'][0]))) { 
    echo json_encode(['success' => false, 'error' => 'Nội dung trống']); 
    exit; 
}
if ($receiverId === 0 || $receiverId == $senderId) { 
    echo json_encode(['success' => false, 'error' => 'Người nhận không hợp lệ']); 
    exit; 
}

// --- FIX LOGIC ROLE (QUAN TRỌNG) ---
// Sử dụng strcasecmp để so sánh không phân biệt hoa thường
$role = isset($_SESSION['role']) ? $_SESSION['role'] : 'Customer';
$isShopOrAdmin = (strcasecmp($role, 'Shop') === 0 || strcasecmp($role, 'Admin') === 0);

if ($isShopOrAdmin) {
    // Nếu là Shop: Người gửi là Shop, Người nhận là Khách
    $shopId = $senderId;
    $cusId  = $receiverId;
    $receiverUnreadCol = 'UnreadCountCus'; 
} else {
    // Nếu là Khách: Người gửi là Khách, Người nhận là Shop
    $shopId = $receiverId;
    $cusId  = $senderId;
    $receiverUnreadCol = 'UnreadCountShop';
}

$conn->begin_transaction();

try {
    // 1. Tìm hoặc Tạo hội thoại
    $convId = 0;
    $isNewConversation = false;
    $stmtCheck = $conn->prepare("SELECT ConversationID FROM Conversations WHERE ShopID = ? AND CustomerID = ?");
    $stmtCheck->bind_param("ii", $shopId, $cusId);
    $stmtCheck->execute();
    $resCheck = $stmtCheck->get_result();

    if ($row = $resCheck->fetch_assoc()) {
        $convId = $row['ConversationID'];
    } else {
        $stmtInsert = $conn->prepare("INSERT INTO Conversations (ShopID, CustomerID, UnreadCountShop, UnreadCountCus) VALUES (?, ?, 0, 0)");
        $stmtInsert->bind_param("ii", $shopId, $cusId);
        $stmtInsert->execute();
        $convId = $conn->insert_id;
        $isNewConversation = true;
        $stmtInsert->close();
    }
    $stmtCheck->close();

    // 2. Insert Tin nhắn
    $hasAttachment = (!empty($files) && !empty($files['name'][0])) ? 1 : 0;
    $msgContentForDB = $content;
    $lastMessagePreview = empty($content) ? ($hasAttachment ? '[Đã gửi tệp đính kèm]' : 'Tin nhắn trống') : $content;

    $msgType = 'text';
    if ($requestedMsgType === 'product_link' && !$hasAttachment) {
        $productPayload = json_decode($content, true);
        if (!is_array($productPayload)) {
            throw new Exception('Dữ liệu sản phẩm không hợp lệ');
        }

        $safePayload = [
            'type' => 'product',
            'productId' => isset($productPayload['productId']) ? (int)$productPayload['productId'] : 0,
            'productName' => trim((string)($productPayload['productName'] ?? 'Sản phẩm')),
            'productUrl' => trim((string)($productPayload['productUrl'] ?? '')),
            'imageUrl' => trim((string)($productPayload['imageUrl'] ?? '')),
            'price' => trim((string)($productPayload['price'] ?? '')),
            'shopName' => trim((string)($productPayload['shopName'] ?? '')),
            'sourceShopId' => isset($productPayload['sourceShopId']) ? (int)$productPayload['sourceShopId'] : 0,
        ];
        if ($safePayload['productName'] === '') {
            $safePayload['productName'] = 'Sản phẩm';
        }

        $encodedPayload = json_encode($safePayload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($encodedPayload === false) {
            throw new Exception('Không thể lưu thông tin sản phẩm');
        }

        $msgType = 'product_link';
        $msgContentForDB = $encodedPayload;
        $lastMessagePreview = '[Sản phẩm] ' . $safePayload['productName'];
    } elseif ($hasAttachment) {
        $firstExt = strtolower(pathinfo($files['name'][0], PATHINFO_EXTENSION));
        $msgType = in_array($firstExt, ['jpg', 'jpeg', 'png', 'gif', 'webp']) ? 'image' : 'text';
    }

    $stmtMsg = $conn->prepare("INSERT INTO Messages (ConversationID, SenderID, Content, HasAttachment, MsgType) VALUES (?, ?, ?, ?, ?)");
    $stmtMsg->bind_param("iisss", $convId, $senderId, $msgContentForDB, $hasAttachment, $msgType);
    
    if (!$stmtMsg->execute()) {
        throw new Exception("Lỗi lưu tin nhắn: " . $conn->error);
    }
    $messageId = $conn->insert_id;
    $stmtMsg->close();

    // 3. Xử lý File Upload (Hỗ trợ nhiều loại file)
    if ($hasAttachment) {
        $count = count($files['name']);
        $stmtAtt = $conn->prepare("INSERT INTO Attachments (MessageID, FileName, FilePath, FileType, FileSize) VALUES (?, ?, ?, ?, ?)");
        
        for ($i = 0; $i < $count; $i++) {
            $fileName = $files['name'][$i];
            $fileTmp  = $files['tmp_name'][$i];
            $fileErr  = $files['error'][$i];
            $fileSize = $files['size'][$i];
            
            if ($fileErr === UPLOAD_ERR_OK) {
                $ext = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
                $allowed = [
                    'jpg', 'jpeg', 'png', 'gif', 'webp',
                    'pdf', 'doc', 'docx', 'xls', 'xlsx', 'txt', 'zip', 'rar',
                    'mp4', 'mov', 'avi', 'mkv', 'webm',
                    'mp3', 'wav', 'ogg', 'm4a'
                ];
                
                if (!in_array($ext, $allowed)) continue;

                $newFileName = time() . '_' . uniqid() . '.' . $ext;
                $destPath = $UPLOAD_DIR . '/' . $newFileName;
                $webUrl = $BASE_URL_UPLOADS . $newFileName;
                
                $typeDB = 'file';
                if (in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp'])) $typeDB = 'image';
                elseif (in_array($ext, ['mp4', 'mov', 'avi', 'mkv', 'webm'])) $typeDB = 'video';
                elseif (in_array($ext, ['mp3', 'wav', 'ogg', 'm4a'])) $typeDB = 'audio';

                if (move_uploaded_file($fileTmp, $destPath)) {
                    $stmtAtt->bind_param("isssi", $messageId, $fileName, $webUrl, $typeDB, $fileSize);
                    $stmtAtt->execute();
                }
            }
        }
        $stmtAtt->close();
    }

    // 4. Tự trả lời các mẫu câu phổ biến để khách thấy shop đã tiếp nhận.
    $autoReplyCreated = false;
    $autoReplyPreview = '';
    $autoMessageId = 0;
    if (!$isShopOrAdmin && !$hasAttachment) {
        $chatSettings = chat_fetch_shop_chat_settings($conn, $shopId);
        $autoReplyContent = null;
        if ((int)($chatSettings['AutoReplyEnabled'] ?? 1) === 1) {
            $autoReplyContent = chat_build_auto_reply($conn, $msgContentForDB, $msgType, $chatSettings);
            if ($autoReplyContent === null && $isNewConversation && !empty($chatSettings['GreetingMessage'])) {
                $autoReplyContent = "[AUTO_REPLY]\n" . trim((string)$chatSettings['GreetingMessage']);
            }
        }
        if ($autoReplyContent !== null) {
            $autoMsgType = 'text';
            $autoHasAttachment = 0;
            $stmtAuto = $conn->prepare("INSERT INTO Messages (ConversationID, SenderID, Content, HasAttachment, MsgType) VALUES (?, ?, ?, ?, ?)");
            $stmtAuto->bind_param("iisis", $convId, $shopId, $autoReplyContent, $autoHasAttachment, $autoMsgType);
            if (!$stmtAuto->execute()) {
                throw new Exception("Lỗi lưu tin trả lời tự động: " . $conn->error);
            }
            $autoMessageId = (int)$conn->insert_id;
            $stmtAuto->close();

            $autoReplyCreated = true;
            $autoReplyPreview = '[Tự động] ' . preg_replace('/\\s+/', ' ', str_replace('[AUTO_REPLY]', '', $autoReplyContent));
            if (mb_strlen($autoReplyPreview, 'UTF-8') > 160) {
                $autoReplyPreview = mb_substr($autoReplyPreview, 0, 157, 'UTF-8') . '...';
            }
        }
    }

    // 4. Cập nhật Conversation
    if ($autoReplyCreated) {
        $lastMessagePreview = $autoReplyPreview;
        $sqlLastUpdate = "UPDATE Conversations SET LastMessage = ?, LastMessageAt = NOW(), UnreadCountShop = UnreadCountShop + 1, UnreadCountCus = UnreadCountCus + 1 WHERE ConversationID = ?";
    } else {
        $sqlLastUpdate = "UPDATE Conversations SET LastMessage = ?, LastMessageAt = NOW(), $receiverUnreadCol = $receiverUnreadCol + 1 WHERE ConversationID = ?";
    }
    $stmtUpdate = $conn->prepare($sqlLastUpdate);
    $stmtUpdate->bind_param("si", $lastMessagePreview, $convId);
    $stmtUpdate->execute();
    $stmtUpdate->close();

    $conn->commit();
    echo json_encode([
        'success' => true,
        'message_id' => (int)$messageId,
        'conversation_id' => (int)$convId,
        'auto_reply_created' => $autoReplyCreated,
        'auto_message_id' => $autoMessageId,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

} catch (Exception $e) {
    $conn->rollback();
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
?>
