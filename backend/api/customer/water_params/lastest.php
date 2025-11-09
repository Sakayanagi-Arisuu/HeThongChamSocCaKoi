<?php
require_once __DIR__ . '/../../../../common/db.php'; // đổi đường dẫn phù hợp

header('Content-Type: application/json; charset=utf-8');

$pondId = isset($_GET['pond_id']) ? (int)$_GET['pond_id'] : 0;
if ($pondId <= 0) { echo json_encode(['success'=>false,'error'=>'pond_id required']); exit; }

$sql = "SELECT ParameterID, PondID, RecordedAt, Salt
        FROM WaterParameter
        WHERE PondID = ?
        ORDER BY RecordedAt DESC
        LIMIT 1";

$stmt = $pdo->prepare($sql);
$stmt->execute([$pondId]);
$row = $stmt->fetch(PDO::FETCH_ASSOC);

echo json_encode([
  'success' => true,
  'item' => $row ?: null
]);
