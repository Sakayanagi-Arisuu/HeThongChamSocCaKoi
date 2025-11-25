<?php
require_once '../../includes/check_login.php';
$page_title = "Bài viết chi tiết";
include '../../includes/header.php';
include '../../includes/navbar.php';
?>

<link href="https://fonts.googleapis.com/icon?family=Material+Icons" rel="stylesheet">
<link rel="stylesheet" href="/HeThongChamSocCaKoi/assets/css/community.css">

<div class="main-content community-wrapper">
  <div class="community-header-bar">
    <h2>Bài viết chi tiết</h2>
    <button class="btn small-btn" onclick="window.history.back()">Quay lại</button>
  </div>

  <section id="post-detail"></section>
</div>

<!-- ⚡ Community core -->
<script src="/HeThongChamSocCaKoi/assets/js/community-main.js?v=2001"></script>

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
      throw new Error("renderPostCard chưa được load.");
    }

    wrap.innerHTML = renderPostCard(data.post);

  } catch (err) {
    wrap.innerHTML = `<p class='feed-error'>Lỗi: ${err.message}</p>`;
  }
}

document.addEventListener("DOMContentLoaded", loadPostDetail);
</script>

<?php include '../../includes/footer.php'; ?>
