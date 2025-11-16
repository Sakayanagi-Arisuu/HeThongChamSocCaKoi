<?php
// ===============================================================
// Feeding Advisor V11 — HYBRID AI + LEARNING
// - Manual: Manual Pro, user tự đặt khẩu phần, PHP chỉ tính toán,
//           KHÔNG gọi AI, KHÔNG áp dụng FeedingInsight
// - AI: PHP tính baseline + áp dụng FeedingInsight (học từ lịch sử)
//       rồi mới gọi Gemini tinh chỉnh nhẹ quanh mức đó
// - Tất cả gram/ngày do PHP tính, AI KHÔNG được tự bịa gram
// - 3 cữ mặc định: 40% – 30% – 30% (trừ khi Manual Pro gửi chia cữ riêng)
// - Có cache + force_refresh để bấm “Tính lại (bỏ cache)” cho chế độ AI
// ===============================================================

error_reporting(E_ALL);
ini_set('display_errors', 1);

header('Content-Type: application/json; charset=utf-8');
if (session_status() === PHP_SESSION_NONE) session_start();
require_once '../../../../includes/db.php';

// ===============================================================
// Helpers
// ===============================================================
function bail($msg, $code = 400, $extra = []) {
    http_response_code($code);
    echo json_encode(array_merge(['success' => false, 'error' => $msg], $extra), JSON_UNESCAPED_UNICODE);
    exit;
}

function clamp($v, $min, $max) {
    return max($min, min($max, $v));
}

/**
 * Đường cong cơ bản: tỷ lệ ăn (%) theo nhiệt độ nước (°C), cho đàn koi thể trạng bình thường,
 * mục tiêu duy trì/tăng trưởng vừa phải, nước tốt.
 * Dùng nội suy tuyến tính giữa các mốc để tránh nhảy số khi lệch 1°C.
 */
function base_rate_by_temp($tC) {
    if ($tC < 10) return 0.0;            // dưới 10°C gần như không cho ăn
    $tC = clamp($tC, 4, 32);

    // Mốc nhiệt độ → % trọng lượng/ngày (đàn bình thường, nước tốt, maintenance)
    $points = [
        10 => 0.10,
        12 => 0.30,
        15 => 0.60,
        18 => 1.10,
        21 => 1.60,
        24 => 2.00,
        27 => 2.10,
        30 => 1.50,
        32 => 1.00,
    ];

    $prevT = null;
    $prevR = null;
    foreach ($points as $t => $r) {
        if ($tC <= $t) {
            if ($prevT === null) {
                return $r;
            }
            $ratio = ($tC - $prevT) / ($t - $prevT);
            return $prevR + ($r - $prevR) * $ratio;
        }
        $prevT = $t;
        $prevR = $r;
    }
    return $prevR ?? 0.0;
}

/**
 * Hàm chính tính tỷ lệ ăn (%) theo:
 * - Nhiệt độ nước
 * - Thể trạng tổng thể (body_state: gầy / bình thường / béo / hỗn hợp)
 * - Chất lượng nước (tốt / trung bình / kém)
 * - Mục tiêu nuôi (growth/maintenance/color/recovery/custom)
 * - Kích thước trung bình (avg_weight: kg)
 */
function compute_feed_rate($water_temp, $body_state, $water_quality, $objective, $avg_weight) {
    $rate = base_rate_by_temp($water_temp);

    // Điều chỉnh theo mục tiêu
    switch ($objective) {
        case 'growth':
            $rate *= 1.15;
            break;
        case 'color':
            $rate *= 1.10;
            break;
        case 'maintenance':
            $rate *= 1.00;
            break;
        case 'recovery':
            $rate *= 0.85;
            break;
        default: // custom
            $rate *= 1.00;
            break;
    }

    // Điều chỉnh theo thể trạng BCS
    switch ($body_state) {
        case 'gầy':
            $rate *= 1.15;
            break;
        case 'béo':
            $rate *= 0.85;
            break;
        case 'bình thường':
            $rate *= 1.00;
            break;
        default: // hỗn hợp
            $rate *= 0.95;
            break;
    }

    // Điều chỉnh theo chất lượng nước
    if ($water_quality === "kém") {
        $rate *= 0.70;
    } elseif ($water_quality === "trung bình") {
        $rate *= 0.85;
    }

    // Điều chỉnh theo kích thước cá (cá nhỏ ăn % cao hơn)
    if ($avg_weight < 0.25) {           // < 250g
        $rate *= 1.15;
    } elseif ($avg_weight > 1.5) {      // > 1.5kg
        $rate *= 0.85;
    }

    // Giới hạn tuyệt đối 0–3%/ngày
    $rate = clamp($rate, 0.0, 3.0);

    return round($rate, 2);
}

