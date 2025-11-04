<?php
// Trả JSON sạch, không lẫn HTML
error_reporting(E_ALL);
ini_set('display_errors', '0');

require_once '../../../../includes/db.php';
header('Content-Type: application/json; charset=utf-8');
session_start();
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

function json_fail($msg, $code = 400) {
  http_response_code($code);
  echo json_encode(['success' => false, 'error' => $msg], JSON_UNESCAPED_UNICODE);
  exit;
}

try {
  if (!isset($_SESSION['username'])) json_fail('Unauthorized', 401);

  $username = $_SESSION['username'];
  $st = $conn->prepare("SELECT UserID FROM Users WHERE Username=?");
  $st->bind_param("s", $username);
  $st->execute();
  $user = $st->get_result()->fetch_assoc();
  if (!$user) json_fail('Không tìm thấy user', 404);
  $user_id = (int)$user['UserID'];

  // Lấy danh sách cá thuộc các hồ của user + tên hồ
  $sql = "SELECT 
            KF.FishID,
            KF.PondID,
            P.PondName,
            KF.Name,
            KF.Age,
            KF.Length,
            KF.Weight,
            KF.Color,
            KF.HealthStatus,
            KF.Sex,
            KF.Variety,
            DATE_FORMAT(KF.PondSince, '%d/%m/%Y') AS PondSince,
            KF.Breeder,
            KF.PurchasePrice,
            KF.Remarks,
            KF.ImageURL
          FROM KoiFish KF
          JOIN Pond P ON KF.PondID = P.PondID
          WHERE P.UserID = ?
          ORDER BY KF.FishID DESC";
  $st = $conn->prepare($sql);
  $st->bind_param("i", $user_id);
  $st->execute();
  $res = $st->get_result();

  $data = [];
  while ($row = $res->fetch_assoc()) {
    // ép kiểu hợp lý để JSON chuẩn hơn
    $row['Age']           = isset($row['Age']) ? (int)$row['Age'] : null;
    $row['Length']        = isset($row['Length']) ? (float)$row['Length'] : null;
    $row['Weight']        = isset($row['Weight']) ? (float)$row['Weight'] : null;
    $row['PurchasePrice'] = isset($row['PurchasePrice']) ? (float)$row['PurchasePrice'] : null;
    $data[] = $row;
  }

  echo json_encode(['success' => true, 'kois' => $data], JSON_UNESCAPED_UNICODE);

} catch (Throwable $e) {
  json_fail('Lỗi hệ thống: ' . $e->getMessage(), 500);
}
?>
