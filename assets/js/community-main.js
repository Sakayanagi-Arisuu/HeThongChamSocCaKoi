  // community-main.js
  // ================== CORE + FEED + POST + COMMENT CƠ BẢN + NOTIFICATIONS ==================

  let COMMUNITY_SCOPE = "all"; // 'all' | 'following'
  const BASE_URL = "/HeThongChamSocCaKoi";

  const reactColorMap = {
    like: "#2078f4",
    love: "#f53b57",
    care: "#f7b125",
    haha: "#f7b125",
    wow: "#f7b125",
    sad: "#f7b125",
    angry: "#e03023",
  };

  const reactTextMap = {
    like: "Đã thích",
    love: "Yêu thích",
    care: "Thương thương",
    haha: "Haha",
    wow: "Wow",
    sad: "Buồn",
    angry: "Tức giận",
  };

  let tooltipTimeout = null;

  // Lưu cache comment mỗi post để đổi filter không cần gọi API lại
  // commentStore[postId] = [list comment]
  const commentStore = {};

  /* ========= Utils ========= */
  function escapeHtml(str) {
    if (str === null || str === undefined) return "";
    return String(str).replace(/[&<>"']/g, (c) =>
      ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[
        c
      ])
    );
  }

  function buildAvatarURL(u) {
    if (!u.AvatarURL || u.AvatarURL.trim() === "") return null;

    let url = u.AvatarURL.trim();

    if (url.startsWith("http://") || url.startsWith("https://")) return url;
    if (url.startsWith("/")) return BASE_URL + url;

    return `${BASE_URL}/uploads/avatars/${url}`;
  }

  /* ========= Khởi động ========= */
document.addEventListener("DOMContentLoaded", () => {
    // Thiết lập placeholder cho input khi người dùng đã đăng nhập
    const postInput = document.getElementById("community-content");
    if (postInput && window.CURRENT_USERNAME) {
        postInput.placeholder = `${window.CURRENT_USERNAME}, bạn đang nghĩ gì?`;
    }

    // Lấy form và thiết lập sự kiện submit - CHỈ KHI FORM TỒN TẠI
    const form = document.getElementById("community-post-form");
    if (form) {
        form.addEventListener("submit", submitCommunityPost);
    }

    // Lắng nghe sự kiện change media - CHỈ KHI INPUT TỒN TẠI  
    const mediaInput = document.getElementById("community-media");
    if (mediaInput) {
        mediaInput.addEventListener("change", function() {
            // Gộp file cũ + file mới
            window.SELECTED_FILES = window.SELECTED_FILES.concat(Array.from(this.files));
            renderCreatePreview();
            // Reset input để có thể chọn lại cùng 1 file
            this.value = "";
        });
    }

    // Khởi tạo thông báo - CHỈ KHI CÓ NÚT THÔNG BÁO
    const notifyBtn = document.getElementById("community-notify-btn");
    if (notifyBtn) {
        initNotifications();
    }

    // Tab feed - CHỈ KHI CÓ TAB
    const tabButtons = document.querySelectorAll(".feed-tab-btn");
    if (tabButtons.length > 0) {
        tabButtons.forEach((btn) => {
            btn.addEventListener("click", () => {
                const scope = btn.dataset.scope || "all";
                // Đổi tab hoạt động
                document.querySelectorAll(".feed-tab-btn").forEach((b) => b.classList.remove("active"));
                btn.classList.add("active");
                loadCommunityFeed(1, scope);
            });
        });
    }

    // ⭐ QUAN TRỌNG: Load feed ban đầu - CHỈ KHI CÓ FEED
    const feed = document.getElementById("community-feed");
    if (feed) {
        loadCommunityFeed();
    }
});

  // Đổi trạng thái nút gửi comment theo nội dung input
  document.addEventListener("input", function (e) {
    if (!e.target.matches('.comment-form input[name="comment"]')) return;

    const input = e.target;
    const form = input.closest(".comment-form");
    const btn = form.querySelector(".comment-send-btn");
    if (!btn) return;

    if (input.value.trim() !== "") {
      btn.classList.add("active"); // có chữ -> nút xanh
    } else {
      btn.classList.remove("active"); // trống -> nút xám
    }
  });

  /* ========= Tooltip REACTION cho POST ========= */
  async function showReactionUsersTooltip(postId, type, ev) {
    clearTimeout(tooltipTimeout);

    const tooltip = document.getElementById("reaction-tooltip");
    const icon =
      ev.target.closest(".reaction-icon") ||
      ev.target.closest(".reaction-count");
    const rect = icon.getBoundingClientRect();

    tooltip.style.display = "block";
    tooltip.innerHTML = "Đang tải...";

    await new Promise(requestAnimationFrame);

    let url = "";
    if (type === "all") {
      url = `${BASE_URL}/backend/api/community/reactions/list.php?post_id=${postId}&all=1`;
    } else {
      url = `${BASE_URL}/backend/api/community/reactions/list.php?post_id=${postId}&type=${type}`;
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
      angry: "Phẫn nộ",
    };

    const title = `<div class="tooltip-title">${
      reactionNames[type] || "Cảm xúc"
    }</div>`;
    const divider = `<div class="tooltip-divider"></div>`;

    let users = "";

    if (type === "all") {
      if (!data.users.length) {
        users = "<div class='tooltip-user'>Không có ai</div>";
      } else {
        users = data.users
          .slice(0, 30)
          .map(
            (u) =>
              `<div class="tooltip-user">${displayName(u)}</div>`
          )
          .join("");
      }
    } else {
      if (!data.users.length) {
        users = "<div class='tooltip-user'>Không có ai</div>";
      } else {
        users = data.users
          .map(
            (u) =>
              `<div class="tooltip-user">${displayName(u)}</div>`
          )
          .join("");
      }
    }

    tooltip.innerHTML = title + divider + users;

    await new Promise(requestAnimationFrame);

    const tWidth = tooltip.offsetWidth;
    const tHeight = tooltip.offsetHeight;

    tooltip.style.left = rect.left + rect.width / 2 - tWidth / 2 + "px";
    tooltip.style.top = rect.top - tHeight - 10 + "px";
  }

  /* ========= Tooltip REACTION cho COMMENT ========= */
async function showCommentReactionUsersTooltip(commentId, type, ev) {
    clearTimeout(tooltipTimeout);

    const tooltip = document.getElementById("reaction-tooltip");
    const icon = ev.target.closest(".cmt-react-icon");
    
    if (!icon) {
        console.error("Không tìm thấy icon reaction");
        return;
    }
    
    const rect = icon.getBoundingClientRect();

    tooltip.style.display = "block";
    tooltip.innerHTML = "Đang tải...";

    await new Promise(requestAnimationFrame);

    try {
        const url = `${BASE_URL}/backend/api/community/comment_reactions/list.php?comment_id=${commentId}&type=${type}`;
        const res = await fetch(url);
        
        if (!res.ok) {
            throw new Error(`HTTP error! status: ${res.status}`);
        }
        
        const data = await res.json();

        // Kiểm tra dữ liệu trả về
        if (!data.success) {
            tooltip.innerHTML = `<div class="tooltip-error">Lỗi: ${data.error || 'Không thể tải dữ liệu'}</div>`;
            return;
        }

        const reactionNames = {
            like: "Thích",
            love: "Yêu thích", 
            care: "Thương thương",
            haha: "Haha",
            wow: "Wow",
            sad: "Buồn",
            angry: "Phẫn nộ",
        };

        const title = `<div class="tooltip-title">${reactionNames[type] || "Cảm xúc"}</div>`;
        const divider = `<div class="tooltip-divider"></div>`;

        let users = "";
        
        // Kiểm tra data.users có tồn tại và là mảng
        if (data.users && Array.isArray(data.users) && data.users.length > 0) {
            users = data.users
                .slice(0, 30)
                .map(u => `<div class="tooltip-user">${displayName(u)}</div>`)
                .join("");
        } else {
            users = "<div class='tooltip-user'>Không có ai</div>";
        }

        tooltip.innerHTML = title + divider + users;

        await new Promise(requestAnimationFrame);

        const tWidth = tooltip.offsetWidth;
        const tHeight = tooltip.offsetHeight;

        tooltip.style.left = Math.min(rect.left + rect.width / 2 - tWidth / 2, window.innerWidth - tWidth - 10) + "px";
        tooltip.style.top = rect.top - tHeight - 10 + "px";

    } catch (error) {
        console.error("Lỗi khi tải tooltip:", error);
        tooltip.innerHTML = `<div class="tooltip-error">Lỗi tải dữ liệu</div>`;
    }
}
// Hiển thị reaction picker khi hover vào icon reaction
function openCommentReactionPicker(commentId, ev) {
    const picker = document.getElementById(`cmt-react-picker-${commentId}`);
    if (picker) picker.classList.add("show");
}

