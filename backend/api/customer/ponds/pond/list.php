<?php
include('../../../config/db.php');
$userId = isset($_GET['user'])? intval($_GET['user']): null;
if ($userId) {
    $stmt = $conn->prepare("SELECT * FROM Pond WHERE UserID=?");
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $res = $stmt->get_result();
} else {
    $res = $conn->query("SELECT * FROM Pond");
}
$out = [];
while ($r = $res->fetch_assoc()) $out[] = $r;
echo json_encode($out);