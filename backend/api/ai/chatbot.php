<?php
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../../../includes/db.php';
require_once __DIR__ . '/../../../includes/gemini_config.php';
require_once __DIR__ . '/../../../includes/ai_project_knowledge.php';
require_once __DIR__ . '/../../../includes/ai_module_knowledge.php';

function chatbot_json(array $payload, int $status = 200): void
{
    http_response_code($status);
    echo json_encode(
        $payload,
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE
    );
    exit;
}

function chatbot_candidate_text(array $payload): string
{
    return trim((string)($payload['candidates'][0]['content']['parts'][0]['text'] ?? ''));
}

function chatbot_fallback_text(string $prompt, int $userId, string $role, string $dynamicContext, array $input): string
{
    if (function_exists('kcs_ai_smart_fallback_response')) {
        return chatbot_polish_response_text(kcs_ai_smart_fallback_response($prompt, $userId, $role, $dynamicContext, $input));
    }

    return chatbot_polish_response_text(kcs_chatbot_fallback_response($prompt, $userId, $role, $dynamicContext));
}

function chatbot_gemini_api_key(): string
{
    return function_exists('kcs_gemini_api_key') ? kcs_gemini_api_key() : trim((string)(getenv('GEMINI_API_KEY') ?: ''));
}

function chatbot_gemini_error_reason(string|false $response, int $httpCode, string $curlError): string
{
    if (function_exists('kcs_gemini_error_reason')) {
        return kcs_gemini_error_reason($response, $httpCode, $curlError);
    }

    if ($curlError !== '') {
        return 'curl_error';
    }

    $reason = 'gemini_http_' . $httpCode;
    $decoded = json_decode((string)$response, true);
    if (!is_array($decoded)) {
        return $reason;
    }

    foreach (($decoded['error']['details'] ?? []) as $detail) {
        if (is_array($detail) && isset($detail['reason']) && is_string($detail['reason'])) {
            return $reason . '_' . strtolower($detail['reason']);
        }
    }

    if (isset($decoded['error']['status']) && is_string($decoded['error']['status'])) {
        return $reason . '_' . strtolower($decoded['error']['status']);
    }

    return $reason;
}

function chatbot_polish_response_text(string $text): string
{
    $text = trim($text);
    if ($text === '') {
        return '';
    }

    $text = preg_replace('/\*\*(.*?)\*\*/us', '$1', $text) ?? $text;
    $text = preg_replace('/__(.*?)__/us', '$1', $text) ?? $text;
    $text = preg_replace('/^\s{0,3}#{1,6}\s*/mu', '', $text) ?? $text;
    $text = preg_replace('/Bạn đang ở trang cửa hàng của một shop\.?/iu', 'Bạn đang xem gian hàng hiện tại.', $text) ?? $text;
    $text = preg_replace('/\s*\((?:[^)]*(?:shop|product_detail)\.php\?[^)]*)\)/iu', '', $text) ?? $text;
    $text = preg_replace(
        '/(?:https?:\/\/[^\s)]+)?(?:\/?HeThongChamSocCaKoi\/)?frontend\/customer\/shopping\/shop\.php\?shop_id=\d+/iu',
        'gian hàng hiện tại',
        $text
    ) ?? $text;
    $text = preg_replace('/\bshop\.php\?shop_id=\d+\b/iu', 'gian hàng hiện tại', $text) ?? $text;
    $text = preg_replace('/\bshop_id\s*=\s*\d+\b/iu', 'gian hàng hiện tại', $text) ?? $text;
    $text = preg_replace(
        '/(?:https?:\/\/[^\s)]+)?(?:\/?HeThongChamSocCaKoi\/)?frontend\/customer\/shopping\/product_detail\.php\?id=\d+/iu',
        'sản phẩm hiện tại',
        $text
    ) ?? $text;
    $text = preg_replace('/\bproduct_detail\.php\?id=\d+\b/iu', 'sản phẩm hiện tại', $text) ?? $text;
    $text = preg_replace('/\breview_order\.php\?order_id=\d+\b/iu', 'trang đánh giá đơn hàng', $text) ?? $text;
    $text = preg_replace('/\border_detail\.php\?id=\d+\b/iu', 'trang chi tiết đơn hàng', $text) ?? $text;
    $text = preg_replace('/\bcheckout\.php\?order_id=\d+\b/iu', 'trang thanh toán', $text) ?? $text;
    $text = preg_replace('/\b(?:UserID|ShopID)\s*[=:]?\s*\d+\b/iu', 'tài khoản/gian hàng tương ứng', $text) ?? $text;
    $text = preg_replace('/\.{2,}/u', '.', $text) ?? $text;
    $text = preg_replace('/[ \t]{2,}/u', ' ', $text) ?? $text;

    return trim($text);
}

$input = json_decode((string)file_get_contents('php://input'), true);
if (!is_array($input)) {
    chatbot_json(['error' => 'Dữ liệu gửi lên không hợp lệ.'], 400);
}