// Ẩn reaction picker khi di chuột ra ngoài
function closeCommentReactionPicker(commentId) {
    const picker = document.getElementById(`cmt-react-picker-${commentId}`);
    if (picker) picker.classList.remove("show");
}

// Thêm reaction vào comment

async function toggleCommentReaction(commentId, type) {
    try {
        console.log("🟡 Toggle comment reaction:", commentId, type);
        
        const res = await fetch("/HeThongChamSocCaKoi/backend/api/community/comment_reactions/toggle.php", {
            method: "POST",
            headers: { "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8" },
            body: `comment_id=${encodeURIComponent(commentId)}&type=${encodeURIComponent(type)}`
        });

        console.log("🟡 Response status:", res.status, res.statusText);
        
        if (!res.ok) {
            throw new Error(`HTTP error! status: ${res.status}`);
        }

        const data = await res.json();
        console.log("🟢 API Response:", data);
        
        if (!data.success) {
            throw new Error(data.error || "Không thể cập nhật cảm xúc.");
        }

        console.log("🟢 Updating UI for comment:", commentId);
        updateCommentReactionUI(commentId, data);

    } catch (err) {
        console.error("🔴 Lỗi toggle comment reaction:", err);
        alert("Lỗi: " + err.message);
    }
}
function updateFollowButtonInPopup(userId, isFollowing) {
    const followButton = document.getElementById(`follow-btn-${userId}`);
    if (followButton) {
        followButton.classList.toggle("following", isFollowing);
        followButton.textContent = isFollowing ? "Đang theo dõi" : "Theo dõi";
    }
}
// Cập nhật UI reaction cho comment
function updateCommentReactionUI(commentId, data) {
    console.log("Updating comment reaction UI:", commentId, data);
    
    const comment = document.querySelector(`#comment-${commentId}`);
    if (!comment) {
        console.error("Không tìm thấy comment:", commentId);
        return;
    }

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

    const type = (data.userReact || "").trim().toLowerCase();

    // Cập nhật nút "Thích"
    const btn = comment.querySelector(".cmt-action-like");
    if (btn) {
        // Xóa tất cả nội dung cũ
        btn.innerHTML = '';
        
        // Tạo icon
        const iconImg = document.createElement("img");
        iconImg.className = "icon-sm";
        
        // Tạo span cho text
        const labelSpan = document.createElement("span");
        
        if (!type) {
            // Không có reaction
            iconImg.src = `${BASE_URL}/assets/images/like-outline.png`;
            labelSpan.textContent = " Thích";
            labelSpan.style.color = "#6b6b6b";
            btn.classList.remove("active");
        } else {
            // Có reaction
            iconImg.src = reactIconMap[type] || `${BASE_URL}/assets/images/like.png`;
            labelSpan.textContent = " " + (reactTextMapLocal[type] || "Thích");
            labelSpan.style.color = reactColorMapLocal[type] || "#2078f4";
            btn.classList.add("active");
        }
        
        btn.appendChild(iconImg);
        btn.appendChild(labelSpan);
    }

    // Cập nhật vùng hiển thị reaction icons
    let display = comment.querySelector(".comment-react-right");
    if (!display) {
        // Tạo mới nếu chưa có
        const commentFooter = comment.querySelector(".comment-footer");
        if (commentFooter) {
            display = document.createElement("div");
            display.className = "comment-react-right";
            display.id = `cmt-react-${commentId}`;
            commentFooter.appendChild(display);
        }
    }

    if (display) {
        let html = "";
        
        // Hiển thị icon reaction nếu có
        if (data.total > 0 && data.summary) {
            // Lọc các reaction có số lượng > 0
            const activeReactions = Object.entries(data.summary)
                .filter(([_, count]) => count > 0)
                .sort((a, b) => b[1] - a[1])
                .slice(0, 3);

            activeReactions.forEach(([reactType]) => {
                html += `
                    <img class="cmt-react-icon"
                        src="${reactIconMap[reactType]}"
                        onmouseenter="showCommentReactionUsersTooltip(${commentId}, '${reactType}', event)"
                        onmouseleave="hideReactionUsersTooltip()"
                        onclick="openCommentReactionUserModal(${commentId}, '${reactType}')">
                `;
            });
            
            html += `<span class="react-total">${data.total}</span>`;
        }
        
        display.innerHTML = html;
    }

    console.log("Comment reaction UI updated successfully");
}

  function hideReactionUsersTooltip() {
    tooltipTimeout = setTimeout(() => {
      const tooltip = document.getElementById("reaction-tooltip");
      if (tooltip) tooltip.style.display = "none";
    }, 100);
  }

  /* ========= Load feed ========= */
 /* ========= Load feed ========= */
