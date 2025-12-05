<?php
/**
 * Gemini Health API - Xử lý các request tư vấn sức khỏe cá Koi
 * Endpoint: /backend/api/ai/gemini_health.php
 */

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

// Handle preflight request
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

// Only allow POST requests
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode([
        'success' => false,
        'error' => 'Method not allowed. Use POST.'
    ]);
    exit;
}

/**
 * 👉 ĐÂY LÀ NƠI BRO DÁN API KEY
 * Tuyệt đối không public key — chỉ để local thôi
 */
$geminiApiKey = "AIzaSyBzId8kJnNWz8B2zIRgJbqjhy5F4aYr-3I";

if (empty($geminiApiKey)) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => 'Gemini API key not configured'
    ]);
    exit;
}

// Parse JSON input
$input = json_decode(file_get_contents('php://input'), true);

if (!$input) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'error' => 'Invalid JSON input'
    ]);
    exit;
}

$action = $input['action'] ?? '';
$diseases = $input['diseases'] ?? [];
$userMessage = $input['message'] ?? '';

if (!in_array($action, ['treatment', 'chat'])) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'error' => 'Invalid action. Use treatment or chat.'
    ]);
    exit;
}

// Build Gemini prompt
$prompt = "";

if ($action === "treatment") {

    if (empty($diseases)) {
        echo json_encode([
            'success' => false,
            'error' => 'No diseases provided'
        ]);
        exit;
    }

    $diseaseList = implode(", ", $diseases);

    $prompt = <<<PROMPT
Tôi vừa kiểm tra cá Koi và phát hiện các dấu hiệu bệnh sau: {$diseaseList}.

Hãy đóng vai một chuyên gia cá Koi giàu kinh nghiệm và tạo một phác đồ điều trị đầy đủ.

Trả lời bằng HTML đơn giản (không dùng markdown).
⚠️ Không được sử dụng bảng (<table>, <tr>, <td>).  
PROMPT;

}

if ($action === "chat") {

    if (empty($userMessage)) {
        echo json_encode([
            'success' => false,
            'error' => 'No message provided'
        ]);
        exit;
    }

    $context = !empty($diseases)
        ? "Cá của người dùng được phát hiện các vấn đề sau: " . implode(", ", $diseases) . "."
        : "Không phát hiện bệnh rõ ràng.";

    $prompt = <<<PROMPT
Bạn là trợ lý AI chuyên về cá Koi, tên là Koi Doctor AI.

Bối cảnh: {$context}
Người dùng hỏi: "{$userMessage}"

Trả lời ngắn gọn, thân thiện (40–100 từ).
PROMPT;
}

try {
    $result = callGeminiAPI($geminiApiKey, $prompt);

    echo json_encode([
        'success' => true,
        'action' => $action,
        'response' => $result
    ], JSON_UNESCAPED_UNICODE);

} catch (Exception $e) {

    echo json_encode([
        'success' => false,
        'error' => $e->getMessage()
    ]);
}

/** Call Gemini API */
function callGeminiAPI($apiKey, $promptText)
{
    $url = "https://generativelanguage.googleapis.com/v1beta/models/gemini-2.0-flash:generateContent?key={$apiKey}";

    $payload = [
        "contents" => [
            [
                "parts" => [
                    ["text" => $promptText]
                ]
            ]
        ],
        "generationConfig" => [
            "temperature" => 0.7,
            "maxOutputTokens" => 1500
        ]
    ];

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode($payload),
        CURLOPT_HTTPHEADER => ["Content-Type: application/json"],
        CURLOPT_RETURNTRANSFER => true
    ]);

    $response = curl_exec($ch);

    if (curl_errno($ch)) {
        throw new Exception("cURL Error: " . curl_error($ch));
    }

    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($httpCode !== 200) {
        $err = json_decode($response, true);
        $message = $err["error"]["message"] ?? "HTTP Error $httpCode";
        throw new Exception("Gemini API Error: $message");
    }

    $data = json_decode($response, true);

    return $data["candidates"][0]["content"]["parts"][0]["text"]
        ?? "AI không trả lời.";
}
