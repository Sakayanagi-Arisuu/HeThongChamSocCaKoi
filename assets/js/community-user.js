document.addEventListener("DOMContentLoaded", () => {
  console.log("🚀 community-user.js loaded");
  console.log("🎯 TARGET_USERNAME from PHP:", TARGET_USERNAME);
  console.log("👤 CURRENT_USERNAME:", window.CURRENT_USERNAME);
  console.log("🏠 IS_OWN_PROFILE:", IS_OWN_PROFILE);

  // 🟢 KHỞI TẠO COMMENT STORE NẾU CHƯA CÓ
  if (typeof window.commentStore === 'undefined') {
    window.commentStore = {};
  }

  if (!TARGET_USERNAME) {
    document.getElementById("user-post-feed").innerHTML = `
      <p class="feed-error">Không xác định được người dùng.</p>`;
    return;
  }
  
  console.log("📝 Loading posts for:", TARGET_USERNAME);
  loadUserPosts(TARGET_USERNAME);
});

async function loadUserPosts(username) {
  const feed = document.getElementById("user-post-feed");
  feed.innerHTML = `<p class="feed-loading">Đang tải bài viết của ${username}...</p>`;

  try {
    const res = await fetch(
      `${BASE_URL}/backend/api/community/posts/list.php?scope=user&username=${encodeURIComponent(username)}`
    );
    const data = await res.json();
    console.log("📊 API Response for", username, ":", data);

    if (data.error) throw new Error(data.error);
    const posts = data.posts || [];

    if (!posts.length) {
      if (IS_OWN_PROFILE) {
        feed.innerHTML = `<div class="empty-feed">
          <svg width="80" height="64" viewBox="0 0 24 24">
            <path fill="#cfd8dc" d="M5 20h14a2 2 0 0 0 2-2v-7h-4l-2-3H9L7 11H3v7a2 2 0 0 0 2 2"/>
          </svg>
          <h3>Bạn chưa có bài viết nào.</h3>
          <p>Hãy chia sẻ câu chuyện đầu tiên về hồ Koi của bạn!</p>
          <button onclick="window.location.href='/HeThongChamSocCaKoi/frontend/community/index.php'" 
                  class="btn primary-btn" style="margin-top: 15px;">
            Đăng bài ngay
          </button>
        </div>`;
      } else {
        feed.innerHTML = `<div class="empty-feed">
          <svg width="80" height="64" viewBox="0 0 24 24">
            <path fill="#cfd8dc" d="M5 20h14a2 2 0 0 0 2-2v-7h-4l-2-3H9L7 11H3v7a2 2 0 0 0 2 2"/>
          </svg>
          <h3>${username} chưa có bài viết nào.</h3>
          <p>Hãy quay lại sau khi họ chia sẻ nội dung đầu tiên.</p>
        </div>`;
      }
      return;
    }

    console.log("✅ Found", posts.length, "posts for", username);
    
    // 🟢 LƯU DỮ LIỆU POSTS ĐỂ MEDIA VIEWER HOẠT ĐỘNG
    window._communityPosts = {};
    posts.forEach(p => window._communityPosts[p.PostID] = p);
    
    // 🟢 CẬP NHẬT TIÊU ĐỀ - CHỈ KHI KHÔNG PHẢI TRANG CÁ NHÂN
    const titleElement = document.getElementById("user-post-name");
    if (titleElement && !IS_OWN_PROFILE) {
      const firstUser = posts[0]?.user?.Username || username;
      titleElement.textContent = firstUser;
    }

    feed.innerHTML = posts.map(renderPostCard).join("");

    // 🟢 Gán lại sự kiện Follow cho các nút
    attachFollowEventHandlers();

    // 🟡 Nếu có highlight → scroll vào bài đó
    if (HIGHLIGHT_ID) highlightPost(HIGHLIGHT_ID);
  } catch (err) {
    console.error("❌ Error loading user posts:", err);
    feed.innerHTML = `<p class="feed-error">Lỗi: ${err.message}</p>`;
  }
}

// 🟢 THÊM CÁC HÀM UTILITY CẦN THIẾT
function escapeHtml(str) {
    if (str === null || str === undefined) return "";
    return String(str).replace(/[&<>"']/g, (c) =>
        ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[c])
    );
}

function buildAvatarURL(u) {
    if (!u.AvatarURL || u.AvatarURL.trim() === "") return null;

    let url = u.AvatarURL.trim();

    if (url.startsWith("http://") || url.startsWith("https://")) return url;
    if (url.startsWith("/")) return BASE_URL + url;

    return `${BASE_URL}/uploads/avatars/${url}`;
}

function displayName(u) {
    if (!u) {
        console.log("❌ displayName: user is null");
        return "Người dùng";
    }
    
    // 🟢 LUÔN trả về Username nếu có
    if (u.Username && u.Username.trim() !== "") {
        return u.Username;
    }
    
    // Fallback
    return u.FullName || "Người dùng";
}