async function loadCommunityFeed(page = 1, scope = COMMUNITY_SCOPE) {
    COMMUNITY_SCOPE = scope;
    const feed = document.getElementById("community-feed");
    if (!feed) return; // ⭐ DI CHUYỂN DÒNG NÀY LÊN ĐẦU
    
    feed.innerHTML = `<p class="feed-loading">Đang tải bài viết...</p>`;

    try {
        const res = await fetch(
            `${BASE_URL}/backend/api/community/posts/list.php?page=${page}&scope=${encodeURIComponent(scope)}`
        );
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
        window._communityPosts = {};
        posts.forEach(p => window._communityPosts[p.PostID] = p);

        // ⭐ FIX FOLLOW BUTTON NOT WORKING
        if (typeof attachFollowEventHandlers === "function") {
            attachFollowEventHandlers();
        }
    } catch (e) {
        feed.innerHTML = `<p class="feed-error">Lỗi tải dữ liệu: ${escapeHtml(e.message)}</p>`;
    }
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

  /* ========= Render COMMENT ITEM dùng chung ========= */
  // Render một comment item (một bình luận)
function renderCommentItem(c, postId) {
    const cu = c.user || {};
    const name = displayName(cu);
    const avatarUrl = buildAvatarURL(cu);
    const firstChar = name ? name.charAt(0).toUpperCase() : "?";
    const replyCount = c.ReplyCount || 0;
    const sum = (c.reactions && c.reactions.summary) || {};
    const total = (c.reactions && c.reactions.total) || 0;
    const ctime = c.CreatedAt ? c.CreatedAt.slice(0, 16) : "";

    const iconMap = {
      like: `${BASE_URL}/assets/images/like.png`,
      love: `${BASE_URL}/assets/images/love.png`,
      care: `${BASE_URL}/assets/images/care.png`,
      haha: `${BASE_URL}/assets/images/haha.png`,
      wow: `${BASE_URL}/assets/images/wow.png`,
      sad: `${BASE_URL}/assets/images/sad.png`,
      angry: `${BASE_URL}/assets/images/angry.png`,
    };

    // Hiển thị biểu cảm trong comment
    const reactIconsHtml =
      total > 0
        ? Object.entries(sum)
            .sort((a, b) => b[1] - a[1])
            .slice(0, 3)
            .map(
              ([t]) => `
                <img class="cmt-react-icon"
                    src="${iconMap[t]}"
                    onmouseenter="showCommentReactionUsersTooltip(${c.CommentID}, '${t}', event)"
                    onmouseleave="hideReactionUsersTooltip()"
                    onclick="openCommentReactionUserModal(${c.CommentID}, '${t}')">
            `
            )
            .join("")
        : "";

    return `
    <div class="comment-item" id="comment-${c.CommentID}">
      <div class="comment-avatar">
          ${avatarUrl
            ? `
            <img class="comment-avatar-img"
                src="${avatarUrl}"
                onerror="this.style.display='none'; this.nextElementSibling.style.display='flex';">
          `
            : ""}
          <div class="avatar-circle" style="${avatarUrl ? "display:none;" : ""}">
              ${firstChar}
          </div>
      </div>

      <div class="comment-body">
        <div class="comment-bubble">
          <div class="comment-name">${escapeHtml(name)}</div>
          <div class="comment-text">${escapeHtml(c.Content)}</div>
        </div>

        <div class="comment-footer">
          <div class="comment-meta">
            <span class="comment-time">${escapeHtml(ctime)}</span>

            <div class="cmt-like-wrap">
              <span class="cmt-action cmt-action-like ${c.reactions && c.reactions.user ? "active" : ""}"
                    style="${c.reactions && c.reactions.user ? `color:${reactColorMap[c.reactions.user]}` : ""}"
                    onmouseenter="openCommentReactionPicker(${c.CommentID}, event)"
                    onclick="toggleCommentReaction(${c.CommentID}, 'like')">
                    ${c.reactions && c.reactions.user ? reactTextMap[c.reactions.user] : "Thích"}
              </span>

              <div class="cmt-react-picker" id="cmt-react-picker-${c.CommentID}"
                  onmouseleave="closeCommentReactionPicker(${c.CommentID})">
                ${["like", "love", "care", "haha", "wow", "sad", "angry"]
                  .map(
                    (t) => `
                  <button class="cmt-react-emoji"
                          onclick="event.stopPropagation(); chooseCommentReaction(${c.CommentID}, '${t}')">
                      <img src="${BASE_URL}/assets/images/${t}.png">
                  </button>
                `
                  )
                  .join("")}
              </div>
            </div>

            <span class="cmt-action" onclick="showReplyBox(${c.CommentID}, ${postId})">
              Trả lời
            </span>
          </div>

          <div class="comment-react-right" id="cmt-react-${c.CommentID}">
              ${reactIconsHtml}
              ${total > 0 ? `<span class="react-total">${total}</span>` : ""}
          </div>
        </div>

        ${replyCount > 0 ? `
          <div class="view-replies" onclick="loadReplies(${c.CommentID})">
            Xem ${replyCount} phản hồi
          </div>` : ""}

        <div class="reply-list" id="reply-list-${c.CommentID}"></div>

        <div class="reply-box" id="reply-box-${c.CommentID}" style="display:none;">
          <div class="reply-input"
              id="reply-input-${c.CommentID}"
              contenteditable="true"></div>
          <button class="reply-send-btn"
                  type="button"
                  onclick="submitReply(${postId}, ${c.CommentID})">
            <span class="material-icons">send</span>
          </button>
        </div>

      </div>
    </div>`;
}


  /* ========= REACTION POPUP cho POST ========= */
  async function openReactionUserModal(postId, typeClicked = "all") {
    const popup = document.getElementById("fb-reaction-popup");
    const tabWrap = document.getElementById("fb-reaction-tabs");
    const listWrap = document.getElementById("fb-reaction-list");

    popup.classList.add("show");
    tabWrap.innerHTML = "Đang tải...";
    listWrap.innerHTML = "";

    const res = await fetch(
      `${BASE_URL}/backend/api/community/reactions/list.php?post_id=${postId}&all=1`
    );
    const data = await res.json();

    if (!data || !data.summary) {
      tabWrap.innerHTML = "<p>Lỗi tải dữ liệu</p>";
      return;
    }

    const icons = {
      like: `${BASE_URL}/assets/images/like.png`,
      love: `${BASE_URL}/assets/images/love.png`,
      care: `${BASE_URL}/assets/images/care.png`,
      haha: `${BASE_URL}/assets/images/haha.png`,
      wow: `${BASE_URL}/assets/images/wow.png`,
      sad: `${BASE_URL}/assets/images/sad.png`,
      angry: `${BASE_URL}/assets/images/angry.png`,
    };

    let tabs = [];

    tabs.push({
      key: "all",
      label: "Tất cả",
      icon: null,
    });

    for (let key of Object.keys(data.summary)) {
      if (data.summary[key] > 0) {
        tabs.push({
          key,
          label: data.summary[key],
          icon: icons[key],
        });
      }
    }

    tabWrap.innerHTML = tabs
      .map(
        (t) => `
          <div class="fb-tab ${
            t.key === typeClicked ? "active" : ""
          }"
              onclick="loadFbReactionTab('${postId}', '${t.key}')">
              ${t.icon ? `<img src="${t.icon}">` : ""}
              ${t.label}
          </div>
      `
      )
      .join("");

    loadFbReactionTab(postId, typeClicked);
  }

  async function loadFbReactionTab(postId, type) {
    const listWrap = document.getElementById("fb-reaction-list");
    const allTabs = document.querySelectorAll(".fb-tab");

    allTabs.forEach((t) => t.classList.remove("active"));
    document
      .querySelector(
        `.fb-tab[onclick="loadFbReactionTab('${postId}', '${type}')"]`
      )
      ?.classList.add("active");

    listWrap.innerHTML = "Đang tải...";

    const res = await fetch(
      `${BASE_URL}/backend/api/community/reactions/list.php?post_id=${postId}&type=${type}`
    );
    const data = await res.json();

    if (!data.users.length) {
      listWrap.innerHTML = "<p>Không có ai</p>";
      return;
    }

    listWrap.innerHTML = data.users
    .map((u) => {
        const name = displayName(u); // ✅ SỬA: 'u' thay vì 'user'
        console.log("🔍 Display name result:", name);
        const avatar =
        u.AvatarURL && u.AvatarURL.trim() !== ""
          ? `${BASE_URL}/uploads/avatars/${u.AvatarURL}`
          : null;

      const firstChar = (name || "?")[0].toUpperCase();

      const iconMap = {
        like: `${BASE_URL}/assets/images/like.png`,
        love: `${BASE_URL}/assets/images/love.png`,
        care: `${BASE_URL}/assets/images/care.png`,
        haha: `${BASE_URL}/assets/images/haha.png`,
        wow: `${BASE_URL}/assets/images/wow.png`,
        sad: `${BASE_URL}/assets/images/sad.png`,
        angry: `${BASE_URL}/assets/images/angry.png`,
      };

      const reactIcon = iconMap[u.Type] || "";

      return `
        <div class="fb-user-item">
          <div class="fb-avatar-wrap" onclick="openUserProfile('${u.Username}')">
            ${
              avatar
                ? `<img class="fb-user-avatar"
                        src="${avatar}"
                        onerror="this.style.display='none'; this.nextElementSibling.style.display='flex';">`
                : `<div class="avatar-letter">${firstChar}</div>`
            }
            <div class="avatar-letter" style="display:none;">${firstChar}</div>
            <img class="fb-react-icon" src="${reactIcon}">
          </div>

          <div class="fb-user-info" onclick="openUserProfile('${u.Username}')">
            <span class="fb-user-name">${escapeHtml(name)}</span>
          </div>

          <button class="follow-btn ${u.IsFollowing ? 'following' : ''}"
                  id="follow-btn-${u.UserID}"
                  data-user-follow="${u.UserID}"
                  onclick="event.stopPropagation(); toggleFollowInPopup(${u.UserID})">
            ${u.IsFollowing ? 'Đang theo dõi' : 'Theo dõi'}
          </button>
        </div>`;
    })
    .join("");
}

  function closeFbReactionPopup() {
    document.getElementById("fb-reaction-popup").classList.remove("show");
  }
// ======== FEED MEDIA LAYOUT (giống Facebook) =========
function renderPostMediaLayout(media, postId) {
    const count = media.length;

    function itemHTML(m, index) {
        if (m.MediaType === "video") {
            return `
                <div class="media-item media-${index}">
                    <video src="${escapeHtml(m.FilePath)}" controls></video>
                </div>
            `;
        }
        return `
            <div class="media-item media-${index}"
                 onclick="openMediaViewer('${escapeHtml(m.FilePath)}', ${postId}, ${index})">
                <img src="${escapeHtml(m.FilePath)}">
            </div>
        `;
    }

    // Trường hợp ≤ 5 ảnh → giữ nguyên lưới cũ
    if (count <= 5) {
        return `
            <div class="post-media-grid grid-${count}">
                ${media.map((m, i) => itemHTML(m, i)).join("")}
            </div>`;
    }

    // Trường hợp ≥ 6 ảnh → layout 6 ô cố định + overlay tại ô thứ 6
    const remain = count - 6; // số ảnh còn lại

    let html = `
        <div class="post-media-grid grid-6-fixed">
            ${media.slice(0, 5).map((m, i) => itemHTML(m, i)).join("")}

            <!-- Ô thứ 6 có overlay -->
            <div class="media-item media-5 overlay-item"
                 onclick="openMediaViewer('${escapeHtml(media[5].FilePath)}', ${postId}, 5)">
                <img src="${escapeHtml(media[5].FilePath)}">

                ${remain > 0 ? `<div class="more-text">+${remain}</div>` : ""}
            </div>
        </div>
    `;

    return html;
}
  /* ========= Render post ========= */
 function renderPostCard(post) {
    const user = post.user || {};
    
    // 🟢 DEBUG CHI TIẾT
    console.log("🎨 Rendering post - User data:", user);
    console.log("🎨 FullName:", user.FullName);
    console.log("🎨 Username:", user.Username);
    
    const name = displayName(user);
    console.log("🎨 displayName result:", name);
    
    // 🟢 TEST TRỰC TIẾP
    const testName = user.Username || user.FullName || "Người dùng";
    console.log("🎨 Direct test result:", testName);
    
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

          <!-- ⭐ MENU 3 CHẤM CHO BÀI CHIA SẺ -->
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

            <!-- 🟢 chỉ phần thân bài (body) mới dẫn đến bài chi tiết -->
            <div class="shared-body" onclick="openOriginalPost(event, ${original.PostID}, '${original.Username}')">
              ${original.Content ? escapeHtml(original.Content) : ""}
              ${
                original.media && original.media.length
                  ? `<div class="post-media-grid">
                      ${original.media
                        .map((m) =>
                          m.MediaType === "video"
                            ? `<div class="media-item"><video controls src="${m.FilePath}"></video></div>`
                            : `<div class="media-item"><img src="${m.FilePath}" alt=""></div>`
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

    const mediaHtml = media.length ? renderPostMediaLayout(media, post.PostID) : "";
    
    const commentCountText = `${comments.total || 0} bình luận`;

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

          <!-- ⭐ MENU 3 CHẤM CHO BÀI BÌNH THƯỜNG -->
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

  // 🟢 Hàm mở bài gốc khi click vào shared-box
  function openOriginalPost(event, postId, originalUsername = null) {
    if (event) {
      event.preventDefault();
      event.stopPropagation();
    }

    // ✅ Nếu có tên người đăng bài gốc → mở trang bài viết chi tiết của họ
    if (originalUsername) {
      const url = `${window.location.origin}${BASE_URL}/frontend/community/post_detail.php?id=${postId}&u=${encodeURIComponent(originalUsername)}`;
      window.location.href = url;
    } else {
      // fallback: mở bài chi tiết bình thường
      const url = `${window.location.origin}${BASE_URL}/frontend/community/post_detail.php?id=${postId}`;
      window.location.href = url;
    }
  }

 function openUserProfile(username) {
  // 🟢 NẾU LÀ CHÍNH MÌNH THÌ KHÔNG CẦN USERNAME
  if (username === window.CURRENT_USERNAME) {
    window.location.href = `${BASE_URL}/frontend/community/user_posts.php`;
  } else {
    window.location.href = `${BASE_URL}/frontend/community/user_posts.php?u=${encodeURIComponent(username)}`;
  }
}

function getMediaGridClass(count) {
    if (count === 1) return "grid-1";
    if (count === 2) return "grid-2";
    if (count === 3) return "grid-3";
    if (count === 4) return "grid-4";
    if (count >= 5) return "grid-many";
    return "";
}

// Lưu file chọn
// Lưu file đã chọn
window.SELECTED_FILES = [];

// Khi chọn ảnh
const mediaInputElement = document.getElementById("community-media");
if (mediaInputElement) {
    mediaInputElement.addEventListener("change", function () {
        // Gộp file cũ + file mới
        window.SELECTED_FILES = window.SELECTED_FILES.concat(Array.from(this.files));
        renderCreatePreview();
        // Reset input để có thể chọn lại cùng 1 file
        this.value = "";
    });
}


// Xoá 1 ảnh
function removePreviewImage(index) {
    window.SELECTED_FILES.splice(index, 1);
    renderCreatePreview();
}


// Render preview
// ========= PREVIEW MEDIA KHI ĐĂNG BÀI =========
function renderCreatePreview() {
    const wrap = document.getElementById("community-media-preview");
    if (!wrap) {
        console.error("❌ Không tìm thấy #community-media-preview");
        return;
    }

    const files = window.SELECTED_FILES;
    console.log("🟡 Rendering preview với", files.length, "files");
    
    wrap.innerHTML = "";

    if (files.length === 0) return;

    // Reset class
    wrap.className = "media-preview-grid";
    console.log("🟡 CSS Class được áp dụng:", wrap.className);

    if (files.length === 1) {
        // 1 ảnh: full width
        wrap.classList.add("grid-1");
        renderMediaItem(files[0], 0, wrap);
        
    } else if (files.length === 2) {
        // 2 ảnh: 2 cột bằng nhau
        wrap.classList.add("grid-2");
        files.forEach((file, i) => renderMediaItem(file, i, wrap));
        
    } else if (files.length === 3) {
        // 3 ảnh: 1 to trên, 2 nhỏ dưới
        wrap.classList.add("grid-3");
        files.forEach((file, i) => renderMediaItem(file, i, wrap));
        
    } else if (files.length === 4) {
        // 4 ảnh: lưới 2x2
        wrap.classList.add("grid-4");
        files.forEach((file, i) => renderMediaItem(file, i, wrap));
        
    } else if (files.length === 5) {
        // 5 ảnh: 1 to trái, 4 nhỏ phải
        wrap.classList.add("grid-5");
        files.forEach((file, i) => renderMediaItem(file, i, wrap));
        
    } else if (files.length === 6) {
        // 6 ảnh: lưới 3x2
        wrap.classList.add("grid-6");
        files.forEach((file, i) => renderMediaItem(file, i, wrap));
        
    } else {
        // 7+ ảnh: lưới 2x3 với overlay
        wrap.classList.add("grid-6-fixed");
        
        files.slice(0, 6).forEach((file, i) => {
            const isLast = i === 5;
            const remaining = files.length - 6;
            
            const itemDiv = document.createElement("div");
            itemDiv.className = `media-preview-item ${isLast ? 'overlay-item' : ''}`;
            
            const url = URL.createObjectURL(file);
            const isVideo = file.type.startsWith("video");
            
            itemDiv.innerHTML = `
                ${isVideo ? 
                    `<video src="${url}" muted controls class="media-preview-media"></video>` : 
                    `<img src="${url}" class="media-preview-media">`
                }
                ${isLast && remaining > 0 ? 
                    `<div class="more-overlay">
                        <div class="more-text">+${remaining}</div>
                    </div>` : 
                    ""
                }
                <button class="remove-preview-btn" onclick="removePreviewImage(${i})">×</button>
            `;
            
            wrap.appendChild(itemDiv);
        });
    }
}

// Hàm render từng media item
function renderMediaItem(file, index, container) {
    const url = URL.createObjectURL(file);
    const isVideo = file.type.startsWith("video");
    
    const itemDiv = document.createElement("div");
    itemDiv.className = "media-preview-item";
    
    itemDiv.innerHTML = `
        ${isVideo ? 
            `<video src="${url}" muted controls class="media-preview-media"></video>` : 
            `<img src="${url}" class="media-preview-media">`
        }
        <button class="remove-preview-btn" onclick="removePreviewImage(${index})">×</button>
    `;
    
    container.appendChild(itemDiv);
}
// GỬI BÀI
async function submitCommunityPost(e) {
    e.preventDefault();

    const form = document.getElementById("community-post-form");
    const btn = document.getElementById("community-submit-btn");

    const content = form.content.value.trim();
    const files = window.SELECTED_FILES;

    if (!content && files.length === 0) {
        alert("Hãy nhập nội dung hoặc chọn ảnh.");
        return;
    }

    const fd = new FormData();
    fd.append("content", content);
    fd.append("privacy", form.privacy.value);

    files.forEach(f => fd.append("media[]", f));

    btn.disabled = true;
    btn.innerText = "Đang đăng...";

    const res = await fetch("/HeThongChamSocCaKoi/backend/api/community/posts/create.php", {
        method: "POST",
        body: fd
    });

    const data = await res.json();

    btn.disabled = false;
    btn.innerText = "Đăng bài";

    if (data.success) {
        form.reset();
        window.SELECTED_FILES = [];
        document.getElementById("community-media-preview").innerHTML = "";
        loadCommunityFeed();
    } else {
        alert(data.error);
    }
}
  /* ========= Reaction POST ========= */
  async function toggleReaction(postId, type) {
    try {
      const res = await fetch(
        `${BASE_URL}/backend/api/community/reactions/toggle.php`,
        {
          method: "POST",
          headers: {
            "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8",
          },
          body: `post_id=${encodeURIComponent(postId)}&type=${encodeURIComponent(type)}`,
        }
      );

      const data = await res.json();
      if (!data.success)
        throw new Error(data.error || "Không thể cập nhật cảm xúc.");

      updatePostReactionUI(postId, data);
    } catch (err) {
      alert("Lỗi: " + err.message);
    }
  }

  /* ✅ HÀM CHUẨN KHÔNG LỖI */
  function updatePostReactionUI(postId, data) {
    const post = document.querySelector(`[data-post-id="${postId}"]`);
    if (!post) return;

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
      angry: "Phẫn nộ",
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

    const type = (data.userReaction || "").trim().toLowerCase();

    const btn = post.querySelector(".reaction-main-wrap .post-action-btn");
    const labelSpan = btn.querySelector("span:last-child");
    const iconImg = btn.querySelector(".react-main-icon");

    // Cập nhật nút cảm xúc chính
    if (!type) {
      iconImg.src = `${BASE_URL}/assets/images/like-outline.png`;
      labelSpan.textContent = "Thích";
      labelSpan.style.color = "#6b6b6b";
      btn.classList.remove("active");
    } else {
      iconImg.src = reactIconMap[type];
      labelSpan.textContent = reactTextMapLocal[type];
      labelSpan.style.color = reactColorMapLocal[type];
      btn.classList.add("active");
    }

    // Đảm bảo phần hiển thị cảm xúc tồn tại
    let display = post.querySelector(".reaction-display");
    if (!display) {
      const stats = post.querySelector(".post-stats");
      if (stats) {
        display = document.createElement("div");
        display.className = "stat-item reaction-display";
        stats.prepend(display);
      }
    }

    // Hiển thị cảm xúc nếu có
    if (data.total > 0 && data.summary) {
      let html = "";
      Object.entries(data.summary)
        .sort((a, b) => b[1] - a[1])
        .slice(0, 3)
        .forEach(([key]) => {
          html += `
            <span class="reaction-icon"
                onmouseenter="showReactionUsersTooltip(${postId}, '${key}', event)"
                onmouseleave="hideReactionUsersTooltip()"
                onclick="openReactionUserModal(${postId}, '${key}')">
                <img src="${BASE_URL}/assets/images/${key}.png">
            </span>`;
        });

      html += `
        <span class="reaction-count"
            onmouseenter="showReactionUsersTooltip(${postId}, 'all', event)"
            onmouseleave="hideReactionUsersTooltip()"
            onclick="openReactionUserModal(${postId}, 'all')">
            ${data.total}
        </span>`;

      display.innerHTML = html;
      display.style.display = "flex";
    } else if (display) {
      // Ẩn hoàn toàn nếu không có cảm xúc
      display.innerHTML = "";
      display.style.display = "none";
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
  // 🕒 Giữ thanh cảm xúc không tắt quá sớm
  let reactionCloseTimers = {};

  function delayedCloseReactionPicker(postId) {
    if (reactionCloseTimers[postId]) clearTimeout(reactionCloseTimers[postId]);
    reactionCloseTimers[postId] = setTimeout(() => {
      closeReactionPicker(postId);
    }, 700); // trễ 300ms
  }

  function cancelCloseReactionPicker(postId) {
    if (reactionCloseTimers[postId]) {
      clearTimeout(reactionCloseTimers[postId]);
      delete reactionCloseTimers[postId];
    }
  }

  /* ========= Comment cơ bản + FILTER ========= */

  function focusComment(postId) {
    const input = document.querySelector(
      `#comments-${postId} .comment-form input[name="comment"]`
    );
    if (input) input.focus();
  }

  // Mở/đóng khung comment khi bấm "Bình luận"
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

  // 🔹 Sắp xếp comment theo bộ lọc
  function sortComments(comments, mode) {
    let arr = Array.isArray(comments) ? [...comments] : [];

    switch (mode) {
      case "hot":
        arr.sort((a, b) => {
          const ra = (a.reactions && a.reactions.total) || 0;
          const rb = (b.reactions && b.reactions.total) || 0;
          return rb - ra; // nhiều tim nhất trước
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

  function renderCommentsForPost(postId, comments, mode) {
    const listEl = document.getElementById(`comment-list-${postId}`);
    if (!listEl) return;

    const sorted = sortComments(comments, mode);
    listEl.innerHTML = sorted.map((c) => renderCommentItem(c, postId)).join("");
  }

  // 🔹 Hiển thị menu lọc
  function toggleCommentFilterMenu(postId) {
    const menu = document.getElementById(`comment-filter-menu-${postId}`);
    if (!menu) return;

    // Đóng các menu khác nếu đang mở
    document.querySelectorAll(".comment-filter-menu.open").forEach((m) => {
      if (m !== menu) m.classList.remove("open");
    });

    menu.classList.toggle("open");
  }

  // 🔹 Đổi filter (Hot nhất / Mới nhất / Người theo dõi / Tất cả)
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

    if (!commentStore[postId]) {
      await loadComments(postId, mode);
    } else {
      renderCommentsForPost(postId, commentStore[postId], mode);
    }
  }

  // 🔹 Gửi comment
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

        // cập nhật số bình luận nếu API trả total
        const postEl = document.querySelector(`[data-post-id="${postId}"]`);
        if (postEl && typeof data.total !== "undefined") {
        let countSpan = postEl.querySelector(".comment-count");
        // Nếu chưa có phần bình luận (chưa ai comment lần đầu)
        if (!countSpan) {
          const stats = postEl.querySelector(".post-stats");
          countSpan = document.createElement("span");
          countSpan.className = "stat-item comment-count";
          stats.appendChild(countSpan);
        }
        countSpan.textContent = `${data.total} bình luận`;
      }

        // xoá cache và reload list theo filter hiện tại
        const wrap = document.getElementById(`comments-${postId}`);
        const mode = wrap ? wrap.dataset.mode || "hot" : "hot";
        delete commentStore[postId];
        loadComments(postId, mode);
      })
      .catch((err) => alert("Lỗi: " + err.message));
  }

  // 🔹 Load comment từ server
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
      commentStore[postId] = list;

      renderCommentsForPost(postId, list, mode);
      wrap.dataset.loaded = "1";
    } catch (err) {
      listEl.innerHTML = `<p class="comment-error">${escapeHtml(err.message)}</p>`;
    }
  }


  /* ========= Share (tạm placeholder) ========= */
  /* ========= SHARE POST (Giao diện giống Facebook) ========= */

  function sharePost(postId) {
    // Xóa modal cũ nếu có
    const old = document.getElementById("share-modal");
    if (old) old.remove();

    // Tạo giao diện modal
    const modal = document.createElement("div");
    modal.id = "share-modal";
    modal.className = "share-modal";
    modal.innerHTML = `
      <div class="share-overlay" onclick="closeShareModal()"></div>
      <div class="share-box">
        <div class="share-header">
          <h3>Chia sẻ bài viết</h3>
          <button class="share-close" onclick="closeShareModal()">×</button>
        </div>
        <div class="share-body">
          <textarea id="share-content" placeholder="Hãy nói gì đó về nội dung này..."></textarea>
          <div class="share-privacy">
            <label>Chế độ hiển thị:</label>
            <select id="share-privacy">
              <option value="public">Công khai</option>
              <option value="followers">Người theo dõi</option>
              <option value="private">Chỉ mình tôi</option>
            </select>
          </div>
        </div>
        <div class="share-footer">
          <button class="btn btn-secondary" onclick="copyPostLink(${postId})">
            <span class="material-icons">link</span>
            Sao chép liên kết
          </button>
          <button class="btn btn-primary" onclick="submitShare(${postId})">
            Chia sẻ ngay
          </button>
        </div>
      </div>
    `;
    document.body.appendChild(modal);
    document.body.style.overflow = "hidden";
  }

  function closeShareModal() {
    const modal = document.getElementById("share-modal");
    if (modal) modal.remove();
    document.body.style.overflow = "";
  }

  async function submitShare(postId) {
    const content = document.getElementById("share-content").value.trim();
    const privacy = document.getElementById("share-privacy").value;

    try {
      const res = await fetch(`${BASE_URL}/backend/api/community/share/create.php`, {
        method: "POST",
        headers: { "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8" },
        body: `post_id=${encodeURIComponent(postId)}&content=${encodeURIComponent(content)}&privacy=${encodeURIComponent(privacy)}`,
        credentials: "include" // 🟢 THÊM DÒNG NÀY
      });

      const data = await res.json();
      if (!data.success) throw new Error(data.error || "Không thể chia sẻ bài viết.");

      closeShareModal();
      alert("✅ Đã chia sẻ bài viết thành công!");
      loadCommunityFeed(1, COMMUNITY_SCOPE);
    } catch (err) {
      alert("Lỗi: " + err.message);
    }
  }

  /* ========= SAO CHÉP LIÊN KẾT ========= */
  function copyPostLink(postId) {
    const link = `${window.location.origin}${BASE_URL}/frontend/community/post_detail.php?id=${postId}`;
    navigator.clipboard.writeText(link)
      .then(() => alert("📋 Đã sao chép liên kết bài viết!"))
      .catch(() => alert("Không thể sao chép liên kết."));
  }


  /* ========= Follow ========= */
  async function toggleFollow(userId) {
    const btn = document.getElementById(`follow-btn-${userId}`);
    if (!btn) return;

    btn.disabled = true; // Disable button to prevent multiple clicks

    try {
        const res = await fetch("/HeThongChamSocCaKoi/backend/api/community/follow/toggle.php", {
            method: "POST",
            headers: {
                "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8",
            },
            body: `target_id=${encodeURIComponent(userId)}`
        });

        const data = await res.json();
        if (!data.success) throw new Error(data.error || "Lỗi theo dõi.");

        // Cập nhật lại trạng thái "Theo dõi" cho nút trong comment
        updateFollowButton(btn, data.isFollowing);

    } catch (err) {
        alert("Lỗi: " + err.message);
    } finally {
        btn.disabled = false;  // Re-enable the button after request
    }
}


