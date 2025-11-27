<?php
session_start();
require_once '../../includes/db.php';

// 🔒 Kiểm tra đăng nhập
if (!isset($_SESSION['username'])) {
    header("Location: /HeThongChamSocCaKoi/frontend/auth/login_normal.php");
    exit;
}

// 🟢 Nếu chưa có user_id trong session thì tự lấy từ database
if (!isset($_SESSION['user_id'])) {
    $u = $_SESSION['username'];
    $st = $conn->prepare("SELECT UserID FROM Users WHERE Username=? LIMIT 1");
    $st->bind_param("s", $u);
    $st->execute();
    $r = $st->get_result()->fetch_assoc();
    if ($r) $_SESSION['user_id'] = (int)$r['UserID'];
}

$page_title = "Bài viết người dùng";
include '../../includes/header.php';

$active_menu = 'community';
include '../../includes/navbar.php';

$username = $_GET['u'] ?? '';
$highlight = $_GET['highlight'] ?? '';
?>
<link rel="stylesheet" href="/HeThongChamSocCaKoi/assets/css/community.css">

<div class="main-content community-wrapper">
  <h2>Bài viết của <span id="user-post-name"><?= htmlspecialchars($username) ?></span></h2>
  <button onclick="history.back()" class="btn small-btn">⬅ Quay lại</button>

  <section id="user-post-feed" aria-label="Bài viết người dùng"></section>
</div>

<!-- 🧩 Popup hiển thị người thả cảm xúc -->
<div id="fb-reaction-popup" class="fb-popup">
  <div class="fb-popup-box">
    <div class="fb-popup-header">
      <div id="fb-reaction-tabs" class="fb-tabs"></div>
      <button class="fb-close-btn" onclick="closeFbReactionPopup()">✕</button>
    </div>
    <div id="fb-reaction-list" class="fb-user-list"></div>
  </div>
</div>

<!-- Tooltip xem ai đã react -->
<div id="reaction-tooltip"></div>

<!-- 🧩 Gắn biến PHP sang JS -->
<script>
  const USERNAME = "<?= htmlspecialchars($username) ?>";
  const HIGHLIGHT_ID = "<?= htmlspecialchars($highlight) ?>";
  window.CURRENT_USER_ID = <?= isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : 0 ?>;
</script>

<!-- ⚙️ JS Core -->
<script src="/HeThongChamSocCaKoi/assets/js/community-main.js?v=2001"></script>
<script src="/HeThongChamSocCaKoi/assets/js/community-user.js?v=2001"></script>

<?php include '../../includes/footer.php'; ?>
