let COMMUNITY_SCOPE = 'all'; // 'all' | 'following'

/* ========= Utils ========= */
function escapeHtml(str) {
  if (str === null || str === undefined) return '';
  return String(str).replace(/[&<>"']/g, c => (
    {"&":"&amp;","<":"&lt;",">":"&gt;","\"":"&quot;","'":"&#39;"}[c]
  ));
}

/* ========= Khởi động ========= */
document.addEventListener("DOMContentLoaded", () => {
  const form = document.getElementById("community-post-form");
  const mediaInput = document.getElementById("community-media");

  if (form) form.addEventListener("submit", submitCommunityPost);
  if (mediaInput) mediaInput.addEventListener("change", previewMedia);

  // Tab feed
  document.querySelectorAll(".feed-tab-btn").forEach(btn => {
    btn.addEventListener("click", () => {
      const scope = btn.dataset.scope || "all";
      document.querySelectorAll(".feed-tab-btn").forEach(b => b.classList.remove("active"));
      btn.classList.add("active");
      loadCommunityFeed(1, scope);
    });
  });

  // Notifications
  initNotifications();

  // Load feed ban đầu
  loadCommunityFeed();
});

/* ========= Load feed ========= */
async function loadCommunityFeed(page = 1, scope = COMMUNITY_SCOPE) {
  COMMUNITY_SCOPE = scope;
  const feed = document.getElementById("community-feed");
  if (!feed) return;
  feed.innerHTML = `<p class="feed-loading">Đang tải bài viết...</p>`;

  try {
    const res = await fetch(`/HeThongChamSocCaKoi/backend/api/community/posts/list.php?page=${page}&scope=${encodeURIComponent(scope)}`);
    const data = await res.json();
    if (data.error) throw new Error(data.error);

    const posts = data.posts || [];
    if (!posts.length) {
      feed.innerHTML = `<div class="empty-feed">
        <svg width="80" height="64" viewBox="0 0 24 24"><path fill="#cfd8dc" d="M5 20h14a2 2 0 0 0 2-2v-7h-4l-2-3H9L7 11H3v7a2 2 0 0 0 2 2"/></svg>
        <h3>Chưa có bài viết nào.</h3>
        <p>Hãy là người đầu tiên chia sẻ câu chuyện về hồ Koi của bạn!</p>
      </div>`;
      return;
    }

    feed.innerHTML = posts.map(renderPostCard).join("");
  } catch (e) {
    feed.innerHTML = `<p class="feed-error">Lỗi tải dữ liệu: ${escapeHtml(e.message)}</p>`;
  }
}