// Hàm khi người dùng nhấn "Theo dõi" hoặc "Bỏ theo dõi"
async function toggleFollowInPopup(userId) {
    const btn = document.getElementById(`follow-btn-${userId}`);
    if (!btn) return;

    btn.disabled = true;

    try {
        const res = await fetch("/HeThongChamSocCaKoi/backend/api/community/follow/toggle.php", {
            method: "POST",
            headers: {
                "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8",
            },
            body: `target_id=${encodeURIComponent(userId)}`
        });

        const data = await res.json();
        if (!data.success) throw new Error(data.error || "Lỗi theo dõi.");

        // Cập nhật trạng thái nút
        updateFollowButton(btn, data.isFollowing);

        // Đồng bộ trạng thái với các nút theo dõi khác nếu có
        const otherButtons = document.querySelectorAll(`[data-user-follow="${userId}"]`);
        otherButtons.forEach(otherBtn => {
            if (otherBtn !== btn) {
                updateFollowButton(otherBtn, data.isFollowing);
            }
        });

    } catch (err) {
        alert("Lỗi: " + err.message);
    } finally {
        btn.disabled = false;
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
     document.addEventListener("click", function(e) {
        if (!dropdown.contains(e.target) && !btn.contains(e.target)) {
            dropdown.classList.remove("open");
        }
    });

    refreshNotificationBadge();
}

  async function loadNotifications() {
    const dropdown = document.getElementById("community-notify-dropdown");
    if (!dropdown) return;
    dropdown.innerHTML = `<div class="notify-loading">Đang tải thông báo...</div>`;

    try {
      const res = await fetch(
        `${BASE_URL}/backend/api/community/notifications/list.php`
      );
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
      dropdown.innerHTML = `<div class="notify-error">Lỗi: ${escapeHtml(
        err.message
      )}</div>`;
    }
  }
function updateFollowButton(btn, isFollowing) {
    btn.classList.toggle("following", isFollowing);
    btn.textContent = isFollowing ? "Đang theo dõi" : "Theo dõi";
}

  function renderNotificationItem(n) {
    const actor = n.actor || {};
    const time = n.CreatedAt ? n.CreatedAt.slice(0, 16) : "";
    const isUnread = !n.IsRead;
    let msg = "";

    const actorName = escapeHtml(displayName(actor));

    switch (n.Type) {
      case "post_reaction":
        msg = `${actorName} đã bày tỏ cảm xúc về bài viết của bạn.`;
        break;
      case "comment":
        msg = `${actorName} đã bình luận về bài viết của bạn.`;
        break;
      case "follow":
        msg = `${actorName} đã bắt đầu theo dõi bạn.`;
        break;
      case "share":
        msg = `${actorName} đã chia sẻ bài viết của bạn.`;
        break;
      default:
        msg = `${actorName} vừa tương tác với bạn.`;
    }

    const snippet = n.PostSnippet ? `“${escapeHtml(n.PostSnippet)}”` : "";

    return `
      <div class="notify-item ${isUnread ? "unread" : ""}">
        <div class="notify-avatar">
          <div class="avatar-circle small">${escapeHtml(
            (actorName || "?")[0] || "?"
          )}</div>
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
      const res = await fetch(
        `${BASE_URL}/backend/api/community/notifications/list.php?summary=1`
      );
      const data = await res.json();
      if (data.error) return;
      updateNotificationBadge(data.unreadCount || 0);
    } catch (e) {
      // im lặng
    }
  }

  async function markAllNotificationsRead() {
    try {
      const res = await fetch(
        `${BASE_URL}/backend/api/community/notifications/mark_read.php`,
        {
          method: "POST",
          headers: {
            "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8",
          },
          body: "all=1",
        }
      );
      const data = await res.json();
      if (!data.success)
        throw new Error(data.error || "Không thể cập nhật thông báo.");
      await loadNotifications();
    } catch (err) {
      alert("Lỗi: " + err.message);
    }
  }
 function displayName(u) {
    if (!u) {
        console.log("❌ displayName: user is null");
        return "Người dùng";
    }
    
    console.log("🔍 displayName input:", u);
    
    // 🟢 LUÔN trả về Username nếu có
    if (u.Username && u.Username.trim() !== "") {
        console.log("✅ Returning Username:", u.Username);
        return u.Username;
    }
    
    // Fallback
    console.log("❌ No Username, using FullName:", u.FullName);
    return u.FullName || "Người dùng";
}
  function togglePostMenu(postId) {
    document.querySelectorAll(".post-menu-dropdown").forEach(m => m.style.display = "none");
    const menu = document.getElementById(`post-menu-${postId}`);
    if (menu) {
      menu.style.display = (menu.style.display === "block") ? "none" : "block";
    }
  }

  document.addEventListener("click", (e) => {
    if (!e.target.closest(".post-menu")) {
      document.querySelectorAll(".post-menu-dropdown").forEach(m => m.style.display = "none");
    }
  });

  async function deletePost(postId) {
    if (!confirm("Bạn có chắc muốn xóa bài viết này không?")) return;
    try {
      const res = await fetch(`${BASE_URL}/backend/api/community/posts/delete.php`, {
        method: "POST",
        headers: {"Content-Type": "application/x-www-form-urlencoded"},
        body: `post_id=${postId}`
      });
      const data = await res.json();
      if (!data.success) throw new Error(data.error || "Không thể xóa bài viết.");
      alert("✅ Bài viết đã được xóa!");
      loadCommunityFeed(); // reload lại feed
    } catch (err) {
      alert("Lỗi: " + err.message);
    }
  }

  let removedMedia = [];
  let newMediaFiles = [];

  /* LẤY CAPTION CHUẨN CHO CẢ 2 LOẠI BÀI */
  function getPostCaption(postEl) {
      // Bài bình thường
      const normal = postEl.querySelector(".post-content");
      if (normal) return normal.innerText.trim();

      // Bài chia sẻ
      const shared = postEl.querySelector(".shared-caption");
      if (shared) return shared.innerText.trim();

      return "";
  }

async function editPost(postId) {
    const old = document.getElementById("edit-modal");
    if (old) old.remove();

    const postEl = document.querySelector(`[data-post-id="${postId}"]`);
    if (!postEl) return;

    const caption = getPostCaption(postEl); // Lấy nội dung
    let privacy = "public"; // default

    const res = await fetch(`${BASE_URL}/backend/api/community/posts/get.php?id=${postId}`);
    const data = await res.json();
    if (data && data.post && data.post.Privacy) {
        privacy = data.post.Privacy;
    }
    // ⚡ Lấy username hiển thị
    const username = window.CURRENT_USERNAME || "Bạn";

    // ⚡ Avatar
    const avatar = window.CURRENT_AVATAR
        ? `${BASE_URL}/uploads/avatars/${window.CURRENT_AVATAR}`
        : `${BASE_URL}/assets/images/default-avatar.png`;

    removedMedia = [];
    newMediaFiles = [];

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
                <img src="${avatar}" class="edit-user-avatar">
                <div>
                    <div class="edit-username"><strong>${username}</strong></div>

                    <div class="edit-privacy-display" onclick="togglePrivacySelect()">
                        <span id="edit-privacy-icon"></span>
                        <span id="edit-privacy-text"></span>
                    </div>
                    <div class="edit-privacy-dropdown" id="edit-privacy-dropdown">
                        <div class="privacy-option" onclick="setPrivacy('public')">🌍 Công khai</div>
                        <div class="privacy-option" onclick="setPrivacy('followers')">👥 Người theo dõi</div>
                        <div class="privacy-option" onclick="setPrivacy('private')">🔒 Chỉ mình tôi</div>
                    </div>
                </div>
            </div>

            <!-- ⚡ Nếu caption rỗng → hiện placeholder “nhat, bạn đang nghĩ gì?” -->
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
    setTimeout(() => applyCurrentPrivacy(privacy), 20);
    loadOldMedia(postId);
}


function loadOldMedia(postId) {
    const wrap = document.getElementById("edit-media-list");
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
                        ${
                            m.MediaType === "video"
                                ? `<video src="${fileURL}" controls class="video-thumb"></video>`
                                : `<img src="${fileURL}" class="image-thumb">`
                        }
                        <button class="remove-media-btn" onclick="removeEditMedia(this, ${m.MediaID})">✕</button>
                    </div>
                `;
            }).join("");

            // ⭐ Quan trọng: Gọi layout sau khi gán HTML xong
            buildEditMediaLayout();
        })
        .catch(err => {
            wrap.innerHTML = `<p class="error">Lỗi load media.</p>`;
        });
}