/**
 * Fallback khi AI / HTTP lỗi, vẫn trả về kết quả an toàn (baseline).
 */
function build_fallback_output(
    $body_state,
    $water_quality,
    $objective,
    $fish_count,
    $avg_weight,
    $groups,
    $water_temp,
    $total_weight,
    $baseline_rate,
    $baseline_daily_g
) {
    $split = [0.4, 0.3, 0.3];

    $rec = "Hệ thống tạm dùng chế độ tính nội bộ do AI không phản hồi ổn định. ";
    $rec .= "Tỷ lệ cho ăn được tính theo nhiệt độ nước, thể trạng tổng thể của đàn cá và chất lượng nước hiện tại, trong khung an toàn 1–3% trọng lượng/ngày cho koi khoẻ. ";
    $rec .= "Bạn nên chia khẩu phần thành ba bữa nhỏ trong ngày để cá tiêu hoá tốt hơn và giúp nước ổn định. ";
    $rec .= "Hãy theo dõi hành vi bơi lội, mức độ ăn và màu nước; nếu cá ăn không hết hoặc nước nhanh đục, hãy giảm nhẹ lượng thức ăn khoảng 5–10% trong các lần sau. ";
    $rec .= "Khi chất lượng nước cải thiện, bạn có thể tăng lại từ từ nhưng luôn ưu tiên sự ổn định của hệ lọc và sức khoẻ đàn cá. ";

    return [
        "success"                => true,
        "mode"                   => "ai-fallback",
        "cached"                 => false,
        "provider"               => "local-rule",
        "model"                  => null,
        "fish_count"             => $fish_count,
        "avg_weight"             => $avg_weight,
        "groups"                 => $groups,
        "body_state"             => $body_state,
        "water_quality"          => $water_quality,
        "feed_rate_pct"          => $baseline_rate,
        "daily_feed_g"           => $baseline_daily_g,
        "split"                  => $split,
        "baseline_rate_pct"      => $baseline_rate,
        "baseline_daily_feed_g"  => $baseline_daily_g,
        "recommendation"         => $rec,
        "ai_warning"             => "Gemini không phản hồi, áp dụng quy tắc nội bộ dựa trên nhiệt độ – thể trạng – chất lượng nước."
    ];
}

// ===============================================================
// 1. Parse Input
// ===============================================================
$input = json_decode(file_get_contents("php://input"), true);
if (!$input) bail("Invalid JSON");

$pond_id      = intval($input['pond_id'] ?? 0);
$objective    = $input['objective'] ?? 'growth';
$mode         = $input['mode'] ?? 'ai';       // "ai" hoặc "manual" (Manual Pro)
$forceRefresh = !empty($input['force_refresh']); // true nếu user bấm “Tính lại (bỏ cache)”

if ($pond_id <= 0) bail("pond_id invalid");

// ===============================================================
// 2. Auth
// ===============================================================
if (empty($_SESSION['username'])) bail("Unauthorized", 401);
$u = $_SESSION['username'];

$st = $conn->prepare("SELECT UserID FROM Users WHERE Username=?");
$st->bind_param("s", $u);
$st->execute();
$uid = $st->get_result()->fetch_assoc()['UserID'] ?? null;
if (!$uid) bail("Unauthorized", 401);

$chk = $conn->prepare("SELECT PondID FROM Pond WHERE PondID=? AND UserID=?");
$chk->bind_param("ii", $pond_id, $uid);
$chk->execute();
if (!$chk->get_result()->fetch_assoc()) bail("Forbidden", 403);

// ===============================================================
// 3. Load Fish
// ===============================================================
$sql  = "SELECT Length, Weight FROM KoiFish WHERE PondID=?";
$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $pond_id);
$stmt->execute();
$res = $stmt->get_result();

