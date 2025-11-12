<?php
// /HeThongChamSocCaKoi/backend/api/customer/feeding/ai_calculate.php
header('Content-Type: application/json; charset=utf-8');
if (session_status()===PHP_SESSION_NONE) session_start();
require_once '../../../../includes/db.php';

function json_error($m,$c=400){ http_response_code($c); echo json_encode(['success'=>false,'error'=>$m], JSON_UNESCAPED_UNICODE); exit; }
function need_login(){ if (empty($_SESSION['username'])) json_error('Unauthorized',401); }
function current_user_id($conn){ 
  $u=$_SESSION['username']??null; if(!$u)return null;
  $st=$conn->prepare("SELECT UserID FROM Users WHERE Username=?");
  $st->bind_param("s",$u); $st->execute();
  $r=$st->get_result()->fetch_assoc();
  return $r['UserID']??null;
}

need_login(); 
$uid=current_user_id($conn);
if(!$uid) json_error('Unauthorized',401);

// Lấy input từ frontend
$data=json_decode(file_get_contents("php://input"),true);
$pondId=(int)($data['pondId']??0);
$objective=$data['objective']??'growth';
$protein=(float)($data['protein']??35);
$temp=(float)($data['temp']??26.5);
$weight=(float)($data['weight']??0.3);
$count=(int)($data['count']??10);
$note=trim($data['note']??'');

if(!$pondId || $count<=0 || $weight<=0) json_error('Thiếu thông tin đầu vào hợp lệ');

// API key ChatGPT của bạn
$api_key = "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"; // ⚠️ Thay bằng key thật

// Prompt gửi đến ChatGPT
$prompt = "
Bạn là chuyên gia dinh dưỡng cá Koi.
Hãy tính lượng thức ăn cần thiết trong ngày cho hồ cá Koi dựa vào các thông số sau:

- Mục tiêu: $objective
- Hàm lượng protein: $protein%
- Nhiệt độ nước: $temp °C
- Trọng lượng trung bình: $weight kg/con
- Số lượng cá: $count con

Yêu cầu:
1. Tính tỷ lệ cho ăn (% trọng lượng/ngày)
2. Tính tổng lượng ăn mỗi ngày (gram)
3. Chia thành 2-5 cữ/ngày tùy theo nhiệt độ (mỗi cữ ghi giờ & lượng ăn).
4. Trả kết quả JSON theo mẫu sau:
{
  \"feedRate\": số,
  \"totalFeed\": số,
  \"meals\": [
     {\"time\": \"08:00\", \"amount\": số},
     ...
  ]
}
Không trả lời thêm, chỉ JSON.
";

// ==========================
// GỌI CHATGPT API
// ==========================
$ch = curl_init("https://api.openai.com/v1/chat/completions");
curl_setopt_array($ch, [
  CURLOPT_RETURNTRANSFER => true,
  CURLOPT_HTTPHEADER => [
    "Content-Type: application/json",
    "Authorization: Bearer $api_key"
  ],
  CURLOPT_POST => true,
  CURLOPT_POSTFIELDS => json_encode([
    "model" => "gpt-4o-mini",
    "messages" => [
      ["role" => "system", "content" => "Bạn là trợ lý chuyên về cá Koi, trả lời bằng JSON hợp lệ."],
      ["role" => "user", "content" => $prompt]
    ],
    "temperature" => 0.3
  ], JSON_UNESCAPED_UNICODE)
]);

$response = curl_exec($ch);
$err = curl_error($ch);
curl_close($ch);

// ==========================
// Nếu lỗi API, dùng fallback logic
// ==========================
if ($err || !$response) {
  $feedRate = match(true) {
    $temp < 15 => 0,
    $temp < 20 => 0.5,
    $temp < 24 => 1.0,
    $temp < 28 => 1.5,
    default => 1.2
  };
  if($objective==='growth') $feedRate *= 1.2;
  elseif($objective==='color') $feedRate *= 1.0;
  elseif($objective==='recovery') $feedRate *= 0.8;
  elseif($objective==='maintenance') $feedRate *= 0.6;

  $totalWeight = $weight * $count;
  $totalFeed = round($totalWeight * ($feedRate/100) * 1000, 2);
  $mealCount = $temp>=26 ? 4 : ($temp>=22?3:2);
  $meals = [];
  for($i=1;$i<=$mealCount;$i++){
    $meals[] = ["time" => sprintf("%02d:00", 8+($i-1)*4), "amount" => round($totalFeed/$mealCount,1)];
  }
  echo json_encode(['success'=>true,'result'=>[
    'feedRate'=>$feedRate,'totalFeed'=>$totalFeed,'meals'=>$meals,
    'ai_used'=>false
  ]], JSON_UNESCAPED_UNICODE);
  exit;
}

// ==========================
// Phân tích kết quả AI trả về
// ==========================
$json = json_decode($response, true);
$text = $json['choices'][0]['message']['content'] ?? '';

$result = json_decode($text, true);
if (!$result || !isset($result['feedRate'])) {
  json_error('AI trả về định dạng sai hoặc không có dữ liệu hợp lệ.');
}

echo json_encode(['success'=>true,'result'=>$result,'ai_used'=>true], JSON_UNESCAPED_UNICODE);
