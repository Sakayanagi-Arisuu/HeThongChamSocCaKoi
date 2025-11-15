<?php
header('Content-Type: application/json; charset=utf-8');

if (session_status() === PHP_SESSION_NONE) session_start();
require_once '../../../../includes/db.php';

function bail($msg) {
    echo json_encode(['success'=>false,'error'=>$msg], JSON_UNESCAPED_UNICODE);
    exit;
}

// =============================
// Parse JSON
// =============================
$input = json_decode(file_get_contents("php://input"), true);
if (!$input) bail("Invalid JSON");

$eventId = intval($input['event_id'] ?? 0);
$given   = floatval($input['amount_given'] ?? 0);
$note    = $input['observation'] ?? null;
// JS đang gửi leftover_flag
$leftoverFlag = isset($input['leftover_flag']) ? intval($input['leftover_flag']) : 0;

if ($eventId <= 0) bail("event_id invalid");

// =============================
// 1. Lấy PondID + PlanID + ngày ăn từ Event
// =============================
$q = $conn->prepare("
    SELECT fe.PlanID, fp.PondID, DATE(fe.ScheduledAt) AS FeedDate
    FROM FeedingEvent fe
    JOIN FeedingPlan fp ON fe.PlanID = fp.PlanID
    WHERE fe.EventID = ?
");
$q->bind_param("i", $eventId);
$q->execute();
$info = $q->get_result()->fetch_assoc();

if (!$info) bail("Event không tồn tại");

$pondId   = intval($info['PondID']);
$planId   = intval($info['PlanID']);
$feedDate = $info['FeedDate']; // 'YYYY-MM-DD'

// =============================
// 2. Tự snapshot nhiệt độ nước gần nhất
// =============================
$waterTemp = null;
$q2 = $conn->prepare("
    SELECT Temperature 
    FROM WaterParameter
    WHERE PondID = ?
    ORDER BY RecordedAt DESC
    LIMIT 1
");
$q2->bind_param("i", $pondId);
$q2->execute();
$tmp = $q2->get_result()->fetch_assoc();
if ($tmp) $waterTemp = $tmp['Temperature'];

// =============================
// 3. Update FeedingEvent
// =============================
$stmt = $conn->prepare("
    UPDATE FeedingEvent
    SET AmountGiven       = ?,
        ExecutedAt        = NOW(),
        Observation       = ?,
        WaterTempSnapshot = ?,
        LeftoverFlag      = ?,
        AutoFeedFlag      = 0,
        AIAdjusted        = 0
    WHERE EventID = ?
");
$stmt->bind_param("dsdii", $given, $note, $waterTemp, $leftoverFlag, $eventId);
$stmt->execute();

// =============================
// 4. Check đủ số cữ ăn trong NGÀY CỦA PLAN?
// =============================
$q3 = $conn->prepare("
    SELECT 
        COUNT(*) AS total,
        SUM(CASE WHEN AmountGiven IS NOT NULL THEN 1 ELSE 0 END) AS done
    FROM FeedingEvent
    WHERE PlanID = ?
      AND DATE(ScheduledAt) = ?
");
$q3->bind_param("is", $planId, $feedDate);
$q3->execute();
$cnt = $q3->get_result()->fetch_assoc();

$done  = intval($cnt['done']  ?? 0);
$total = intval($cnt['total'] ?? 0);

$allDone = ($total > 0 && $done >= $total);

// =============================
// 5. Nếu đã hoàn tất cữ trong ngày -> mark plan done + Trigger AI Learning
// =============================
if ($allDone) {
    // Đánh dấu plan đã hoàn tất
    $up = $conn->prepare("UPDATE FeedingPlan SET Status='done' WHERE PlanID=?");
    $up->bind_param("i", $planId);
    $up->execute();

    // Gọi AI learn (non-blocking)
    $secretKey = "@Learn01060501"; // trùng với ai_learn.php
    $url = "http://localhost:8080/HeThongChamSocCaKoi/backend/api/customer/feeding/ai_learn.php"
         . "?pond_id={$pondId}&cron_key={$secretKey}";
    @file_get_contents($url);
}

// Trả thêm all_done để frontend tự đóng popup
echo json_encode([
    'success'  => true,
    'all_done' => $allDone
], JSON_UNESCAPED_UNICODE);