function buildEditMediaLayout() {
    const wrap = document.getElementById("edit-media-list");
    if (!wrap) return;

    const items = wrap.querySelectorAll(".edit-media-item");
    const count = items.length;

    // Reset class layout
    wrap.className = "edit-media-list";

    // ≤ 5 ảnh → giữ nguyên layout theo grid count
    if (count <= 5) {
        wrap.classList.add(`grid-${count}`);
        return;
    }

    // ≥ 6 ảnh → layout 2 cột × 3 dòng giống feed
    wrap.classList.add("grid-6-fixed");

    items.forEach((item, i) => {
        if (i < 5) {
            // 5 ô đầu hiển thị bình thường
            item.style.display = "block";
            return;
        }

        // Ô thứ 6 hiển thị ảnh + overlay
        if (i === 5) {
            item.style.display = "block";

            let remain = count - 6;
            if (remain > 0) {
                if (!item.querySelector(".extra-count")) {
                    const overlay = document.createElement("div");
                    overlay.className = "extra-count";
                    overlay.textContent = `+${remain}`;
                    item.appendChild(overlay);
                }
            }
        }

        // Từ ảnh thứ 7 trở đi → ẩn
        if (i > 5) {
            item.style.display = "none";
        }
    });
}

  /* XÓA MEDIA */
  function removeEditMedia(btn, mediaId) {
      removedMedia.push(mediaId);
      btn.parentElement.remove();
  }

  /* BẮT FILE MỚI + PREVIEW */
  document.addEventListener("change", e => {
      if (e.target.id === "edit-add-media") {
          const wrap = document.getElementById("edit-media-list");
          const files = Array.from(e.target.files || []);

          if (!files.length) return;

          files.forEach(f => {
              const url = URL.createObjectURL(f);
              const isVideo = f.type.startsWith("video");

              wrap.innerHTML += `
                  <div class="edit-media-item">
                      ${isVideo 
                          ? `<video src="${url}" class="video-thumb" controls></video>`
                          : `<img src="${url}" class="image-thumb">`
                      }

                      <button class="remove-media-btn"
                          onclick="removeNewFile(this, '${f.name}')">✕</button>
                  </div>
              `;
          });
          buildEditMediaLayout();

          // Lưu file mới để gửi lên server
          newMediaFiles = [...e.target.files];
      }
  });

  /* XÓA FILE MỚI */
  function removeNewFile(btn, name) {
      newMediaFiles = newMediaFiles.filter(f => f.name !== name);
      btn.parentElement.remove();
  }