$kois = [];
while ($r = $res->fetch_assoc()) {
    $kois[] = [
        "Length" => floatval($r["Length"]),  // cm
        "Weight" => floatval($r["Weight"])   // kg
    ];
}
if (count($kois) == 0) bail("Hồ không có cá");

$fish_count   = count($kois);
$total_weight = 0;
$total_length = 0;

foreach ($kois as $k) {
    $total_weight += $k["Weight"];
    $total_length += $k["Length"];
}

$avg_weight = $total_weight / $fish_count;
$avg_length = $total_length / $fish_count;

// ===============================================================
// 4. BCS gram/cm³ → body_state
// ===============================================================
$groups = ["thin" => 0, "normal" => 0, "fat" => 0];

foreach ($kois as $k) {
    $L  = $k["Length"];
    $Wg = $k["Weight"] * 1000; // kg → gram
    $bcs = ($L > 0) ? $Wg / pow($L, 3) : 0.015; // hệ số ~0.012–0.018

    if ($bcs < 0.012)        $groups["thin"]++;
    elseif ($bcs > 0.018)    $groups["fat"]++;
    else                     $groups["normal"]++;
}

$body_state = "hỗn hợp";
if ($groups["fat"]    >= $fish_count * 0.7)      $body_state = "béo";
elseif ($groups["thin"]   >= $fish_count * 0.7)  $body_state = "gầy";
elseif ($groups["normal"] >= $fish_count * 0.7)  $body_state = "bình thường";

// ===============================================================
// 5. Water Params
// ===============================================================
$sql = "
    SELECT Temperature, Ammonia, Nitrite
    FROM WaterParameter
    WHERE PondID=?
    ORDER BY RecordedAt DESC
    LIMIT 1
";
$stm = $conn->prepare($sql);
$stm->bind_param("i", $pond_id);
$stm->execute();
$water_item = $stm->get_result()->fetch_assoc();

$water_temp     = $water_item['Temperature'] ?? 25;
$water_quality  = "tốt";

if ($water_item) {
    if ($water_item['Ammonia'] > 0.1 || $water_item['Nitrite'] > 0.05) {
        $water_quality = "kém";
    } elseif ($water_item['Ammonia'] > 0.02 || $water_item['Nitrite'] > 0.02) {
        $water_quality = "trung bình";
    }
}

// ===============================================================
// 6. CORE DETERMINISTIC — DÙNG CHUNG CHO MANUAL & BASELINE AI
// ===============================================================
$baseline_rate      = compute_feed_rate($water_temp, $body_state, $water_quality, $objective, $avg_weight);
$baseline_total_g   = $total_weight * ($baseline_rate / 100.0) * 1000.0;
$baseline_daily_g   = round($baseline_total_g, 2);
$default_split      = [0.4, 0.3, 0.3]; // 3 cữ: 40% – 30% – 30%

