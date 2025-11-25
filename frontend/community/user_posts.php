<?php
require_once '../../includes/check_login.php';
session_start();
if (!isset($_SESSION['username'])) {
  header("Location: /HeThongChamSocCaKoi/frontend/auth/login.php");
  exit;
}
include '../../includes/header.php';
$active_menu = 'community';
include '../../includes/navbar.php';

$username = $_GET['u'] ?? '';
$highlight = $_GET['highlight'] ?? '';
?>
<link rel="stylesheet" href="/HeThongChamSocCaKoi/assets/css/community.css">

<div class="main-content community-wrapper">
  <h2>Bài viết của <span id="user-post-name"><?php echo htmlspecialchars($username); ?></span></h2>
  <button onclick="history.back()" class="btn small-btn">⬅ Quay lại</button>

  <section id="user-post-feed" aria-label="Bài viết người dùng"></section>
</div>

<!-- Gắn biến từ PHP sang JS -->
<script>
  const USERNAME = "<?php echo htmlspecialchars($username); ?>";
  const HIGHLIGHT_ID = "<?php echo htmlspecialchars($highlight); ?>";
</script>

<!-- ⚠️ Phải load community-main.js trước -->
<script src="/HeThongChamSocCaKoi/assets/js/community-main.js?v=2001"></script>
<script src="/HeThongChamSocCaKoi/assets/js/community-user.js?v=2001"></script>

<?php include '../../includes/footer.php'; ?>
