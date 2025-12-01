<?php
error_reporting(E_ALL);
ini_set('display_errors', '0');
require_once '../../../../includes/db.php';
header('Content-Type: application/json; charset=utf-8');
session_start();
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

function fail($m, $c = 400) {
  http_response_code($c);
  echo json_encode(['success' => false, 'error' => $m], JSON_UNESCAPED_UNICODE);
  exit;
}

try {

  // Đăng nhập
  if (!isset($_SESSION['username'])) fail('Chưa đăng nhập', 401);
  $u = $_SESSION['username'];

  $st = $conn->prepare("SELECT UserID FROM Users WHERE Username=? LIMIT 1");
  $st->bind_param("s", $u);
  $st->execute();
  $user = $st->get_result()->fetch_assoc();

  if (!$user) fail('Không tìm thấy tài khoản', 404);
  $uid = (int)$user['UserID'];

  // INPUT
  $content  = isset($_POST['content']) ? trim($_POST['content']) : '';
  $privacy  = isset($_POST['privacy']) ? $_POST['privacy'] : 'public';

  $allowedPriv = ['public','followers','private'];
  if (!in_array($privacy, $allowedPriv, true)) $privacy = 'public';

  // MEDIA?
  $hasFile = isset($_FILES['media']) &&
             is_array($_FILES['media']['name']) &&
             count(array_filter($_FILES['media']['name'])) > 0;

  if ($content === '' && !$hasFile) {
    fail('Hãy nhập nội dung hoặc chọn ít nhất một ảnh/video.');
  }

  // Tạo bài viết
  $sql = "INSERT INTO CommunityPost (UserID, Content, Privacy) VALUES (?, ?, ?)";
  $st = $conn->prepare($sql);
  $st->bind_param("iss", $uid, $content, $privacy);
  $st->execute();
  $postId = $st->insert_id;

  // UPLOAD MEDIA
  if ($hasFile) {

    // Thư mục gốc upload (KHÔNG thêm /frontend/community phía trước)
    $uploadRoot = $_SERVER['DOCUMENT_ROOT'] . "/HeThongChamSocCaKoi/uploads/community/";

    if (!is_dir($uploadRoot)) {
      mkdir($uploadRoot, 0777, true);
    }

    // Cho phép ảnh + video
    $allowedExt = ['jpg','jpeg','png','gif','webp','mp4','mov','avi','mkv','webm'];

    $mediaNames = $_FILES['media']['name'];
    $mediaTmp   = $_FILES['media']['tmp_name'];
    $mediaErr   = $_FILES['media']['error'];

    $sort = 0;
    for ($i = 0; $i < count($mediaNames); $i++) {
      if ($mediaErr[$i] !== UPLOAD_ERR_OK) continue;

      $name = $mediaNames[$i];
      $tmp  = $mediaTmp[$i];

      $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
      if (!in_array($ext, $allowedExt, true)) continue;

      $isVideo = in_array($ext, ['mp4','mov','avi','mkv','webm']);
      $mediaType = $isVideo ? 'video' : 'image';

      $safeName = uniqid("cm_", true) . "." . $ext;
      $dest = $uploadRoot . $safeName;

      if (!move_uploaded_file($tmp, $dest)) continue;

      // ĐƯỜNG DẪN WEB CHUẨN
      $webPath = "/HeThongChamSocCaKoi/uploads/community/" . $safeName;

      $ins = $conn->prepare("
        INSERT INTO CommunityPostMedia (PostID, MediaType, FilePath, SortOrder)
        VALUES (?, ?, ?, ?)
      ");
      $ins->bind_param("issi", $postId, $mediaType, $webPath, $sort);
      $ins->execute();
      $sort++;
    }
  }

  echo json_encode([
    'success' => true,
    'message' => 'Đã đăng bài thành công.',
    'PostID'  => $postId
  ], JSON_UNESCAPED_UNICODE);

} catch (Throwable $e) {
  fail('Lỗi hệ thống: ' . $e->getMessage(), 500);
}
?>
