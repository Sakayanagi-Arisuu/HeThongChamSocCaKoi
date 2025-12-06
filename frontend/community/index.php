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

// Load full user info
$u = $_SESSION['username'];
$stm = $conn->prepare("SELECT AvatarURL, FullName, Role FROM Users WHERE Username=? LIMIT 1");
$stm->bind_param("s", $u);
$stm->execute();
$info = $stm->get_result()->fetch_assoc();

// Xử lý avatar path
$avatar_path = $info['AvatarURL'] ?? "";
if ($avatar_path && !empty($avatar_path) && $avatar_path !== "null") {
    // Nếu avatar chỉ là tên file, thêm đường dẫn
    if (!str_contains($avatar_path, '/') && !str_contains($avatar_path, 'http')) {
        $current_avatar = "/HeThongChamSocCaKoi/uploads/avatars/" . $avatar_path;
    } else {
        $current_avatar = $avatar_path;
    }
} else {
    $current_avatar = ""; // Để JS xử lý default
}

$current_fullname = trim($info['FullName'] ?? "") ?: $u;
$current_role = $info['Role'] ?? ($_SESSION['role'] ?? 'user');

// Debug thông tin user
error_log("User Info - Avatar: " . $current_avatar . ", Role: " . $current_role);
?>

<!-- Fonts -->
<link href="https://fonts.googleapis.com/icon?family=Material+Icons" rel="stylesheet">
<link href="https://fonts.googleapis.com/css2?family=Roboto:wght@400;500;700&family=Material+Icons&display=swap" rel="stylesheet">

<!-- Styles -->
<link rel="stylesheet" href="/HeThongChamSocCaKoi/assets/css/community/community-main.css">
<link rel="stylesheet" href="/HeThongChamSocCaKoi/assets/css/community/ban-checker.css">
<link rel="stylesheet" href="/HeThongChamSocCaKoi/assets/css/community/community-notifications.css">
<link rel="stylesheet" href="/HeThongChamSocCaKoi/assets/css/community/community-post-create.css">
<link rel="stylesheet" href="/HeThongChamSocCaKoi/assets/css/community/community-post-edit.css">
<link rel="stylesheet" href="/HeThongChamSocCaKoi/assets/css/community/community-comments.css">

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

<div id="reaction-tooltip"></div>

<script>
    // ĐẢM BẢO TẤT CẢ BIẾN TOÀN CỤC TỒN TẠI
    window.CURRENT_USER_ID    = <?= json_encode($_SESSION['user_id'] ?? 0) ?>;
    window.CURRENT_USERNAME   = <?= json_encode($_SESSION['username']) ?>;
    window.CURRENT_FULLNAME   = <?= json_encode($current_fullname) ?>;
    window.CURRENT_AVATAR     = <?= json_encode($current_avatar) ?>;
    window.CURRENT_USER_ROLE  = <?= json_encode($current_role) ?>;
    window.BASE_URL           = "/HeThongChamSocCaKoi";
    
    // Debug log chi tiết
    console.log('🔐 User Info:', {
        ID: window.CURRENT_USER_ID,
        Username: window.CURRENT_USERNAME,
        FullName: window.CURRENT_FULLNAME,
        Avatar: window.CURRENT_AVATAR,
        Role: window.CURRENT_USER_ROLE,
        IsAdmin: window.CURRENT_USER_ROLE === 'Admin',
        BASE_URL: window.BASE_URL
    });
    
    // Đảm bảo CURRENT_USER_AVATAR không bị undefined
    if (typeof window.CURRENT_USER_AVATAR === 'undefined' || 
        window.CURRENT_USER_AVATAR === null || 
        window.CURRENT_USER_AVATAR === 'null') {
        window.CURRENT_USER_AVATAR = '';
        console.warn('⚠️ CURRENT_USER_AVATAR was undefined/null, set to empty string');
    }
</script>

<script>
// Hàm escape HTML đơn giản
function escapeHtml(text) {
    if (!text) return '';
    const map = {
        '&': '&amp;',
        '<': '&lt;',
        '>': '&gt;',
        '"': '&quot;',
        "'": '&#039;'
    };
    return String(text).replace(/[&<>"']/g, function(m) {
        return map[m];
    });
}

document.addEventListener("DOMContentLoaded", function () {
    var input = document.getElementById("community-content");
    if (input && window.CURRENT_FULLNAME) {
        input.placeholder = escapeHtml(window.CURRENT_FULLNAME) + ", bạn đang nghĩ gì?";
    }
});
</script>

<!-- JS Core: Post + Feed + Popup + Notifications -->
<script src="/HeThongChamSocCaKoi/assets/js/community/community-main.js?v=2001"></script>
<script src="/HeThongChamSocCaKoi/assets/js/community/check_user_ban.js?v=2001"></script>
<!-- Load admin-menu.js ngay sau main.js -->
<script src="/HeThongChamSocCaKoi/assets/js/community/community-admin-menu.js?v=2001"></script>
<script src="/HeThongChamSocCaKoi/assets/js/community/community-notifications.js?v=2001"></script>
<!-- Các file khác -->
<script src="/HeThongChamSocCaKoi/assets/js/community/community-post-create.js?v=2001"></script>
<script src="/HeThongChamSocCaKoi/assets/js/community/community-post-edit.js?v=2001"></script>
<script src="/HeThongChamSocCaKoi/assets/js/community/community-comments.js?v=2001"></script>
<?php include '../../includes/footer.php'; ?>