/* ========= Render post ========= */
function renderPostCard(post) {
  const user = post.user || {};
  const media = post.media || [];
  const reactions = post.reactions || {};
  const comments = post.comments || { total: 0, items: [] };

  const created = post.CreatedAt ? post.CreatedAt.slice(0, 16) : "";
  const totalReact = reactions.total || 0;
  const userReact = reactions.user || null;
  const isOwner = !!post.isOwner;
  const isFollowing = !!post.isFollowing;

  // Nhãn nút cảm xúc
  let reactLabel = "Thích";
  if (userReact) {
    switch (userReact) {
      case 'love': reactLabel = "Yêu thích"; break;
      case 'care': reactLabel = "Quan tâm"; break;
      case 'wow':  reactLabel = "Wow"; break;
      case 'sad':  reactLabel = "Buồn"; break;
      case 'angry':reactLabel = "Tức giận"; break;
      default:     reactLabel = "Đã thích";
    }
  }

  // follow button
  const followBtnHtml = !isOwner ? `
    <button class="follow-btn ${isFollowing ? 'following' : ''}" type="button"
      onclick="toggleFollow(${user.UserID})">
      ${isFollowing ? 'Đang theo dõi' : 'Theo dõi'}
    </button>
  ` : '';

  // media
  const mediaHtml = media.length
    ? `<div class="post-media-grid">
        ${media.map(m => {
          if (m.MediaType === 'video') {
            return `<div class="media-item">
              <video controls src="${escapeHtml(m.FilePath)}"></video>
            </div>`;
          }
          return `<div class="media-item">
            <img src="${escapeHtml(m.FilePath)}" alt="">
          </div>`;
        }).join("")}
      </div>`
    : "";

  // comments preview (tối đa 3 bình luận như list.php trả về)
  const commentsHtml = comments.items.map(c => {
    const cu = c.user || {};
    const ctime = c.CreatedAt ? c.CreatedAt.slice(0, 16) : "";
    return `<div class="comment-item">
      <div class="comment-avatar">
        <div class="avatar-circle">${escapeHtml((cu.FullName || cu.Username || '?')[0] || '?')}</div>
      </div>
      <div class="comment-body">
        <div class="comment-header">
          <span class="comment-name">${escapeHtml(cu.FullName || cu.Username || 'Người dùng')}</span>
          <span class="comment-time">${escapeHtml(ctime)}</span>
        </div>
        <div class="comment-content">${escapeHtml(c.Content)}</div>
      </div>
    </div>`;
  }).join("");

  const hasMoreComments = (comments.total || 0) > comments.items.length;
  const moreCommentsHtml = hasMoreComments ? `
    <button type="button" class="view-more-comments" onclick="loadComments(${post.PostID})">
      Xem thêm bình luận
    </button>` : "";

  // reaction picker (Facebook-style)
  const reactionPickerHtml = `
    <div class="reaction-main-wrap" onmouseleave="closeReactionPicker(${post.PostID})">
      <button class="post-action-btn ${userReact ? 'active' : ''}"
        type="button"
        onclick="toggleReaction(${post.PostID}, 'like')"
        onmouseenter="openReactionPicker(${post.PostID})">
        <span class="material-icons">thumb_up</span>
        <span>${reactLabel}</span>
      </button>
      <div class="reaction-picker" id="react-picker-${post.PostID}">
        <button type="button" class="reaction-emoji" title="Thích"
          onclick="chooseReaction(${post.PostID}, 'like')">👍</button>
        <button type="button" class="reaction-emoji" title="Yêu thích"
          onclick="chooseReaction(${post.PostID}, 'love')">❤️</button>
        <button type="button" class="reaction-emoji" title="Quan tâm"
          onclick="chooseReaction(${post.PostID}, 'care')">🤗</button>
        <button type="button" class="reaction-emoji" title="Haha"
          onclick="chooseReaction(${post.PostID}, 'haha')">😆</button>
        <button type="button" class="reaction-emoji" title="Wow"
          onclick="chooseReaction(${post.PostID}, 'wow')">😮</button>
        <button type="button" class="reaction-emoji" title="Buồn"
          onclick="chooseReaction(${post.PostID}, 'sad')">😢</button>
        <button type="button" class="reaction-emoji" title="Tức giận"
          onclick="chooseReaction(${post.PostID}, 'angry')">😡</button>
      </div>
    </div>`;

  return `
  <article class="community-post" data-post-id="${post.PostID}">
    <header class="post-header">
      <div class="post-avatar">
        <div class="avatar-circle">${escapeHtml((user.FullName || user.Username || '?')[0] || '?')}</div>
      </div>
      <div class="post-meta">
        <div class="post-author">
          <span class="author-name">${escapeHtml(user.FullName || user.Username || 'Người dùng')}</span>
          ${user.Role ? `<span class="author-role role-${escapeHtml(user.Role.toLowerCase())}">${escapeHtml(user.Role)}</span>` : ""}
        </div>
        <div class="post-time">${escapeHtml(created)}</div>
      </div>
      <div class="post-header-actions">
        ${followBtnHtml}
      </div>
    </header>

    <div class="post-content">${escapeHtml(post.Content)}</div>
    ${mediaHtml}

    <div class="post-stats">
      <span class="stat-item">${totalReact} cảm xúc</span>
      <span class="stat-item">${comments.total || 0} bình luận</span>
    </div>

    <div class="post-actions">
      ${reactionPickerHtml}
      <button class="post-action-btn" type="button" onclick="focusComment(${post.PostID})">
        <span class="material-icons">chat_bubble_outline</span>
        <span>Bình luận</span>
      </button>
      <button class="post-action-btn" type="button" onclick="sharePost(${post.PostID})">
        <span class="material-icons">share</span>
        <span>Chia sẻ</span>
      </button>
    </div>

    <div class="post-comments" id="comments-${post.PostID}">
      ${commentsHtml}
      ${moreCommentsHtml}
      <form class="comment-form" onsubmit="submitComment(event, ${post.PostID})">
        <input type="text" name="comment" placeholder="Viết bình luận..." autocomplete="off">
      </form>
    </div>
  </article>`;
}

