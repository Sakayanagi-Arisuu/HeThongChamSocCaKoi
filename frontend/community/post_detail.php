<?php
session_start();
require_once '../../includes/db.php';

// 🔒 Kiểm tra đăng nhập
if (!isset($_SESSION['username'])) {
    header("Location: /HeThongChamSocCaKoi/frontend/auth/login_normal.php");
    exit;
}

// 🟢 Gán biến user_id nếu chưa có
if (!isset($_SESSION['user_id'])) {
    $u = $_SESSION['username'];
    $st = $conn->prepare("SELECT UserID FROM Users WHERE Username=? LIMIT 1");
    $st->bind_param("s", $u);
    $st->execute();
    $r = $st->get_result()->fetch_assoc();
    if ($r) $_SESSION['user_id'] = (int)$r['UserID'];
}

$page_title = "Bài viết chi tiết";
include '../../includes/header.php';
include '../../includes/navbar.php';
?>

<!-- Google Fonts -->
<link href="https://fonts.googleapis.com/icon?family=Material+Icons" rel="stylesheet">
<link rel="stylesheet" href="/HeThongChamSocCaKoi/assets/css/community.css">

<div class="main-content community-wrapper">
  <div class="community-header-bar">
    <h2>Bài viết chi tiết</h2>
    <button class="btn small-btn" onclick="window.history.back()">Quay lại</button>
  </div>

  <section id="post-detail"></section>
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
  // 🟢 Gán ID người dùng hiện tại sang JS để dùng cho Follow / Owner check
  window.CURRENT_USER_ID = <?= isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : 0 ?>;
</script>

<!-- ⚡ Community core -->
<script src="/HeThongChamSocCaKoi/assets/js/community-main.js?v=2001"></script>
<script src="/HeThongChamSocCaKoi/assets/js/community-comments.js?v=2001"></script>

<script>
const params = new URLSearchParams(window.location.search);
const POST_ID = params.get("id");

async function loadPostDetail() {
  const wrap = document.getElementById("post-detail");
  if (!POST_ID) {
    wrap.innerHTML = "<p>Không tìm thấy bài viết.</p>";
    return;
  }

  try {
    const res = await fetch(`/HeThongChamSocCaKoi/backend/api/community/posts/get_detail.php?post_id=${POST_ID}`);
    const data = await res.json();

    if (!data.success) throw new Error(data.error || "Lỗi tải bài viết.");
    if (typeof renderPostCard !== "function") {
      throw new Error("Hàm renderPostCard chưa được load.");
    }

    // 🟢 Render bài viết
    wrap.innerHTML = renderPostCard(data.post);

    // 🟢 Gắn sự kiện follow
    attachFollowEventHandlers();

  } catch (err) {
    wrap.innerHTML = `<p class='feed-error'>Lỗi: ${err.message}</p>`;
  }
}

// 🧩 Hàm gắn sự kiện cho nút Theo dõi
function attachFollowEventHandlers() {
  document.querySelectorAll("[data-user-follow]").forEach(btn => {
    btn.addEventListener("click", async (e) => {
      e.preventDefault();
      const targetId = btn.getAttribute("data-user-follow");
      btn.disabled = true;
      btn.textContent = "Đang xử lý...";
      try {
        await toggleFollow(targetId);
      } finally {
        btn.disabled = false;
      }
    });
  });
}

document.addEventListener("DOMContentLoaded", loadPostDetail);
</script>

<?php include '../../includes/footer.php'; ?>