function renderReactionIcons(summary, postId) {
    if (!summary || Object.keys(summary).length === 0) return "";

    const icons = {
        like: `${BASE_URL}/assets/images/like.png`,
        love: `${BASE_URL}/assets/images/love.png`,
        care: `${BASE_URL}/assets/images/care.png`,
        haha: `${BASE_URL}/assets/images/haha.png`,
        wow: `${BASE_URL}/assets/images/wow.png`,
        sad: `${BASE_URL}/assets/images/sad.png`,
        angry: `${BASE_URL}/assets/images/angry.png`,
    };

    return Object.entries(summary)
        .sort((a, b) => b[1] - a[1])
        .slice(0, 3)
        .map(
            ([type]) => `
            <span class="reaction-icon"
                onmouseenter="showReactionUsersTooltip(${postId}, '${type}', event)"
                onmouseleave="hideReactionUsersTooltip()"
                onclick="openReactionUserModal(${postId}, '${type}')"
            >
                <img src="${icons[type]}">
            </span>
        `
        )
        .join("");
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

// 🟢 THÊM HÀM MEDIA VIEWER CHO TRANG USER POSTS
function openMediaViewerUser(url, postId, indexOverride = null) {
  const postData = window._communityPosts?.[postId];
  if (!postData) {
    console.error("❌ Post data not found for:", postId);
    return;
  }

  const media = postData.media || [];

  const mediaItems = media.map(m => ({
    type: m.MediaType,
    src: m.FilePath.startsWith("http") 
           ? m.FilePath 
           : window.location.origin + m.FilePath
  }));

  let index = indexOverride;
  if (index === null) {
    index = mediaItems.findIndex(m => m.src === url);
  }
  if (index < 0) index = 0;

  window._mediaSlider = {
    list: mediaItems,
    index
  };

  console.log("🎨 Opening media viewer:", { postId, index, total: mediaItems.length });

  const old = document.getElementById("media-viewer");
  if (old) old.remove();

  const wrap = document.createElement("div");
  wrap.id = "media-viewer";
  wrap.className = "media-viewer";

  wrap.innerHTML = `
    <div class="mv-overlay" onclick="closeMediaViewer()"></div>

    <div class="mv-box">
      <button class="mv-prev" onclick="prevMedia()">❮</button>
      <button class="mv-next" onclick="nextMedia()">❯</button>

      <div class="mv-media" id="mv-media-container"></div>

      <button class="mv-close" onclick="closeMediaViewer()">✕</button>
    </div>
  `;

  document.body.appendChild(wrap);

  updateMediaSlider();
}

// 🟢 GHI ĐÈ HÀM RENDER POST CARD GỐC
const originalRenderPostCard = window.renderPostCard;
window.renderPostCard = function(post) {
  // Nếu đang ở trang user posts, sử dụng hàm mới
  if (window.location.pathname.includes('user_posts.php')) {
    return renderPostCardUser(post);
  }
  // Ngược lại sử dụng hàm gốc
  return originalRenderPostCard ? originalRenderPostCard(post) : '';
};

// 🟢 HÀM RENDER POST CARD CHO USER POSTS
function renderPostCardUser(post) {
  const user = post.user || {};
  const name = displayName(user);
  const media = post.media || [];
  const reactions = post.reactions || {};
  const comments = post.comments || { total: 0, items: [] };
  const created = post.CreatedAt ? post.CreatedAt.slice(0, 16) : "";

  // 🟢 Nếu là bài chia sẻ
  if (post.OriginalPostID && post.OriginalPost) {
    const original = post.OriginalPost;
    const sharer = user;
    const shareTime = post.CreatedAt ? post.CreatedAt.slice(0, 16) : "";
    const originalUser = original.FullName || original.Username || "Người dùng";
    const originalAvatar = buildAvatarURL(original);
    const sharerAvatar = buildAvatarURL(sharer);

    const totalReact = reactions.total || 0;
    const userReact = reactions.user || null;

    const reactIconMap = {
      like: `${BASE_URL}/assets/images/like.png`,
      love: `${BASE_URL}/assets/images/love.png`,
      care: `${BASE_URL}/assets/images/care.png`,
      haha: `${BASE_URL}/assets/images/haha.png`,
      wow: `${BASE_URL}/assets/images/wow.png`,
      sad: `${BASE_URL}/assets/images/sad.png`,
      angry: `${BASE_URL}/assets/images/angry.png`,
    };

    const reactTextMapLocal = {
      like: "Đã thích",
      love: "Yêu thích",
      care: "Thương thương",
      haha: "Haha",
      wow: "Wow",
      sad: "Buồn",
      angry: "Tức giận",
    };

    const reactColorMapLocal = {
      like: "#2078f4",
      love: "#f53b57",
      care: "#f7b125",
      haha: "#f7b125",
      wow: "#f7b125",
      sad: "#f7b125",
      angry: "#e03023",
    };

    const reactLabel = userReact ? reactTextMapLocal[userReact] : "Thích";
    const reactIcon = userReact
      ? reactIconMap[userReact]
      : `${BASE_URL}/assets/images/like-outline.png`;
    const reactColor = userReact ? reactColorMapLocal[userReact] : "#6b6b6b";

    return `
    <article class="community-post shared-post"
       data-post-id="${post.PostID}"
       data-privacy="${post.Privacy}">
    <header class="post-header">
        <div class="post-avatar" onclick="openUserProfile('${sharer.Username}')">
          ${
            sharerAvatar
              ? `<img src="${sharerAvatar}" class="post-avatar-img"
                      onerror="this.style.display='none'; this.nextElementSibling.style.display='flex';">`
              : `<div class="avatar-circle">${escapeHtml((sharer.FullName || sharer.Username || "?")[0])}</div>`
          }
          <div class="avatar-circle" style="display:none;">${escapeHtml((sharer.FullName || sharer.Username || "?")[0])}</div>
        </div>

        <div class="post-meta">
          <div class="post-author">
            <span class="author-name" onclick="openUserProfile('${sharer.Username}')">
              ${escapeHtml(displayName(sharer))}
            </span>
            ${
              sharer.Role
                ? `<span class="author-role role-${escapeHtml(sharer.Role.toLowerCase())}">
                    ${escapeHtml(sharer.Role)}
                  </span>`
                : ""
            }
          </div>
          <div class="post-time">${escapeHtml(shareTime)}</div>
        </div>

        ${(sharer && sharer.UserID == CURRENT_USER_ID) ? `
            <div class="post-menu">
                <span class="material-icons post-menu-btn" onclick="togglePostMenu(${post.PostID})">
                    more_horiz
                </span>
                <div class="post-menu-dropdown" id="post-menu-${post.PostID}">
                    <button onclick="editPost(${post.PostID})">✏️ Chỉnh sửa nội dung chia sẻ</button>
                    <button onclick="changePrivacy(${post.PostID})">🔒 Chỉnh quyền riêng tư</button>
                    <button onclick="deletePost(${post.PostID})">❌ Xóa bài chia sẻ</button>
                </div>
            </div>
        ` : "" }

    </header>
      ${post.Content ? `<div class="shared-caption">${escapeHtml(post.Content)}</div>` : ""}

      <div class="shared-box">
          <div class="shared-header">
            <div class="shared-avatar" onclick="openUserProfile('${original.Username}')">
              ${
                originalAvatar
                  ? `<img src="${originalAvatar}" class="shared-avatar-img"
                          onerror="this.style.display='none'; this.nextElementSibling.style.display='flex';">`
                  : `<div class="avatar-circle">${escapeHtml(displayName(original)[0] || "?")}</div>`
              }
              <div class="avatar-circle" style="display:none;">${escapeHtml(displayName(original)[0] || "?")}</div>
            </div>

            <div class="shared-info">
              <strong class="shared-user-link" onclick="openUserProfile('${original.Username}')">
                ${escapeHtml(displayName(original))}
              </strong>
              <span class="shared-time">${escapeHtml(original.CreatedAt ? original.CreatedAt.slice(0, 16) : "")}</span>
            </div>
          </div>

          <div class="shared-body" onclick="openOriginalPost(event, ${original.PostID}, '${original.Username}')">
            ${original.Content ? escapeHtml(original.Content) : ""}
            ${
              original.media && original.media.length
                ? `<div class="post-media-grid">
                    ${original.media
                      .map((m, i) =>
                        m.MediaType === "video"
                          ? `<div class="media-item"><video controls src="${m.FilePath}"></video></div>`
                          : `<div class="media-item" onclick="openMediaViewerUser('${m.FilePath}', ${original.PostID}, ${i})"><img src="${m.FilePath}" alt=""></div>`
                      )
                      .join("")}
                  </div>`
                : ""
            }
          </div>
        </div>
      <div class="post-stats">
        ${
          totalReact > 0
            ? `<div class="stat-item reaction-display">
                ${renderReactionIcons(reactions.summary, post.PostID)}
                <span class="reaction-count"
                  onmouseenter="showReactionUsersTooltip(${post.PostID}, 'all', event)"
                  onmouseleave="hideReactionUsersTooltip()"
                  onclick="openReactionUserModal(${post.PostID}, 'all')">
                  ${totalReact}
                </span>
              </div>`
            : ""
        }
        ${
          comments.total > 0
            ? `<span class="stat-item comment-count clickable"
                  onclick="toggleComments(${post.PostID})">
                  ${comments.total} bình luận
              </span>`
            : ""
        }
      </div>

      <div class="post-actions">
        <div class="reaction-main-wrap"
            onmouseleave="delayedCloseReactionPicker(${post.PostID})"
            onmouseenter="cancelCloseReactionPicker(${post.PostID})">
          <button class="post-action-btn ${userReact ? "active" : ""}"
                  type="button"
                  onclick="toggleReaction(${post.PostID}, 'like')"
                  onmouseenter="openReactionPicker(${post.PostID})">
              <img src="${reactIcon}" class="react-main-icon">
              <span style="color:${reactColor}; font-weight:600">${reactLabel}</span>
          </button>
          <div class="reaction-picker" id="react-picker-${post.PostID}">
              ${["like","love","care","haha","wow","sad","angry"]
                .map(t => `<button class="reaction-emoji" onclick="chooseReaction(${post.PostID}, '${t}')"><img src="${BASE_URL}/assets/images/${t}.png"></button>`).join("")}
          </div>
        </div>
        <button class="post-action-btn" onclick="toggleComments(${post.PostID})">
          <span class="material-icons">chat_bubble_outline</span>
          <span>Bình luận</span>
        </button>
        <button class="post-action-btn" onclick="sharePost(${original.PostID})">
          <span class="material-icons">share</span>
          <span>Chia sẻ</span>
        </button>
      </div>
      <div class="comments-wrapper" 
            id="comments-${post.PostID}" 
            data-loaded="0" 
            data-mode="top" 
            data-open="0" 
            style="display:none;">

          <div class="comment-filter">
            <button type="button" class="comment-filter-btn"
                    id="comment-filter-btn-${post.PostID}"
                    onclick="toggleCommentFilterMenu(${post.PostID})">
              <span id="comment-filter-text-${post.PostID}">Hot nhất</span>
              <span class="material-icons">expand_more</span>
            </button>
            <div class="comment-filter-menu" id="comment-filter-menu-${post.PostID}">
              <button onclick="changeCommentFilter(${post.PostID}, 'hot')">
                <strong>Hot nhất</strong><br>
                <small>Hiển thị bình luận được yêu thích nhiều nhất trước tiên.</small>
              </button>
              <button onclick="changeCommentFilter(${post.PostID}, 'newest')">
                <strong>Mới nhất</strong><br>
                <small>Hiển thị các bình luận mới nhất trước tiên.</small>
              </button>
              <button onclick="changeCommentFilter(${post.PostID}, 'following')">
                <strong>Người bạn đang theo dõi</strong><br>
                <small>Chỉ hiển thị bình luận từ người bạn theo dõi.</small>
              </button>
              <button onclick="changeCommentFilter(${post.PostID}, 'all')">
                <strong>Tất cả bình luận</strong><br>
                <small>Hiển thị tất cả bình luận, bao gồm cả nội dung có thể là spam.</small>
              </button>
            </div>
          </div>

          <div class="comment-list" id="comment-list-${post.PostID}"></div>

          <form class="comment-form" onsubmit="submitComment(event, ${post.PostID})">
            <input type="text" name="comment" placeholder="Viết bình luận..." autocomplete="off">
            <button type="submit" class="comment-send-btn">
              <span class="material-icons">send</span>
            </button>
          </form>
        </div>
    </article>`;
  }

  // 🟣 Nếu là bài bình thường
  const totalReact = reactions.total || 0;
  const userReact = reactions.user || null;
  const isOwner = !!(post.user && post.user.UserID && CURRENT_USER_ID === post.user.UserID);
  const isFollowing = !!post.isFollowing;

  const reactIconMap = {
    like: `${BASE_URL}/assets/images/like.png`,
    love: `${BASE_URL}/assets/images/love.png`,
    care: `${BASE_URL}/assets/images/care.png`,
    haha: `${BASE_URL}/assets/images/haha.png`,
    wow: `${BASE_URL}/assets/images/wow.png`,
    sad: `${BASE_URL}/assets/images/sad.png`,
    angry: `${BASE_URL}/assets/images/angry.png`,
  };

  const reactTextMapLocal = {
    like: "Đã thích",
    love: "Yêu thích",
    care: "Thương thương",
    haha: "Haha",
    wow: "Wow",
    sad: "Buồn",
    angry: "Tức giận",
  };
  const reactColorMapLocal = {
    like: "#2078f4",
    love: "#f53b57",
    care: "#f7b125",
    haha: "#f7b125",
    wow: "#f7b125",
    sad: "#f7b125",
    angry: "#e03023",
  };

  let reactLabel = userReact ? reactTextMapLocal[userReact] : "Thích";
  let reactIcon = userReact
    ? reactIconMap[userReact]
    : `${BASE_URL}/assets/images/like-outline.png`;

  let reactColor = userReact ? reactColorMapLocal[userReact] : "#6b6b6b";

  const followBtnHtml = !isOwner
    ? `<button class="follow-btn ${isFollowing ? "following" : ""}" type="button"
        data-user-follow="${user.UserID}">
        ${isFollowing ? "Đang theo dõi" : "Theo dõi"}
      </button>`
    : "";

  // 🟢 SỬA PHẦN MEDIA HTML ĐỂ SỬ DỤNG MEDIA VIEWER
  const mediaHtml = media.length ? `
    <div class="post-media-grid grid-${media.length}">
      ${media.map((m, i) => {
        if (m.MediaType === "video") {
          return `<div class="media-item"><video src="${m.FilePath}" controls></video></div>`;
        } else {
          return `
            <div class="media-item" 
                 onclick="openMediaViewerUser('${m.FilePath}', ${post.PostID}, ${i})">
              <img src="${m.FilePath}">
            </div>
          `;
        }
      }).join("")}
    </div>
  ` : "";

  return `
  <article class="community-post"
       data-post-id="${post.PostID}"
       data-privacy="${post.Privacy}">
    <header class="post-header">
        <div class="post-avatar" onclick="openUserProfile('${user.Username}')">
          ${
            user.AvatarURL
              ? `<img src="${BASE_URL}/uploads/avatars/${user.AvatarURL}" 
                      class="post-avatar-img"
                      onerror="this.style.display='none'; this.nextElementSibling.style.display='flex';">`
              : `<div class="avatar-circle">${escapeHtml((user.FullName || user.Username || "?")[0])}</div>`
          }
          <div class="avatar-circle" style="display:none;">${escapeHtml((user.FullName || user.Username || "?")[0])}</div>
        </div>

        <div class="post-meta">
          <div class="post-author">
            <span class="author-name" onclick="openUserProfile('${user.Username}')">
              ${escapeHtml(user.Username)} 
          </span>
            ${
              user.Role
                ? `<span class="author-role role-${escapeHtml(user.Role.toLowerCase())}">
                    ${escapeHtml(user.Role)}
                  </span>`
                : ""
            }
          </div>
          <div class="post-time">${escapeHtml(created)}</div>
        </div>

        <div class="post-header-actions">
            ${followBtnHtml}
        </div>

        ${(post.user && post.user.UserID == CURRENT_USER_ID) ? `
            <div class="post-menu">
                <span class="material-icons post-menu-btn" onclick="togglePostMenu(${post.PostID})">
                    more_horiz
                </span>
                <div class="post-menu-dropdown" id="post-menu-${post.PostID}">
                    <button onclick="editPost(${post.PostID})">✏️ Chỉnh sửa bài viết</button>
                    <button onclick="changePrivacy(${post.PostID})">🔒 Chỉnh quyền riêng tư</button>
                    <button onclick="openDeletePostModal(${post.PostID})">❌ Xóa bài viết</button>
                </div>
            </div>
        ` : "" }

    </header>

    <div class="post-content">${escapeHtml(post.Content)}</div>
    ${mediaHtml}

  <div class="post-stats">
      ${
        totalReact > 0
          ? `<div class="stat-item reaction-display">
              ${renderReactionIcons(reactions.summary, post.PostID)}
              <span class="reaction-count"
                onmouseenter="showReactionUsersTooltip(${post.PostID}, 'all', event)"
                onmouseleave="hideReactionUsersTooltip()"
                onclick="openReactionUserModal(${post.PostID}, 'all')">
                ${totalReact}
              </span>
            </div>`
          : ""
      }
      ${
        comments.total > 0
            ? `<span class="stat-item comment-count clickable"
                  onclick="toggleComments(${post.PostID})">
                  ${comments.total} bình luận
              </span>`
            : ""
      }
    </div>

    <div class="post-actions">
      <div class="reaction-main-wrap"
          onmouseleave="delayedCloseReactionPicker(${post.PostID})"
          onmouseenter="cancelCloseReactionPicker(${post.PostID})">

        <button class="post-action-btn ${userReact ? "active" : ""}"
                type="button"
                onclick="toggleReaction(${post.PostID}, 'like')"
                onmouseenter="openReactionPicker(${post.PostID})">
            <img src="${reactIcon}" class="react-main-icon">
            <span style="color:${reactColor}; font-weight:600">${reactLabel}</span>
        </button>
        <div class="reaction-picker" id="react-picker-${post.PostID}">
          ${["like","love","care","haha","wow","sad","angry"]
            .map(t => `<button class="reaction-emoji" onclick="chooseReaction(${post.PostID}, '${t}')"><img src="${BASE_URL}/assets/images/${t}.png"></button>`).join("")}
        </div>
      </div>
      <button class="post-action-btn" onclick="toggleComments(${post.PostID})">
        <span class="material-icons">chat_bubble_outline</span><span>Bình luận</span>
      </button>
      <button class="post-action-btn" onclick="sharePost(${post.PostID})">
        <span class="material-icons">share</span><span>Chia sẻ</span>
      </button>
    </div>

    <div class="comments-wrapper" id="comments-${post.PostID}" data-loaded="0" data-mode="top" data-open="0" style="display:none;">
      <div class="comment-filter">
          <button type="button" class="comment-filter-btn"
                  id="comment-filter-btn-${post.PostID}"
                  onclick="toggleCommentFilterMenu(${post.PostID})">
            <span id="comment-filter-text-${post.PostID}">Hot nhất</span>
            <span class="material-icons">expand_more</span>
          </button>
          <div class="comment-filter-menu" id="comment-filter-menu-${post.PostID}">
            <button onclick="changeCommentFilter(${post.PostID}, 'hot')">
              <strong>Hot nhất</strong><br>
              <small>Hiển thị bình luận được yêu thích nhiều nhất trước tiên.</small>
            </button>
            <button onclick="changeCommentFilter(${post.PostID}, 'newest')">
              <strong>Mới nhất</strong><br>
              <small>Hiển thị các bình luận mới nhất trước tiên.</small>
            </button>
            <button onclick="changeCommentFilter(${post.PostID}, 'following')">
              <strong>Người bạn đang theo dõi</strong><br>
              <small>Chỉ hiển thị bình luận từ người bạn theo dõi.</small>
            </button>
            <button onclick="changeCommentFilter(${post.PostID}, 'all')">
              <strong>Tất cả bình luận</strong><br>
              <small>Hiển thị tất cả bình luận, bao gồm cả nội dung có thể là spam.</small>
            </button>
          </div>
        </div>

      <div class="comment-list" id="comment-list-${post.PostID}"></div>
      <form class="comment-form" onsubmit="submitComment(event, ${post.PostID})">
        <input type="text" name="comment" placeholder="Viết bình luận..." autocomplete="off">
        <button type="submit" class="comment-send-btn"><span class="material-icons">send</span></button>
      </form>
    </div>
  </article>`;
}
function toggleComments(postId) {
    const wrap = document.getElementById(`comments-${postId}`);
    if (!wrap) return;

    const isOpen = wrap.dataset.open === "1";

    if (!isOpen) {
        wrap.style.display = "block";
        wrap.dataset.open = "1";

        const mode = wrap.dataset.mode || "hot";
        loadComments(postId, mode);
    } else {
        wrap.style.display = "none";
        wrap.dataset.open = "0";
    }
}

// 🔹 Load Comments
async function loadComments(postId, mode = "hot") {
    const wrap = document.getElementById(`comments-${postId}`);
    const listEl = document.getElementById(`comment-list-${postId}`);
    if (!wrap || !listEl) return;

    wrap.dataset.mode = mode;
    listEl.innerHTML = `<p class="comment-loading">Đang tải bình luận...</p>`;

    try {
        const res = await fetch(`${BASE_URL}/backend/api/community/comments/list.php?post_id=${postId}`);
        const data = await res.json();
        if (data.error) throw new Error(data.error);

        const list = data.comments || [];
        
        // 🟢 ĐẢM BẢO COMMENT STORE TỒN TẠI
        if (!window.commentStore) window.commentStore = {};
        window.commentStore[postId] = list;

        renderCommentsForPost(postId, list, mode);
        wrap.dataset.loaded = "1";
    } catch (err) {
        listEl.innerHTML = `<p class="comment-error">${escapeHtml(err.message)}</p>`;
    }
}

// 🔹 Render Comments
function renderCommentsForPost(postId, comments, mode) {
    const listEl = document.getElementById(`comment-list-${postId}`);
    if (!listEl) return;

    const sorted = sortComments(comments, mode);
    listEl.innerHTML = sorted.map((c) => renderCommentItem(c, postId)).join("");
}

// 🔹 Sort Comments
function sortComments(comments, mode) {
    let arr = Array.isArray(comments) ? [...comments] : [];

    switch (mode) {
        case "hot":
            arr.sort((a, b) => {
                const ra = (a.reactions && a.reactions.total) || 0;
                const rb = (b.reactions && b.reactions.total) || 0;
                return rb - ra;
            });
            break;

        case "newest":
            arr.sort(
                (a, b) => new Date(b.CreatedAt).getTime() - new Date(a.CreatedAt).getTime()
            );
            break;

        case "following":
            arr = arr.filter((c) => c.user && c.user.IsFollowed);
            break;

        case "all":
        default:
            arr.sort(
                (a, b) => new Date(a.CreatedAt).getTime() - new Date(b.CreatedAt).getTime()
            );
            break;
    }

    return arr;
}

// 🔹 Submit Comment
function submitComment(e, postId) {
    e.preventDefault();
    const input = e.target.querySelector('input[name="comment"]');
    if (!input) return;

    const content = input.value.trim();
    if (!content) return;

    fetch(`${BASE_URL}/backend/api/community/comments/create.php`, {
        method: "POST",
        headers: {
            "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8",
        },
        body: `post_id=${encodeURIComponent(postId)}&content=${encodeURIComponent(content)}`,
    })
        .then((res) => res.json())
        .then((data) => {
            if (!data.success) throw new Error(data.error || "Không thể gửi bình luận.");

            input.value = "";

            // Cập nhật số bình luận
            const postEl = document.querySelector(`[data-post-id="${postId}"]`);
            if (postEl && typeof data.total !== "undefined") {
                let countSpan = postEl.querySelector(".comment-count");
                if (!countSpan) {
                    const stats = postEl.querySelector(".post-stats");
                    countSpan = document.createElement("span");
                    countSpan.className = "stat-item comment-count clickable";
                    countSpan.onclick = () => toggleComments(postId);
                    stats.appendChild(countSpan);
                }
                countSpan.textContent = `${data.total} bình luận`;
            }

            // Reload comments
            const wrap = document.getElementById(`comments-${postId}`);
            const mode = wrap ? wrap.dataset.mode || "hot" : "hot";
            
            // 🟢 ĐẢM BẢO COMMENT STORE TỒN TẠI TRƯỚC KHI XÓA
            if (window.commentStore) {
                delete window.commentStore[postId];
            }
            loadComments(postId, mode);
        })
        .catch((err) => alert("Lỗi: " + err.message));
}

// 🔹 Change Comment Filter
async function changeCommentFilter(postId, mode) {
    const wrap = document.getElementById(`comments-${postId}`);
    if (!wrap) return;

    wrap.dataset.mode = mode;

    const textMap = {
        hot: "Hot nhất",
        newest: "Mới nhất",
        following: "Người bạn đang theo dõi",
        all: "Tất cả bình luận",
    };

    const label = document.getElementById(`comment-filter-text-${postId}`);
    if (label) label.textContent = textMap[mode] || textMap.hot;

    const menu = document.getElementById(`comment-filter-menu-${postId}`);
    if (menu) menu.classList.remove("open");

    // 🟢 ĐẢM BẢO COMMENT STORE TỒN TẠI TRƯỚC KHI KIỂM TRA
    if (!window.commentStore || !window.commentStore[postId]) {
        await loadComments(postId, mode);
    } else {
        renderCommentsForPost(postId, window.commentStore[postId], mode);
    }
}
// 🟢 THÊM CÁC HÀM COMMENT BỊ THIẾU
function toggleCommentFilterMenu(postId) {
    const menu = document.getElementById(`comment-filter-menu-${postId}`);
    if (!menu) return;

    // Đóng các menu khác nếu đang mở
    document.querySelectorAll(".comment-filter-menu.open").forEach((m) => {
        if (m !== menu) m.classList.remove("open");
    });

    menu.classList.toggle("open");
}

// 🟢 THÊM HÀM CHO REACTION COMMENT
function openCommentReactionPicker(commentId, ev) {
    const picker = document.getElementById(`cmt-react-picker-${commentId}`);
    if (picker) picker.classList.add("show");
}

function closeCommentReactionPicker(commentId) {
    const picker = document.getElementById(`cmt-react-picker-${commentId}`);
    if (picker) picker.classList.remove("show");
}

function chooseCommentReaction(commentId, type) {
    toggleCommentReaction(commentId, type);
    closeCommentReactionPicker(commentId);
}

// 🟢 THÊM HÀM CHO REPLY SYSTEM
function showReplyBox(commentId, postId) {
    const box = document.getElementById(`reply-box-${commentId}`);
    if (!box) return;

    box.style.display = "block";

    const input = box.querySelector(".reply-input");
    if (!input) return;

    input.focus();

    const nameEl = document.querySelector(`#comment-${commentId} .comment-name`);
    const fullName = nameEl?.innerText || "";
    const username = fullName.replace(/\s+/g, "").toLowerCase();

    if (input.innerText.trim() === "") {
        insertReplyTag(input, fullName, username);
    }

    loadReplies(commentId);
}

async function submitReply(postId, parentId) {
    const input = document.getElementById(`reply-input-${parentId}`);
    if (!input) return;

    const content = input.textContent.trim();
    if (!content) return;

    const res = await fetch("/HeThongChamSocCaKoi/backend/api/community/comments/reply.php", {
        method: "POST",
        headers: { "Content-Type": "application/x-www-form-urlencoded" },
        body: `post_id=${postId}&parent_id=${parentId}&content=${encodeURIComponent(content)}`
    });

    const data = await res.json();
    if (!data.success) {
        alert(data.error);
        return;
    }

    input.innerHTML = "";
    loadReplies(parentId);
}

async function loadReplies(parentId) {
    const wrap = document.querySelector(`#comment-${parentId} > .comment-body > .reply-list`);
    if (!wrap) return;

    const btn = document.querySelector(`#comment-${parentId} .view-replies`);
    if (btn) btn.remove();

    wrap.innerHTML = "Đang tải...";

    const res = await fetch(`/HeThongChamSocCaKoi/backend/api/community/comments/replies.php?comment_id=${parentId}`);
    const data = await res.json();

    if (!data.success) {
        wrap.innerHTML = "Lỗi tải phản hồi";
        return;
    }

    wrap.innerHTML = data.replies.map(renderReplyItem).join("");
}

function insertReplyTag(div, fullName, username) {
    const tag = document.createElement("span");
    tag.className = "reply-tag";
    tag.dataset.username = username;
    tag.innerHTML = `<b>${fullName}</b>`;
    tag.contentEditable = "false";

    const space = document.createTextNode(" ");

    const sel = window.getSelection();
    const range = sel.getRangeAt(0);

    range.insertNode(space);
    range.insertNode(tag);

    range.setStartAfter(space);
    range.setEndAfter(space);
    sel.removeAllRanges();
    sel.addRange(range);
}

// 🟢 THÊM HÀM RENDER REPLY ITEM
function renderReplyItem(r) {
    const u = r.user || {};
    const name = displayName(u);
    const avatarText = name[0].toUpperCase();

    const avatarUrl = buildAvatarURL(u) || null;

    const sum = r.reactions?.summary || {};
    const total = r.reactions?.total || 0;

    const reactIconMap = {
        like: `${BASE_URL}/assets/images/like.png`,
        love: `${BASE_URL}/assets/images/love.png`,
        care: `${BASE_URL}/assets/images/care.png`,
        haha: `${BASE_URL}/assets/images/haha.png`,
        wow: `${BASE_URL}/assets/images/wow.png`,
        sad: `${BASE_URL}/assets/images/sad.png`,
        angry: `${BASE_URL}/assets/images/angry.png`,
    };

    const reactTextMapLocal = {
        like: "Thích",
        love: "Yêu thích",
        care: "Thương thương",
        haha: "Haha",
        wow: "Wow",
        sad: "Buồn",
        angry: "Tức giận",
    };

    const reactColorMapLocal = {
        like: "#2078f4",
        love: "#f53b57",
        care: "#f7b125",
        haha: "#f7b125",
        wow: "#f7b125",
        sad: "#f7b125",
        angry: "#e03023",
    };

    const userReact = r.reactions?.user || null;
    const reactLabel = userReact ? reactTextMapLocal[userReact] : "Thích";
    const reactColor = userReact ? reactColorMapLocal[userReact] : "#6b6b6b";

    return `
    <div class="comment-item reply-level" id="comment-${r.CommentID}">
        <div class="comment-avatar">
            ${avatarUrl ? `
                <img class="comment-avatar-img"
                     src="${avatarUrl}"
                     onerror="this.style.display='none'; this.nextElementSibling.style.display='flex';">
            ` : ""}
            <div class="avatar-circle" style="${avatarUrl ? "display:none;" : ""}">
                ${avatarText}
            </div>
        </div>

        <div class="comment-body">
            <div class="comment-bubble">
                <div class="comment-name">${name}</div>
                <div class="comment-text">${escapeHtml(r.Content)}</div>
            </div>

            <div class="comment-footer">
                <div class="comment-meta">
                    <span class="comment-time">${r.CreatedAt ? r.CreatedAt.slice(0, 16) : ""}</span>

                    <div class="cmt-like-wrap">
                        <span class="cmt-action cmt-action-like ${userReact ? "active" : ""}"
                              style="color: ${reactColor}"
                              onmouseenter="openCommentReactionPicker(${r.CommentID}, event)"
                              onclick="toggleCommentReaction(${r.CommentID}, 'like')">
                            ${reactLabel}
                        </span>

                        <div class="cmt-react-picker"
                             id="cmt-react-picker-${r.CommentID}"
                             onmouseleave="closeCommentReactionPicker(${r.CommentID})">
                             ${['like','love','care','haha','wow','sad','angry'].map(t => `
                                <button class="cmt-react-emoji"
                                        onclick="event.stopPropagation(); chooseCommentReaction(${r.CommentID}, '${t}')">
                                    <img src="${BASE_URL}/assets/images/${t}.png">
                                </button>
                             `).join("")}
                        </div>
                    </div>

                    <span class="cmt-action"
                          onclick="showReplyBox(${r.CommentID}, ${r.PostID})">
                        Trả lời
                    </span>
                </div>

                <div class="comment-react-right" id="cmt-react-reply-${r.CommentID}">
                    ${Object.entries(sum)
                        .sort((a,b)=>b[1]-a[1])
                        .slice(0,3)
                        .map(([t]) => `
                            <img class="cmt-react-icon"
                                 src="${reactIconMap[t]}"
                                 onmouseenter="showCommentReactionUsersTooltip(${r.CommentID}, '${t}', event)"
                                 onmouseleave="hideReactionUsersTooltip()"
                                 onclick="openCommentReactionUserModal(${r.CommentID}, '${t}')">
                        `).join("")}
                    ${total > 0 ? `<span class="react-total">${total}</span>` : ""}
                </div>
            </div>

            ${r.ReplyCount > 0 ? `
                <div class="view-replies reply-child" onclick="loadReplies(${r.CommentID})">
                    Xem ${r.ReplyCount} phản hồi
                </div>
            ` : ""}

            <div class="reply-list" id="reply-list-${r.CommentID}"></div>

            <div class="reply-box" id="reply-box-${r.CommentID}" style="display:none; margin-left:45px;">
                <div class="reply-input" id="reply-input-${r.CommentID}" contenteditable="true"></div>
                <button class="reply-send-btn" onclick="submitReply(${r.PostID}, ${r.CommentID})">
                    <span class="material-icons">send</span>
                </button>
            </div>
        </div>
    </div>`;
}

// 🟢 THÊM SỰ KIỆN CLICK CHO REPLY TAG
document.addEventListener("click", e => {
    if (e.target.classList.contains("reply-tag")) {
        const username = e.target.dataset.username;
        openUserProfile(username);
    }
});
// 🟢 THÊM CÁC HÀM XỬ LÝ MENU 3 CHẤM
function togglePostMenu(postId) {
    // Đóng tất cả menu khác trước
    document.querySelectorAll(".post-menu-dropdown").forEach(menu => {
        if (menu.id !== `post-menu-${postId}`) {
            menu.style.display = "none";
        }
    });
    
    const menu = document.getElementById(`post-menu-${postId}`);
    if (menu) {
        menu.style.display = (menu.style.display === "block") ? "none" : "block";
    }
}

// 🟢 Đóng menu khi click ra ngoài
document.addEventListener("click", (e) => {
    if (!e.target.closest(".post-menu")) {
        document.querySelectorAll(".post-menu-dropdown").forEach(menu => {
            menu.style.display = "none";
        });
    }
});

// 🟢 HÀM MỞ MODAL XÓA BÀI VIẾT
function openDeletePostModal(postId) {
    // Xóa modal cũ nếu có
    const old = document.getElementById("delete-post-modal");
    if (old) old.remove();

    const modal = document.createElement("div");
    modal.id = "delete-post-modal";
    modal.className = "delete-post-modal";

    modal.innerHTML = `
        <div class="dp-overlay" onclick="closeDeletePostModal()"></div>
        <div class="dp-box">
            <div class="dp-title">Xóa bài viết?</div>
            <div class="dp-text">Bạn có chắc chắn muốn xóa bài viết này không? Hành động này không thể hoàn tác.</div>
            <div class="dp-footer">
                <button class="dp-btn cancel" onclick="closeDeletePostModal()">Hủy</button>
                <button class="dp-btn delete" onclick="confirmDeletePost(${postId})">Xóa</button>
            </div>
        </div>
    `;

    document.body.appendChild(modal);
}

// 🟢 HÀM ĐÓNG MODAL XÓA
function closeDeletePostModal() {
    const modal = document.getElementById("delete-post-modal");
    if (modal) modal.remove();
}

// 🟢 HÀM XÁC NHẬN XÓA BÀI VIẾT
async function confirmDeletePost(postId) {
    try {
        const res = await fetch(`${BASE_URL}/backend/api/community/posts/delete.php`, {
            method: "POST",
            headers: { "Content-Type": "application/x-www-form-urlencoded" },
            body: `post_id=${postId}`
        });

        const data = await res.json();

        if (!data.success) {
            alert("Lỗi: " + data.error);
            return;
        }

        closeDeletePostModal();
        // Reload lại trang user posts
        loadUserPosts(TARGET_USERNAME);
    } catch (error) {
        alert("Lỗi khi xóa bài viết: " + error.message);
    }
}

// 🟢 HÀM CHỈNH SỬA BÀI VIẾT - PHIÊN BẢN ĐẦY ĐỦ
// 🟢 HÀM CHỈNH SỬA BÀI VIẾT - PHIÊN BẢN ĐẦY ĐỦ
async function editPost(postId) {
    // Đóng menu
    document.querySelectorAll(".post-menu-dropdown").forEach(menu => {
        menu.style.display = "none";
    });
    
    console.log("🟡 Editing post:", postId);
    console.log("🟡 CURRENT_AVATAR:", window.CURRENT_AVATAR);
    
    // Kiểm tra xem hàm từ main.js có tồn tại không
    if (typeof window.editPost === "function" && window.editPost !== editPost) {
        window.editPost(postId);
        return;
    }
    
    // Nếu không, sử dụng phiên bản dự phòng
    try {
        const old = document.getElementById("edit-modal");
        if (old) old.remove();

        const postEl = document.querySelector(`[data-post-id="${postId}"]`);
        if (!postEl) {
            alert("Không tìm thấy bài viết");
            return;
        }

        // Lấy nội dung bài viết
        let caption = "";
        const normalContent = postEl.querySelector(".post-content");
        const sharedCaption = postEl.querySelector(".shared-caption");
        
        if (normalContent) {
            caption = normalContent.innerText.trim();
        } else if (sharedCaption) {
            caption = sharedCaption.innerText.trim();
        }

        // Lấy thông tin privacy từ data attribute
        let privacy = postEl.getAttribute("data-privacy") || "public";

        // 🟢 FIX: Xử lý avatar URL đúng cách
        const username = window.CURRENT_USERNAME || "Bạn";
        let avatarUrl = `${BASE_URL}/assets/images/default-avatar.png`; // fallback
        
        if (window.CURRENT_AVATAR && window.CURRENT_AVATAR.trim() !== "") {
            const avatar = window.CURRENT_AVATAR.trim();
            if (avatar.startsWith("http://") || avatar.startsWith("https://")) {
                avatarUrl = avatar;
            } else if (avatar.startsWith("/")) {
                avatarUrl = BASE_URL + avatar;
            } else {
                avatarUrl = `${BASE_URL}/uploads/avatars/${avatar}`;
            }
        }
        
        console.log("🟡 Final avatar URL:", avatarUrl);

        // Tạo modal chỉnh sửa
        const popup = document.createElement("div");
        popup.id = "edit-modal";
        popup.className = "edit-modal";

        popup.innerHTML = `
            <div class="edit-box">
                <div class="edit-header">
                    Chỉnh sửa bài viết
                    <button class="edit-close" onclick="document.getElementById('edit-modal').remove()">✕</button>
                </div>

                <div class="edit-user">
                    <img src="${avatarUrl}" class="edit-user-avatar" 
                         onerror="this.src='${BASE_URL}/assets/images/default-avatar.png'">
                    <div>
                        <div class="edit-username"><strong>${username}</strong></div>
                        <div class="edit-privacy-display" onclick="togglePrivacySelect()">
                            <span id="edit-privacy-icon">🌍</span>
                            <span id="edit-privacy-text">Công khai</span>
                        </div>
                        <div class="edit-privacy-dropdown" id="edit-privacy-dropdown" style="display: none;">
                            <div class="privacy-option" onclick="setPrivacy('public')">🌍 Công khai</div>
                            <div class="privacy-option" onclick="setPrivacy('followers')">👥 Người theo dõi</div>
                            <div class="privacy-option" onclick="setPrivacy('private')">🔒 Chỉ mình tôi</div>
                        </div>
                    </div>
                </div>

                <textarea id="edit-content" class="edit-textarea"
                    placeholder="${caption ? '' : `${window.CURRENT_USERNAME || ''} ơi, bạn đang nghĩ gì thế?`}"
                >${caption}</textarea>

                <div id="edit-media-list" class="edit-media-list">
                    <div class="loading">Đang tải media...</div>
                </div>

                <button class="add-media-btn" onclick="document.getElementById('edit-add-media').click()">
                    <span class="material-icons">add_to_photos</span> Thêm ảnh/video
                </button>

                <input type="file" id="edit-add-media" accept="image/*,video/*" multiple hidden>

                <div class="edit-footer">
                    <button class="edit-btn cancel" onclick="document.getElementById('edit-modal').remove()">Hủy</button>
                    <button class="edit-btn save" onclick="submitEditPost(${postId})">Lưu thay đổi</button>
                </div>
            </div>
        `;

        document.body.appendChild(popup);
        
        // Áp dụng privacy hiện tại
        setTimeout(() => {
            const privacyTextMap = {
                'public': 'Công khai',
                'followers': 'Người theo dõi', 
                'private': 'Chỉ mình tôi'
            };
            const privacyIconMap = {
                'public': '🌍',
                'followers': '👥',
                'private': '🔒'
            };
            
            const textEl = document.getElementById("edit-privacy-text");
            const iconEl = document.getElementById("edit-privacy-icon");
            
            if (textEl && iconEl) {
                textEl.textContent = privacyTextMap[privacy] || 'Công khai';
                iconEl.textContent = privacyIconMap[privacy] || '🌍';
            }
        }, 20);

        // Load media cũ
        loadOldMedia(postId);

    } catch (error) {
        console.error("Lỗi khi mở chỉnh sửa:", error);
        alert("Lỗi khi mở chỉnh sửa bài viết");
    }
}
// 🟢 HÀM THAY ĐỔI QUYỀN RIÊNG TƯ - PHIÊN BẢN ĐẦY ĐỦ
function changePrivacy(postId) {
    // Đóng menu
    document.querySelectorAll(".post-menu-dropdown").forEach(menu => {
        menu.style.display = "none";
    });
    
    console.log("🟡 Changing privacy for post:", postId);
    
    // Kiểm tra xem hàm từ main.js có tồn tại không
    if (typeof window.changePrivacy === "function" && window.changePrivacy !== changePrivacy) {
        window.changePrivacy(postId);
        return;
    }
    
    // Nếu không, sử dụng phiên bản dự phòng
    const post = window._communityPosts?.[postId];
    const currentPrivacy = post?.Privacy || "public";
    openPrivacyModal(postId, currentPrivacy);
}

// 🟢 HÀM MỞ MODAL PRIVACY
function openPrivacyModal(postId, currentPrivacy) {
    const old = document.getElementById("privacy-modal");
    if (old) old.remove();

    const modal = document.createElement("div");
    modal.id = "privacy-modal";
    modal.className = "privacy-modal";

    const list = [
        { key: "public", icon: "🌍", label: "Công khai", desc: "Bất kỳ ai cũng có thể xem" },
        { key: "followers", icon: "👥", label: "Người theo dõi", desc: "Chỉ những người theo dõi bạn" },
        { key: "private", icon: "🔒", label: "Chỉ mình tôi", desc: "Chỉ có bạn mới xem được" }
    ];

    modal.innerHTML = `
        <div class="pm-overlay" onclick="closePrivacyModal()"></div>
        <div class="pm-box">
            <div class="pm-header">
                Chọn đối tượng
                <span class="pm-close" onclick="closePrivacyModal()">✕</span>
            </div>
            <div class="pm-list">
                ${list.map(item => `
                    <div class="pm-item ${item.key === currentPrivacy ? "selected" : ""}"
                        onclick="selectPrivacy('${item.key}')">
                        <div class="pm-left-icon">${item.icon}</div>
                        <div class="pm-text">
                            <div class="pm-label">${item.label}</div>
                            <div class="pm-desc">${item.desc}</div>
                        </div>
                        <div class="pm-radio">
                            <span class="circle"></span>
                        </div>
                    </div>
                `).join("")}
            </div>
            <div class="pm-footer">
                <button class="pm-btn cancel" onclick="closePrivacyModal()">Hủy</button>
                <button class="pm-btn save" onclick="savePrivacy(${postId})">Lưu</button>
            </div>
        </div>
    `;

    document.body.appendChild(modal);
    window.SELECTED_PRIVACY = currentPrivacy;
}

// 🟢 HÀM CHỌN PRIVACY
function selectPrivacy(v) {
    window.SELECTED_PRIVACY = v;
    document.querySelectorAll(".pm-item").forEach(el => {
        el.classList.remove("selected");
    });
    const selected = document.querySelector(`.pm-item[onclick="selectPrivacy('${v}')"]`);
    if (selected) selected.classList.add("selected");
}

// 🟢 HÀM LƯU PRIVACY
async function savePrivacy(postId) {
    try {
        const fd = new FormData();
        fd.append("post_id", postId);
        fd.append("privacy", window.SELECTED_PRIVACY);

        const res = await fetch(`${BASE_URL}/backend/api/community/posts/update_privacy.php`, {
            method: "POST",
            body: fd
        });

        const data = await res.json();

        if (!data.success) {
            alert("Lỗi: " + data.error);
            return;
        }

        closePrivacyModal();
        // Cập nhật UI ngay lập tức
        const postEl = document.querySelector(`[data-post-id="${postId}"]`);
        if (postEl) {
            postEl.setAttribute("data-privacy", window.SELECTED_PRIVACY);
        }
        alert("✅ Đã cập nhật quyền riêng tư!");
        
    } catch (error) {
        alert("Lỗi khi cập nhật quyền riêng tư: " + error.message);
    }
}

// 🟢 HÀM ĐÓNG MODAL PRIVACY
function closePrivacyModal() {
    const m = document.getElementById("privacy-modal");
    if (m) m.remove();
}

// 🟢 HÀM LOAD MEDIA CŨ
function loadOldMedia(postId) {
    const wrap = document.getElementById("edit-media-list");
    if (!wrap) return;
    
    wrap.innerHTML = "Đang tải media...";

    fetch(`${BASE_URL}/backend/api/community/posts/get_media.php?post_id=${postId}`)
        .then(res => res.json())
        .then(data => {
            if (!data.media || !data.media.length) {
                wrap.innerHTML = `<p class="no-media">Không có media.</p>`;
                return;
            }

            wrap.innerHTML = data.media.map(m => {
                const fileURL = m.FilePath.startsWith("http")
                    ? m.FilePath
                    : window.location.origin + m.FilePath;

                return `
                    <div class="edit-media-item" data-id="${m.MediaID}">
                        ${m.MediaType === "video"
                            ? `<video src="${fileURL}" controls class="video-thumb"></video>`
                            : `<img src="${fileURL}" class="image-thumb">`
                        }
                        <button class="remove-media-btn" onclick="removeEditMedia(this, ${m.MediaID})">✕</button>
                    </div>
                `;
            }).join("");

        })
        .catch(err => {
            wrap.innerHTML = `<p class="error">Lỗi load media.</p>`;
        });
}

// 🟢 HÀM XÓA MEDIA KHI CHỈNH SỬA
function removeEditMedia(btn, mediaId) {
    if (!window.removedMedia) window.removedMedia = [];
    window.removedMedia.push(mediaId);
    btn.parentElement.remove();
}

// 🟢 HÀM GỬI CHỈNH SỬA
async function submitEditPost(postId) {
    const content = document.getElementById("edit-content")?.value || "";
    
    const fd = new FormData();
    fd.append("post_id", postId);
    fd.append("content", content);
    
    // Lấy privacy hiện tại
    const privacyText = document.getElementById("edit-privacy-text")?.textContent || "Công khai";
    let privacy = "public";
    if (privacyText === "Người theo dõi") privacy = "followers";
    if (privacyText === "Chỉ mình tôi") privacy = "private";
    fd.append("privacy", privacy);
    
    // Thêm media đã xóa
    if (window.removedMedia && window.removedMedia.length > 0) {
        fd.append("remove_media", JSON.stringify(window.removedMedia));
    }
    
    // Thêm media mới
    const addMediaInput = document.getElementById("edit-add-media");
    if (addMediaInput && addMediaInput.files) {
        for (let file of addMediaInput.files) {
            fd.append("add_media[]", file);
        }
    }

    try {
        const res = await fetch(`${BASE_URL}/backend/api/community/posts/update.php`, {
            method: "POST",
            body: fd
        });

        const data = await res.json();
        if (!data.success) {
            alert("Lỗi: " + data.error);
            return;
        }

        document.getElementById("edit-modal").remove();
        alert("✅ Đã cập nhật bài viết!");
        loadUserPosts(TARGET_USERNAME);
        
    } catch (error) {
        alert("Lỗi khi cập nhật bài viết: " + error.message);
    }
}

// 🟢 HÀM TOGGLE PRIVACY SELECT
function togglePrivacySelect() {
    const box = document.getElementById("edit-privacy-dropdown");
    if (box) {
        box.style.display = (box.style.display === "block") ? "none" : "block";
    }
}

// 🟢 HÀM SET PRIVACY
function setPrivacy(value) {
    const textMap = {
        'public': 'Công khai',
        'followers': 'Người theo dõi',
        'private': 'Chỉ mình tôi'
    };
    const iconMap = {
        'public': '🌍',
        'followers': '👥', 
        'private': '🔒'
    };
    
    const textEl = document.getElementById("edit-privacy-text");
    const iconEl = document.getElementById("edit-privacy-icon");
    
    if (textEl && iconEl) {
        textEl.textContent = textMap[value] || 'Công khai';
        iconEl.textContent = iconMap[value] || '🌍';
    }
    
    // Đóng dropdown
    const box = document.getElementById("edit-privacy-dropdown");
    if (box) box.style.display = "none";
}

// 🟢 HÀM XÓA BÀI CHIA SẺ
async function deletePost(postId) {
    if (!confirm("Bạn có chắc muốn xóa bài chia sẻ này không?")) return;
    
    try {
        const res = await fetch(`${BASE_URL}/backend/api/community/posts/delete.php`, {
            method: "POST",
            headers: {"Content-Type": "application/x-www-form-urlencoded"},
            body: `post_id=${postId}`
        });
        
        const data = await res.json();
        if (!data.success) throw new Error(data.error || "Không thể xóa bài viết.");
        
        alert("✅ Bài viết đã được xóa!");
        loadUserPosts(TARGET_USERNAME); // reload lại user posts
    } catch (err) {
        alert("Lỗi: " + err.message);
    }
}