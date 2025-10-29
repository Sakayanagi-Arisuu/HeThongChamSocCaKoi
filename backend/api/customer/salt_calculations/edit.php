<?php
// backend/api/customer/salt_calculations/edit.php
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
  if (!isset($_SESSION['username'])) json_fail('Chưa đăng nhập!', 401);
  if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_fail('Phương thức không hợp lệ', 405);

  // user
  $st = $conn->prepare("SELECT UserID FROM Users WHERE Username=?");
  $st->bind_param("s", $_SESSION['username']);
  $st->execute();
  $u = $st->get_result()->fetch_assoc();
  if (!$u) json_fail('Không tìm thấy user', 404);
  $user_id = (int)$u['UserID'];

  // input
  $SaltID        = (int)($_POST['SaltID'] ?? 0);
  $PondID        = (int)($_POST['PondID'] ?? 0);
  $SaltRequired  = ($_POST['SaltRequired'] ?? '') === '' ? null : (float)$_POST['SaltRequired'];
  $Note          = $_POST['Note'] ?? null;

  if ($SaltID <= 0) json_fail('Thiếu SaltID');

  // quyền sở hữu bản ghi hiện tại
  $q = "SELECT 1
        FROM SaltCalculation SC
        JOIN Pond P ON SC.PondID = P.PondID
        WHERE SC.SaltID=? AND P.UserID=?";
  $st = $conn->prepare($q);
  $st->bind_param("ii", $SaltID, $user_id);
  $st->execute();
  if (!$st->get_result()->fetch_assoc()) json_fail('Không có quyền sửa bản ghi này', 403);

  // nếu đổi PondID, kiểm tra hồ mới
  if ($PondID > 0) {
    $chk = $conn->prepare("SELECT PondID FROM Pond WHERE PondID=? AND UserID=?");
    $chk->bind_param("ii", $PondID, $user_id);
    $chk->execute();
    if (!$chk->get_result()->fetch_assoc()) json_fail('Hồ mới không thuộc tài khoản của bạn', 403);
  }

  $sql = "UPDATE SaltCalculation
          SET PondID = ?, SaltRequired = ?, Note = ?
          WHERE SaltID = ?";
  $st = $conn->prepare($sql);
  $st->bind_param("idsi", $PondID, $SaltRequired, $Note, $SaltID);
  $st->execute();

  echo json_encode(['success' => true], JSON_UNESCAPED_UNICODE);

} catch (Throwable $e) {
  json_fail('Lỗi hệ thống: ' . $e->getMessage(), 500);
}