// ===============================================================
// 7. MANUAL MODE (Manual Pro) — user tự đặt khẩu phần, KHÔNG dùng AI
// ===============================================================
if ($mode === "manual") {

    // ----- 7.1. Đọc cấu hình Manual Pro từ input -----
    $manual_source = $input['manual_source'] ?? 'percent'; // percent | per_fish | total_grams
    $manual_value  = isset($input['manual_value']) ? floatval($input['manual_value']) : null;

    if ($manual_value === null || $manual_value <= 0) {
        bail("Giá trị khẩu phần thủ công không hợp lệ. Hãy nhập số dương lớn hơn 0.");
    }

    // ----- 7.2. Tính % và gram/ngày từ nguồn thủ công -----
    $manual_rate_pct = null;
    $manual_total_g  = null;

    if ($total_weight <= 0) {
        bail("Tổng trọng lượng đàn cá không hợp lệ, vui lòng kiểm tra lại danh sách cá trong hồ.");
    }

    switch ($manual_source) {
        case 'percent':
        default:
            $manual_source = 'percent';
            $manual_rate_pct = clamp($manual_value, 0.0, 3.0);          // %/ngày
            $manual_total_g  = $total_weight * ($manual_rate_pct / 100.0) * 1000.0;
            break;

        case 'per_fish':
            // manual_value = gram / con / ngày
            if ($fish_count <= 0) {
                bail("Không xác định được số lượng cá để tính theo gram/con.");
            }
            $manual_total_g  = $manual_value * $fish_count;
            $manual_rate_pct = ($manual_total_g / ($total_weight * 1000.0)) * 100.0;
            $manual_rate_pct = clamp($manual_rate_pct, 0.0, 3.0);
            break;

        case 'total_grams':
            // manual_value = tổng gram / ngày
            $manual_total_g  = $manual_value;
            $manual_rate_pct = ($manual_total_g / ($total_weight * 1000.0)) * 100.0;
            $manual_rate_pct = clamp($manual_rate_pct, 0.0, 3.0);
            break;
    }

    $manual_total_g  = round($manual_total_g, 2);
    $manual_rate_pct = round($manual_rate_pct, 2);

    // ----- 7.3. Chia cữ theo Manual Pro (manual_meals) nếu có -----
    $manual_split      = $default_split;
    $manual_meals_meta = null;

    if (!empty($input['manual_meals']) && is_array($input['manual_meals'])) {
        $meals  = $input['manual_meals'];
        $ratios = [];
        foreach ($meals as $m) {
            $ratios[] = isset($m['ratio']) ? floatval($m['ratio']) : 0.0;
        }
        $sum = array_sum($ratios);
        if ($sum > 0) {
            $normalized = [];
            foreach ($ratios as $r) {
                $normalized[] = $r / $sum; // ra tỉ lệ 0–1
            }
            $manual_split = $normalized;
        }
        $manual_meals_meta = $meals;
    }

    // ----- 7.4. Recommendation cho Manual Pro -----
    $rec = "Bạn đang sử dụng chế độ Manual Pro: khẩu phần được đặt thủ công, hệ thống chỉ tính tổng lượng ăn và phân bổ theo các cữ trong ngày. ";

    if ($manual_source === 'percent') {
        $rec .= "Bạn chọn mức khoảng {$manual_rate_pct}% trọng lượng đàn cá mỗi ngày. ";
    } elseif ($manual_source === 'per_fish') {
        $rec .= "Bạn chọn khoảng " . round($manual_value, 2) . " g cho mỗi con mỗi ngày (tổng ≈ {$manual_total_g} g/ngày). ";
    } elseif ($manual_source === 'total_grams') {
        $rec .= "Bạn chọn tổng khoảng " . round($manual_total_g, 1) . " g/ngày cho cả hồ. ";
    }

    if ($baseline_rate > 0) {
        $deltaPct = (($manual_rate_pct - $baseline_rate) / $baseline_rate) * 100.0;
        $deltaAbs = round(abs($deltaPct), 1);
        if (abs($deltaPct) >= 5) {
            $rec .= "So với mức tham chiếu nội bộ ({$baseline_rate}%/ngày), lựa chọn này "
                 .  ($deltaPct > 0 ? "cao hơn" : "thấp hơn") . " khoảng {$deltaAbs}%. ";
            $rec .= "Hãy theo dõi hành vi ăn, lượng cám còn dư và màu nước để điều chỉnh tăng/giảm nhẹ (5–10%) nếu cần.";
        } else {
            $rec .= "Mức này khá gần với tham chiếu nội bộ nên có thể sử dụng an toàn và tinh chỉnh dần theo thực tế hồ nuôi.";
        }
    }

    $output = [
        "success"               => true,
        "mode"                  => "manual",
        "provider"              => "user-manual",
        "model"                 => null,
        "fish_count"            => $fish_count,
        "avg_weight"            => $avg_weight,
        "groups"                => $groups,
        "body_state"            => $body_state,
        "water_quality"         => $water_quality,

        "feed_rate_pct"         => $manual_rate_pct,
        "daily_feed_g"          => $manual_total_g,
        "split"                 => $manual_split,

        "baseline_rate_pct"     => $baseline_rate,
        "baseline_daily_feed_g" => $baseline_daily_g,

        "manual_source"         => $manual_source,
        "manual_value"          => $manual_value,
        "manual_meals"          => $manual_meals_meta,

        "recommendation"        => $rec
    ];

    echo json_encode($output, JSON_UNESCAPED_UNICODE);
    exit;
}

// ===============================================================
// 8. AI MODE — HYBRID: baseline + FeedingInsight + Gemini
// ===============================================================

// 8.1. Lấy FeedingInsight mới nhất (nếu có)
$insight             = null;
$learning_delta_pct  = 0.0;      // đề xuất chỉnh % từ FeedingInsight (vd +5, -8)
$learning_source     = "none";
$learning_rate       = $baseline_rate;
$learning_daily_g    = $baseline_daily_g;