function applyCurrentPrivacy(value) {
    const txt = document.getElementById("edit-privacy-text");
    const icon = document.getElementById("edit-privacy-icon");

    if (!txt || !icon) return;

    if (value === "public") {
        icon.innerText = "🌍";
        txt.innerText = "Công khai";
    } 
    else if (value === "followers") {
        icon.innerText = "👥";
        txt.innerText = "Người theo dõi";
    } 
    else {
        icon.innerText = "🔒";
        txt.innerText = "Chỉ mình tôi";
    }
}
  /* CHUYỂN QUYỀN RIÊNG TƯ */
  function togglePrivacySelect() {
      const box = document.getElementById("edit-privacy-dropdown");
      box.style.display = (box.style.display === "block") ? "none" : "block";
  }

 function setPrivacy(value) {
    applyCurrentPrivacy(value);

    // đóng menu
    document.getElementById("edit-privacy-dropdown").style.display = "none";
}


  document.addEventListener("click", function(e) {
      const box = document.getElementById("edit-privacy-dropdown");
      const btn = document.querySelector(".edit-privacy-display");

      if (!box) return;

      if (!btn.contains(e.target)) {
          box.style.display = "none";
      }
  });


  /* LƯU BÀI VIẾT */
  async function submitEditPost(postId) {
      const fd = new FormData();
      fd.append("post_id", postId);
      fd.append("content", document.getElementById("edit-content").value);
      const currentPrivacy = document.getElementById("edit-privacy-text").innerText;

      let privacy = "public";

      if (currentPrivacy === "Người theo dõi") privacy = "followers";
      if (currentPrivacy === "Chỉ mình tôi") privacy = "private";

      fd.append("privacy", privacy);

      fd.append("remove_media", JSON.stringify(removedMedia));

      newMediaFiles.forEach(f => fd.append("add_media[]", f));

      const res = await fetch(`${BASE_URL}/backend/api/community/posts/update.php`, {
          method: "POST",
          body: fd
      });

      const data = await res.json();
      if (!data.success) return alert("Lỗi: " + data.error);

      document.getElementById("edit-modal").remove();
      loadCommunityFeed(1, COMMUNITY_SCOPE);
  }
