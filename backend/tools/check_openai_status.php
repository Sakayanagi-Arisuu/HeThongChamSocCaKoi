<?php
/**
 * OpenAI API Key Checker
 * Kiểm tra trạng thái API key, quota, model khả dụng
 * Chạy tại: http://localhost/HeThongChamSocCaKoi/backend/tools/check_openai_status.php
 */

header('Content-Type: text/html; charset=utf-8');
$key = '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';

function call($url, $key, $post = null) {
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => ["Authorization: Bearer $key", "Content-Type: application/json"],
        CURLOPT_TIMEOUT => 30,
    ]);
    if ($post !== null) {
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($post));
    }
    $res = curl_exec($ch);
    $err = curl_error($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return [$code, $res, $err];
}

echo "<h2>🔍 Kiểm tra trạng thái OpenAI API Key</h2>";
echo "<pre style='background:#f6f8fa;padding:10px;border-radius:8px;border:1px solid #ddd;'>";

list($code, $res, $err) = call("https://api.openai.com/v1/models", $key);
if ($err) {
    echo "❌ CURL Error: $err\n";
    exit;
}
if ($code >= 400) {
    echo "❌ API Error ($code):\n$res\n";
    exit;
}

$data = json_decode($res, true);
if (!isset($data['data'])) {
    echo "⚠️ Không lấy được danh sách model:\n$res\n";
} else {
    echo "✅ API key hợp lệ.\n\n";
    $models = array_slice(array_column($data['data'], 'id'), 0, 10);
    echo "📚 10 model đầu tiên:\n";
    foreach ($models as $m) echo " - $m\n";
}

// === Check test completions (AI có phản hồi không) ===
echo "\n🧠 Test model phản hồi...\n";
$payload = [
    "model" => "gpt-4o-mini",
    "messages" => [
        ["role" => "system", "content" => "Bạn là trợ lý trả lời ngắn gọn."],
        ["role" => "user", "content" => "Xin chào, bạn có đang hoạt động không?"]
    ],
    "temperature" => 0.2
];
list($c2, $r2, $e2) = call("https://api.openai.com/v1/chat/completions", $key, $payload);
if ($e2) {
    echo "❌ CURL Error: $e2\n";
    exit;
}
if ($c2 == 429) {
    echo "⚠️ HTTP 429: Hết quota hoặc vượt giới hạn dùng.\n";
    $errBody = json_decode($r2, true);
    echo "→ Thông báo từ server: " . ($errBody['error']['message'] ?? $r2) . "\n";
} elseif ($c2 >= 400) {
    echo "❌ Lỗi khác ($c2):\n$r2\n";
} else {
    $out = json_decode($r2, true);
    $msg = $out['choices'][0]['message']['content'] ?? 'Không có phản hồi.';
    echo "✅ AI phản hồi:\n$msg\n";
}

echo "</pre>";
echo "<p style='margin-top:10px;font-size:14px;color:#666;'>💡 Nếu thấy thông báo <b>429 insufficient_quota</b> → vào dashboard <a href='https://platform.openai.com/usage' target='_blank'>Usage</a> để kiểm tra hạn mức và nạp thêm.</p>";
?>
