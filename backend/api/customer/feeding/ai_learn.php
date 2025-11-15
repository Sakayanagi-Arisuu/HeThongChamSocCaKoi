<?php
// FILE: backend/api/customer/feeding/ai_learn.php
// Nhiệm vụ: Đọc FeedingEvent 7 ngày gần nhất, học pattern ăn,
//           cập nhật bảng FeedingInsight để FeedingAdvisor dùng lại.

header('Content-Type: application/json; charset=utf-8');
require_once '../../../../includes/db.php';

function bail($msg, $code = 400) {
    http_response_code($code);
    echo json_encode(['success' => false, 'error' => $msg], JSON_UNESCAPED_UNICODE);
    exit;
}

function clamp($v, $min, $max) { return max($min, min($max, $v)); }

// =====================================================
// 1. MODE: WEB vs CRON (secret key) / CLI
// =====================================================
$isCli   = (php_sapi_name() === 'cli');
$cronKey = $_GET['cron_key'] ?? null;

// Nếu gọi từ CLI HOẶC từ HTTP có cron_key đúng → cho phép chạy cho tất cả hồ
$EXPECTED_CRON_KEY = '@Learn01060501';  // nhớ đổi sang chuỗi random riêng

$isCronAll = $isCli || ($cronKey && $cronKey === $EXPECTED_CRON_KEY);

$uid = null;

// -------- Auth khi gọi từ web UI (không có cron_key) --------
if (!$isCronAll) {
    if (session_status() === PHP_SESSION_NONE) session_start();
    if (empty($_SESSION['username'])) bail('Unauthorized', 401);

    $st = $conn->prepare("SELECT UserID FROM Users WHERE Username=?");
    $st->bind_param("s", $_SESSION['username']);
    $st->execute();
    $uid = $st->get_result()->fetch_assoc()['UserID'] ?? null;
    if (!$uid) bail('Unauthorized', 401);
}

// Optional: chỉ phân tích 1 hồ (có tác dụng cho cả web & cron)
$pond_id_filter = isset($_GET['pond_id']) ? intval($_GET['pond_id']) : 0;

// =====================================================
// 2. KHUNG THỜI GIAN 7 NGÀY GẦN NHẤT
// =====================================================
$to   = new DateTime();               // hôm nay
$from = (clone $to)->modify("-7 days");

$fromStr = $from->format("Y-m-d") . " 00:00:00";

// =====================================================
// 3. LẤY FEEDING EVENT GỘP THEO NGÀY / HỒ
// =====================================================
//
// - Nếu gọi từ web: chỉ lấy hồ thuộc user hiện tại
// - Nếu gọi từ cron/CLI: lấy tất cả hồ (hoặc 1 hồ nếu có pond_id_filter)
//
$sql = "
SELECT
  fp.PondID,
  DATE(fe.ScheduledAt) AS d,
  SUM(fe.AmountExpected) AS exp_sum,
  SUM(COALESCE(fe.AmountGiven, 0)) AS given_sum,
  COUNT(*) AS events_count,
  SUM(CASE WHEN fe.AmountGiven IS NULL THEN 1 ELSE 0 END) AS missing_events
FROM FeedingEvent fe
JOIN FeedingPlan fp ON fe.PlanID = fp.PlanID
JOIN Pond p ON fp.PondID = p.PondID
WHERE 1=1
";

$types  = "";
$params = [];

// Filter theo user nếu là web-mode
if (!$isCronAll) {
    $sql    .= " AND p.UserID = ? ";
    $types  .= "i";
    $params[] = $uid;
}

// Filter theo thời gian 7 ngày gần nhất
$sql    .= " AND fe.ScheduledAt >= ? ";
$types  .= "s";
$params[] = $fromStr;

// Filter 1 hồ nếu có pond_id_filter
if ($pond_id_filter > 0) {
    $sql    .= " AND fp.PondID = ? ";
    $types  .= "i";
    $params[] = $pond_id_filter;
}