/* ========= Preview media upload ========= */
function previewMedia(e) {
  const files = Array.from(e.target.files || []);
  const wrap = document.getElementById("community-media-preview");
  if (!wrap) return;
  if (!files.length) {
    wrap.innerHTML = "";
    return;
  }

  const items = files.map(f => {
    const isVideo = f.type.startsWith("video/");
    const label = escapeHtml(f.name);
    return `<div class="preview-item">
      <span class="material-icons">${isVideo ? 'videocam' : 'image'}</span>
      <span class="preview-name">${label}</span>
    </div>`;
  }).join("");
  wrap.innerHTML = items;
}

/* ========= Đăng bài ========= */
async function submitCommunityPost(e) {
  e.preventDefault();
  const form = e.target;
  const content = form.content.value.trim();
  const btn = document.getElementById("community-submit-btn");
  const mediaInput = document.getElementById("community-media");
  const hasFile = mediaInput && mediaInput.files.length > 0;

  if (!content && !hasFile) {
    alert("Hãy nhập nội dung hoặc thêm ít nhất 1 ảnh/video.");
    return;
  }

  const fd = new FormData(form);

  try {
    btn.disabled = true;
    btn.innerText = "Đang đăng...";

    const res = await fetch("/HeThongChamSocCaKoi/backend/api/community/posts/create.php", {
      method: "POST",
      body: fd
    });
    const data = await res.json();
    if (!data.success) throw new Error(data.error || "Không thể đăng bài.");

    // reset form
    form.reset();
    const preview = document.getElementById("community-media-preview");
    if (preview) preview.innerHTML = "";

    // reload feed
    loadCommunityFeed(1, COMMUNITY_SCOPE);
  } catch (err) {
    alert("Lỗi: " + err.message);
  } finally {
    btn.disabled = false;
    btn.innerText = "Đăng bài";
  }
}

/* ========= Reaction ========= */
async function toggleReaction(postId, type) {
  try {
    const res = await fetch("/HeThongChamSocCaKoi/backend/api/community/reactions/toggle.php", {
      method: "POST",
      headers: {"Content-Type": "application/x-www-form-urlencoded; charset=UTF-8"},
      body: `post_id=${encodeURIComponent(postId)}&type=${encodeURIComponent(type)}`
    });
    const data = await res.json();
    if (!data.success) throw new Error(data.error || "Không thể cập nhật cảm xúc.");
    loadCommunityFeed(1, COMMUNITY_SCOPE);
  } catch (err) {
    alert("Lỗi: " + err.message);
  }
}

function openReactionPicker(postId) {
  const picker = document.getElementById(`react-picker-${postId}`);
  if (picker) picker.classList.add("show");
}

function closeReactionPicker(postId) {
  const picker = document.getElementById(`react-picker-${postId}`);
  if (picker) picker.classList.remove("show");
}

function chooseReaction(postId, type) {
  toggleReaction(postId, type);
  closeReactionPicker(postId);
}

