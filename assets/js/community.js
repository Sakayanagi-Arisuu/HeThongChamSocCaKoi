let COMMUNITY_SCOPE = 'all'; // 'all' | 'following'
const BASE_URL = "/HeThongChamSocCaKoi";
const reactColorMap = {
    like: "#2078f4",
    love: "#f53b57",
    care: "#f7b125",
    haha: "#f7b125",
    wow: "#f7b125",
    sad: "#f7b125",
    angry: "#e03023"
};

const reactTextMap = {
    like: "Đã thích",
    love: "Yêu thích",
    care: "Thương thương",
    haha: "Haha",
    wow: "Wow",
    sad: "Buồn",
    angry: "Tức giận"
};
let tooltipTimeout = null;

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
// Đổi trạng thái nút gửi comment theo nội dung input
document.addEventListener("input", function (e) {
  if (!e.target.matches('.comment-form input[name="comment"]')) return;

  const input = e.target;
  const form = input.closest(".comment-form");
  const btn = form.querySelector(".comment-send-btn");
  if (!btn) return;

  if (input.value.trim() !== "") {
    btn.classList.add("active");   // có chữ -> nút xanh
  } else {
    btn.classList.remove("active"); // trống -> nút xám
  }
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
function renderReactionIcons(summary, postId) {
  if (!summary || Object.keys(summary).length === 0) return "";

  const icons = {
    like: "/HeThongChamSocCaKoi/assets/images/like.png",
    love: "/HeThongChamSocCaKoi/assets/images/love.png",
    care: "/HeThongChamSocCaKoi/assets/images/care.png",
    haha: "/HeThongChamSocCaKoi/assets/images/haha.png",
    wow: "/HeThongChamSocCaKoi/assets/images/wow.png",
    sad: "/HeThongChamSocCaKoi/assets/images/sad.png",
    angry: "/HeThongChamSocCaKoi/assets/images/angry.png"
  };

  return Object.entries(summary)
    .sort((a, b) => b[1] - a[1])
    .slice(0, 3)
    .map(([type]) => `
      <span class="reaction-icon"
        onmouseenter="showReactionUsersTooltip(${postId}, '${type}', event)"
        onmouseleave="hideReactionUsersTooltip()"
        onclick="openReactionUserModal(${postId}, '${type}')"
      >
        <img src="${icons[type]}">
      </span>
    `)
    .join("");
}
async function openReactionUserModal(postId, typeClicked = "all") {

    const popup = document.getElementById("fb-reaction-popup");
    const tabWrap = document.getElementById("fb-reaction-tabs");
    const listWrap = document.getElementById("fb-reaction-list");

    popup.classList.add("show");
    tabWrap.innerHTML = "Đang tải...";
    listWrap.innerHTML = "";

    const res = await fetch(`/HeThongChamSocCaKoi/backend/api/community/reactions/list.php?post_id=${postId}&all=1`);
    const data = await res.json();

    if (!data || !data.summary) {
        tabWrap.innerHTML = "<p>Lỗi tải dữ liệu</p>";
        return;
    }

    const icons = {
        like: "/HeThongChamSocCaKoi/assets/images/like.png",
        love: "/HeThongChamSocCaKoi/assets/images/love.png",
        care: "/HeThongChamSocCaKoi/assets/images/care.png",
        haha: "/HeThongChamSocCaKoi/assets/images/haha.png",
        wow: "/HeThongChamSocCaKoi/assets/images/wow.png",
        sad: "/HeThongChamSocCaKoi/assets/images/sad.png",
        angry: "/HeThongChamSocCaKoi/assets/images/angry.png"
    };

    let tabs = [];

    tabs.push({
        key: "all",
        label: "Tất cả",
        icon: null
    });

    for (let key of Object.keys(data.summary)) {
        if (data.summary[key] > 0) {
            tabs.push({
                key,
                label: data.summary[key],
                icon: icons[key]
            });
        }
    }

    tabWrap.innerHTML = tabs.map(t => `
        <div class="fb-tab ${(t.key === typeClicked ? "active" : "")}"
            onclick="loadFbReactionTab('${postId}', '${t.key}')">
            ${t.icon ? `<img src="${t.icon}">` : ""}
            ${t.label}
        </div>
    `).join("");

    loadFbReactionTab(postId, typeClicked);
}
async function loadFbReactionTab(postId, type) {

    const listWrap = document.getElementById("fb-reaction-list");
    const allTabs = document.querySelectorAll(".fb-tab");

    allTabs.forEach(t => t.classList.remove("active"));
    document.querySelector(`.fb-tab[onclick="loadFbReactionTab('${postId}', '${type}')"]`)
        ?.classList.add("active");

    listWrap.innerHTML = "Đang tải...";

    const res = await fetch(`/HeThongChamSocCaKoi/backend/api/community/reactions/list.php?post_id=${postId}&type=${type}`);
    const data = await res.json();

    if (!data.users.length) {
        listWrap.innerHTML = "<p>Không có ai</p>";
        return;
    }

  listWrap.innerHTML = data.users.map(u => {

    let avatar = u.AvatarURL && u.AvatarURL.trim() !== ""
        ? `/HeThongChamSocCaKoi/uploads/avatars/${u.AvatarURL}`
        : null;

    let firstChar = (u.Username || "?")[0].toUpperCase();

    // icon cảm xúc
    const iconMap = {
    like: "/HeThongChamSocCaKoi/assets/images/like.png",
    love: "/HeThongChamSocCaKoi/assets/images/love.png",
    care: "/HeThongChamSocCaKoi/assets/images/care.png",
    haha: "/HeThongChamSocCaKoi/assets/images/haha.png",
    wow: "/HeThongChamSocCaKoi/assets/images/wow.png",
    sad: "/HeThongChamSocCaKoi/assets/images/sad.png",
    angry: "/HeThongChamSocCaKoi/assets/images/angry.png"
};


    let reactIcon = iconMap[u.Type] || "";

    return `
        <div class="fb-user-item">

            <!-- AVATAR WRAP -->
            <div class="fb-avatar-wrap">

                ${avatar ? `
                    <img class="fb-user-avatar"
                        src="${avatar}"
                        onerror="this.style.display='none'; this.nextElementSibling.style.display='flex';">
                ` : `
                    <div class="avatar-letter">${firstChar}</div>
                `}

                <!-- fallback avatar -->
                <div class="avatar-letter" style="display:none;">${firstChar}</div>

                <!-- Reaction icon -->
                <img class="fb-react-icon" src="${reactIcon}">
            </div>

            <!-- USERNAME (clickable + underline on hover) -->
            <div class="fb-user-info">
                <a href="/HeThongChamSocCaKoi/frontend/profile.php?u=${u.Username}"
                   class="fb-user-name">${u.Username}</a>
            </div>

        </div>
    `;
}).join("");

}

function closeFbReactionPopup() {
    document.getElementById("fb-reaction-popup").classList.remove("show");
}
function buildAvatarURL(u) {
    if (!u.AvatarURL || u.AvatarURL.trim() === "") return null;

    let url = u.AvatarURL.trim();

    if (url.startsWith("http://") || url.startsWith("https://")) return url;
    if (url.startsWith("/")) return BASE_URL + url;

    return `${BASE_URL}/uploads/avatars/${url}`;
}



async function showReactionUsersTooltip(postId, type, ev) {
    clearTimeout(tooltipTimeout);

    const tooltip = document.getElementById("reaction-tooltip");
    const icon = ev.target.closest(".reaction-icon") || ev.target.closest(".reaction-count");
    const rect = icon.getBoundingClientRect();

    tooltip.style.display = "block";
    tooltip.innerHTML = "Đang tải...";

    await new Promise(requestAnimationFrame);

    let url = "";
    if (type === "all") {
        url = `/HeThongChamSocCaKoi/backend/api/community/reactions/list.php?post_id=${postId}&all=1`;
    } else {
        url = `/HeThongChamSocCaKoi/backend/api/community/reactions/list.php?post_id=${postId}&type=${type}`;
    }

    const res = await fetch(url);
    const data = await res.json();

    const reactionNames = {
        all: "Tất cả",
        like: "Thích",
        love: "Yêu thích",
        care: "Thương thương",
        haha: "Haha",
        wow: "Wow",
        sad: "Buồn",
        angry: "Phẫn nộ"
    };

    const title = `<div class="tooltip-title">${reactionNames[type] || "Cảm xúc"}</div>`;
    const divider = `<div class="tooltip-divider"></div>`;

    let users = "";

    if (type === "all") {
        if (!data.users.length) {
            users = "<div class='tooltip-user'>Không có ai</div>";
        } else {
            users = data.users
                .slice(0, 30) // tránh tooltip quá dài
                .map(u => `<div class="tooltip-user">${u.FullName || u.Username}</div>`)
                .join("");
        }
    } else {
        if (!data.users.length) {
            users = "<div class='tooltip-user'>Không có ai</div>";
        } else {
            users = data.users
                .map(u => `<div class="tooltip-user">${u.FullName || u.Username}</div>`)
                .join("");
        }
    }

    tooltip.innerHTML = title + divider + users;

    await new Promise(requestAnimationFrame);

    const tWidth = tooltip.offsetWidth;
    const tHeight = tooltip.offsetHeight;

    tooltip.style.left = (rect.left + rect.width / 2 - tWidth / 2) + "px";
    tooltip.style.top = (rect.top - tHeight - 10) + "px";
}



function hideReactionUsersTooltip() {
    tooltipTimeout = setTimeout(() => {
        document.getElementById("reaction-tooltip").style.display = "none";
    }, 100);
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
  // Reaction icon + label map
const reactIconMap = {
  like: "/HeThongChamSocCaKoi/assets/images/like.png",
  love: "/HeThongChamSocCaKoi/assets/images/love.png",
  care: "/HeThongChamSocCaKoi/assets/images/care.png",
  haha: "/HeThongChamSocCaKoi/assets/images/haha.png",
  wow: "/HeThongChamSocCaKoi/assets/images/wow.png",
  sad: "/HeThongChamSocCaKoi/assets/images/sad.png",
  angry: "/HeThongChamSocCaKoi/assets/images/angry.png"
};

const reactTextMap = {
  like: "Đã thích",
  love: "Yêu thích",
  care: "Thương thương",
  haha: "Haha",
  wow: "Wow",
  sad: "Buồn",
  angry: "Tức giận"
};
const reactColorMap = {
  like:  "#2078f4",   // xanh Like
  love:  "#f53b57",   // hồng đỏ Love
  care:  "#f7b125",   // vàng Care
  haha:  "#f7b125",   // vàng Haha
  wow:   "#f7b125",   // vàng Wow
  sad:   "#f7b125",   // vàng Sad
  angry: "#e03023"    // đỏ Angry
};

  // Nhãn nút cảm xúc
let reactLabel = userReact ? reactTextMap[userReact] : "Thích";
let reactIcon  = userReact
    ? reactIconMap[userReact]
    : "/HeThongChamSocCaKoi/assets/images/like-outline.png"; // icon màu xám

let reactColor = userReact ? reactColorMap[userReact] : "#6b6b6b"; // màu xám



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
            <img src="${m.FilePath ? escapeHtml(m.FilePath) : '/HeThongChamSocCaKoi/assets/images/no-image.png'}" alt="">
          </div>`;
        }).join("")}
      </div>`
    : "";

  // comments preview (tối đa 3 bình luận như list.php trả về)
const commentsHtml = comments.items.map(c => {
  const cu = c.user;
  const replyCount = c.ReplyCount || 0;

  return `
  <div class="comment-item" id="comment-${c.CommentID}">
    <div class="comment-avatar">
      <div class="avatar-circle">
        ${cu.FullName ? cu.FullName[0] : cu.Username[0]}
      </div>
    </div>

    <div class="comment-body">

      <div class="comment-bubble">
        <div class="comment-name">${cu.FullName || cu.Username}</div>
        <div class="comment-text">${c.Content}</div>
      </div>

      <div class="comment-footer">
        <div class="comment-meta">
          <span class="comment-time">${c.CreatedAt}</span>

          <!-- LIKE + PICKER gộp chung 1 wrap để position relative -->
            <div class="cmt-like-wrap">
            <span class="cmt-action cmt-action-like ${c.reactions?.user ? 'active' : ''}"
                  style="${c.reactions?.user ? `color:${reactColorMap[c.reactions.user]}` : ''}"
                  onmouseenter="openCommentReactionPicker(${c.CommentID}, event)"
                  onclick="toggleCommentReaction(${c.CommentID}, 'like')">
                  ${c.reactions?.user ? reactTextMap[c.reactions.user] : "Thích"}
            </span>

              <div class="cmt-react-picker" id="cmt-react-picker-${c.CommentID}"
                  onmouseleave="closeCommentReactionPicker(${c.CommentID})">

                  <button class="cmt-react-emoji" onclick="event.stopPropagation(); chooseCommentReaction(${c.CommentID}, 'like')">
                      <img src="/HeThongChamSocCaKoi/assets/images/like.png">
                  </button>

                  <button class="cmt-react-emoji" onclick="event.stopPropagation(); chooseCommentReaction(${c.CommentID}, 'love')">
                      <img src="/HeThongChamSocCaKoi/assets/images/love.png">
                  </button>

                  <button class="cmt-react-emoji" onclick="event.stopPropagation(); chooseCommentReaction(${c.CommentID}, 'care')">
                      <img src="/HeThongChamSocCaKoi/assets/images/care.png">
                  </button>

                  <button class="cmt-react-emoji" onclick="event.stopPropagation(); chooseCommentReaction(${c.CommentID}, 'haha')">
                      <img src="/HeThongChamSocCaKoi/assets/images/haha.png">
                  </button>

                  <button class="cmt-react-emoji" onclick="event.stopPropagation(); chooseCommentReaction(${c.CommentID}, 'wow')">
                      <img src="/HeThongChamSocCaKoi/assets/images/wow.png">
                  </button>

                  <button class="cmt-react-emoji" onclick="event.stopPropagation(); chooseCommentReaction(${c.CommentID}, 'sad')">
                      <img src="/HeThongChamSocCaKoi/assets/images/sad.png">
                  </button>

                  <button class="cmt-react-emoji" onclick="event.stopPropagation(); chooseCommentReaction(${c.CommentID}, 'angry')">
                      <img src="/HeThongChamSocCaKoi/assets/images/angry.png">
                  </button>
              </div>

          </div>

          <span class="cmt-action"
                onclick="showReplyBox(${c.CommentID}, ${post.PostID})">
            Trả lời
          </span>
        </div>

        <div class="comment-react-right" id="cmt-react-${c.CommentID}">
            ${(() => {
                const sum = c.reactions?.summary || {};
                const total = c.reactions?.total || 0;

                if (total === 0) return "";

                const icons = {
                    like: "/HeThongChamSocCaKoi/assets/images/like.png",
                    love: "/HeThongChamSocCaKoi/assets/images/love.png",
                    care: "/HeThongChamSocCaKoi/assets/images/care.png",
                    haha: "/HeThongChamSocCaKoi/assets/images/haha.png",
                    wow:  "/HeThongChamSocCaKoi/assets/images/wow.png",
                    sad:  "/HeThongChamSocCaKoi/assets/images/sad.png",
                    angry:"/HeThongChamSocCaKoi/assets/images/angry.png"
                };

                let html = Object.entries(sum)
                    .sort((a,b)=>b[1]-a[1])
                    .slice(0,3)
                    .map(([t]) => `<img class="cmt-react-icon" src="${icons[t]}">`)
                    .join("");

                html += `<span class="react-total">${total}</span>`;

                return html;
            })()}
        </div>
      </div>

      ${replyCount > 0 ? `
        <div class="view-replies" onclick="loadReplies(${c.CommentID})">
          Xem ${replyCount} phản hồi
        </div>` : ""
      }

      <div class="reply-list" id="reply-list-${c.CommentID}"></div>

      <div class="reply-box" id="reply-box-${c.CommentID}" style="display:none;">
        <div class="reply-input"
             id="reply-input-${c.CommentID}"
             contenteditable="true"></div>
        <button class="reply-send-btn"
                type="button"
                onclick="submitReply(${post.PostID}, ${c.CommentID})">
          <span class="material-icons">send</span>
        </button>
      </div>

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

        <img src="${reactIcon}" class="react-main-icon">
        <span style="color:${reactColor}; font-weight:${userReact ? 600 : 400}">
            ${reactLabel}
        </span>
    </button>




    <!-- POPUP ICON -->
    <div class="reaction-picker" id="react-picker-${post.PostID}">
      <button type="button" class="reaction-emoji" onclick="chooseReaction(${post.PostID}, 'like')">
        <img src="/HeThongChamSocCaKoi/assets/images/like.png" />
      </button>

      <button type="button" class="reaction-emoji" onclick="chooseReaction(${post.PostID}, 'love')">
        <img src="/HeThongChamSocCaKoi/assets/images/love.png" />
      </button>

      <button type="button" class="reaction-emoji" onclick="chooseReaction(${post.PostID}, 'care')">
        <img src="/HeThongChamSocCaKoi/assets/images/care.png" />
      </button>

      <button type="button" class="reaction-emoji" onclick="chooseReaction(${post.PostID}, 'haha')">
        <img src="/HeThongChamSocCaKoi/assets/images/haha.png" />
      </button>

      <button type="button" class="reaction-emoji" onclick="chooseReaction(${post.PostID}, 'wow')">
        <img src="/HeThongChamSocCaKoi/assets/images/wow.png" />
      </button>

      <button type="button" class="reaction-emoji" onclick="chooseReaction(${post.PostID}, 'sad')">
        <img src="/HeThongChamSocCaKoi/assets/images/sad.png" />
      </button>

      <button type="button" class="reaction-emoji" onclick="chooseReaction(${post.PostID}, 'angry')">
        <img src="/HeThongChamSocCaKoi/assets/images/angry.png" />
      </button>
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
      <div class="stat-item reaction-display">

        <!-- ICON -->
        ${renderReactionIcons(reactions.summary, post.PostID)}

        <!-- SỐ TỔNG -->
       <span class="reaction-count"
          onmouseenter="showReactionUsersTooltip(${post.PostID}, 'all', event)"
          onmouseleave="hideReactionUsersTooltip()"
          onclick="openReactionUserModal(${post.PostID}, 'all')">

            ${totalReact}
        </span>

    </div>

      <span class="stat-item">${comments.total || 0} bình luận</span>
    </div>


    <div class="post-actions">

    <!-- Nút cảm xúc -->
    <div class="reaction-main-wrap"
         onmouseleave="closeReactionPicker(${post.PostID})">

        <button class="post-action-btn ${userReact ? 'active' : ''}"
                type="button"
                onclick="toggleReaction(${post.PostID}, 'like')"
                onmouseenter="openReactionPicker(${post.PostID})">

            <img src="${reactIcon}" class="react-main-icon">

            <span style="color:${reactColor}; font-weight:600">
                ${reactLabel}
            </span>
        </button>

        <!-- Popup reaction (icon bay ra) -->
        <div class="reaction-picker" id="react-picker-${post.PostID}">
            <button class="reaction-emoji" onclick="chooseReaction(${post.PostID}, 'like')">
                <img src="/HeThongChamSocCaKoi/assets/images/like.png">
            </button>
            <button class="reaction-emoji" onclick="chooseReaction(${post.PostID}, 'love')">
                <img src="/HeThongChamSocCaKoi/assets/images/love.png">
            </button>
            <button class="reaction-emoji" onclick="chooseReaction(${post.PostID}, 'care')">
                <img src="/HeThongChamSocCaKoi/assets/images/care.png">
            </button>
            <button class="reaction-emoji" onclick="chooseReaction(${post.PostID}, 'haha')">
                <img src="/HeThongChamSocCaKoi/assets/images/haha.png">
            </button>
            <button class="reaction-emoji" onclick="chooseReaction(${post.PostID}, 'wow')">
                <img src="/HeThongChamSocCaKoi/assets/images/wow.png">
            </button>
            <button class="reaction-emoji" onclick="chooseReaction(${post.PostID}, 'sad')">
                <img src="/HeThongChamSocCaKoi/assets/images/sad.png">
            </button>
            <button class="reaction-emoji" onclick="chooseReaction(${post.PostID}, 'angry')">
                <img src="/HeThongChamSocCaKoi/assets/images/angry.png">
            </button>
        </div>
    </div>

    <!-- Nút bình luận -->
    <button class="post-action-btn"
            onclick="focusComment(${post.PostID})">
        <span class="material-icons">chat_bubble_outline</span>
        <span>Bình luận</span>
    </button>

    <!-- Nút chia sẻ -->
    <button class="post-action-btn"
            onclick="sharePost(${post.PostID})">
        <span class="material-icons">share</span>
        <span>Chia sẻ</span>
    </button>

</div>
<div class="comments-wrapper" id="comments-${post.PostID}">
  <!-- nơi load bình luận -->
  ${commentsHtml}
<form class="comment-form" onsubmit="submitComment(event, ${post.PostID})">
  <input type="text" name="comment"
         placeholder="Viết bình luận..."
         autocomplete="off">

  <button type="submit" class="comment-send-btn">
    <span class="material-icons">send</span>
  </button>
</form>
  ${moreCommentsHtml}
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

    // 🔥 Cập nhật giao diện tại chỗ – KHÔNG load lại feed
    updatePostReactionUI(postId, data);

  } catch (err) {
    alert("Lỗi: " + err.message);
  }
}

function updatePostReactionUI(postId, data) {
    const post = document.querySelector(`[data-post-id="${postId}"]`);
    if (!post) return;

    // map icon
    const reactIconMap = {
        like:  "/HeThongChamSocCaKoi/assets/images/like.png",
        love:  "/HeThongChamSocCaKoi/assets/images/love.png",
        care:  "/HeThongChamSocCaKoi/assets/images/care.png",
        haha:  "/HeThongChamSocCaKoi/assets/images/haha.png",
        wow:   "/HeThongChamSocCaKoi/assets/images/wow.png",
        sad:   "/HeThongChamSocCaKoi/assets/images/sad.png",
        angry: "/HeThongChamSocCaKoi/assets/images/angry.png"
    };

    const reactTextMap = {
        like: "Đã thích",
        love: "Yêu thích",
        care: "Thương thương",
        haha: "Haha",
        wow: "Wow",
        sad: "Buồn",
        angry: "Phẫn nộ"
    };

    const reactColorMap = {
        like:  "#2078f4",
        love:  "#f53b57",
        care:  "#f7b125",
        haha:  "#f7b125",
        wow:   "#f7b125",
        sad:   "#f7b125",
        angry: "#e03023"
    };

    let type = (data.userReaction || "").trim().toLowerCase();
 // backend trả về type cuối cùng của user

    // === Cập nhật nút cảm xúc ===
    const btn = post.querySelector(".post-action-btn");
    btn.querySelector(".react-main-icon").src = reactIconMap[type];
    btn.querySelector("span:last-child").textContent = reactTextMap[type];
    if (type === null || type === undefined || type === "") {
        // khi bỏ cảm xúc → quay về Like xám
        btn.querySelector(".react-main-icon").src = "/HeThongChamSocCaKoi/assets/images/like-outline.png";
        btn.querySelector("span:last-child").textContent = "Thích";
        btn.querySelector("span:last-child").style.color = "#6b6b6b";
    } else {
        // có cảm xúc → đổi màu + icon
        btn.querySelector(".react-main-icon").src = reactIconMap[type];
        btn.querySelector("span:last-child").textContent = reactTextMap[type];
        btn.querySelector("span:last-child").style.color = reactColorMap[type];
    }

    // === Cập nhật tổng số phản ứng ===
    if (data.total !== undefined) {
        const count = post.querySelector(".reaction-count");
        if (count) count.textContent = data.total;
    }

    // === Cập nhật biểu tượng top 3 reaction ===
    // === Cập nhật biểu tượng top 3 reaction ===
      if (data.summary) {
          const display = post.querySelector(".reaction-display");
          if (display) {

              let html = "";

              Object.entries(data.summary)
                  .sort((a, b) => b[1] - a[1])
                  .slice(0, 3)
                  .forEach(([key]) => {
                      html += `
                          <span class="reaction-icon"
                              onmouseenter="showReactionUsersTooltip(${postId}, '${key}', event)"
                              onmouseleave="hideReactionUsersTooltip()"
                              onclick="openReactionUserModal(${postId}, '${key}')"
                          >
                              <img src="${reactIconMap[key]}">
                          </span>
                      `;
                  });

              html += `
                  <span class="reaction-count"
                      onmouseenter="showReactionUsersTooltip(${postId}, 'all', event)"
                      onmouseleave="hideReactionUsersTooltip()"
                      onclick="openReactionUserModal(${postId}, 'all')"
                  >
                      ${data.total}
                  </span>
              `;

              display.innerHTML = html;
          }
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

function submitComment(e, postId) {
  e.preventDefault();
  const input = e.target.querySelector('input[name="comment"]');
  if (!input) return;

  const content = input.value.trim();  // ✅ dùng value

  if (!content) return;

  try {
    fetch("/HeThongChamSocCaKoi/backend/api/community/comments/create.php", {
      method: "POST",
      headers: {"Content-Type": "application/x-www-form-urlencoded; charset=UTF-8"},
      body: `post_id=${encodeURIComponent(postId)}&content=${encodeURIComponent(content)}`
    })
    .then(res => res.json())
    .then(data => {
      if (!data.success) throw new Error(data.error || "Không thể gửi bình luận.");
      input.value = "";                   // ✅ reset đúng thuộc tính
      loadCommunityFeed(1, COMMUNITY_SCOPE);
    })
    .catch(err => alert("Lỗi: " + err.message));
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
      </div>`;
    }).join("");

    wrap.innerHTML = `
      ${commentsHtml}
      <form class="comment-form" onsubmit="submitComment(event, ${postId})">
        <input type="text" name="comment" placeholder="Viết bình luận..." autocomplete="off">
        <button type="submit" class="comment-send-btn">
          <span class="material-icons">send</span>
        </button>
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
async function toggleCommentReaction(commentId, type) {
    try {
        const res = await fetch("/HeThongChamSocCaKoi/backend/api/community/comment_reactions/toggle.php", {
            method: "POST",
            headers: { "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8" },
            body: `comment_id=${encodeURIComponent(commentId)}&type=${encodeURIComponent(type)}`
        });

        const data = await res.json();
        if (!data.success) throw new Error(data.error || "Lỗi khi thả cảm xúc!");

        updateCommentReactionUI(commentId, data);

    } catch (err) {
        alert("Lỗi: " + err.message);
    }
}
function updateCommentReactionUI(commentId, data) {

    const wrap =
        document.getElementById(`cmt-react-${commentId}`) ||
        document.getElementById(`cmt-react-reply-${commentId}`);

    if (!wrap) return;

    const iconMap = {
        like: "/HeThongChamSocCaKoi/assets/images/like.png",
        love: "/HeThongChamSocCaKoi/assets/images/love.png",
        care: "/HeThongChamSocCaKoi/assets/images/care.png",
        haha: "/HeThongChamSocCaKoi/assets/images/haha.png",
        wow: "/HeThongChamSocCaKoi/assets/images/wow.png",
        sad: "/HeThongChamSocCaKoi/assets/images/sad.png",
        angry: "/HeThongChamSocCaKoi/assets/images/angry.png"
    };

    let html = "";

    if (data.total > 0) {
        html = Object.entries(data.summary)
            .sort((a, b) => b[1] - a[1])
            .slice(0, 3)
            .map(([type]) => `<img class="cmt-react-icon" src="${iconMap[type]}">`)
            .join("") +
            `<span class="react-total">${data.total}</span>`;
    }

    wrap.innerHTML = html;

    // update text
    const likeBtn = document.querySelector(`#comment-${commentId} .cmt-action-like`);
    if (!likeBtn) return;

    const colorMap = {
        like: "#2078f4",
        love: "#f53b57",
        care: "#f7b125",
        haha: "#f7b125",
        wow: "#f7b125",
        sad: "#f7b125",
        angry: "#e03023"
    };

    if (data.userReact) {
        const type = data.userReact.toLowerCase();
        likeBtn.classList.add("active");
        likeBtn.style.color = colorMap[type];
        likeBtn.textContent = reactionName(type);
    } else {
        likeBtn.classList.remove("active");
        likeBtn.style.color = "";
        likeBtn.textContent = "Thích";
    }
}
let commentPickerTimeout = {};
function reactionName(type) {
    return {
        like: "Thích",
        love: "Yêu thích",
        care: "Thương thương",
        haha: "Haha",
        wow: "Wow",
        sad: "Buồn",
        angry: "Tức giận"
    }[type] || "Thích";
}
let cmtPickerHideTimeout = null;

function openCommentReactionPicker(commentId, ev) {
    clearTimeout(commentPickerTimeout[commentId]);

    const wrap = ev.target.closest(".cmt-like-wrap");
    const picker = document.getElementById(`cmt-react-picker-${commentId}`);

    if (!wrap || !picker) return;

    // Ẩn picker khác
    document.querySelectorAll(".cmt-react-picker.show").forEach(p => {
        if (p !== picker) p.classList.remove("show");
    });

    picker.classList.add("show");

    // Định vị picker
    const rect = wrap.getBoundingClientRect();
    requestAnimationFrame(() => {
        picker.style.left = (rect.width/2 - picker.offsetWidth/2) + "px";
        picker.style.top  = (-picker.offsetHeight - 10) + "px";
        picker.style.position = "absolute";
    });

    // Nếu chuột vào picker → KHÔNG ĐƯỢC ẨN
    picker.onmouseenter = () => {
        clearTimeout(commentPickerTimeout[commentId]);
    };
}



function closeCommentReactionPicker(commentId) {
    const picker = document.getElementById(`cmt-react-picker-${commentId}`);
    if (!picker) return;

    setTimeout(() => {
        // Nếu vẫn còn hover chữ "Thích" → KHÔNG ẨN
        const likeHover = document.querySelector(`#comment-${commentId} .cmt-action-like:hover`);
        if (likeHover) return;

        // Nếu vẫn hover picker → KHÔNG ẨN
        if (picker.matches(":hover")) return;

        picker.classList.remove("show");
    }, 10);
}


function chooseCommentReaction(commentId, type) {
    toggleCommentReaction(commentId, type);
    closeCommentReactionPicker(commentId);
}


function showReplyBox(commentId, postId) {
    const box = document.getElementById(`reply-box-${commentId}`);
    if (!box) return;

    box.style.display = "block";

    const input = document.getElementById(`reply-input-${commentId}`);
    if (!input) return;

    input.focus();

    // Lấy FullName
    const nameEl = document.querySelector(`#comment-${commentId} .comment-name`);
    const fullName = nameEl?.innerText || "";
    const username = fullName.replace(/\s+/g, "").toLowerCase();

    // Chỉ chèn khi input đang trống
    if (input.innerText.trim() === "") {
        insertReplyTag(input, fullName, username);
    }

    loadReplies(commentId);
}



async function submitReply(postId, parentId) {
    const input = document.getElementById(`reply-input-${parentId}`);
    const content = input.textContent.trim();  // <<<<<<<<<<<<<<<<<<<<<<<<<<< FIX

    if (!content) return;

    const res = await fetch("/HeThongChamSocCaKoi/backend/api/community/comments/reply.php", {
        method: "POST",
        headers: {"Content-Type": "application/x-www-form-urlencoded"},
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

    // 1) XÓA nút “Xem n phản hồi” của comment đang mở
    const viewBtn = document.querySelector(`#comment-${parentId} .view-replies`);
    if (viewBtn) viewBtn.remove();

    wrap.innerHTML = "Đang tải...";

    const res = await fetch(`/HeThongChamSocCaKoi/backend/api/community/comments/replies.php?comment_id=${parentId}`);
    const data = await res.json();

    if (!data.success) {
        wrap.innerHTML = "Lỗi tải reply";
        return;
    }

    if (!data.replies.length) {
        wrap.innerHTML = "";
        return;
    }
    wrap.innerHTML = data.replies.map(r => {
    const u = r.user || {};
    const name = u.FullName || u.Username || "Người dùng";
    const avatarText = name[0].toUpperCase();
    const sum = r.reactions?.summary || {};
    const total = r.reactions?.total || 0;

    return `
    <div class="comment-item reply-level" id="comment-${r.CommentID}">

        <div class="comment-avatar">
            <div class="avatar-circle">${avatarText}</div>
        </div>

        <div class="comment-body">

            <div class="comment-bubble">
                <div class="comment-name">${name}</div>
                <div class="comment-text">${escapeHtml(r.Content)}</div>
            </div>

            <!-- FOOTER -->
            <div class="comment-footer">
                <div class="comment-meta">
                    <span class="comment-time">${r.CreatedAt.slice(0,16)}</span>

                    <div class="cmt-like-wrap">
                        <span class="cmt-action cmt-action-like ${r.reactions?.user ? 'active' : ''}"
                              style="${r.reactions?.user ? `color:${reactColorMap[r.reactions.user]}` : ''}"
                              onmouseenter="openCommentReactionPicker(${r.CommentID}, event)"
                              onclick="toggleCommentReaction(${r.CommentID}, 'like')">
                            ${r.reactions?.user ? reactTextMap[r.reactions.user] : "Thích"}
                        </span>

                        <div class="cmt-react-picker"
                             id="cmt-react-picker-${r.CommentID}"
                             onmouseleave="closeCommentReactionPicker(${r.CommentID})">
                             ${['like','love','care','haha','wow','sad','angry'].map(t => `
                                <button class="cmt-react-emoji"
                                    onclick="event.stopPropagation(); chooseCommentReaction(${r.CommentID}, '${t}')">
                                    <img src="/HeThongChamSocCaKoi/assets/images/${t}.png">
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
                        .map(([t]) => `<img class="cmt-react-icon" src="/HeThongChamSocCaKoi/assets/images/${t}.png">`)
                        .join("")}
                    ${total > 0 ? `<span class="react-total">${total}</span>` : ""}
                </div>
            </div>

            <!-- ⭐⭐ VIEW REPLIES ĐÚNG VỊ TRÍ – BÊN DƯỚI FOOTER ⭐⭐ -->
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
}).join("");
}
document.addEventListener("click", function(e) {
    if (e.target.classList.contains("reply-tag")) {
        const username = e.target.dataset.username;
        window.location.href = `/HeThongChamSocCaKoi/frontend/profile.php?u=${username}`;
    }
});
function insertReplyTag(div, fullName, username) {
    const tag = document.createElement("span");
    tag.className = "reply-tag";
    tag.dataset.user = username;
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
function renderReplyItem(r) {
    const u = r.user || {};
    const name = u.FullName || u.Username || "Người dùng";
    const avatarText = name[0].toUpperCase();
    const sum = r.reactions?.summary || {};
    const total = r.reactions?.total || 0;

    return `
    <div class="comment-item reply-level" id="comment-${r.CommentID}">
        
        <div class="comment-avatar">
            <div class="avatar-circle">${avatarText}</div>
        </div>

        <div class="comment-body">

            <div class="comment-bubble">
                <div class="comment-name">${name}</div>
                <div class="comment-text">${escapeHtml(r.Content)}</div>
            </div>

            <div class="comment-footer">
                <div class="comment-meta">
                    <span class="comment-time">${r.CreatedAt.slice(0,16)}</span>

                    <div class="cmt-like-wrap">
                        <span class="cmt-action cmt-action-like ${r.reactions?.user ? 'active' : ''}"
                              style="${r.reactions?.user ? `color:${reactColorMap[r.reactions.user]}` : ''}"
                              onmouseenter="openCommentReactionPicker(${r.CommentID}, event)"
                              onclick="toggleCommentReaction(${r.CommentID}, 'like')">
                            ${r.reactions?.user ? reactTextMap[r.reactions.user] : "Thích"}
                        </span>

                        <div class="cmt-react-picker"
                             id="cmt-react-picker-${r.CommentID}"
                             onmouseleave="closeCommentReactionPicker(${r.CommentID})">
                             ${['like','love','care','haha','wow','sad','angry'].map(t => `
                                <button class="cmt-react-emoji"
                                    onclick="event.stopPropagation(); chooseCommentReaction(${r.CommentID}, '${t}')">
                                    <img src="/HeThongChamSocCaKoi/assets/images/${t}.png">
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
                        .map(([t]) => `<img class="cmt-react-icon" src="/HeThongChamSocCaKoi/assets/images/${t}.png">`)
                        .join("")}
                    ${total > 0 ? `<span class="react-total">${total}</span>` : ""}
                </div>

            </div> <!-- END footer -->
        </div> <!-- END .comment-body -->

        <!-- ⭐⭐ VIEW REPLIES NẰM ĐÚNG VỊ TRÍ ⭐⭐ -->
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

    </div>`;
}
