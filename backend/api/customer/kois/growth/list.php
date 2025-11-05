<?php
require_once '../../../../../includes/db.php';
header('Content-Type: application/json; charset=utf-8');
$fish_id = intval($_GET['id'] ?? 0);
$res = $conn->query("SELECT GrowthID, MeasuredAt, Length, Weight, Note
                     FROM KoiGrowthHistory WHERE FishID = $fish_id
                     ORDER BY MeasuredAt DESC");
echo json_encode(['success' => true, 'data' => $res->fetch_all(MYSQLI_ASSOC)]);