/* ========= Comment ========= */
function focusComment(postId) {
  const input = document.querySelector(`#comments-${postId} .comment-form input[name="comment"]`);
  if (input) input.focus();
}

async function submitComment(e, postId) {
  e.preventDefault();
  const input = e.target.querySelector('input[name="comment"]');
  if (!input) return;
  const content = input.value.trim();
  if (!content) return;

  try {
    const res = await fetch("/HeThongChamSocCaKoi/backend/api/community/comments/create.php", {
      method: "POST",
      headers: {"Content-Type": "application/x-www-form-urlencoded; charset=UTF-8"},
      body: `post_id=${encodeURIComponent(postId)}&content=${encodeURIComponent(content)}`
    });
    const data = await res.json();
    if (!data.success) throw new Error(data.error || "Không thể gửi bình luận.");
    input.value = "";
    loadCommunityFeed(1, COMMUNITY_SCOPE);
  } catch (err) {
    alert("Lỗi: " + err.message);
  }
}

async function loadComments(postId) {
  const wrap = document.getElementById(`comments-${postId}`);
  if (!wrap) return;
  wrap.innerHTML = `<p class="comment-loading">Đang tải bình luận...</p>`;

  try {
    const res = await fetch(`/HeThongChamSocCaKoi/backend/api/community/comments/list.php?post_id=${postId}`);
    const data = await res.json();
    if (data.error) throw new Error(data.error);

    const list = data.comments || [];
    const commentsHtml = list.map(c => {
      const cu = c.user || {};
      const ctime = c.CreatedAt ? c.CreatedAt.slice(0, 16) : "";
      return `<div class="comment-item">
        <div class="comment-avatar">
          <div class="avatar-circle">${escapeHtml((cu.FullName || cu.Username || '?')[0] || '?')}</div>
        </div>
        <div class="comment-body">
          <div class="comment-header">
            <span class="comment-name">${escapeHtml(cu.FullName || cu.Username || 'Người dùng')}</span>
            <span class="comment-time">${escapeHtml(ctime)}</span>
          </div>
          <div class="comment-content">${escapeHtml(c.Content)}</div>
        </div>
      </div>`;
    }).join("");

    wrap.innerHTML = `
      ${commentsHtml}
      <form class="comment-form" onsubmit="submitComment(event, ${postId})">
        <input type="text" name="comment" placeholder="Viết bình luận..." autocomplete="off">
      </form>`;
  } catch (err) {
    wrap.innerHTML = `<p class="comment-error">Lỗi: ${escapeHtml(err.message)}</p>`;
  }
}

/* ========= Share (tạm placeholder) ========= */
function sharePost(postId) {
  alert("Tính năng chia sẻ nội bộ sẽ được hoàn thiện ở bước tiếp. Hiện tại bạn vẫn có thể copy link bài viết.");
}

/* ========= Follow ========= */
async function toggleFollow(targetUserId) {
  try {
    const res = await fetch("/HeThongChamSocCaKoi/backend/api/community/follow/toggle.php", {
      method: "POST",
      headers: {"Content-Type": "application/x-www-form-urlencoded; charset=UTF-8"},
      body: `target_id=${encodeURIComponent(targetUserId)}`
    });
    const data = await res.json();
    if (!data.success) throw new Error(data.error || "Không thể cập nhật theo dõi.");
    loadCommunityFeed(1, COMMUNITY_SCOPE);
  } catch (err) {
    alert("Lỗi: " + err.message);
  }
}

/* ========= Notifications ========= */
function initNotifications() {
  const btn = document.getElementById("community-notify-btn");
  const dropdown = document.getElementById("community-notify-dropdown");
  if (!btn || !dropdown) return;

  btn.addEventListener("click", async (e) => {
    e.stopPropagation();
    dropdown.classList.toggle("open");
    if (dropdown.classList.contains("open")) {
      await loadNotifications();
    }
  });

  document.addEventListener("click", (e) => {
    if (!dropdown.contains(e.target) && e.target !== btn && !btn.contains(e.target)) {
      dropdown.classList.remove("open");
    }
  });

  // load badge ban đầu
  refreshNotificationBadge();
}

