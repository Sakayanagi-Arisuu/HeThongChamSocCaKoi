<?php
header('Content-Type: application/json; charset=utf-8');

// 🔑 API key của bạn
$api_key = 'AIzaSyA3ZyLAlqboXcCGqI7Sliq54VIi2_tqXLA';

// 📥 Lấy nội dung người dùng nhập
$input = json_decode(file_get_contents('php://input'), true);
$prompt = trim($input['prompt'] ?? '');

if (!$prompt) {
    echo json_encode(['error' => 'Prompt không hợp lệ.']);
    exit;
}

/*
  ✅ Thêm "lời nhắc hệ thống" để Gemini hiểu vai trò của mình:
  - Là trợ lý KoiCare
  - Trả lời bằng tiếng Việt, ngắn gọn, thân thiện
  - Không giải thích lan man
*/
$data = [
  "contents" => [
    [
      "role" => "user",
      "parts" => [[
  "text" => "Bạn là trợ lý kỹ thuật KoiCare. Luôn trả lời NGẮN GỌN bằng tiếng Việt, chỉ liệt kê 1–3 hành động chính để KHẮC PHỤC vấn đề nước hồ cá Koi. \
Không giải thích dài dòng, không chào hỏi. Ví dụ: 'Thay 30% nước, tăng sục khí 1 giờ, bổ sung vi sinh'."
]]

    ],
    [
      "role" => "user",
      "parts" => [[ "text" => $prompt ]]
    ]
  ]
];

// 🧠 Model mới nhất, ổn định (2025)
$url = "https://generativelanguage.googleapis.com/v1/models/gemini-2.5-flash:generateContent?key=$api_key";

// 🚀 Cấu hình cURL
$ch = curl_init($url);
curl_setopt_array($ch, [
  CURLOPT_RETURNTRANSFER => true,
  CURLOPT_POST => true,
  CURLOPT_POSTFIELDS => json_encode($data, JSON_UNESCAPED_UNICODE),
  CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
  // Nếu test trên localhost bị SSL error, bật 2 dòng dưới:
  // CURLOPT_SSL_VERIFYPEER => false,
  // CURLOPT_SSL_VERIFYHOST => false,
]);

$response = curl_exec($ch);

// ⚠️ Kiểm tra lỗi kết nối
if (curl_errno($ch)) {
    echo json_encode(["error" => "CURL error: " . curl_error($ch)]);
    curl_close($ch);
    exit;
}

$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

// ⚠️ Xử lý lỗi từ API
if ($httpCode !== 200) {
    echo json_encode([
        "error" => "Gemini API returned HTTP $httpCode",
        "response" => $response
    ]);
    exit;
}

// ✅ Trả dữ liệu JSON về cho frontend
echo $response;
?>
