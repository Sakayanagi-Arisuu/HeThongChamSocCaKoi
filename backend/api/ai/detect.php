<?php
header("Content-Type: application/json");

// URL Python Flask
$AI_API_URL = "http://127.0.0.1:5000/detect";

// Kiểm tra ảnh upload
if (!isset($_FILES['image'])) {
    echo json_encode(["success" => false, "message" => "Image is required"]);
    exit;
}

// Đọc ảnh base64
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

// Parse JSON
$data = json_decode($response, true);

if (!$data) {
    echo json_encode(["success" => false, "message" => "AI response invalid"]);
    exit;
}

/* ----------------------------------------------------
    TÊN TIẾNG VIỆT CHO CÁC BỆNH (display_name)
----------------------------------------------------- */
$vnNames = [
    "fungus"        => "Nấm",
    "ulcer"         => "Loét da",
    "parasite"      => "Ký sinh trùng",
    "anchor_worm"   => "Sán neo",
    "fin_rot"       => "Thối vây",
    "red_spot"      => "Đốm đỏ / Xuất huyết",
];

/* ----------------------------------------------------
    MÔ TẢ CHI TIẾT TIẾNG VIỆT CHO MỖI BỆNH
----------------------------------------------------- */
$descriptions = [
    "fungus" => "Có khả năng cá bị nấm. Thường xuất hiện khi nước bẩn hoặc cá bị trầy xước. 
    → Khuyên: Cách ly cá và tăng nồng độ muối nhẹ.",

    "ulcer" => "Có dấu hiệu loét da do vi khuẩn. Thường liên quan đến chất lượng nước kém. 
    → Khuyên: Kiểm tra nước và quan sát cá 2–3 ngày.",

    "parasite" => "Khả năng xuất hiện ký sinh trùng ngoài da. Cá có thể cọ mình hoặc bơi bất thường. 
    → Khuyên: Kiểm tra nước và theo dõi chuyển động của cá.",

    "anchor_worm" => "Vùng nghi ngờ có sán neo bám vào da cá. 
    → Khuyên: Cách ly cá và kiểm tra kỹ bằng mắt thường.",

    "fin_rot" => "Vây có dấu hiệu phân rã do nhiễm khuẩn. 
    → Khuyên: Thay nước, tăng oxy và giảm stress cho cá.",

    "red_spot" => "Da cá xuất hiện mảng đỏ hoặc viêm. Có thể do sốc nước hoặc nhiễm khuẩn. 
    → Khuyên: Kiểm tra NH3, NO2, pH ngay lập tức.",
];

/* ----------------------------------------------------
    GHÉP TÊN TIẾNG VIỆT + MÔ TẢ VÀO DATA
----------------------------------------------------- */
if (!empty($data["detections"])) {
    foreach ($data["detections"] as &$det) {
        $cls = $det["class_name"];

        // Tên tiếng Việt
        $det["display_name"] = $vnNames[$cls] ?? $cls;

        // Mô tả tiếng Việt
        $det["description"] = $descriptions[$cls] 
                            ?? "Khu vực này có dấu hiệu bất thường. 
                            → Khuyên: Theo dõi thêm và kiểm tra chất lượng nước.";
    }
}

/* ----------------------------------------------------
    TRẢ KẾT QUẢ VỀ CLIENT
----------------------------------------------------- */
echo json_encode($data);
?>