async function loadNotifications() {
  const dropdown = document.getElementById("community-notify-dropdown");
  if (!dropdown) return;
  dropdown.innerHTML = `<div class="notify-loading">Đang tải thông báo...</div>`;

  try {
    const res = await fetch("/HeThongChamSocCaKoi/backend/api/community/notifications/list.php");
    const data = await res.json();
    if (data.error) throw new Error(data.error);

    const noti = data.notifications || [];
    const unread = data.unreadCount || 0;
    updateNotificationBadge(unread);

    if (!noti.length) {
      dropdown.innerHTML = `<div class="notify-empty">Chưa có thông báo nào.</div>`;
      return;
    }

    const itemsHtml = noti.map(renderNotificationItem).join("");
    dropdown.innerHTML = `
      <div class="notify-header">
        <span>Thông báo</span>
        <button type="button" class="notify-markall" onclick="markAllNotificationsRead()">Đánh dấu đã đọc</button>
      </div>
      <div class="notify-list">
        ${itemsHtml}
      </div>
    `;
  } catch (err) {
    dropdown.innerHTML = `<div class="notify-error">Lỗi: ${escapeHtml(err.message)}</div>`;
  }
}

function renderNotificationItem(n) {
  const actor = n.actor || {};
  const time = n.CreatedAt ? n.CreatedAt.slice(0, 16) : "";
  const isUnread = !n.IsRead;
  let msg = "";

  const actorName = escapeHtml(actor.FullName || actor.Username || 'Người dùng');

  switch (n.Type) {
    case 'post_reaction':
      msg = `${actorName} đã bày tỏ cảm xúc về bài viết của bạn.`;
      break;
    case 'comment':
      msg = `${actorName} đã bình luận về bài viết của bạn.`;
      break;
    case 'follow':
      msg = `${actorName} đã bắt đầu theo dõi bạn.`;
      break;
    case 'share':
      msg = `${actorName} đã chia sẻ bài viết của bạn.`;
      break;
    default:
      msg = `${actorName} vừa tương tác với bạn.`;
  }

  const snippet = n.PostSnippet ? `“${escapeHtml(n.PostSnippet)}”` : "";

  return `
    <div class="notify-item ${isUnread ? 'unread' : ''}">
      <div class="notify-avatar">
        <div class="avatar-circle small">${escapeHtml((actorName || '?')[0] || '?')}</div>
      </div>
      <div class="notify-body">
        <div class="notify-text">${msg} ${snippet}</div>
        <div class="notify-time">${escapeHtml(time)}</div>
      </div>
    </div>
  `;
}

function updateNotificationBadge(unread) {
  const badge = document.getElementById("community-notify-badge");
  if (!badge) return;
  if (unread > 0) {
    badge.hidden = false;
    badge.textContent = unread > 9 ? "9+" : String(unread);
  } else {
    badge.hidden = true;
  }
}

async function refreshNotificationBadge() {
  try {
    const res = await fetch("/HeThongChamSocCaKoi/backend/api/community/notifications/list.php?summary=1");
    const data = await res.json();
    if (data.error) return;
    updateNotificationBadge(data.unreadCount || 0);
  } catch (e) {
    // im lặng, không cần alert
  }
}

async function markAllNotificationsRead() {
  try {
    const res = await fetch("/HeThongChamSocCaKoi/backend/api/community/notifications/mark_read.php", {
      method: "POST",
      headers: {"Content-Type": "application/x-www-form-urlencoded; charset=UTF-8"},
      body: "all=1"
    });
    const data = await res.json();
    if (!data.success) throw new Error(data.error || "Không thể cập nhật thông báo.");
    await loadNotifications();
  } catch (err) {
    alert("Lỗi: " + err.message);
  }
}