$prompt = kcs_chatbot_limit_text((string)($input['prompt'] ?? ''), 4000);
if ($prompt === '') {
    chatbot_json(['error' => 'Prompt không hợp lệ.'], 400);
}

$userId = (int)($_SESSION['userid'] ?? 0);
$role = (string)($_SESSION['role'] ?? 'guest');
$username = (string)($_SESSION['username'] ?? 'guest');

$history = kcs_chatbot_sanitize_history($input['history'] ?? []);
$history[] = [
    'role' => 'user',
    'parts' => [['text' => $prompt]],
];

$dynamicContext = function_exists('kcs_ai_rich_dynamic_context')
    ? kcs_ai_rich_dynamic_context($conn ?? null, $prompt, $input, $userId, $role)
    : kcs_chatbot_dynamic_context($conn ?? null, $prompt, $input, $userId, $role);

$systemInstruction = function_exists('kcs_ai_build_system_instruction')
    ? kcs_ai_build_system_instruction($userId, $role, $username, $prompt, $input, $dynamicContext)
    : kcs_chatbot_system_instruction($userId, $role, $username, $dynamicContext);

$apiKey = chatbot_gemini_api_key();
if ($apiKey === '') {
    $fallback = chatbot_fallback_text($prompt, $userId, $role, $dynamicContext, $input);
    kcs_chatbot_store_history($conn ?? null, $userId, $prompt, $fallback);
    chatbot_json(kcs_chatbot_gemini_like_response($fallback, [
        'fallback' => true,
        'reason' => 'missing_api_key',
        'modules' => function_exists('kcs_ai_detect_modules') ? kcs_ai_detect_modules($prompt, $input, $role, $dynamicContext) : [],
    ]));
}

$payload = [
    'contents' => $history,
    'systemInstruction' => [
        'parts' => [[
            'text' => $systemInstruction,
        ]],
    ],
    'generationConfig' => [
        'temperature' => 0.25,
        'topP' => 0.9,
        'maxOutputTokens' => 520,
    ],
];

$geminiModel = trim((string)(getenv('GEMINI_MODEL') ?: ($_SERVER['GEMINI_MODEL'] ?? $_ENV['GEMINI_MODEL'] ?? 'gemini-2.5-flash')));
$geminiModel = preg_match('/^[A-Za-z0-9_.-]+$/', $geminiModel) ? $geminiModel : 'gemini-2.5-flash';
$url = 'https://generativelanguage.googleapis.com/v1beta/models/' . rawurlencode($geminiModel) . ':generateContent?key=' . rawurlencode($apiKey);

$ch = curl_init($url);
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_POST => true,
    CURLOPT_POSTFIELDS => json_encode(
        $payload,
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE
    ),
    CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
    CURLOPT_CONNECTTIMEOUT => 10,
    CURLOPT_TIMEOUT => 35,
]);

$response = curl_exec($ch);
$curlError = curl_errno($ch) ? curl_error($ch) : '';
$httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

if ($response === false || $curlError !== '' || $httpCode !== 200) {
    $fallback = chatbot_fallback_text($prompt, $userId, $role, $dynamicContext, $input);
    kcs_chatbot_store_history($conn ?? null, $userId, $prompt, $fallback);
    chatbot_json(kcs_chatbot_gemini_like_response($fallback, [
        'fallback' => true,
        'reason' => chatbot_gemini_error_reason($response, $httpCode, $curlError),
        'modules' => function_exists('kcs_ai_detect_modules') ? kcs_ai_detect_modules($prompt, $input, $role, $dynamicContext) : [],
    ]));
}

$decoded = json_decode((string)$response, true);
if (!is_array($decoded)) {
    $fallback = chatbot_fallback_text($prompt, $userId, $role, $dynamicContext, $input);
    kcs_chatbot_store_history($conn ?? null, $userId, $prompt, $fallback);
    chatbot_json(kcs_chatbot_gemini_like_response($fallback, [
        'fallback' => true,
        'reason' => 'invalid_gemini_json',
        'modules' => function_exists('kcs_ai_detect_modules') ? kcs_ai_detect_modules($prompt, $input, $role, $dynamicContext) : [],
    ]));
}

$answer = chatbot_polish_response_text(chatbot_candidate_text($decoded));
if ($answer === '') {
    $answer = chatbot_fallback_text($prompt, $userId, $role, $dynamicContext, $input);
    kcs_chatbot_store_history($conn ?? null, $userId, $prompt, $answer);
    chatbot_json(kcs_chatbot_gemini_like_response($answer, [
        'fallback' => true,
        'reason' => 'empty_gemini_answer',
        'modules' => function_exists('kcs_ai_detect_modules') ? kcs_ai_detect_modules($prompt, $input, $role, $dynamicContext) : [],
    ]));
}

kcs_chatbot_store_history($conn ?? null, $userId, $prompt, $answer);
$decoded['candidates'][0]['content']['parts'][0]['text'] = $answer;
chatbot_json($decoded);
