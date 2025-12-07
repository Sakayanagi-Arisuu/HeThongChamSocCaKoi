<?php
// backend/api/ai/detect.php
header("Content-Type: application/json");

// URL Python Flask
$AI_API_URL = "http://127.0.0.1:5000/detect";

// Kiểm tra ảnh
if (!isset($_FILES['image'])) {
    // Trả về lỗi nếu không có file
    http_response_code(400);
    echo json_encode(["success" => false, "message" => "Image file is required"]);
    exit;
}

// Đọc ảnh dạng base64
$imageData = file_get_contents($_FILES["image"]["tmp_name"]);
$base64 = base64_encode($imageData);

// Gửi request sang Python
$payload = json_encode([
    "image" => $base64
]);

$ch = curl_init($AI_API_URL);
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
curl_setopt($ch, CURLOPT_HTTPHEADER, [
    "Content-Type: application/json",
    "Content-Length: " . strlen($payload) // Rất quan trọng khi POST data lớn
]);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_TIMEOUT, 60); // Tăng timeout cho AI detect

$response = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
$curlError = curl_error($ch);
curl_close($ch);

// Parse JSON từ Python
$data = json_decode($response, true);

// Xử lý lỗi kết nối cURL
if ($response === false || $httpCode !== 200) {
    http_response_code(500);
    echo json_encode([
        "success" => false,
        "message" => "Kết nối tới AI Server thất bại (HTTP $httpCode). Lỗi: $curlError",
        "error_details" => $data['message'] ?? 'Unknown AI error'
    ]);
    exit;
}

// Xử lý lỗi từ JSON response của Python
if (!$data || !isset($data["success"]) || $data["success"] === false) {
    // Python trả về lỗi (ví dụ: image invalid)
    http_response_code(400);
    echo json_encode($data ?: ["success" => false, "message" => "Phản hồi JSON từ AI Server không hợp lệ."]);
    exit;
}

/* -----------------------------------------
    THÊM MÔ TẢ THEO CHUẨN "C)"
------------------------------------------ */

$descriptions = [
    "fungus" => "Cần theo dõi, có khả năng cá bị nấm. Thường xuất hiện khi nước bẩn hoặc cá bị trầy xước.",
    "ulcer" => "Cần xử lý ngay, có dấu hiệu loét da. Thường liên quan đến vi khuẩn trong nước, có thể lây lan.",
    "parasite" => "Có khả năng bị ký sinh trùng ngoài da. Nên kiểm tra chất lượng nước và quan sát kỹ hành vi cá.",
    "anchor_worm" => "Dấu hiệu giống sán neo bám. Cần cách ly cá ngay để tránh lây nhiễm và tiến hành gắp sán.",
    "fin_rot" => "Vây có dấu hiệu phân rã. Nguyên nhân có thể là vi khuẩn hoặc stress nước.",
    "red_spot" => "Vùng da bị đỏ hoặc bị viêm. Cần kiểm tra nồng độ Amoniac (NH3) và Nitrite (NO2) trong nước.",
    "popeye" => "Dấu hiệu mắt lồi (Pop-eye) do tích nước hoặc nhiễm khuẩn nặng.",
];

/* -----------------------------------------
    GHÉP MÔ TẢ VÀO TỪNG DETECTION
------------------------------------------ */

if (!empty($data["detections"])) {
    foreach ($data["detections"] as &$d) {
        $name = $d["class_name"];
        $d["description"] = $descriptions[$name] ?? "Khu vực này có dấu hiệu bất thường. Cần theo dõi thêm.";
    }
}

// Xuất kết quả về client
echo json_encode($data);
?>