$sql .= " GROUP BY fp.PondID, DATE(fe.ScheduledAt) ORDER BY fp.PondID, d ";

$stmt = $conn->prepare($sql);
$stmt->bind_param($types, ...$params);
$stmt->execute();
$res = $stmt->get_result();

$byPond = [];
while ($r = $res->fetch_assoc()) {
    $pid = intval($r['PondID']);
    if (!isset($byPond[$pid])) $byPond[$pid] = [];
    $byPond[$pid][] = $r;
}

if (!$byPond) {
    echo json_encode([
        'success' => true,
        'mode'    => $isCronAll ? 'cron' : 'user',
        'message' => 'Không có dữ liệu FeedingEvent trong 7 ngày'
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// =====================================================
// 4. TÍNH GROWTH % (từ KoiGrowthHistory)
// =====================================================
function calc_growth_pct(mysqli $conn, int $pondId): ?float {
    $sql = "
    SELECT 
      k.FishID,
      gh_latest.Weight AS w_latest,
      gh_prev.Weight   AS w_prev
    FROM KoiFish k
    LEFT JOIN KoiGrowthHistory gh_latest
      ON gh_latest.FishID = k.FishID
     AND gh_latest.MeasuredAt = (
          SELECT MAX(x.MeasuredAt) FROM KoiGrowthHistory x WHERE x.FishID = k.FishID
     )
    LEFT JOIN KoiGrowthHistory gh_prev
      ON gh_prev.FishID = k.FishID
     AND gh_prev.MeasuredAt = (
          SELECT MAX(y.MeasuredAt)
          FROM KoiGrowthHistory y
          WHERE y.FishID = k.FishID
            AND y.MeasuredAt < DATE_SUB(gh_latest.MeasuredAt, INTERVAL 30 DAY)
     )
    WHERE k.PondID = ?
    ";

    $st = $conn->prepare($sql);
    $st->bind_param("i", $pondId);
    $st->execute();
    $rs = $st->get_result();

    $sum   = 0;
    $count = 0;

    while ($r = $rs->fetch_assoc()) {
        if ($r['w_latest'] && $r['w_prev'] && $r['w_prev'] > 0) {
            $sum += (($r['w_latest'] - $r['w_prev']) / $r['w_prev']) * 100;
            $count++;
        }
    }

    return $count > 0 ? ($sum / $count) : null;
}

// =====================================================
// 5. XỬ LÝ TỪNG HỒ → GHI FeedingInsight
// =====================================================
$results = [];

foreach ($byPond as $pondId => $rows) {
    $days = count($rows);

    $t_exp   = 0;
    $t_given = 0;

    $over   = 0;
    $under  = 0;
    $stable = 0;

    foreach ($rows as $r) {
        $exp = floatval($r['exp_sum']);
        $giv = floatval($r['given_sum']);

        if ($exp > 0) {
            $ratio = $giv / $exp;
            if ($ratio >= 1.10)      $over++;
            elseif ($ratio <= 0.90) $under++;
            else                    $stable++;
        }

        $t_exp   += $exp;
        $t_given += $giv;
    }

    // Không có expected → bỏ qua hồ này
    if ($t_exp <= 0) continue;

    $avgExp   = $t_exp / $days;
    $avgGiven = $t_given / $days;
    $avgRatio = $t_given / $t_exp;  // tổng Given / tổng Expected

    // -------- Growth % từ KoiGrowthHistory --------
    $growth = calc_growth_pct($conn, $pondId);

    // -------- SuggestedDeltaPct cơ bản từ Ratio --------
    // ratio 0.88 → (0.88 - 1)*100 = -12 (%)
    $delta = ($avgRatio - 1.0) * 100;
    $delta = clamp($delta, -15, 15);

    $warningLevel = "ok";
    $warningCode  = null;

    if ($growth !== null) {
        // Cho ăn nhiều mà tăng trưởng thấp → bớt thêm
        if ($avgRatio > 1.10 && $growth < 2) {
            $delta -= 5;
            $warningLevel = "warning";
            $warningCode  = "overfeed_no_growth";
        }
        // Cho ăn hơi thiếu nhưng cá vẫn lớn tốt
        elseif ($avgRatio < 0.90 && $growth > 8) {
            $delta = max($delta, -5);
            $warningLevel = "info";
            $warningCode  = "underfeed_but_ok_growth";
        }
        else {
            if ($avgRatio >= 0.95 && $avgRatio <= 1.05) {
                $warningCode  = "stable";
                $warningLevel = "ok";
            }
        }
    } else {
        // Không có dữ liệu growth → chỉ cảnh báo xu hướng
        if ($avgRatio > 1.10) {
            $warningLevel = "info";
            $warningCode  = "overfeed_trend";
        } elseif ($avgRatio < 0.90) {
            $warningLevel = "info";
            $warningCode  = "underfeed_trend";
        }
    }

    // Giới hạn cuối cùng ±20% để không bị nhảy số mạnh
    $delta = clamp($delta, -20, 20);

    // -------- AdviceText (text cho user) --------
    $Advice = "Trong $days ngày gần đây, lượng cho ăn thực tế trung bình đạt "
            . round($avgRatio * 100, 1) . "% so với lượng đề xuất. ";

    if ($delta > 2) {
        $Advice .= "AI đề xuất TĂNG nhẹ tỷ lệ cho ăn thêm khoảng " . round($delta, 1) . "%. ";
    } elseif ($delta < -2) {
        $Advice .= "AI đề xuất GIẢM nhẹ tỷ lệ cho ăn khoảng " . abs(round($delta, 1)) . "%. ";
    } else {
        $Advice .= "Lượng cho ăn khá ổn định, không cần điều chỉnh mạnh. ";
    }

    if ($growth !== null) {
        $Advice .= "Tăng trưởng trung bình ước tính " . round($growth, 1) . "%. ";
    }

    if ($warningCode === "overfeed_no_growth") {
        $Advice .= "Lưu ý: Cá được cho ăn nhiều nhưng tăng trưởng thấp — hãy kiểm tra nước và hệ lọc.";
    }

    // -------- Lưu FeedingInsight --------
    $ins = $conn->prepare("
        INSERT INTO FeedingInsight
        (PondID, FromDate, ToDate, Days, Samples,
         AvgExpected, AvgGiven, AvgRatio,
         OverfeedDays, UnderfeedDays, StableDays,
         GrowthPct, SuggestedDeltaPct,
         WarningLevel, WarningCode, AdviceText)
        VALUES (?, ?, ?, ?, ?,
                ?, ?, ?,
                ?, ?, ?,
                ?, ?, ?, ?, ?)
    ");

    $samples = array_sum(array_map(fn($x) => intval($x['events_count']), $rows));

    $fd = $from->format("Y-m-d");
    $td = $to->format("Y-m-d");

    // 16 tham số  → type string: i s s i i d d d i i i d d s s s
    $ins->bind_param(
        "issiidddiiiddsss",
        $pondId, $fd, $td, $days, $samples,
        $avgExp, $avgGiven, $avgRatio,
        $over, $under, $stable,
        $growth, $delta,
        $warningLevel, $warningCode, $Advice
    );
    $ins->execute();

    $results[] = [
        'pond_id'        => $pondId,
        'suggested_delta'=> $delta,
        'growth'         => $growth,
        'avg_ratio'      => $avgRatio,
        'warning_code'   => $warningCode
    ];
}

// =====================================================
// 6. OUTPUT
// =====================================================
echo json_encode([
    'success' => true,
    'mode'    => $isCronAll ? 'cron' : 'user',
    'message' => 'AI learning completed',
    'items'   => $results
], JSON_UNESCAPED_UNICODE);
