<?php
include('../../../config/db.php');
$pond = isset($_GET['pond'])? intval($_GET['pond']): null;
if ($pond) {
    $stmt = $conn->prepare("SELECT * FROM KoiFish WHERE PondID=?");
    $stmt->bind_param('i', $pond); $stmt->execute(); $res = $stmt->get_result();
} else $res = $conn->query("SELECT * FROM KoiFish");
$out = []; while ($r=$res->fetch_assoc()) $out[] = $r; echo json_encode($out);