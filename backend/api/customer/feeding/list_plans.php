<?php
header('Content-Type: application/json; charset=utf-8');
if (session_status() === PHP_SESSION_NONE) session_start();
require_once '../../../../includes/db.php';

if (empty($_SESSION['username'])) { echo json_encode(['success'=>false,'error'=>'Unauthorized']); exit; }
$u = $_SESSION['username'];
$q = $conn->prepare("SELECT UserID FROM Users WHERE Username=?");
$q->bind_param("s",$u);
$q->execute();
$uid = ($q->get_result()->fetch_assoc()['UserID'] ?? null);
if (!$uid) { echo json_encode(['success'=>false,'error'=>'Unauthorized']); exit; }

$sql = "SELECT fp.PlanID, fp.Objective, fp.DailyFeedGrams, fp.Status, p.PondName
        FROM FeedingPlan fp
        JOIN Pond p ON fp.PondID=p.PondID
        WHERE p.UserID=?
        ORDER BY fp.CreatedAt DESC";
$stmt = $conn->prepare($sql);
$stmt->bind_param("i",$uid);
$stmt->execute();
$rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
echo json_encode(['success'=>true,'items'=>$rows]);
