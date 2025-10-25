<?php
include('../../../config/db.php');

$id = intval($_GET['FishID'] ?? 0);

$stmt = $conn->prepare("DELETE FROM KoiFish WHERE FishID=?");
$stmt->bind_param('i', $id);
$success = $stmt->execute();

echo json_encode(["success" => $success, "err" => $stmt->error]);
