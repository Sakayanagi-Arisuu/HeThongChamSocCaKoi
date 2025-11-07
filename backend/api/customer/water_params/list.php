<?php
error_reporting(E_ALL);
ini_set('display_errors', '0');
require_once '../../../../includes/db.php';
header('Content-Type: application/json; charset=utf-8');
session_start();
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

function fail($m, $c = 400) {
  http_response_code($c);
  echo json_encode(['error' => $m], JSON_UNESCAPED_UNICODE);
  exit;
}

try {
  if (!isset($_SESSION['username'])) fail('Chưa đăng nhập', 401);

  $u = $_SESSION['username'];
  $st = $conn->prepare("SELECT UserID FROM Users WHERE Username=?");
  $st->bind_param("s", $u);
  $st->execute();
  $user = $st->get_result()->fetch_assoc();
  if (!$user) fail('Không tìm thấy tài khoản', 404);
  $uid = (int)$user['UserID'];

  // Lấy toàn bộ thông số nước + tên hồ
  $sql = "SELECT WP.*, P.PondName
          FROM WaterParameter WP
          JOIN Pond P ON WP.PondID = P.PondID
          WHERE P.UserID = ?
          ORDER BY WP.RecordedAt DESC, WP.ParameterID DESC";
  $st = $conn->prepare($sql);
  $st->bind_param("i", $uid);
  $st->execute();

  $rs = $st->get_result();
  $data = [];
  while ($r = $rs->fetch_assoc()) {
    // Đảm bảo tất cả cột có giá trị null vẫn trả về trong JSON
    foreach ([
      'Nitrite','Phosphate','Hardness','Salt','Oxygen',
      'CO2','CH','GH','Note'
    ] as $field) {
      if (!isset($r[$field])) $r[$field] = null;
    }
    $data[] = $r;
  }

  if (empty($data)) {
    echo json_encode(['error' => 'Chưa có dữ liệu thông số nước'], JSON_UNESCAPED_UNICODE);
  } else {
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
  }

} catch (Throwable $e) {
  fail('Lỗi hệ thống: ' . $e->getMessage(), 500);
}
