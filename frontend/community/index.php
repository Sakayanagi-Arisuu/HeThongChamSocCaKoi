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

$page_title = "Cộng đồng Koi";
include '../../includes/header.php';

$active_menu = 'community';
include '../../includes/navbar.php';
?>

<!-- Fonts -->
<link href="https://fonts.googleapis.com/icon?family=Material+Icons" rel="stylesheet">
<link href="https://fonts.googleapis.com/css2?family=Roboto:wght@400;500;700&family=Material+Icons&display=swap" rel="stylesheet">

<!-- Styles -->
<link rel="stylesheet" href="/HeThongChamSocCaKoi/assets/css/community.css">

<!-- FACEBOOK REACTION POPUP -->
<div id="fb-reaction-popup" class="fb-popup">
  <div class="fb-popup-box">
      <div class="fb-popup-header">
          <div id="fb-reaction-tabs" class="fb-tabs">
              <!-- tab sẽ được JS load -->
          </div>
          <button class="fb-close-btn" onclick="closeFbReactionPopup()">✕</button>
      </div>

      <div id="fb-reaction-list" class="fb-user-list">
          <!-- danh sách user sẽ load ở đây -->
      </div>
  </div>
</div>

<div class="main-content community-wrapper">
  <!-- Top bar: tiêu đề + tab + thông báo -->
  <div class="community-header-bar">
    <div class="community-header-left">
      <h2>Cộng đồng Koi</h2>
      <div class="feed-tabs">
        <button class="feed-tab-btn active" data-scope="all">Dành cho bạn</button>
        <button class="feed-tab-btn" data-scope="following">Đang theo dõi</button>
      </div>
    </div>
    <div class="community-header-right">
      <button id="community-notify-btn" class="notify-btn" type="button">
        <span class="material-icons">notifications</span>
        <span id="community-notify-badge" class="notify-badge" hidden>0</span>
      </button>
      <div id="community-notify-dropdown" class="notify-dropdown"></div>
    </div>
  </div>

  <!-- Composer đăng bài -->
  <section class="community-composer">
    <form id="community-post-form" enctype="multipart/form-data">
      <textarea id="community-content" name="content" rows="3"
        placeholder=""></textarea>

      <div class="composer-footer">
        <div class="composer-left">
          <label class="upload-btn">
            <span class="material-icons">image</span>
            Ảnh / Video
            <!-- multiple để chọn nhiều ảnh/video -->
            <input type="file" id="community-media" name="media[]" accept="image/*,video/*" multiple hidden>
          </label>
        </div>

        <div class="composer-center">
          <select name="privacy" id="community-privacy">
            <option value="public">Công khai</option>
            <option value="followers">Người theo dõi</option>
            <option value="private">Chỉ mình tôi</option>
          </select>
        </div>

        <div class="composer-right">
          <button type="submit" id="community-submit-btn">Đăng bài</button>
        </div>
      </div>

      <!-- Preview file đã chọn (JS render) -->
      <div id="community-media-preview"></div>
    </form>
  </section>

  <!-- Khu vực feed -->
  <section id="community-feed" aria-label="Bài viết cộng đồng">
    <!-- JS render -->
  </section>
</div>

<!-- Modal hiển thị người đã thả cảm xúc -->
<div id="reaction-user-modal" class="reaction-user-modal">
  <div class="reaction-user-box">
    <div class="reaction-user-header">
      <span>Người đã thả cảm xúc</span>
      <button class="reaction-user-close" onclick="closeReactionUserModal()">&times;</button>
    </div>
    <div id="reaction-user-content" class="reaction-user-content">
      <!-- JS render -->
    </div>
  </div>
</div>

<div id="reaction-tooltip"></div>

<?php
// Load full user info
$u = $_SESSION['username'];
$stm = $conn->prepare("SELECT AvatarURL, FullName FROM Users WHERE Username=? LIMIT 1");
$stm->bind_param("s", $u);
$stm->execute();
$info = $stm->get_result()->fetch_assoc();

$current_avatar = $info['AvatarURL'] ?? "";
$current_fullname = trim($info['FullName'] ?? "") ?: $u;
?>

<script>
    window.CURRENT_USER_ID    = <?= (int)($_SESSION['user_id'] ?? 0) ?>;
    window.CURRENT_USERNAME   = "<?= addslashes($_SESSION['username']) ?>";   // username thật
    window.CURRENT_FULLNAME   = "<?= addslashes($current_fullname) ?>";       // tên hiển thị
    window.CURRENT_AVATAR     = "<?= addslashes($current_avatar) ?>";
</script>

<script>
document.addEventListener("DOMContentLoaded", function () {
    var input = document.getElementById("community-content");
    if (input && window.CURRENT_FULLNAME) {
        input.placeholder = window.CURRENT_FULLNAME + ", bạn đang nghĩ gì?";
    }
});
</script>

<!-- JS Core: Post + Feed + Popup + Notifications -->
<script src="/HeThongChamSocCaKoi/assets/js/community-main.js?v=2001"></script>

<!-- JS Comment: Reaction + Reply -->
<script src="/HeThongChamSocCaKoi/assets/js/community-comments.js?v=2001"></script>

<?php include '../../includes/footer.php'; ?>
