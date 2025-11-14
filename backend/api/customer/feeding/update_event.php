<?php
header('Content-Type: application/json; charset=utf-8');
if (session_status() === PHP_SESSION_NONE) session_start();
require_once '../../../../includes/db.php';

$input = json_decode(file_get_contents("php://input"), true);
if (!$input) { echo json_encode(['success'=>false,'error'=>'Invalid JSON']); exit; }

$id = intval($input['event_id']);
$given = floatval($input['amount_given']);
$note = $input['observation'] ?? null;

$stmt = $conn->prepare("UPDATE FeedingEvent 
  SET AmountGiven=?, ExecutedAt=NOW(), Observation=? WHERE EventID=?");
$stmt->bind_param("dsi",$given,$note,$id);
$stmt->execute();

echo json_encode(['success'=>true]);
