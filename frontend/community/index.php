<?php
require_once '../../includes/check_login.php';
session_start();
if (!isset($_SESSION['username'])) {
  header("Location: /HeThongChamSocCaKoi/frontend/auth/login.php"); exit;
}
$page_title = "Cộng đồng Koi";
include '../../includes/header.php';
$active_menu = 'community';
include '../../includes/navbar.php';
?>
<!-- Fonts -->
<link href="https://fonts.googleapis.com/css2?family=Roboto:wght@400;500;700&family=Material+Icons&display=swap" rel="stylesheet">
<!-- Styles -->
<link rel="stylesheet" href="/HeThongChamSocCaKoi/assets/css/community.css">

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
        placeholder="Chia sẻ nhật ký hồ cá, hỏi đáp, khoe cá Koi của bạn..."></textarea>

      <div class="composer-footer">
        <div class="composer-left">
          <label class="upload-btn">
            <span class="material-icons">image</span>
            Ảnh / Video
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

      <div id="community-media-preview"></div>
    </form>
  </section>

  <!-- Khu vực feed -->
  <section id="community-feed" aria-label="Bài viết cộng đồng">
    <!-- JS render -->
  </section>
</div>

<!-- Scripts -->
<script src="/HeThongChamSocCaKoi/assets/js/community.js"></script>
<?php include '../../includes/footer.php'; ?>
