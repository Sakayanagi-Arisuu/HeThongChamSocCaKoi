<?php
header('Content-Type: application/json; charset=utf-8');
if (session_status() === PHP_SESSION_NONE) session_start();
require_once '../../../../includes/db.php';

function bail($msg, $code = 400) {
    http_response_code($code);
    echo json_encode(['success'=>false,'error'=>$msg], JSON_UNESCAPED_UNICODE);
    exit;
}

$input = json_decode(file_get_contents("php://input"), true);
if (!$input) bail('Invalid JSON');

$pond_id = intval($input['pond_id'] ?? 0);
if ($pond_id <= 0) bail('pond_id required');

// ---------- Auth ----------
if (empty($_SESSION['username'])) bail('Unauthorized', 401);
$u = $_SESSION['username'];

$st = $conn->prepare("SELECT UserID FROM Users WHERE Username=?");
$st->bind_param("s", $u);
$st->execute();
$uid = $st->get_result()->fetch_assoc()['UserID'] ?? null;
if (!$uid) bail('Unauthorized', 401);

// kiểm tra hồ có thuộc user không
$chk = $conn->prepare("SELECT PondID FROM Pond WHERE PondID=? AND UserID=?");
$chk->bind_param("ii", $pond_id, $uid);
$chk->execute();
if (!$chk->get_result()->fetch_assoc()) bail('Forbidden', 403);

// ---------- Chuẩn bị dữ liệu ----------
$f         = $input;
$objective = $f['objective'] ?? 'growth';
$mode      = $f['mode'] ?? 'ai';
$source    = ($mode === 'manual') ? 'manual' : 'ai';

// Ghi chú: gộp note của user + recommendation của AI
$userNote = trim($f['note'] ?? '');
$aiRec    = trim($f['recommendation'] ?? '');

if ($userNote && $aiRec) {
    $note = $userNote . "\n\n---\nGợi ý AI:\n" . $aiRec;
} else {
    $note = $userNote ?: $aiRec;
}

// FeedType (để sẵn, frontend chưa gửi thì vẫn default 'floating')
$feedType = 'floating';
if (!empty($f['feed_type']) && in_array($f['feed_type'], ['floating','sinking','mixed'], true)) {
    $feedType = $f['feed_type'];
}

// Ép kiểu an toàn
$feedRatePct = floatval($f['feed_rate_pct'] ?? 0);
$dailyFeed   = floatval($f['daily_feed_g']   ?? 0);
$fishCount   = intval($f['fish_count']       ?? 0);
$avgWeight   = floatval($f['avg_weight']     ?? 0);
$proteinPct  = isset($f['protein_pct']) ? floatval($f['protein_pct']) : null;
$waterTemp   = isset($f['water_temp'])  ? floatval($f['water_temp'])  : null;

if ($feedRatePct <= 0 || $dailyFeed <= 0 || $fishCount <= 0 || $avgWeight <= 0) {
    bail('Dữ liệu kế hoạch không hợp lệ, vui lòng tính lại.', 400);
}

// ---------- INSERT FeedingPlan ----------
$q = $conn->prepare("
    INSERT INTO FeedingPlan 
    (PondID, Objective, FeedRatePct, DailyFeedGrams, FishCount, AvgWeight,
     ProteinPct, WaterTemp, FeedType, Note, Source)
    VALUES (?,?,?,?,?,?,?,?,?,?,?)
");

$q->bind_param(
    "isddidddsss",
    $pond_id,
    $objective,
    $feedRatePct,
    $dailyFeed,
    $fishCount,
    $avgWeight,
    $proteinPct,
    $waterTemp,
    $feedType,
    $note,
    $source
);

if (!$q->execute()) {
    bail('Database insert failed: '.$q->error, 500);
}

$planId = $conn->insert_id;

// ---------- Tạo các FeedingEvent trong ngày ----------
$split = $f['split'] ?? [0.4, 0.3, 0.3];
$times = ['08:00','13:00','17:00'];

$st = $conn->prepare("
    INSERT INTO FeedingEvent (PlanID, FeedIndex, ScheduledAt, AmountExpected)
    VALUES (?, ?, ?, ?)
");

foreach ($split as $i => $pct) {
    $pct = floatval($pct);
    if ($pct <= 0) continue;

    $amt  = round($dailyFeed * $pct, 2);
    $idx  = $i + 1;
    $time = date("Y-m-d ") . ($times[$i] ?? '08:00');

    $st->bind_param("iisd", $planId, $idx, $time, $amt);
    $st->execute();
}

echo json_encode(['success'=>true,'plan_id'=>$planId], JSON_UNESCAPED_UNICODE);
