<?php
header("Content-Type: application/json");

// URL Python Flask
$AI_API_URL = "http://127.0.0.1:5000/detect";

// Kiểm tra ảnh
if (!isset($_FILES['image'])) {
    echo json_encode(["success" => false, "message" => "Image is required"]);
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
curl_setopt($ch, CURLOPT_HTTPHEADER, ["Content-Type: application/json"]);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);

$response = curl_exec($ch);
curl_close($ch);

// Parse JSON từ Python
$data = json_decode($response, true);

// Nếu Python trả error → gửi lại luôn
if (!$data || empty($data["detections"])) {
    echo json_encode($data);
    exit;
}

/* -----------------------------------------
    THÊM MÔ TẢ THEO CHUẨN "C)"
------------------------------------------ */

$descriptions = [
    "fungus" => "Có khả năng cá bị nấm. Thường xuất hiện khi nước bẩn hoặc cá bị trầy xước. 
    → Khuyên: cách ly cá và tăng nồng độ muối nhẹ.",
    "ulcer" => "Có dấu hiệu loét da. Thường liên quan đến vi khuẩn trong nước. → Khuyên: kiểm tra chất lượng nước và theo dõi cá.",
    "parasite" => "Có khả năng bị ký sinh trùng ngoài da. → Khuyên: quan sát cá và kiểm tra nước.",
    "anchor_worm" => "Dấu hiệu giống sán neo bám. → Khuyên: cách ly cá và kiểm tra da kỹ hơn.",
    "fin_rot" => "Vây có dấu hiệu phân rã. → Khuyên: thay nước và giảm stress cho cá.",
    "red_spot" => "Vùng da bị đỏ hoặc bị viêm. → Khuyên: kiểm tra NH3, NO2 và pH.",
];

/* -----------------------------------------
    GHÉP MÔ TẢ VÀO TỪNG DETECTION
------------------------------------------ */

foreach ($data["detections"] as &$d) {
    $name = $d["class_name"];
    $d["description"] = $descriptions[$name] ?? "Khu vực này có dấu hiệu bất thường. → Khuyên: theo dõi thêm.";
}

// Xuất kết quả về client
echo json_encode($data);
?>