$insStmt = $conn->prepare("
    SELECT InsightID, FromDate, ToDate, Days, Samples,
           AvgExpected, AvgGiven, AvgRatio,
           OverfeedDays, UnderfeedDays, StableDays,
           GrowthPct, SuggestedDeltaPct,
           WarningLevel, WarningCode, AdviceText
    FROM FeedingInsight
    WHERE PondID=?
    ORDER BY ToDate DESC, CreatedAt DESC
    LIMIT 1
");
$insStmt->bind_param("i", $pond_id);
$insStmt->execute();
$insRow = $insStmt->get_result()->fetch_assoc();

if ($insRow) {
    // Kiểm tra còn "mới" không (ToDate trong vòng 14 ngày)
    $toDate = DateTime::createFromFormat('Y-m-d', $insRow['ToDate']);
    if ($toDate) {
        $now = new DateTime();
        $diffDays = (int)$now->diff($toDate)->format('%a');
        if ($diffDays <= 14) {
            $insight = $insRow;
            if ($insRow['SuggestedDeltaPct'] !== null) {
                $learning_delta_pct = (float)$insRow['SuggestedDeltaPct'];
                $learning_delta_pct = clamp($learning_delta_pct, -15.0, 15.0); // giới hạn học ±15%
                $learning_source    = "insight";
            }
        }
    }
}

// Tính learning_rate từ baseline + SuggestedDeltaPct
if ($baseline_rate > 0 && $learning_delta_pct != 0.0) {
    $learning_rate = $baseline_rate * (1.0 + $learning_delta_pct / 100.0);
    // không cho lệch quá 30% quanh baseline
    $minLR = max(0.0, $baseline_rate * 0.7);
    $maxLR = min(3.0, $baseline_rate * 1.3);
    $learning_rate = clamp($learning_rate, $minLR, $maxLR);
} else {
    $learning_rate = $baseline_rate;
}
$learning_total_g = $total_weight * ($learning_rate / 100.0) * 1000.0;
$learning_daily_g = round($learning_total_g, 2);

// Chuẩn bị insightSummary cho prompt (dùng cho AI, không hiển thị user)
if ($insight) {
    $avgRatio = isset($insight['AvgRatio']) ? (float)$insight['AvgRatio'] : null;
    $ratioPct = $avgRatio !== null ? round($avgRatio * 100.0, 1) : null;
    $insightSummary = "DỮ LIỆU HỌC TRONG 7 NGÀY GẦN NHẤT (FeedingInsight):\n";
    $insightSummary .= "- Khoảng thời gian: {$insight['FromDate']} đến {$insight['ToDate']} ({$insight['Days']} ngày, {$insight['Samples']} cữ ăn).\n";
    if ($ratioPct !== null) {
        $insightSummary .= "- Trung bình lượng thực tế / lượng đề xuất: khoảng {$ratioPct}%.\n";
    }
    $insightSummary .= "- AI learning gợi ý điều chỉnh: {$learning_delta_pct}% so với mức tham chiếu.\n";
    if (!empty($insight['WarningCode'])) {
        $insightSummary .= "- Cảnh báo: {$insight['WarningLevel']} / {$insight['WarningCode']}.\n";
    }
} else {
    $insightSummary = "Hiện chưa có FeedingInsight gần đây (hoặc chưa đủ dữ liệu 7 ngày), tạm thời dùng mức tham chiếu từ công thức nhiệt độ–thể trạng–chất lượng nước.\n";
}

// ===============================================================
// 8.2. CACHE CHO CHẾ ĐỘ AI
// ===============================================================
$cacheDir = __DIR__ . "/../../../../cache/feeding/";
if (!is_dir($cacheDir)) {
    @mkdir($cacheDir, 0777, true);
}

// Cache key dựa trên trạng thái hồ + baseline + learning
$cacheKeyData = [
    "pond"               => $pond_id,
    "obj"                => $objective,
    "fish_count"         => $fish_count,
    "total_weight"       => $total_weight,
    "avg_weight"         => $avg_weight,
    "groups"             => $groups,
    "water_temp"         => $water_temp,
    "water_quality"      => $water_quality,
    "body_state"         => $body_state,
    "baseline_rate"      => $baseline_rate,
    "learning_delta_pct" => $learning_delta_pct,
    "learning_rate"      => $learning_rate,
    "insight_id"         => $insight['InsightID'] ?? null,
];

$cacheKey  = md5(json_encode($cacheKeyData));
$cacheFile = $cacheDir . $cacheKey . ".json";
$cacheTTL  = 300; // 5 phút

// Nếu user yêu cầu forceRefresh → xóa cache hiện tại (nếu có)
if ($forceRefresh && file_exists($cacheFile)) {
    @unlink($cacheFile);
}

// Chỉ dùng cache nếu KHÔNG forceRefresh
if (!$forceRefresh && file_exists($cacheFile) && (time() - filemtime($cacheFile) < $cacheTTL)) {
    $cached = json_decode(file_get_contents($cacheFile), true);
    if (is_array($cached)) {
        $cached["cached"] = true;
        echo json_encode($cached, JSON_UNESCAPED_UNICODE);
        exit;
    }
}

// ===============================================================
// 8.3. Gọi Gemini để sinh feed_rate_pct + recommendation
// ===============================================================

// Lưu ý: nên để API key trong ENV thay vì hard-code
$apiKey = getenv('GEMINI_API_KEY') ?: 'AIzaSyCqpAh7SZTE8tS3ZhS51-kvmda80PPU-C4';
$model  = "gemini-2.5-flash";

$baseline_rate_rounded  = round($baseline_rate, 2);
$learning_rate_rounded  = round($learning_rate, 2);
$baseline_daily_rounded = round($baseline_daily_g, 2);
$learning_daily_rounded = round($learning_daily_g, 2);

$prompt = "
Bạn là chuyên gia dinh dưỡng cá Koi.

{$insightSummary}

DỮ LIỆU HỒ:
- Số lượng cá: {$fish_count}
- Tổng trọng lượng: {$total_weight} kg
- Trọng lượng trung bình: {$avg_weight} kg/con
- Phân bố BCS: thin = {$groups["thin"]}, normal = {$groups["normal"]}, fat = {$groups["fat"]}
- Thể trạng tổng thể: {$body_state}
- Chất lượng nước: {$water_quality}, nhiệt độ: {$water_temp}°C
- Mục tiêu nuôi: {$objective}

HỆ THỐNG ĐÃ TÍNH SẴN:
- Tỷ lệ cho ăn tham chiếu ban đầu (baseline): {$baseline_rate_rounded}% trọng lượng/ngày (từ công thức nhiệt độ–thể trạng–nước).
- Tỷ lệ đã hiệu chỉnh theo lịch sử ăn (learning_rate): {$learning_rate_rounded}% trọng lượng/ngày.
- Lượng thức ăn/ngày tương ứng: baseline ≈ {$baseline_daily_rounded} g, learning_rate ≈ {$learning_daily_rounded} g.
- Chia thành 3 bữa với tỉ lệ lần lượt 40%, 30%, 30%.

YÊU CẦU:
1. Bạn hãy đề xuất một tỷ lệ cho ăn (feed_rate_pct) DỰA TRÊN learning_rate ở trên.
2. Tỷ lệ bạn đề xuất PHẢI nằm trong khoảng từ 0.9×learning_rate đến 1.1×learning_rate,
   và luôn nằm trong khoảng an toàn tổng thể khoảng 0.8×baseline đến 1.2×baseline.
   - Không được nhỏ hơn 0.1% (trừ trường hợp nhiệt độ quá thấp thì có thể về gần 0).
   - Không được lớn hơn 3.0%.
3. Viết thêm một đoạn khuyến nghị (recommendation) bằng tiếng Việt dài khoảng 3–4 câu:
   - Giải thích vì sao tỷ lệ đề xuất là phù hợp với nhiệt độ, thể trạng, chất lượng nước và lịch sử ăn gần đây.
   - Nhấn mạnh lợi ích của việc chia khẩu phần thành ba bữa nhỏ.
   - Gợi ý người nuôi nên theo dõi hành vi ăn, màu nước và điều chỉnh tăng/giảm nhẹ (khoảng 5–10%) nếu cần.
   - Nếu FeedingInsight gần đây cho thấy ăn quá nhiều nhưng không tăng trưởng, hãy khuyên kiểm tra nước và hệ lọc.

KẾT QUẢ TRẢ VỀ PHẢI LÀ JSON ĐÚNG CẤU TRÚC:
{
  \"feed_rate_pct\": number,
  \"recommendation\": \"...\"
}

- KHÔNG thêm trường nào khác.
- KHÔNG viết thêm bất kỳ ký tự nào ngoài JSON.
";

$payload = [
    "contents" => [
        ["role" => "user", "parts" => [["text" => $prompt]]]
    ],
    "generationConfig" => [
        "temperature"        => 0.0,
        "top_p"              => 1,
        "top_k"              => 1,
        "response_mime_type" => "application/json"
    ]
];

$ch = curl_init("https://generativelanguage.googleapis.com/v1beta/models/$model:generateContent?key=$apiKey");
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_POST           => true,
    CURLOPT_HTTPHEADER     => ["Content-Type: application/json"],
    CURLOPT_POSTFIELDS     => json_encode($payload, JSON_UNESCAPED_UNICODE),
    CURLOPT_TIMEOUT        => 25
]);

