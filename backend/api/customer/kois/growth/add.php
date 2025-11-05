<?php
require_once '../../../../../includes/db.php';
header('Content-Type: application/json; charset=utf-8');

$fish_id = intval($_POST['FishID'] ?? 0);
$length  = floatval($_POST['Length'] ?? 0);
$weight  = floatval($_POST['Weight'] ?? 0);
$note    = trim($_POST['Note'] ?? '');

$conn->query("INSERT INTO KoiGrowthHistory (FishID, Length, Weight, Note)
              VALUES ($fish_id, $length, $weight, '$note')");

$conn->query("UPDATE KoiFish SET Length=$length, Weight=$weight WHERE FishID=$fish_id");

echo json_encode(['success' => true]);
