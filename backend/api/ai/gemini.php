<?php
header('Content-Type: application/json; charset=utf-8');
// API Key từ user cung cấp
require_once __DIR__ . '/../../../includes/gemini_config.php';

$api_key = kcs_gemini_api_key();

$input = json_decode(file_get_contents('php://input'), true);
$prompt = trim($input['prompt'] ?? '');

if ($api_key === '') {
    echo json_encode([
        'candidates' => [[
            'content' => [
                'role' => 'model',
                'parts' => [[
                    'text' => 'Gemini chưa được cấu hình. Hãy đặt biến môi trường GEMINI_API_KEY rồi khởi động lại Apache/XAMPP.',
                ]],
            ],
        ]],
        'meta' => [
            'fallback' => true,
            'reason' => 'missing_api_key',
        ],
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

if (!$prompt) {
    echo json_encode(['error' => 'Prompt trống.']);
    exit;
}

// Context Injection: Định hình vai trò AI Expert
$systemInstruction = "Bạn là AI Expert của hệ thống KoiCare. 
Nhiệm vụ: Phân tích thông số nước và đưa ra giải pháp khẩn cấp.
Quy tắc:
1. Trả lời NGẮN GỌN (Dưới 100 từ).
2. Tập trung vào hành động (Ví dụ: Thay nước 30%, Ngừng cho ăn).
3. Giọng văn: Chuyên nghiệp, cảnh báo rõ ràng.
4. Định dạng: Sử dụng HTML (<b>, <ul>, <li>) để làm nổi bật ý chính.";

$data = [
  "contents" => [
    [
      "role" => "user",
      "parts" => [[ "text" => $systemInstruction . "\n\nCâu hỏi: " . $prompt ]]
    ]
  ]
];

$url = 'https://generativelanguage.googleapis.com/v1beta/models/gemini-2.5-flash:generateContent?key=' . rawurlencode($api_key);

$ch = curl_init($url);
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_POST => true,
    CURLOPT_POSTFIELDS => json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
    CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
    CURLOPT_TIMEOUT => 30 // Timeout để tránh treo backend quá lâu
]);

$response = curl_exec($ch);
if (curl_errno($ch)) {
    echo json_encode(["error" => "Lỗi kết nối AI: " . curl_error($ch)]);
    exit;
}
curl_close($ch);

echo $response;
?>