$res  = curl_exec($ch);
$err  = curl_error($ch);
$code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

// ---- Xử lý lỗi HTTP / CURL ----
if ($err || $code >= 400) {
    $fallback = build_fallback_output(
        $body_state,
        $water_quality,
        $objective,
        $fish_count,
        $avg_weight,
        $groups,
        $water_temp,
        $total_weight,
        $baseline_rate,
        $baseline_daily_g
    );
    file_put_contents($cacheFile, json_encode($fallback, JSON_UNESCAPED_UNICODE));
    echo json_encode($fallback, JSON_UNESCAPED_UNICODE);
    exit;
}

// ---- Parse JSON từ AI ----
$data = json_decode($res, true);
$text = $data['candidates'][0]['content']['parts'][0]['text'] ?? "";
$ai   = json_decode($text, true);

// Nếu JSON AI lỗi → dùng fallback nội bộ
if (!is_array($ai) || !isset($ai['feed_rate_pct'])) {
    $fallback = build_fallback_output(
        $body_state,
        $water_quality,
        $objective,
        $fish_count,
        $avg_weight,
        $groups,
        $water_temp,
        $total_weight,
        $baseline_rate,
        $baseline_daily_g
    );
    file_put_contents($cacheFile, json_encode($fallback, JSON_UNESCAPED_UNICODE));
    echo json_encode($fallback, JSON_UNESCAPED_UNICODE);
    exit;
}

