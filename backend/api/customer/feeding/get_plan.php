<?php
header('Content-Type: application/json; charset=utf-8');
if (session_status() === PHP_SESSION_NONE) session_start();
require_once '../../../../includes/db.php';

if (empty($_GET['plan_id'])) { echo json_encode(['success'=>false,'error'=>'plan_id required']); exit; }
$pid = intval($_GET['plan_id']);

$p = $conn->query("SELECT * FROM FeedingPlan WHERE PlanID=$pid")->fetch_assoc();
if (!$p) { echo json_encode(['success'=>false,'error'=>'Plan not found']); exit; }
$e = $conn->query("SELECT * FROM FeedingEvent WHERE PlanID=$pid ORDER BY FeedIndex")->fetch_all(MYSQLI_ASSOC);

echo json_encode(['success'=>true,'plan'=>$p,'events'=>$e]);
