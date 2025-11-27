document.addEventListener("DOMContentLoaded", () => {
  if (!USERNAME) {
    document.getElementById("user-post-feed").innerHTML = `
      <p class="feed-error">Không xác định được người dùng.</p>`;
    return;
  }
  loadUserPosts(USERNAME);
});

async function loadUserPosts(username) {
  const feed = document.getElementById("user-post-feed");
  feed.innerHTML = `<p class="feed-loading">Đang tải bài viết...</p>`;

  try {
    const res = await fetch(
      `${BASE_URL}/backend/api/community/posts/list.php?scope=user&username=${encodeURIComponent(username)}`
    );
    const data = await res.json();

    if (data.error) throw new Error(data.error);
    const posts = data.posts || [];

    if (!posts.length) {
      feed.innerHTML = `<div class="empty-feed">
        <svg width="80" height="64" viewBox="0 0 24 24">
          <path fill="#cfd8dc" d="M5 20h14a2 2 0 0 0 2-2v-7h-4l-2-3H9L7 11H3v7a2 2 0 0 0 2 2"/>
        </svg>
        <h3>Người dùng này chưa có bài viết nào.</h3>
      </div>`;
      return;
    }

    const firstUser = posts[0]?.user?.FullName || posts[0]?.user?.Username || username;
    document.getElementById("user-post-name").textContent = firstUser;

    feed.innerHTML = posts.map(renderPostCard).join("");

    // 🟢 Gán lại sự kiện Follow cho các nút
    attachFollowEventHandlers();

    // 🟡 Nếu có highlight → scroll vào bài đó
    if (HIGHLIGHT_ID) highlightPost(HIGHLIGHT_ID);
  } catch (err) {
    feed.innerHTML = `<p class="feed-error">Lỗi: ${err.message}</p>`;
  }
}

function highlightPost(postId) {
  const postEl = document.querySelector(`[data-post-id="${postId}"]`);
  if (postEl) {
    postEl.scrollIntoView({ behavior: "smooth", block: "center" });
    postEl.classList.add("highlighted-post");
    setTimeout(() => postEl.classList.remove("highlighted-post"), 3000);
  }
}

/* 🧩 Đồng bộ sự kiện Theo dõi sau khi render */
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