// ===============================================================
// 9. HẬU XỬ LÝ: CLAMP TỶ LỆ AI THEO baseline & learning_rate
// ===============================================================
$ai_rate_raw = floatval($ai['feed_rate_pct']);
if (!is_finite($ai_rate_raw) || $ai_rate_raw < 0 || $ai_rate_raw > 5) {
    // Giá trị bất thường → fallback
    $fallback = build_fallback_output(
        $body_state,
        $water_quality,
        $objective,
        $fish_count,
        $avg_weight,
        $groups,
        $water_temp,
        $total_weight,
        $baseline_rate,
        $baseline_daily_g
    );
    file_put_contents($cacheFile, json_encode($fallback, JSON_UNESCAPED_UNICODE));
    echo json_encode($fallback, JSON_UNESCAPED_UNICODE);
    exit;
}

// Khoảng tổng thể quanh baseline
$minAroundBaseline = $baseline_rate > 0 ? $baseline_rate * 0.8 : 0.0;
$maxAroundBaseline = $baseline_rate > 0 ? $baseline_rate * 1.2 : 0.0;
$minAroundBaseline = max(0.0, $minAroundBaseline);
$maxAroundBaseline = min(3.0, $maxAroundBaseline ?: 3.0);

// Khoảng quanh learning_rate
$minAroundLearning = $learning_rate > 0 ? $learning_rate * 0.9 : 0.0;
$maxAroundLearning = $learning_rate > 0 ? $learning_rate * 1.1 : 0.0;
$minAroundLearning = max(0.0, $minAroundLearning);
$maxAroundLearning = min(3.0, $maxAroundLearning ?: 3.0);

// Khoảng cuối cùng là giao 2 khoảng trên, vẫn trong [0,3]
$minFinal = max(0.0, $minAroundBaseline, $minAroundLearning);
$maxFinal = min(3.0, $maxAroundBaseline, $maxAroundLearning);