/* ================= MEDIA VIEWER ================= */
function openMediaViewer(url, postId, indexOverride = null) {

    // 🟢 Lấy danh sách media từ JSON post, không lấy từ DOM nữa
    const postData = window._communityPosts?.[postId];
    if (!postData) return;

    const media = postData.media || [];

    // Convert media list to viewer format
    const mediaItems = media.map(m => ({
        type: m.MediaType,
        src: m.FilePath.startsWith("http") 
               ? m.FilePath 
               : window.location.origin + m.FilePath
    }));

    // Xác định index
    let index = indexOverride;
    if (index === null) {
        index = mediaItems.findIndex(m => m.src === url);
    }
    if (index < 0) index = 0;

    window._mediaSlider = {
        list: mediaItems,
        index
    };

    // Tạo viewer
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

function updateMediaSlider() {
    const container = document.getElementById("mv-media-container");
    if (!container || !window._mediaSlider) return;

    const cur = window._mediaSlider.list[window._mediaSlider.index];

    if (cur.type === "image") {
        container.innerHTML = `<img id="mv-main-img" src="${cur.src}">`;
    } else {
        container.innerHTML = `
            <video id="mv-main-video" src="${cur.src}" controls autoplay></video>
        `;
    }
}

function nextMedia() {
    if (!window._mediaSlider) return;
    const s = window._mediaSlider;
    s.index = (s.index + 1) % s.list.length;
    updateMediaSlider();
}

function prevMedia() {
    if (!window._mediaSlider) return;
    const s = window._mediaSlider;
    s.index = (s.index - 1 + s.list.length) % s.list.length;
    updateMediaSlider();
}


function closePhotoViewer() {
    const v = document.getElementById("photo-viewer");
    if (v) v.remove();
}

function closeMediaViewer() {
    const v = document.getElementById("media-viewer");
    if (v) v.remove();
}
/* ========= MEDIA DETAIL POPUP (Ảnh riêng lẻ) ========= */

// Load dữ liệu ảnh (like + comment)
async function loadMediaDetail(mediaId) {
    const res = await fetch(`${BASE_URL}/backend/api/community/media/get.php?id=${mediaId}`);
    const data = await res.json();

    if (!data.success) {
        console.error("Media not found");
        return;
    }

    // Cập nhật like
    const likeEl = document.getElementById(`mv-like-count-${mediaId}`);
    if (likeEl) likeEl.textContent = data.media.Likes;

    // Cập nhật comment
    const list = document.getElementById("mv-comment-list");
    if (list) {
        list.innerHTML = data.comments.map(c => `
            <div class="mv-comment">
                <img class="mv-user-avatar" src="${c.User.AvatarURL}">
                <div class="mv-text">
                    <strong>${escapeHtml(c.User.FullName || c.User.Username)}</strong>
                    <p>${escapeHtml(c.Content)}</p>
                </div>
            </div>
        `).join("");
    }
}



// Toggle like ảnh
async function toggleMediaLike(mediaId) {
    const res = await fetch(`${BASE_URL}/backend/api/community/media/like_toggle.php`, {
        method: "POST",
        headers: {"Content-Type": "application/x-www-form-urlencoded"},
        body: `media_id=${mediaId}`
    });

    const data = await res.json();
    if (!data.success) return;

    const likeEl = document.getElementById(`mv-like-count-${mediaId}`);
    if (likeEl) likeEl.textContent = data.likes;
}



// Gửi bình luận ảnh
async function submitMediaComment(mediaId) {
    const input = document.getElementById("mv-comment-input");
    if (!input.value.trim()) return;

    const res = await fetch(`${BASE_URL}/backend/api/community/media/comment_create.php`, {
        method: "POST",
        headers: {"Content-Type": "application/x-www-form-urlencoded"},
        body: `media_id=${mediaId}&content=${encodeURIComponent(input.value)}`
    });

    const data = await res.json();
    if (!data.success) return;

    input.value = "";

    // Load lại comment mới nhất
    loadMediaDetail(mediaId);
}
// chỉnh đối tượng xem
function changePrivacy(postId) {
    const post = window._communityPosts?.[postId];
    const currentPrivacy = post?.Privacy || "public";
    openPrivacyModal(postId, currentPrivacy);
}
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
function selectPrivacy(v) {
    window.SELECTED_PRIVACY = v;

    document.querySelectorAll(".pm-item").forEach(el => {
        el.classList.remove("selected");
    });

    const selected = document.querySelector(`.pm-item[onclick="selectPrivacy('${v}')"]`);
    if (selected) selected.classList.add("selected");
}
async function savePrivacy(postId) {
    const fd = new FormData();
    fd.append("post_id", postId);
    fd.append("privacy", window.SELECTED_PRIVACY);

    const res = await fetch(`${BASE_URL}/backend/api/community/posts/update_privacy.php`, {
        method: "POST",
        body: fd
    });

    const data = await res.json();

    if (!data.success) {
        alert(data.error);
        return;
    }

    closePrivacyModal();
    loadCommunityFeed(1, COMMUNITY_SCOPE);
}
function closePrivacyModal() {
    const m = document.getElementById("privacy-modal");
    if (m) m.remove();
}
//Xóa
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
function closeDeletePostModal() {
    const m = document.getElementById("delete-post-modal");
    if (m) m.remove();
}
async function confirmDeletePost(postId) {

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
    loadCommunityFeed(1, COMMUNITY_SCOPE);
}