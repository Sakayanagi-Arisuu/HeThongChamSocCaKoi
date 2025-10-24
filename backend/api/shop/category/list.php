<?php
require_once '../../config/db.php';

$sql = "SELECT * FROM Category ORDER BY CategoryID DESC";
$result = $conn->query($sql);

$categories = [];
while ($row = $result->fetch_assoc()) {
    $categories[] = $row;
}

echo json_encode($categories);
