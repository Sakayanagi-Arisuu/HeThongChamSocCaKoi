<?php
// backend/api/ai/detect.php
header("Content-Type: application/json");

// URL Python Flask
$AI_API_URL = "http://127.0.0.1:5000/detect";

// Kiểm tra ảnh gửi lên
if (!isset($_FILES['image'])) {
    http_response_code(400);
    echo json_encode(["success" => false, "message" => "Vui lòng tải lên một ảnh."]);
    exit;
}

// Đọc ảnh dạng base64
$imageData = file_get_contents($_FILES["image"]["tmp_name"]);
$base64 = base64_encode($imageData);

// Payload JSON gửi sang Python
$payload = json_encode([
    "image" => $base64
]);

// Gửi request sang Python server
$ch = curl_init($AI_API_URL);
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
curl_setopt($ch, CURLOPT_HTTPHEADER, [
    "Content-Type: application/json",
    "Content-Length: " . strlen($payload)
]);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_TIMEOUT, 60);

$response = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
$curlError = curl_error($ch);
curl_close($ch);

// Parse JSON
$data = json_decode($response, true);

// Lỗi kết nối AI
if ($response === false || $httpCode !== 200) {
    http_response_code(500);
    echo json_encode([
        "success" => false,
        "message" => "Không kết nối được tới AI Server (HTTP $httpCode).",
        "error"   => $curlError
    ]);
    exit;
}

// Lỗi JSON từ Python
if (!$data || !isset($data["success"]) || $data["success"] === false) {
    http_response_code(400);
    echo json_encode([
        "success" => false,
        "message" => $data["message"] ?? "Phản hồi JSON từ AI không hợp lệ."
    ]);
    exit;
}

/* ----------------------------------------------------
    TÊN TIẾNG VIỆT CHO CÁC BỆNH
----------------------------------------------------- */
$vnNames = [
    "fungus"        => "Nấm",
    "ulcer"         => "Loét da",
    "parasite"      => "Ký sinh trùng",
    "anchor_worm"   => "Sán neo",
    "fin_rot"       => "Thối vây",
    "red_spot"      => "Đốm đỏ / Xuất huyết",
    "popeye"        => "Mắt lồi (Popeye)"
];

/* ----------------------------------------------------
    MÔ TẢ TIẾNG VIỆT CHI TIẾT
----------------------------------------------------- */
$descriptions = [
    "fungus" => "Có khả năng cá bị nấm. Thường xuất hiện khi nước bẩn hoặc cá bị trầy xước.
    → Khuyên: Cách ly cá và tăng nồng độ muối nhẹ.",

    "ulcer" => "Có dấu hiệu loét da do vi khuẩn, có thể lây lan.
    → Khuyên: Kiểm tra nước, cách ly và theo dõi 2–3 ngày.",

    "parasite" => "Có khả năng bị ký sinh trùng ngoài da. Cá có thể cọ mình hoặc bơi bất thường.
    → Khuyên: Kiểm tra chất lượng nước và quan sát hành vi cá.",

    "anchor_worm" => "Nghi ngờ có sán neo bám. Đây là ký sinh trùng dễ lây.
    → Khuyên: Cách ly cá ngay và kiểm tra bằng mắt thường.",

    "fin_rot" => "Dấu hiệu thối vây do vi khuẩn hoặc stress nước.
    → Khuyên: Tăng oxy, thay nước và hạn chế stress.",

    "red_spot" => "Vùng da bị đỏ, viêm hoặc xuất huyết. Thường liên quan đến NH3/NO2 cao.
    → Khuyên: Kiểm tra ngay chất lượng nước.",

    "popeye" => "Dấu hiệu mắt lồi do nhiễm khuẩn hoặc tích nước.
    → Khuyên: Cách ly, tăng oxy và theo dõi sát."
];

/* ----------------------------------------------------
    GHÉP TÊN TIẾNG VIỆT + MÔ TẢ VÀO DATA TRẢ VỀ
----------------------------------------------------- */
if (!empty($data["detections"])) {
    foreach ($data["detections"] as &$det) {
        $cls = $det["class_name"];

        // Tên tiếng Việt
        $det["display_name"] = $vnNames[$cls] ?? ucfirst($cls);

        // Mô tả tiếng Việt
        $det["description"] = $descriptions[$cls]
            ?? "Khu vực này có dấu hiệu bất thường.
            → Khuyên: Theo dõi thêm và kiểm tra chất lượng nước.";
    }
}

// Trả kết quả về client
echo json_encode($data);
?>
