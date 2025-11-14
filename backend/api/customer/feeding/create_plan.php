<?php
header('Content-Type: application/json; charset=utf-8');
if (session_status() === PHP_SESSION_NONE) session_start();
require_once '../../../../includes/db.php';

$input = json_decode(file_get_contents("php://input"), true);
if (!$input) { echo json_encode(['success'=>false,'error'=>'Invalid JSON']); exit; }

$pond_id = intval($input['pond_id']);
if (!$pond_id) { echo json_encode(['success'=>false,'error'=>'pond_id required']); exit; }

$f = $input;
$objective = $f['objective'] ?? 'growth';
$q = $conn->prepare("INSERT INTO FeedingPlan 
  (PondID,Objective,FeedRatePct,DailyFeedGrams,FishCount,AvgWeight,ProteinPct,WaterTemp,Note,Source)
  VALUES (?,?,?,?,?,?,?,?,?,?)");
$source = $f['mode'] ?? 'ai';
$q->bind_param("isddiddsss",
  $pond_id, $objective, $f['feed_rate_pct'], $f['daily_feed_g'],
  $f['fish_count'], $f['avg_weight'], $f['protein_pct'], $f['water_temp'], $f['recommendation'], $source
);
$q->execute();
$planId = $conn->insert_id;

// Chia 3 cữ (08h, 13h, 17h)
$split = $f['split'] ?? [0.4,0.3,0.3];
$times = ['08:00','13:00','17:00'];
for ($i=0;$i<count($split);$i++) {
  $amt = $f['daily_feed_g'] * $split[$i];
  $time = date("Y-m-d ").$times[$i];
  $st = $conn->prepare("INSERT INTO FeedingEvent (PlanID,FeedIndex,ScheduledAt,AmountExpected) VALUES (?,?,?,?)");
  $idx = $i+1;
  $st->bind_param("iisd", $planId, $idx, $time, $amt);
  $st->execute();
}

echo json_encode(['success'=>true,'plan_id'=>$planId]);
