<?php
require_once '../../../includes/db.php';
session_start();
require_once '../../../includes/security/csrf.php';
header('Content-Type: application/json; charset=utf-8');

function chat_settings_default(): array
{
    return [
        'auto_reply_enabled' => 1,
        'greeting_message' => 'Shop đã nhận tin nhắn của bạn. Mình kiểm tra và phản hồi ngay nhé.',
        'quick_replies' => [
            'Shop đã nhận được tin nhắn, mình kiểm tra và phản hồi bạn ngay nhé.',
            'Bạn gửi thêm ảnh hoặc mã đơn để shop kiểm tra chính xác hơn nhé.',
            'Sản phẩm hiện còn hàng, shop có thể hỗ trợ tư vấn thêm nếu bạn cần.',
        ],
        'stock_template' => 'Shop đã nhận câu hỏi về tồn kho. Mình kiểm tra số lượng thực tế và phản hồi ngay.',
        'shipping_template' => 'Shop đã nhận câu hỏi về vận chuyển. Mình sẽ xác nhận thời gian giao theo địa chỉ của bạn.',
        'promo_template' => 'Shop đã nhận câu hỏi về ưu đãi. Bạn gửi thêm số lượng cần mua để shop kiểm tra giá tốt nhé.',
    ];
}

function chat_settings_json(bool $success, array $payload = [], int $status = 200): void
{
    http_response_code($status);
    echo json_encode(['success' => $success] + $payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if (!isset($_SESSION['userid'])) {
    chat_settings_json(false, ['error' => 'Unauthorized'], 401);
}

$userId = (int)$_SESSION['userid'];
$role = (string)($_SESSION['role'] ?? 'Customer');
$isShopOrAdmin = strcasecmp($role, 'Shop') === 0 || strcasecmp($role, 'Admin') === 0;
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

$requestedShopId = (int)($_GET['shop_id'] ?? $_POST['shop_id'] ?? 0);
$shopId = $requestedShopId > 0 ? $requestedShopId : ($isShopOrAdmin ? $userId : 0);
if ($shopId <= 0) {
    chat_settings_json(false, ['error' => 'Missing shop_id'], 400);
}

if ($method === 'POST') {
    kcs_csrf_verify_request('chat');

    if (!$isShopOrAdmin || (strcasecmp($role, 'Admin') !== 0 && $shopId !== $userId)) {
        chat_settings_json(false, ['error' => 'Forbidden'], 403);
    }

    $raw = file_get_contents('php://input');
    $payload = json_decode($raw ?: '', true);
    if (!is_array($payload)) {
        $payload = $_POST;
    }

    $defaults = chat_settings_default();
    $autoRaw = $payload['auto_reply_enabled'] ?? 0;
    $autoBool = filter_var($autoRaw, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
    $autoReplyEnabled = $autoBool === null ? ((int)$autoRaw === 1 ? 1 : 0) : ($autoBool ? 1 : 0);
    $greetingMessage = trim((string)($payload['greeting_message'] ?? $defaults['greeting_message']));
    $stockTemplate = trim((string)($payload['stock_template'] ?? $defaults['stock_template']));
    $shippingTemplate = trim((string)($payload['shipping_template'] ?? $defaults['shipping_template']));
    $promoTemplate = trim((string)($payload['promo_template'] ?? $defaults['promo_template']));
    $quickReplies = $payload['quick_replies'] ?? $defaults['quick_replies'];
    if (!is_array($quickReplies)) {
        $quickReplies = $defaults['quick_replies'];
    }
    $quickReplies = array_values(array_filter(array_map(static function ($value) {
        $value = trim((string)$value);
        return mb_substr($value, 0, 180, 'UTF-8');
    }, $quickReplies), static fn($value) => $value !== ''));
    $quickReplies = array_slice($quickReplies, 0, 8);
    $quickRepliesJson = json_encode($quickReplies, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    $stmt = $conn->prepare("
        INSERT INTO ShopChatSettings
            (ShopID, AutoReplyEnabled, GreetingMessage, QuickRepliesJson, StockTemplate, ShippingTemplate, PromoTemplate)
        VALUES (?, ?, ?, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE
            AutoReplyEnabled = VALUES(AutoReplyEnabled),
            GreetingMessage = VALUES(GreetingMessage),
            QuickRepliesJson = VALUES(QuickRepliesJson),
            StockTemplate = VALUES(StockTemplate),
            ShippingTemplate = VALUES(ShippingTemplate),
            PromoTemplate = VALUES(PromoTemplate),
            UpdatedAt = NOW()
    ");
    if (!$stmt) {
        chat_settings_json(false, ['error' => 'Cannot prepare settings query'], 500);
    }
    $stmt->bind_param("iisssss", $shopId, $autoReplyEnabled, $greetingMessage, $quickRepliesJson, $stockTemplate, $shippingTemplate, $promoTemplate);
    $stmt->execute();
    $stmt->close();

    chat_settings_json(true, ['settings' => [
        'shop_id' => $shopId,
        'auto_reply_enabled' => $autoReplyEnabled,
        'greeting_message' => $greetingMessage,
        'quick_replies' => $quickReplies,
        'stock_template' => $stockTemplate,
        'shipping_template' => $shippingTemplate,
        'promo_template' => $promoTemplate,
    ]]);
}

$defaults = chat_settings_default();
$settings = $defaults;
$stmt = $conn->prepare("
    SELECT AutoReplyEnabled, GreetingMessage, QuickRepliesJson, StockTemplate, ShippingTemplate, PromoTemplate
    FROM ShopChatSettings
    WHERE ShopID = ?
    LIMIT 1
");
if ($stmt) {
    $stmt->bind_param("i", $shopId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if ($row) {
        $settings['auto_reply_enabled'] = (int)$row['AutoReplyEnabled'];
        $settings['greeting_message'] = $row['GreetingMessage'] ?: $defaults['greeting_message'];
        $settings['stock_template'] = $row['StockTemplate'] ?: $defaults['stock_template'];
        $settings['shipping_template'] = $row['ShippingTemplate'] ?: $defaults['shipping_template'];
        $settings['promo_template'] = $row['PromoTemplate'] ?: $defaults['promo_template'];
        $decoded = json_decode((string)$row['QuickRepliesJson'], true);
        if (is_array($decoded) && !empty($decoded)) {
            $settings['quick_replies'] = array_values(array_slice($decoded, 0, 8));
        }
    }
}

chat_settings_json(true, ['settings' => ['shop_id' => $shopId] + $settings]);
