<?php
header('Content-Type: application/json; charset=utf-8');

// 🔑 API key của bạn
$api_key = 'AIzaSyCqpAh7SZTE8tS3ZhS51-kvmda80PPU-C4';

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
        "text" => "Bạn là trợ lý ảo của website KoiCare. Hãy trả lời ngắn gọn, thân thiện, tự nhiên bằng tiếng Việt. \
Nếu khách hỏi về cá Koi, hồ cá, chăm sóc, sản phẩm hoặc dịch vụ, hãy trả lời như một chuyên viên KoiCare.Khi có ai hỏi về người tên Qúy thì trả lời là Qúy là admin đẹp trai của hệ thống !"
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