if ($maxFinal < $minFinal) {
    // Trường hợp hiếm khi baseline rất nhỏ → fallback về baseline
    $minFinal = 0.0;
    $maxFinal = min(3.0, max($baseline_rate, $learning_rate));
}

$final_rate = clamp($ai_rate_raw, $minFinal, $maxFinal);
$final_rate = round($final_rate, 2);

$final_total_g = $total_weight * ($final_rate / 100.0) * 1000.0;
$final_daily_g = round($final_total_g, 2);
$recommendation = trim($ai["recommendation"] ?? "");

// Chuẩn bị insight meta cho client
$insightMeta = null;
if ($insight) {
    // format dd/mm/yyyy cho UI
    $fromDisplay = $insight['FromDate'];
    $toDisplay   = $insight['ToDate'];

    if (!empty($fromDisplay)) {
        $dt = DateTime::createFromFormat('Y-m-d', $fromDisplay);
        if ($dt) $fromDisplay = $dt->format('d/m/Y');
    }
    if (!empty($toDisplay)) {
        $dt = DateTime::createFromFormat('Y-m-d', $toDisplay);
        if ($dt) $toDisplay = $dt->format('d/m/Y');
    }

    $insightMeta = [
        "InsightID"         => (int)$insight['InsightID'],
        "FromDate"          => $fromDisplay,
        "ToDate"            => $toDisplay,
        "Days"              => (int)$insight['Days'],
        "Samples"           => (int)$insight['Samples'],
        "AvgRatio"          => isset($insight['AvgRatio']) ? (float)$insight['AvgRatio'] : null,
        "GrowthPct"         => $insight['GrowthPct'] !== null ? (float)$insight['GrowthPct'] : null,
        "SuggestedDeltaPct" => $learning_delta_pct,
        "WarningLevel"      => $insight['WarningLevel'],
        "WarningCode"       => $insight['WarningCode'],
        "AdviceText"        => $insight['AdviceText'] ?? null,
    ];
}

// Nếu có clamp mạnh → báo warning; NOTE: không dùng warning cho điều chỉnh nhẹ từ lịch sử
$ai_warning    = null;
$learning_note = null;

if (abs($final_rate - $ai_rate_raw) >= 0.05) {
    $ai_warning = "Tỷ lệ AI đề xuất đã được giới hạn trong khoảng an toàn quanh mức tham chiếu (baseline {$baseline_rate_rounded}% và learning_rate {$learning_rate_rounded}%).";
}

// điều chỉnh nhẹ từ FeedingInsight chỉ là note, không phải warning
if ($learning_delta_pct != 0.0) {
    $learning_note = "Đã áp dụng điều chỉnh nhẹ theo hành vi ăn 7 ngày gần đây (FeedingInsight: {$learning_delta_pct}%).";
}

// ===============================================================
// 10. Output chuẩn AI (Hybrid + Learning)
// ===============================================================
$output = [
    "success"                => true,
    "mode"                   => "ai",
    "cached"                 => false,
    "provider"               => "gemini",
    "model"                  => $model,
    "fish_count"             => $fish_count,
    "avg_weight"             => $avg_weight,
    "groups"                 => $groups,
    "body_state"             => $body_state,
    "water_quality"          => $water_quality,

    "feed_rate_pct"          => $final_rate,
    "daily_feed_g"           => $final_daily_g,
    "split"                  => $default_split,

    "baseline_rate_pct"      => $baseline_rate,
    "baseline_daily_feed_g"  => $baseline_daily_g,
    "learning_delta_pct"     => $learning_delta_pct,
    "learning_rate_pct"      => $learning_rate,
    "learning_daily_feed_g"  => $learning_daily_g,
    "learning_source"        => $learning_source,

    "insight"                => $insightMeta,
    "recommendation"         => $recommendation
];

if ($ai_warning !== null) {
    $output["ai_warning"] = $ai_warning;
}
if ($learning_note !== null) {
    $output["learning_note"] = $learning_note;
}

// Lưu cache cho lần sau
file_put_contents($cacheFile, json_encode($output, JSON_UNESCAPED_UNICODE));

echo json_encode($output, JSON_UNESCAPED_UNICODE);
?>
