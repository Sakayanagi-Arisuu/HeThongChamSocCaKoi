<?php
// backend/api/admin/users_management/add.php
error_reporting(E_ALL);
ini_set('display_errors', '0');

require_once '../../../../includes/db.php';
header('Content-Type: application/json; charset=utf-8');
session_start();
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

function json_fail($msg, $code = 400) {
  http_response_code($code);
  echo json_encode(['success'=>false,'error'=>$msg], JSON_UNESCAPED_UNICODE);
  exit;
}
function ensure_admin($conn) {
  if (!isset($_SESSION['username'])) json_fail('Unauthorized', 401);
  $st = $conn->prepare("SELECT UserID, Role FROM Users WHERE Username=?");
  $st->bind_param("s", $_SESSION['username']);
  $st->execute();
  $me = $st->get_result()->fetch_assoc();
  if (!$me || $me['Role'] !== 'Admin') json_fail('Forbidden', 403);
  return (int)$me['UserID'];
}

try {
  ensure_admin($conn);
  if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_fail('Phương thức không hợp lệ', 405);

  $FullName  = trim($_POST['FullName'] ?? '');
  $Email     = trim($_POST['Email'] ?? '');
  $Username  = trim($_POST['Username'] ?? '');
  $Password  = $_POST['Password'] ?? ''; // có thể rỗng -> tạo ngẫu nhiên
  $Phone     = trim($_POST['Phone'] ?? '');
  $Address   = trim($_POST['Address'] ?? '');
  $Role      = $_POST['Role'] ?? 'Customer';
  $Provider  = $_POST['AuthProvider'] ?? 'local';
  $ProviderID= trim($_POST['ProviderID'] ?? '');
  $AvatarURL = trim($_POST['AvatarURL'] ?? '');

  if ($Email === '' || $Username === '') json_fail('Email và Username là bắt buộc');
  if (!in_array($Role, ['Admin','Shop','Customer'])) json_fail('Role không hợp lệ');
  if (!in_array($Provider, ['local','google','facebook','github'])) json_fail('AuthProvider không hợp lệ');

  // Unique
  $st = $conn->prepare("SELECT 1 FROM Users WHERE Email=? OR Username=? LIMIT 1");
  $st->bind_param("ss", $Email, $Username);
  $st->execute();
  if ($st->get_result()->fetch_assoc()) json_fail('Email hoặc Username đã tồn tại');

  // password
  if ($Provider === 'local') {
    if ($Password === '') {
      // tạo pass ngẫu nhiên 10 ký tự (A-Za-z0-9)
      $Password = bin2hex(random_bytes(6));
    }
    $PasswordHash = password_hash($Password, PASSWORD_BCRYPT);
  } else {
    $PasswordHash = null; // đăng nhập qua provider ngoài
  }

  $sql = "INSERT INTO Users
          (FullName, Email, PasswordHash, Username, Phone, Address, Role, AuthProvider, ProviderID, AvatarURL)
          VALUES (?,?,?,?,?,?,?,?,?,?)";
  $st = $conn->prepare($sql);
  $st->bind_param("ssssssssss",
    $FullName, $Email, $PasswordHash, $Username, $Phone, $Address, $Role, $Provider, $ProviderID, $AvatarURL
  );
  $st->execute();

  echo json_encode(['success'=>true,
    'note' => ($Provider==='local' ? 'Password đã được hash. Nếu bạn không cung cấp, mật khẩu ngẫu nhiên đã được tạo.' : 'Tài khoản provider ngoài, không có PasswordHash')
  ], JSON_UNESCAPED_UNICODE);

} catch (Throwable $e) {
  json_fail('Lỗi hệ thống: '.$e->getMessage(), 500);
}
