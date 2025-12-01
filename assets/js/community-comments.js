/* ===========================
   COMMUNITY COMMENT SYSTEM
   Reaction + Reply (parent & child)
   Avatar kiểu A: Ảnh nếu có, fallback chữ cái
=========================== */

/* ===== Reaction Toggle ===== */
function displayName(u) {
  if (!u) return "Người dùng";
  const name = (u.FullName || "").trim();
  if (!name || name.toLowerCase() === "người dùng mới") {
    return u.Username || "Người dùng";
  }
  return name;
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

/* Cập nhật UI cho vùng hiển thị reaction của comment (cha hoặc con) */
function updateCommentReactionUI(commentId, data) {
    // Vùng hiển thị tổng kết cảm xúc
    const wrap =
        document.getElementById(`cmt-react-${commentId}`) ||        // comment cha
        document.getElementById(`cmt-react-reply-${commentId}`);    // comment con

    if (!wrap) return;

    const iconMap = {
        like:  "/HeThongChamSocCaKoi/assets/images/like.png",
        love:  "/HeThongChamSocCaKoi/assets/images/love.png",
        care:  "/HeThongChamSocCaKoi/assets/images/care.png",
        haha:  "/HeThongChamSocCaKoi/assets/images/haha.png",
        wow:   "/HeThongChamSocCaKoi/assets/images/wow.png",
        sad:   "/HeThongChamSocCaKoi/assets/images/sad.png",
        angry: "/HeThongChamSocCaKoi/assets/images/angry.png"
    };

    let html = "";

    if (data.total > 0) {
        html =
            Object.entries(data.summary)
                .sort((a, b) => b[1] - a[1])
                .slice(0, 3)
                .map(([type]) => `
                    <img class="cmt-react-icon"
                         src="${iconMap[type]}"
                         onmouseenter="showCommentReactionUsersTooltip(${commentId}, '${type}', event)"
                         onmouseleave="hideReactionUsersTooltip()"
                         onclick="openCommentReactionUserModal(${commentId}, '${type}')">
                `)
                .join("") +
            `<span class="react-total">${data.total}</span>`;
    }

    wrap.innerHTML = html;

    // Nút "Thích" dưới comment
    const likeBtn = document.querySelector(`#comment-${commentId} .cmt-action-like`);
    if (!likeBtn) return;

    const colorMap = {
        like:  "#2078f4",
        love:  "#f53b57",
        care:  "#f7b125",
        haha:  "#f7b125",
        wow:   "#f7b125",
        sad:   "#f7b125",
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

function reactionName(type) {
    return {
        like:  "Thích",
        love:  "Yêu thích",
        care:  "Thương thương",
        haha:  "Haha",
        wow:   "Wow",
        sad:   "Buồn",
        angry: "Tức giận"
    }[type] || "Thích";
}

/* =======================
   2. REACTION PICKER
======================= */
function openCommentReactionPicker(commentId, ev) {
    const wrap   = ev.target.closest(".cmt-like-wrap");
    const picker = document.getElementById(`cmt-react-picker-${commentId}`);

    if (!wrap || !picker) return;

    // Ẩn picker khác
    document.querySelectorAll(".cmt-react-picker.show")
        .forEach(p => p.classList.remove("show"));

    picker.classList.add("show");

    const rect = wrap.getBoundingClientRect();
    requestAnimationFrame(() => {
        picker.style.position = "absolute";
        picker.style.left = (rect.width / 2 - picker.offsetWidth / 2) + "px";
        picker.style.top  = (-picker.offsetHeight - 10) + "px";
    });
}

function closeCommentReactionPicker(commentId) {
    const picker = document.getElementById(`cmt-react-picker-${commentId}`);
    if (!picker) return;

    setTimeout(() => {
        if (picker.matches(":hover")) return;
        picker.classList.remove("show");
    }, 80);
}

function chooseCommentReaction(commentId, type) {
    toggleCommentReaction(commentId, type);
    closeCommentReactionPicker(commentId);
}

/* =======================
   3. REPLY SYSTEM
======================= */
function showReplyBox(commentId, postId) {
    const box = document.getElementById(`reply-box-${commentId}`);
    if (!box) return;

    box.style.display = "block";

    const input = box.querySelector(".reply-input");
    if (!input) return;

    input.focus();

    const nameEl   = document.querySelector(`#comment-${commentId} .comment-name`);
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

    const res  = await fetch(`/HeThongChamSocCaKoi/backend/api/community/comments/replies.php?comment_id=${parentId}`);
    const data = await res.json();

    if (!data.success) {
        wrap.innerHTML = "Lỗi tải phản hồi";
        return;
    }

    wrap.innerHTML = data.replies.map(renderReplyItem).join("");
}

/* Click vào thẻ tag trong reply để đi tới profile */
document.addEventListener("click", e => {
    if (e.target.classList.contains("reply-tag")) {
        const username = e.target.dataset.username;
        window.location.href = `/HeThongChamSocCaKoi/frontend/profile.php?u=${username}`;
    }
});

function insertReplyTag(div, fullName, username) {
    const tag = document.createElement("span");
    tag.className = "reply-tag";
    tag.dataset.username = username;
    tag.innerHTML = `<b>${fullName}</b>`;
    tag.contentEditable = "false";

    const space = document.createTextNode(" ");

    const sel   = window.getSelection();
    const range = sel.getRangeAt(0);

    range.insertNode(space);
    range.insertNode(tag);

    range.setStartAfter(space);
    range.setEndAfter(space);
    sel.removeAllRanges();
    sel.addRange(range);
}

/* =======================
   4. AVATAR (KIỂU A)
======================= */
function buildAvatarURL(u) {
    if (!u || !u.AvatarURL || u.AvatarURL.trim() === "") return null;

    let url = u.AvatarURL.trim();

    if (url.startsWith("http://") || url.startsWith("https://")) return url;
    if (url.startsWith("/")) return BASE_URL + url;

    return `${BASE_URL}/uploads/avatars/${url}`;
}

/* =======================
   5. RENDER REPLY ITEM
======================= */
function renderReplyItem(r) {
    const u   = r.user || {};
    const name = displayName(u);
    const avatarText = name[0].toUpperCase();

    const avatarUrl = buildAvatarURL(u) || null;

    const sum   = r.reactions?.summary || {};
    const total = r.reactions?.total   || 0;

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
                        .map(([t]) => `
                            <img class="cmt-react-icon"
                                 src="/HeThongChamSocCaKoi/assets/images/${t}.png"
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

/* =======================
   6. POPUP DANH SÁCH NGƯỜI REACT (COMMENT)
======================= */
async function openCommentReactionUserModal(commentId, typeClicked = "all") {
    const popup = document.getElementById("fb-reaction-popup");
    const tabWrap = document.getElementById("fb-reaction-tabs");
    const listWrap = document.getElementById("fb-reaction-list");

    popup.classList.add("show");
    tabWrap.innerHTML = "Đang tải...";
    listWrap.innerHTML = "";

    const res = await fetch(`/HeThongChamSocCaKoi/backend/api/community/comment_reactions/list.php?comment_id=${commentId}&all=1`);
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
        <div class="fb-tab ${t.key === typeClicked ? "active" : ""}"
             onclick="loadCommentReactionTab(${commentId}, '${t.key}')">
            ${t.icon ? `<img src="${t.icon}">` : ""}
            ${t.label}
        </div>
    `
        )
        .join("");

    loadCommentReactionTab(commentId, typeClicked);
}

async function loadCommentReactionTab(commentId, type) {
    const listWrap = document.getElementById("fb-reaction-list");
    const allTabs  = document.querySelectorAll(".fb-tab");

    allTabs.forEach((t) => t.classList.remove("active"));
    document.querySelector(`.fb-tab[onclick="loadCommentReactionTab(${commentId}, '${type}')"]`)
        ?.classList.add("active");

    listWrap.innerHTML = "Đang tải...";

    const res  = await fetch(`/HeThongChamSocCaKoi/backend/api/community/comment_reactions/list.php?comment_id=${commentId}&type=${type}`);
    const data = await res.json();

    if (!data.users.length) {
        listWrap.innerHTML = "<p>Không có ai</p>";
        return;
    }

    const iconMap = {
        like:  "/HeThongChamSocCaKoi/assets/images/like.png",
        love:  "/HeThongChamSocCaKoi/assets/images/love.png",
        care:  "/HeThongChamSocCaKoi/assets/images/care.png",
        haha:  "/HeThongChamSocCaKoi/assets/images/haha.png",
        wow:   "/HeThongChamSocCaKoi/assets/images/wow.png",
        sad:   "/HeThongChamSocCaKoi/assets/images/sad.png",
        angry: "/HeThongChamSocCaKoi/assets/images/angry.png"
    };

    listWrap.innerHTML = data.users.map((u) => {
        const name = displayName(u);
        const avatar = buildAvatarURL(u);
        const reactIcon = iconMap[u.Type] || "";

        const isOwnProfile = u.UserID === CURRENT_USER_ID;  // Kiểm tra nếu là chính người dùng đang xem
        const followButtonHtml = !isOwnProfile
            ? `
                <button class="follow-btn ${u.IsFollowing ? 'following' : ''}" 
                        id="follow-btn-${u.UserID}" 
                        onclick="event.stopPropagation(); toggleFollowInPopup(${u.UserID})">
                    ${u.IsFollowing ? 'Đang theo dõi' : 'Theo dõi'}
                </button>
                `
            : '';  // Không hiển thị nút "Theo dõi" nếu là chính người dùng

        return `
        <div class="fb-user-item">
            <div class="fb-avatar-wrap" onclick="openUserProfile('${u.Username}')">
                ${
                    avatar
                        ? `<img class="fb-user-avatar" src="${avatar}" 
                         onerror="this.style.display='none'; this.nextElementSibling.style.display='flex';">`
                        : `<div class="avatar-letter">${(name[0] || "?").toUpperCase()}</div>`
                }
                <img class="fb-react-icon" src="${reactIcon}">
            </div>

            <div class="fb-user-info" onclick="openUserProfile('${u.Username}')">
                <span class="fb-user-name">${escapeHtml(name)}</span>
            </div>

            ${followButtonHtml}  <!-- Nút theo dõi chỉ hiển thị cho người khác -->
        </div>`;
    }).join("");
}

async function toggleFollowInPopup(userId) {
    const btn = document.getElementById(`follow-btn-${userId}`);
    if (!btn) return;

    try {
        btn.disabled = true;

        const res = await fetch(`${BASE_URL}/backend/api/community/follow/toggle.php`, {
            method: "POST",
            headers: { "Content-Type": "application/x-www-form-urlencoded" },
            body: `target_id=${encodeURIComponent(userId)}`
        });
        const data = await res.json();

        if (!data.success) throw new Error(data.error || "Lỗi theo dõi.");

        // Cập nhật lại nút theo dõi
        if (data.isFollowing) {
            btn.classList.add("following");
            btn.textContent = "Đang theo dõi";
        } else {
            btn.classList.remove("following");
            btn.textContent = "Theo dõi";
        }
    } catch (err) {
        alert(err.message);
    } finally {
        btn.disabled = false;
    }
}
