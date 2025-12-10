/* ===========================
   COMMUNITY COMMENT SYSTEM
   Reaction + Reply (parent & child)
   Avatar kiểu A: Ảnh nếu có, fallback chữ cái
=========================== */
if (typeof window !== 'undefined') {
    // Định nghĩa placeholder trước
    window.showReplyBox = window.showReplyBox || function(commentId, postId) {
        console.log('🔄 showReplyBox placeholder - đang tải...');
        // Gọi lại khi hàm thực sự được định nghĩa
        setTimeout(() => {
            if (window.showReplyBox && window.showReplyBox !== arguments.callee) {
                window.showReplyBox(commentId, postId);
            }
        }, 100);
    };
    
    window.loadReplies = window.loadReplies || function(parentId) {
        console.log('🔄 loadReplies placeholder - đang tải...');
        setTimeout(() => {
            if (window.loadReplies && window.loadReplies !== arguments.callee) {
                window.loadReplies(parentId);
            }
        }, 100);
    };
}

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
        if (!data.success) {
            console.error('Reaction error:', data.error);
            return; // KHÔNG ALERT
        }

        updateCommentReactionUI(commentId, data);
    } catch (err) {
        console.error("Reaction error:", err); // KHÔNG ALERT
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
    
    // Lấy thông tin người dùng từ comment gốc
    const commentElement = document.getElementById(`comment-${commentId}`);
    if (!commentElement) {
        console.error("Không tìm thấy comment element:", commentId);
        return;
    }
    
    // 🟢 LẤY TÊN TỪ DATA ATTRIBUTE MỚI
    const targetUserId = commentElement.dataset.userId;
    const targetUsername = commentElement.dataset.username;
    const targetDisplayName = commentElement.dataset.displayname || commentElement.dataset.fullname;
    
    console.log("🟡 Reply to:", { 
        userId: targetUserId, 
        username: targetUsername, 
        displayName: targetDisplayName 
    });
    
    // 🟢 TÊN HIỂN THỊ CUỐI CÙNG
    let displayNameForTag = targetUsername || targetDisplayName || "Người dùng";
    
    // 🟢 LOẠI BỎ "NGƯỜI DÙNG MỚI" HOÀN TOÀN
    if (displayNameForTag.includes("Người dùng mới") || 
        displayNameForTag.includes("New User")) {
        displayNameForTag = targetUsername || "Người dùng";
    }
    
    console.log("🟡 Final tag name:", displayNameForTag);
    
    // Kiểm tra xem có phải là reply cho chính mình không
    const isReplyingToSelf = (window.CURRENT_USER_ID && parseInt(targetUserId) === parseInt(window.CURRENT_USER_ID)) ||
                             (window.CURRENT_USERNAME && targetUsername === window.CURRENT_USERNAME);
    
    // Xóa toàn bộ nội dung cũ
    input.innerHTML = '';
    input.textContent = '';
    
    // TẠO TAG
    if (!isReplyingToSelf && displayNameForTag && targetUserId && targetUsername) {
        const tagHTML = `<span class="user-mention" data-user-id="${targetUserId}" data-username="${targetUsername}" contenteditable="false" style="color:#385898;font-weight:600;cursor:pointer;display:inline;margin:0;padding:0;-webkit-user-select:none;user-select:none;">${displayNameForTag}</span> `;
        
        input.innerHTML = tagHTML;
        console.log("✅ Đã thêm tag:", displayNameForTag);
    } else if (isReplyingToSelf) {
        console.log("✅ Reply chính mình");
    }
    
    // =============================================
    // 🟢 PHẦN THÊM VÀO: UPLOAD ẢNH
    // =============================================
    
    // 1. THÊM INPUT FILE ẨN
    let fileInput = box.querySelector('.comment-image-input');
    if (!fileInput) {
        fileInput = document.createElement('input');
        fileInput.type = 'file';
        fileInput.accept = 'image/*';
        fileInput.className = 'comment-image-input';
        fileInput.id = `image-input-${commentId}`;
        fileInput.style.display = 'none';
        box.appendChild(fileInput);
    }
    
    // 2. THÊM NÚT CHỌN ẢNH
    let imageBtn = box.querySelector('.comment-add-image-btn');
    if (!imageBtn) {
        imageBtn = document.createElement('button');
        imageBtn.type = 'button';
        imageBtn.className = 'comment-add-image-btn reply-add-image-btn';
        imageBtn.innerHTML = '<span class="material-icons" style="font-size:20px;">image</span>';
        imageBtn.title = 'Thêm ảnh';
        imageBtn.onclick = () => fileInput.click();
        
        // Chèn nút trước nút gửi
        const sendBtn = box.querySelector('.reply-send-btn');
        if (sendBtn) {
            sendBtn.parentNode.insertBefore(imageBtn, sendBtn);
        }
    }
    
    // 3. THÊM PREVIEW CONTAINER
    let previewContainer = box.querySelector('.image-preview-container');
    if (!previewContainer) {
        previewContainer = document.createElement('div');
        previewContainer.className = 'image-preview-container';
        previewContainer.style.display = 'none';
        
        // Chèn sau input box
        const inputContainer = input.parentNode;
        if (inputContainer) {
            inputContainer.parentNode.insertBefore(previewContainer, inputContainer.nextSibling);
        }
    }
    
    // 4. XỬ LÝ KHI CHỌN ẢNH
    fileInput.onchange = function(e) {
        if (e.target.files && e.target.files[0]) {
            const file = e.target.files[0];
            
            // Kiểm tra kích thước (5MB)
            if (file.size > 5 * 1024 * 1024) {
                alert('Kích thước ảnh tối đa 5MB');
                fileInput.value = '';
                return;
            }
            
            // Kiểm tra loại file
            const allowedTypes = ['image/jpeg', 'image/jpg', 'image/png', 'image/gif', 'image/webp'];
            if (!allowedTypes.includes(file.type)) {
                alert('Chỉ chấp nhận file ảnh (JPEG, PNG, GIF, WebP)');
                fileInput.value = '';
                return;
            }
            
            // Hiển thị preview
            const reader = new FileReader();
            reader.onload = function(e) {
                previewContainer.innerHTML = `
                    <div class="image-preview">
                        <img src="${e.target.result}" alt="Preview">
                        <button type="button" class="remove-image-btn" onclick="removeImagePreview(${commentId})">
                            <span style="font-size:14px;font-weight:bold;">×</span>
                        </button>
                    </div>
                    <div class="image-file-name" title="${file.name}">${file.name.length > 20 ? file.name.substring(0, 20) + '...' : file.name}</div>
                `;
                previewContainer.style.display = 'flex';
            };
            reader.readAsDataURL(file);
        }
    };
    
    // =============================================
    // PHẦN CŨ GIỮ NGUYÊN
    // =============================================
    
    // Focus
    input.focus();
    
    setTimeout(() => {
        const sel = window.getSelection();
        const range = document.createRange();
        
        range.selectNodeContents(input);
        range.collapse(false);
        
        sel.removeAllRanges();
        sel.addRange(range);
        
        input.addEventListener('keydown', function(e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                document.execCommand('insertText', false, ' ');
            }
        });
    }, 10);
    
    // Tải replies nếu có
    if (window.loadReplies) {
        window.loadReplies(commentId);
    }
}
// =============================================
// 🟢 HÀM MỚI: XÓA PREVIEW ẢNH
// =============================================
function removeImagePreview(commentId) {
    const box = document.getElementById(`reply-box-${commentId}`);
    if (!box) return;
    
    const previewContainer = box.querySelector('.image-preview-container');
    const fileInput = box.querySelector('.comment-image-input');
    
    if (previewContainer) {
        previewContainer.style.display = 'none';
        previewContainer.innerHTML = '';
    }
    
    if (fileInput) {
        fileInput.value = '';
    }
}
async function submitReply(postId, parentId) {
    const input = document.getElementById(`reply-input-${parentId}`);
    const fileInput = document.querySelector(`#reply-box-${parentId} .comment-image-input`);
    
    if (!input) return;
    
    console.log("🟡 Input HTML:", JSON.stringify(input.innerHTML));
    
    // Lấy tag mention nếu có
    const mentionTag = input.querySelector('.user-mention');
    let finalContent = '';
    
    if (mentionTag) {
        const mentionedUserId = mentionTag.getAttribute('data-user-id') || 0;
        const mentionedUsername = mentionTag.getAttribute('data-username') || '';
        const mentionedName = mentionTag.textContent.trim();
        
        // Lấy toàn bộ text
        let allText = input.textContent || '';
        
        // Tìm vị trí của tên mention trong text
        const nameIndex = allText.indexOf(mentionedName);
        let message = '';
        
        if (nameIndex !== -1) {
            // Lấy phần sau tên (bao gồm cả khoảng trắng đầu tiên)
            message = allText.substring(nameIndex + mentionedName.length);
            
            // 🟢 GIỮ LẠI KHOẢNG TRẮNG ĐẦU TIÊN (nếu có)
            // Nhưng loại bỏ khoảng trắng thừa ở đầu
            if (message.startsWith(' ')) {
                // Giữ 1 khoảng trắng, loại bỏ khoảng trắng thừa sau đó
                message = ' ' + message.substring(1).replace(/^\s+/, '');
            } else {
                // Không có khoảng trắng, giữ nguyên
                message = message.replace(/^\s+/, '');
            }
        }
        
        message = message.trim();
        
        console.log("🟡 Mention name:", mentionedName);
        console.log("🟡 Message after:", JSON.stringify(message));
        
        if (message) {
            // 🟢 THÊM KHOẢNG TRẮNG GIỮA TAG VÀ NỘI DUNG
            finalContent = `<span class="user-mention" data-user-id="${mentionedUserId}" data-username="${mentionedUsername}">${mentionedName}</span> ${message}`;
        } else {
            // Chỉ có tag
            finalContent = `<span class="user-mention" data-user-id="${mentionedUserId}" data-username="${mentionedUsername}">${mentionedName}</span>`;
        }
    } else {
        // Không có tag
        finalContent = input.textContent.trim();
    }
    
    // 🟢 LOẠI BỎ KHOẢNG TRẮNG ĐẦU DÒNG (nhưng giữ khoảng trắng sau tag)
    finalContent = finalContent.replace(/^[\s\u00A0]+/, '');
    
    console.log("🟡 Final content to send:", JSON.stringify(finalContent));
    
    // =============================================
    // 🟢 THAY ĐỔI: Kiểm tra có nội dung HOẶC ảnh
    // =============================================
    if (!finalContent.trim() && (!fileInput || !fileInput.files.length)) {
        alert('Vui lòng nhập nội dung hoặc chọn ảnh');
        return;
    }
    
    // =============================================
    // 🟢 THAY ĐỔI: Tạo FormData để gửi ảnh
    // =============================================
    const formData = new FormData();
    formData.append('post_id', postId);
    formData.append('parent_id', parentId);
    formData.append('content', finalContent);
    
    if (mentionTag) {
        formData.append('mentioned_user_id', mentionTag.getAttribute('data-user-id'));
        formData.append('mentioned_username', mentionTag.getAttribute('data-username'));
    }
    
    // Thêm ảnh nếu có
    if (fileInput && fileInput.files.length > 0) {
        formData.append('image', fileInput.files[0]);
    }
    
    // Gửi đi
    try {
        // Hiển thị loading
        const sendBtn = document.querySelector(`#reply-box-${parentId} .reply-send-btn`);
        const originalHTML = sendBtn ? sendBtn.innerHTML : '';
        if (sendBtn) {
            sendBtn.innerHTML = '<span class="material-icons" style="animation: spin 1s linear infinite;">refresh</span>';
            sendBtn.disabled = true;
        }

        const res = await fetch(`${BASE_URL}/backend/api/community/comments/reply.php`, {
            method: "POST",
            body: formData // 🟢 KHÔNG cần headers với FormData
        });

        const data = await res.json();
        console.log("🟢 API Response:", data);
        
        if (!data.success) {
            throw new Error(data.error || "Không thể gửi phản hồi");
        }

        // Reset
        input.innerHTML = '';
        input.textContent = '';
        
        // 🟢 XÓA ẢNH PREVIEW
        removeImagePreview(parentId);
        
        // Tải replies
        await loadReplies(parentId);
        
        console.log("✅ Reply đã được gửi thành công");

    } catch (err) {
        console.error("Lỗi gửi reply:", err);
        alert("Lỗi: " + err.message);
    } finally {
        // Khôi phục nút gửi
        const sendBtn = document.querySelector(`#reply-box-${parentId} .reply-send-btn`);
        if (sendBtn) {
            sendBtn.innerHTML = originalHTML || '<span class="material-icons">send</span>';
            sendBtn.disabled = false;
        }
    }
}
async function sendReplyWithContent(postId, parentId, content, mentionedUserId, mentionedUsername) {
    try {
        const formData = new URLSearchParams();
        formData.append('post_id', postId);
        formData.append('parent_id', parentId);
        formData.append('content', content);
        
        if (mentionedUserId > 0) {
            formData.append('mentioned_user_id', mentionedUserId);
            formData.append('mentioned_username', mentionedUsername);
        }

        const res = await fetch(`${BASE_URL}/backend/api/community/comments/reply.php`, {
            method: "POST",
            headers: { 
                "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8" 
            },
            body: formData
        });

        const data = await res.json();
        console.log("🟢 API Response:", data);
        
        if (!data.success) {
            throw new Error(data.error || "Không thể gửi phản hồi");
        }

        // Reset input
        const input = document.getElementById(`reply-input-${parentId}`);
        if (input) {
            input.innerHTML = '';
            input.textContent = '';
        }
        
        // Tải lại replies
        await loadReplies(parentId);
        
        console.log("✅ Reply đã được gửi thành công");

    } catch (err) {
        console.error("Lỗi gửi reply:", err);
        alert("Lỗi: " + err.message);
    }
}
async function sendReplyWithContent(postId, parentId, content, mentionedUserId, mentionedUsername) {
    try {
        const formData = new URLSearchParams();
        formData.append('post_id', postId);
        formData.append('parent_id', parentId);
        formData.append('content', content);
        
        if (mentionedUserId > 0) {
            formData.append('mentioned_user_id', mentionedUserId);
            formData.append('mentioned_username', mentionedUsername);
        }

        const res = await fetch(`${BASE_URL}/backend/api/community/comments/reply.php`, {
            method: "POST",
            headers: { 
                "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8" 
            },
            body: formData
        });

        const data = await res.json();
        console.log("🟢 API Response:", data);
        
        if (!data.success) {
            throw new Error(data.error || "Không thể gửi phản hồi");
        }

        // Reset input
        const input = document.getElementById(`reply-input-${parentId}`);
        if (input) {
            input.innerHTML = '';
            input.textContent = '';
        }
        
        // Tải lại replies
        await loadReplies(parentId);
        
        console.log("✅ Reply đã được gửi thành công");

    } catch (err) {
        console.error("Lỗi gửi reply:", err);
        alert("Lỗi: " + err.message);
    }
}
async function sendReplyNotification(postId, parentCommentId, replyCommentId, targetUserId) {
    try {
        const res = await fetch(`${BASE_URL}/backend/api/community/notifications/create.php`, {
            method: "POST",
            headers: { "Content-Type": "application/x-www-form-urlencoded" },
            body: `type=comment_reply&target_id=${targetUserId}&post_id=${postId}&comment_id=${replyCommentId}&parent_comment_id=${parentCommentId}`
        });
        
        const data = await res.json();
        if (data.success) {
            console.log("✅ Đã gửi thông báo reply");
        }
    } catch (error) {
        console.error("Lỗi gửi thông báo:", error);
    }
}
async function loadReplies(parentId) {
    const wrap = document.querySelector(`#comment-${parentId} > .comment-body > .reply-list`);
    if (!wrap) {
        console.error(`Không tìm thấy reply-list cho comment ${parentId}`);
        return;
    }

    // Ẩn nút "Xem phản hồi"
    const viewBtn = document.querySelector(`#comment-${parentId} .view-replies`);
    if (viewBtn) {
        viewBtn.style.display = 'none';
    }

    wrap.innerHTML = '<div class="reply-loading">Đang tải phản hồi...</div>';

    try {
        console.log(`🟡 Loading replies for comment ${parentId}`);
        
        const res = await fetch(`/HeThongChamSocCaKoi/backend/api/community/comments/replies.php?comment_id=${parentId}`);
        
        if (!res.ok) {
            throw new Error(`HTTP ${res.status}: ${res.statusText}`);
        }
        
        const data = await res.json();
        
        console.log("🟢 Replies API response:", data);

        if (!data.success) {
            throw new Error(data.error || "API trả về không thành công");
        }

        const replies = data.replies || [];
        
        console.log(`🟢 Found ${replies.length} replies`);

        if (replies.length === 0) {
            wrap.innerHTML = '';
            return;
        }

        // Render từng reply
        let html = '';
        for (let i = 0; i < replies.length; i++) {
            try {
                html += renderReplyItem(replies[i]);
            } catch (err) {
                console.error(`❌ Lỗi render reply ${i}:`, err, replies[i]);
                html += `<div class="reply-error">Lỗi hiển thị phản hồi</div>`;
            }
        }
        
        wrap.innerHTML = html;
        
        // Ẩn nút "Xem phản hồi" vĩnh viễn
        if (viewBtn) {
            viewBtn.remove();
        }

    } catch (err) {
        console.error("❌ Lỗi tải replies:", err);
        wrap.innerHTML = `<div class="reply-error">Lỗi tải phản hồi: ${escapeHtml(err.message)}</div>`;
    }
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
function buildCommentImageURL(imagePath) {
    console.log("🔍 buildCommentImageURL input:", imagePath);
    
    if (!imagePath || imagePath.trim() === '' || 
        imagePath === "undefined" || imagePath === "null") {
        console.log("🔍 No image path");
        return null;
    }
    
    // Nếu đã là URL đầy đủ (http:// hoặc https://)
    if (imagePath.startsWith('http://') || imagePath.startsWith('https://')) {
        console.log("🔍 Already full URL");
        return imagePath;
    }
    
    // Nếu bắt đầu bằng /uploads/comments/ (từ database)
    if (imagePath.startsWith('uploads/comments/')) {
        // Đảm bảo có dấu / ở đầu
        const finalPath = imagePath.startsWith('/') ? imagePath : '/' + imagePath;
        console.log("🔍 Uploads path, adding base URL:", finalPath);
        return BASE_URL + finalPath;
    }
    
    // Nếu là đường dẫn tương đối khác
    if (imagePath.includes('/')) {
        const finalPath = imagePath.startsWith('/') ? imagePath : '/' + imagePath;
        console.log("🔍 Other path:", finalPath);
        return BASE_URL + finalPath;
    }
    
    // Nếu chỉ là tên file -> thêm đường dẫn mặc định
    console.log("🔍 Filename only, using default path");
    return `${BASE_URL}/uploads/comments/${imagePath}`;
}
function buildAvatarURL(u) {
    if (!u || !u.AvatarURL || u.AvatarURL.trim() === "") return null;

    let url = u.AvatarURL.trim();

    if (url.startsWith("http://") || url.startsWith("https://")) return url;
    if (url.startsWith("/")) return BASE_URL + url;

    return `${BASE_URL}/uploads/avatars/${url}`;
}
function processContentWithMentions(content) {
    if (!content) return '';
    
    // Chuyển đổi user-mention thành clickable link
    return content.replace(
        /<span class="user-mention" data-user-id="(\d+)" data-username="([^"]*)">@([^<]+)<\/span>/g,
        (match, userId, username, fullName) => {
            return `<span class="user-mention" data-user-id="${userId}" data-username="${username}" 
                    onclick="window.openUserProfile && window.openUserProfile('${username}')"
                     style="color: #385898; font-weight: 600; cursor: pointer;">
                    @${fullName}
                </span>`;
        }
    );
}
function renderReplyItem(r) {
    console.log("🟡 Rendering reply:", r);
    
    // Kiểm tra dữ liệu đầu vào
    if (!r || typeof r !== 'object') {
        console.error("❌ Reply data không hợp lệ:", r);
        return '<div class="reply-error">Dữ liệu không hợp lệ</div>';
    }
    
    const u = r.user || {};
    const name = displayName(u);
    const username = u.Username || '';
    const userId = u.UserID || 0;
    const avatarText = name[0] ? name[0].toUpperCase() : '?';
    const avatarUrl = buildAvatarURL(u) || null;

    // 🟢 KIỂM TRA CÓ PHẢI REPLY CỦA CHÍNH MÌNH KHÔNG
    const isOwnReply = window.CURRENT_USER_ID && parseInt(userId) === parseInt(window.CURRENT_USER_ID);
    
    // 🟢 KIỂM TRA CÓ PHẢI ADMIN KHÔNG
    const isAdmin = window.CURRENT_USER_ROLE === 'Admin';

    // 🟢 KIỂM TRA USER CÓ BỊ CẤM BÌNH LUẬN KHÔNG (QUAN TRỌNG)
    const isCommentBanned = r.is_comment_banned || false;
    const banReason = r.ban_reason || '';
    const banDuration = r.BanDuration || 0;
    const bannedAt = r.BannedAt || '';
    const bannedBy = r.banned_by_username || 'Admin';
    
    console.log("🟡 User ban status:", { 
        isCommentBanned, 
        banReason, 
        banDuration, 
        userId, 
        username 
    });

    // Lấy reactions
    const reactions = r.reactions || {};
    const summary = reactions.summary || {};
    const total = reactions.total || 0;
    const userReact = reactions.user || null;
    
    const ctime = r.CreatedAt ? r.CreatedAt.slice(0, 16) : "";
    const replyCount = r.ReplyCount || 0;

    // Xử lý content
    let contentHTML = r.Content || '';
    contentHTML = cleanCommentContent(contentHTML);
    
    console.log("🔍 Cleaned content:", contentHTML);
    
    // =============================================
    // 🟢 THÊM VÀO: HIỂN THỊ ẢNH NẾU CÓ
    // =============================================
    let imageHTML = '';
    if (r.ImageURL && r.HasImage) {
        const imageUrl = buildCommentImageURL(r.ImageURL);
        imageHTML = `
            <div class="comment-image-container">
                <div class="comment-image" onclick="openImageModal('${imageUrl}')">
                    <img src="${imageUrl}" 
                         alt="Ảnh đính kèm"
                         loading="lazy"
                         ${r.ImageWidth ? `width="${r.ImageWidth}"` : ''}
                         ${r.ImageHeight ? `height="${r.ImageHeight}"` : ''}>
                </div>
            </div>
        `;
    }

    const iconMap = {
        like: `${BASE_URL}/assets/images/like.png`,
        love: `${BASE_URL}/assets/images/love.png`,
        care: `${BASE_URL}/assets/images/care.png`,
        haha: `${BASE_URL}/assets/images/haha.png`,
        wow: `${BASE_URL}/assets/images/wow.png`,
        sad: `${BASE_URL}/assets/images/sad.png`,
        angry: `${BASE_URL}/assets/images/angry.png`
    };

    // Hiển thị reaction icons
    const reactIconsHtml = total > 0 ?
        Object.entries(summary)
            .sort((a, b) => b[1] - a[1])
            .slice(0, 3)
            .map(([type]) => `
                <img class="cmt-react-icon"
                     src="${iconMap[type] || iconMap.like}"
                     onmouseenter="showCommentReactionUsersTooltip(${r.CommentID}, '${type}', event)"
                     onmouseleave="hideReactionUsersTooltip()"
                     onclick="openCommentReactionUserModal(${r.CommentID}, '${type}')">
            `).join("") : "";

    // 🟢 TẠO MENU 3 CHẤM CHO REPLY - PHIÊN BẢN ĐƠN GIẢN
    let replyMenuHtml = '';
    
    // 1. REPLY CỦA CHÍNH MÌNH: Chỉnh sửa + Xóa
    if (isOwnReply) {
        replyMenuHtml = `
            <div class="comment-menu">
                <span class="comment-menu-btn" onclick="toggleCommentMenu(${r.CommentID}, event)">
                    ⋮
                </span>
                <div class="comment-menu-dropdown" id="comment-menu-${r.CommentID}">
                    <button class="comment-menu-item" onclick="editComment(${r.CommentID}, event)">
                        <span class="material-icons" style="font-size:18px;">edit</span>
                        Chỉnh sửa
                    </button>
                    <div class="comment-menu-divider"></div>
                    <button class="comment-menu-item delete" onclick="deleteComment(${r.CommentID}, event)">
                        <span class="material-icons" style="font-size:18px;">delete</span>
                        Xóa
                    </button>
                </div>
            </div>
        `;
    }
    // 2. ADMIN XEM REPLY NGƯỜI KHÁC: Xóa + Cấm bình luận
    else if (isAdmin && !isOwnReply) {
        replyMenuHtml = `
            <div class="comment-menu">
                <span class="comment-menu-btn" onclick="toggleCommentMenu(${r.CommentID}, event)">
                    ⋮
                </span>
                <div class="comment-menu-dropdown" id="comment-menu-${r.CommentID}">
                    <button class="comment-menu-item delete" onclick="adminDeleteComment(${r.CommentID}, event)">
                        <span class="material-icons" style="font-size:18px; color:#d32f2f;">delete</span>
                        <span style="color:#d32f2f; font-weight:600">Xóa reply</span>
                    </button>
                    <div class="comment-menu-divider"></div>
                    <button class="comment-menu-item ban" onclick="adminBanUserComment(${userId}, '${username}', event)">
                        <span class="material-icons" style="font-size:18px; color:#f57c00;">block</span>
                        <span style="color:#f57c00; font-weight:600">Cấm bình luận user</span>
                    </button>
                </div>
            </div>
        `;
    }
    // 3. USER THƯỜNG XEM REPLY NGƯỜI KHÁC: Ẩn + Báo cáo
    else if (!isOwnReply) {
        replyMenuHtml = `
            <div class="comment-menu">
                <span class="comment-menu-btn" onclick="toggleCommentMenu(${r.CommentID}, event)">
                    ⋮
                </span>
                <div class="comment-menu-dropdown" id="comment-menu-${r.CommentID}">
                    <button class="comment-menu-item" onclick="hideComment(${r.CommentID}, event)">
                        <span class="material-icons" style="font-size:18px;">visibility_off</span>
                        Ẩn phản hồi
                    </button>
                    <div class="comment-menu-divider"></div>
                    <button class="comment-menu-item report" onclick="reportComment(${r.CommentID}, event)">
                        <span class="material-icons" style="font-size:18px; color:#ff9800;">flag</span>
                        <span style="color:#ff9800;">Báo cáo phản hồi</span>
                    </button>
                </div>
            </div>
        `;
    }

    // 🟢 THÊM BADGE CẤM VÀO TÊN USER NẾU BỊ CẤM VÀ LÀ ADMIN XEM
    let nameWithBadge = escapeHtml(name);
    
    if (isCommentBanned && isAdmin) {
        const badgeText = banDuration === 0 ? '🔴 CẤM VĨNH VIỄN' : `🔴 CẤM ${banDuration} NGÀY`;
        nameWithBadge = `
            <div style="display:flex;align-items:center;gap:6px;flex-wrap:wrap;">
                <span>${nameWithBadge}</span>
                <span class="ban-badge-admin" 
                      title="Lý do: ${banReason}\nBị cấm bởi: ${bannedBy}\nNgày cấm: ${formatDate(bannedAt)}"
                      style="background:#ff4444;color:white;padding:2px 8px;border-radius:12px;font-size:11px;font-weight:bold;cursor:help;display:inline-flex;align-items:center;gap:4px;">
                    <span style="font-size:14px;">⛔</span>
                    <span>${badgeText}</span>
                </span>
            </div>
        `;
        console.log("✅ Added ban badge for user:", username);
    }

    return `
    <div class="comment-item reply-level" 
         id="comment-${r.CommentID}" 
         data-user-id="${userId}" 
         data-username="${username}"
         data-fullname="${name}"
         data-is-banned="${isCommentBanned ? 1 : 0}"
         data-ban-reason="${banReason}"
         data-ban-duration="${banDuration}">
        
        <div class="comment-avatar" onclick="if(window.openUserProfile)window.openUserProfile('${username}')">
            ${avatarUrl ? `
                <img class="comment-avatar-img"
                     src="${avatarUrl}"
                     onerror="this.style.display='none'; this.nextElementSibling.style.display='flex';">` : ''}
            <div class="avatar-circle" style="${avatarUrl ? "display:none;" : ""}">
                ${avatarText}
            </div>
        </div>

        <div class="comment-body">
            <div class="comment-bubble">
                <div class="comment-name" onclick="if(window.openUserProfile)window.openUserProfile('${username}')">
                    ${nameWithBadge} <!-- ĐÃ THÊM BADGE VÀO ĐÂY -->
                </div>
                <div class="comment-text">${contentHTML}</div>
                
                <!-- 🟢 THÊM PHẦN HIỂN THỊ ẢNH -->
                ${imageHTML}
            </div>
            
            ${replyMenuHtml}

            <div class="comment-footer">
                <div class="comment-meta">
                    <span class="comment-time">${escapeHtml(ctime)}</span>

                    <div class="cmt-like-wrap">
                        <span class="cmt-action cmt-action-like ${userReact ? 'active' : ''}"
                              style="${userReact ? `color:${reactColorMap[userReact] || '#2078f4'}` : ''}"
                              onmouseenter="openCommentReactionPicker(${r.CommentID}, event)"
                              onclick="toggleCommentReaction(${r.CommentID}, 'like')">
                            ${userReact ? (reactTextMap[userReact] || 'Thích') : "Thích"}
                        </span>

                        <div class="cmt-react-picker"
                             id="cmt-react-picker-${r.CommentID}"
                             onmouseleave="closeCommentReactionPicker(${r.CommentID})">
                             ${['like','love','care','haha','wow','sad','angry'].map(type => `
                                <button class="cmt-react-emoji"
                                        onclick="event.stopPropagation(); chooseCommentReaction(${r.CommentID}, '${type}')">
                                    <img src="${BASE_URL}/assets/images/${type}.png">
                                </button>
                             `).join("")}
                        </div>
                    </div>

                    <span class="cmt-action"
                          onclick="if(window.showReplyBox)window.showReplyBox(${r.CommentID}, ${r.PostID})">
                        Trả lời
                    </span>
                </div>

                <div class="comment-react-right" id="cmt-react-reply-${r.CommentID}">
                    ${reactIconsHtml}
                    ${total > 0 ? `<span class="react-total">${total}</span>` : ""}
                </div>
            </div>

            ${replyCount > 0 ? `
                <div class="view-replies reply-child" onclick="if(window.loadReplies)window.loadReplies(${r.CommentID})">
                    Xem ${replyCount} phản hồi
                </div>
            ` : ""}

            <div class="reply-list" id="reply-list-${r.CommentID}"></div>

            <div class="reply-box" id="reply-box-${r.CommentID}" style="display:none; margin-left:45px;">
                <div class="reply-input" id="reply-input-${r.CommentID}" contenteditable="true"></div>
                <button class="reply-send-btn" onclick="handleReplySend(${r.PostID}, ${r.CommentID})">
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
function cleanCommentContent(html) {
    if (!html) return '';
    
    console.log("🔍 cleanCommentContent INPUT:", html);
    
    // 🟢 FIX: LOẠI BỎ TAG TRÙNG LẶP
    // Tìm tất cả các user-mention tags
    const mentionRegex = /<span class="user-mention"[^>]*data-user-id="(\d+)"[^>]*data-username="([^"]*)"[^>]*>([^<]+)<\/span>/g;
    const mentions = [];
    let match;
    
    while ((match = mentionRegex.exec(html)) !== null) {
        mentions.push({
            userId: match[1],
            username: match[2],
            fullName: match[3],
            start: match.index,
            end: match.index + match[0].length
        });
    }
    
    // 🟢 NẾU CÓ NHIỀU HƠN 1 MENTION CÙNG USER, LOẠI BỎ TRÙNG
    let cleaned = html;
    
    if (mentions.length > 1) {
        // Nhóm theo userId
        const groupedByUser = {};
        mentions.forEach((mention, index) => {
            if (!groupedByUser[mention.userId]) {
                groupedByUser[mention.userId] = [];
            }
            groupedByUser[mention.userId].push({...mention, index});
        });
        
        // Giữ lại mention đầu tiên của mỗi user
        const mentionsToKeep = [];
        Object.values(groupedByUser).forEach(userMentions => {
            if (userMentions.length > 0) {
                mentionsToKeep.push(userMentions[0]);
            }
        });
        
        // Xây dựng lại HTML
        if (mentionsToKeep.length < mentions.length) {
            let result = '';
            let lastIndex = 0;
            
            mentionsToKeep.forEach(mention => {
                // Thêm phần trước mention
                result += cleaned.substring(lastIndex, mention.start);
                // Thêm mention (giữ lại)
                const mentionHtml = cleaned.substring(mention.start, mention.end);
                result += mentionHtml;
                lastIndex = mention.end;
            });
            
            // Thêm phần còn lại
            result += cleaned.substring(lastIndex);
            cleaned = result;
        }
    }
    
    // 🟢 XỬ LÝ "NGƯỜI DÙNG MỚI" TRONG TAG
    cleaned = cleaned.replace(
        /<span class="user-mention"[^>]*data-user-id="(\d+)"[^>]*data-username="([^"]*)"[^>]*>([^<]+)<\/span>/g,
        function(match, userId, username, fullName) {
            // 🟢 NẾU LÀ "NGƯỜI DÙNG MỚI", DÙNG USERNAME
            if (fullName.includes("Người dùng mới") || fullName.includes("New User")) {
                return `<span class="user-mention" data-user-id="${userId}" data-username="${username}">${username}</span>`;
            }
            // 🟢 GIỮ NGUYÊN NẾU BÌNH THƯỜNG
            return match;
        }
    );
    
    // 🟢 LOẠI BỎ TAG RỖNG HOẶC TRÙNG LẶP SAU KHI XỬ LÝ
    cleaned = cleaned.replace(/<span class="user-mention"[^>]*><\/span>/g, '');
    cleaned = cleaned.replace(/(<span class="user-mention"[^>]*>.*?<\/span>)\s*\1/g, '$1');
    
    // 🟢 LOẠI BỎ KHOẢNG TRẮNG THỪA
    cleaned = cleaned.replace(/\s+/g, ' ').trim();
    
    console.log("🔍 cleanCommentContent OUTPUT:", cleaned);
    return cleaned;
}
(function() {
if (typeof window !== 'undefined') {
    // Export các hàm từ file này
    window.showReplyBox = showReplyBox;
    window.loadReplies = loadReplies;
    window.submitReply = submitReply;
    window.toggleCommentReaction = toggleCommentReaction;
    window.openCommentReactionPicker = openCommentReactionPicker;
    window.closeCommentReactionPicker = closeCommentReactionPicker;
    window.chooseCommentReaction = chooseCommentReaction;
    window.openCommentReactionUserModal = openCommentReactionUserModal;
    window.loadCommentReactionTab = loadCommentReactionTab;
    window.toggleFollowInPopup = toggleFollowInPopup;
    window.cleanCommentContent = cleanCommentContent;
    
    // Các hàm đã có trong community-main.js, chỉ export nếu chưa có
    if (!window.displayName) window.displayName = displayName;
    if (!window.buildAvatarURL) window.buildAvatarURL = buildAvatarURL;
    
    console.log('✅ Comment functions exported to global scope');
}
})();
// Hiển thị/ẩn menu 3 chấm trong footer
function toggleCommentMenu(commentId, event) {
    if (event) {
        event.stopPropagation();
        event.preventDefault();
    }
    
    // Đóng tất cả menu khác
    document.querySelectorAll('.comment-menu-dropdown.show')
        .forEach(menu => {
            if (menu.id !== `comment-menu-${commentId}`) {
                menu.classList.remove('show');
            }
        });
    
    const menu = document.getElementById(`comment-menu-${commentId}`);
    if (menu) {
        menu.classList.toggle('show');
        
        // Đóng menu khi click ra ngoài
        setTimeout(() => {
            const closeMenuHandler = function(e) {
                if (!menu.contains(e.target) && !e.target.closest('.comment-menu-btn')) {
                    menu.classList.remove('show');
                    document.removeEventListener('click', closeMenuHandler);
                }
            };
            document.addEventListener('click', closeMenuHandler);
        }, 10);
    }
}
// Chỉnh sửa comment - cải tiến UI
function editComment(commentId, event) {
    if (event) {
        event.stopPropagation();
        event.preventDefault();
    }
    
    const commentElement = document.getElementById(`comment-${commentId}`);
    if (!commentElement) return;
    
    // Đóng menu trước
    const menu = document.getElementById(`comment-menu-${commentId}`);
    if (menu) menu.classList.remove('show');
    
    const commentTextElement = commentElement.querySelector('.comment-text');
    
    // 🟢 LẤY NỘI DUNG GỐC TỪ DATABASE (đã có <br>)
    let currentHTML = commentTextElement.innerHTML;
    
    // 🟢 CHUYỂN <br> THÀNH \n ĐỂ HIỂN THỊ TRONG TEXTAREA
    let plainText = currentHTML
        .replace(/<br\s*\/?>/gi, '\n')  // <br> -> \n
        .replace(/<br>/gi, '\n')        // <br> -> \n
        .replace(/<\/div><div>/gi, '\n') // div -> \n
        .replace(/<\/p><p>/gi, '\n');   // p -> \n
    
    // Loại bỏ HTML tags nhưng giữ text
    const tempDiv = document.createElement('div');
    tempDiv.innerHTML = plainText;
    plainText = tempDiv.textContent || tempDiv.innerText || '';
    
    console.log('🟡 Plain text for editing:', JSON.stringify(plainText));
    
    // Kiểm tra nếu đang chỉnh sửa rồi
    if (commentElement.querySelector('.comment-edit-input')) return;
    
    // Tạo textarea với nội dung đã chuyển đổi
    const editInput = document.createElement('textarea');
    editInput.className = 'comment-edit-input';
    editInput.value = plainText;
    
    // Tính số dòng cho textarea
    const lineCount = (plainText.match(/\n/g) || []).length + 1;
    editInput.rows = Math.min(8, Math.max(3, lineCount));
    editInput.style.minHeight = (lineCount * 24) + 'px';
    
    // Thay thế nội dung cũ
    commentTextElement.style.display = 'none';
    commentTextElement.parentNode.insertBefore(editInput, commentTextElement.nextSibling);
    
    // Tạo nút lưu/hủy
    const editControls = document.createElement('div');
    editControls.className = 'comment-edit-controls';
    
    editControls.innerHTML = `
        <button onclick="saveCommentEdit(${commentId}, event)">Lưu</button>
        <button onclick="cancelCommentEdit(${commentId}, event)">Hủy</button>
        <span style="color:#65676b;font-size:12px;margin-left:8px;">Enter để lưu, Shift+Enter để xuống dòng</span>
    `;
    
    editInput.parentNode.insertBefore(editControls, editInput.nextSibling);
    
    // Focus và chọn toàn bộ text
    setTimeout(() => {
        editInput.focus();
        editInput.select();
        
        // Cho phép Shift+Enter để xuống dòng
        editInput.addEventListener('keydown', function(e) {
            if (e.key === 'Enter' && !e.shiftKey) {
                e.preventDefault();
                saveCommentEdit(commentId, e);
            }
            // Shift+Enter sẽ xuống dòng bình thường (textarea mặc định)
        });
    }, 10);
}
// Xóa comment với animation - XÓA NGAY KHÔNG CẦN CONFIRM
async function deleteComment(commentId, event) {
    if (event) {
        event.stopPropagation();
        event.preventDefault();
    }
    
    console.log(`🟡 Deleting comment ${commentId}...`);
    
    const commentElement = document.getElementById(`comment-${commentId}`);
    if (!commentElement) return;
    
    // Tìm post chứa comment
    const postElement = commentElement.closest('.community-post');
    
    // 🟢 LẤY SỐ BÌNH LUẬN HIỆN TẠI
    let commentCountElement = null;
    let currentCount = 0;
    
    if (postElement) {
        commentCountElement = postElement.querySelector('.comment-count');
        if (commentCountElement) {
            const currentText = commentCountElement.textContent;
            console.log('🟡 Current comment text:', currentText);
            
            // Lấy số từ "4 bình luận"
            const match = currentText.match(/(\d+)/);
            if (match) {
                currentCount = parseInt(match[1]);
                console.log('🟡 Current count:', currentCount);
            }
        }
    }
    
    // 🟢 ANIMATION XÓA
    commentElement.style.opacity = '0.5';
    commentElement.style.transform = 'translateX(20px)';
    commentElement.style.transition = 'all 0.2s ease';
    
    try {
        const res = await fetch(`${BASE_URL}/backend/api/community/comments/delete.php`, {
            method: "POST",
            headers: { 
                "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8" 
            },
            body: `comment_id=${commentId}`
        });
        
        const data = await res.json();
        console.log('🟢 Delete API response:', data);
        
        if (!data.success) {
            // Nếu xóa thất bại
            commentElement.style.opacity = '1';
            commentElement.style.transform = 'translateX(0)';
            console.error('❌ Delete failed:', data.error);
            return;
        }
        
        // 🟢 XÓA SAU 200ms
        setTimeout(() => {
            // Xóa comment khỏi DOM
            commentElement.remove();
            console.log('✅ Comment removed');
            
            // 🟢 CẬP NHẬT SỐ "4 bình luận"
            if (commentCountElement && currentCount > 0) {
                const newCount = currentCount - 1;
                
                if (newCount > 0) {
                    commentCountElement.textContent = `${newCount} bình luận`;
                    console.log(`✅ Updated to: ${newCount} bình luận`);
                } else {
                    commentCountElement.textContent = '0 bình luận';
                    console.log('✅ Updated to: 0 bình luận');
                    
                    // Nếu đang mở khung comment
                    const commentsWrapper = postElement.querySelector('.comments-wrapper');
                    if (commentsWrapper && commentsWrapper.style.display !== 'none') {
                        const commentList = commentsWrapper.querySelector('.comment-list');
                        if (commentList) {
                            commentList.innerHTML = '<p class="comment-loading">Chưa có bình luận nào</p>';
                        }
                    }
                }
                
                // 🟢 THÊM HIỆU ỨNG
                commentCountElement.style.color = '#1877f2';
                commentCountElement.style.transform = 'scale(1.1)';
                
                setTimeout(() => {
                    commentCountElement.style.color = '';
                    commentCountElement.style.transform = '';
                }, 300);
            }
        }, 200);
        
    } catch (err) {
        commentElement.style.opacity = '1';
        commentElement.style.transform = 'translateX(0)';
        console.error("❌ Lỗi xóa comment:", err);
    }
}
function updateCommentCount(postId, increment = 1) {
    const postElement = document.querySelector(`[data-post-id="${postId}"]`);
    if (!postElement) return;
    
    const commentCountElement = postElement.querySelector('.comment-count');
    if (commentCountElement) {
        const currentText = commentCountElement.textContent;
        const match = currentText.match(/\d+/);
        
        if (match) {
            const currentCount = parseInt(match[0]);
            const newCount = currentCount + increment;
            commentCountElement.textContent = `${newCount} bình luận`;
        } else {
            // Nếu chưa có số, thêm mới
            commentCountElement.textContent = `${increment} bình luận`;
        }
    }
}
// Hàm cập nhật số lượng comment trên post
function updateCommentCountOnPost(commentElement) {
    const postElement = commentElement.closest('.community-post');
    if (!postElement) return;
    
    const commentCountElement = postElement.querySelector('.comment-count');
    if (commentCountElement) {
        const currentText = commentCountElement.textContent;
        const match = currentText.match(/\d+/);
        if (match) {
            const currentCount = parseInt(match[0]);
            if (currentCount > 1) {
                commentCountElement.textContent = `${currentCount - 1} bình luận`;
            } else if (currentCount === 1) {
                // Nếu xóa comment cuối cùng, ẩn phần bình luận
                commentCountElement.textContent = '0 bình luận';
                // Hoặc xóa luôn phần hiển thị số comment
                // commentCountElement.remove();
            }
        }
    }
}
// Ngăn đóng menu khi click vào menu
document.addEventListener('click', function(e) {
    if (e.target.closest('.comment-menu-dropdown')) {
        e.stopPropagation();
    }
});
async function saveCommentEdit(commentId, event) {
    if (event) {
        event.stopPropagation();
        event.preventDefault();
    }
    
    const commentElement = document.getElementById(`comment-${commentId}`);
    if (!commentElement) return;
    
    const editInput = commentElement.querySelector('.comment-edit-input');
    const editControls = commentElement.querySelector('.comment-edit-controls');
    const commentTextElement = commentElement.querySelector('.comment-text');
    
    if (!editInput || !commentTextElement) return;
    
    // 🟢 LẤY NỘI DUNG TỪ TEXTAREA
    let newContent = '';
    if (editInput.tagName === 'TEXTAREA') {
        newContent = editInput.value; // KHÔNG trim() để giữ xuống dòng
    } else {
        newContent = editInput.textContent || editInput.innerHTML || '';
    }
    
    console.log('🟡 Raw content:', JSON.stringify(newContent));
    
    // 🟢 TRIM CHỈ Ở ĐẦU VÀ CUỐI, KHÔNG TRIM GIỮA CÁC DÒNG
    newContent = newContent.replace(/^\s+/, '').replace(/\s+$/, '');
    
    if (!newContent) {
        deleteComment(commentId);
        return;
    }
    
    try {
        // 🟢 QUAN TRỌNG: GIỮ NGUYÊN XUỐNG DÒNG KHI GỬI LÊN SERVER
        // Thay \n thành <br> để lưu trong database
        const contentForDB = newContent.replace(/\n/g, '<br>');
        
        console.log('🟡 Content for DB:', JSON.stringify(contentForDB));
        
        const formData = new URLSearchParams();
        formData.append('comment_id', commentId);
        formData.append('content', contentForDB);
        
        const res = await fetch(`${BASE_URL}/backend/api/community/comments/update.php`, {
            method: "POST",
            headers: { 
                "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8" 
            },
            body: formData
        });
        
        const data = await res.json();
        console.log('🟢 Update API response:', data);
        
        if (!data.success) {
            console.error('❌ Update failed:', data.error);
            return;
        }
        
        // 🟢 HIỂN THỊ LẠI VỚI ĐỊNH DẠNG XUỐNG DÒNG
        // Tạo HTML với <br> thay vì \n
        let displayHTML = newContent;
        
        // Thay thế multiple newlines thành single <br>
        displayHTML = displayHTML.replace(/\n{2,}/g, '\n'); // Giảm multiple newlines
        displayHTML = displayHTML.replace(/\n/g, '<br>');
        
        // Xử lý mention nếu có
        if (displayHTML.includes('@')) {
            displayHTML = displayHTML.replace(
                /@(\w+)/g, 
                '<span class="user-mention" style="color:#385898;font-weight:600;cursor:pointer;">@$1</span>'
            );
        }
        
        console.log('🟡 Display HTML:', JSON.stringify(displayHTML));
        
        // CẬP NHẬT GIAO DIỆN
        commentTextElement.innerHTML = displayHTML;
        commentTextElement.style.display = 'block';
        
        // Xóa input và controls
        if (editInput) editInput.remove();
        if (editControls) editControls.remove();
        
        console.log('✅ Comment updated with line breaks preserved');
        
    } catch (err) {
        console.error("❌ Lỗi cập nhật comment:", err);
    }
}
function formatCommentDisplay(content) {
    if (!content) return '';
    
    console.log('🔍 Formatting comment:', content);
    
    // Nếu đã có <br> thì giữ nguyên
    if (content.includes('<br>')) {
        // Đảm bảo <br> được xử lý đúng
        return content.replace(/<br\s*\/?>/gi, '<br>');
    }
    
    // Nếu có \n thì chuyển thành <br>
    if (content.includes('\n')) {
        return content.replace(/\n/g, '<br>');
    }
    
    return content;
}
document.addEventListener('keydown', function(e) {
    // Esc để hủy chỉnh sửa comment
    if (e.key === 'Escape') {
        const editInput = document.querySelector('.comment-edit-input');
        if (editInput) {
            const commentElement = editInput.closest('.comment-item');
            if (commentElement) {
                const commentId = commentElement.id.replace('comment-', '');
                cancelCommentEdit(commentId, e);
            }
        }
    }
});
// Hủy chỉnh sửa
function cancelCommentEdit(commentId, event) {
    if (event) {
        event.stopPropagation();
        event.preventDefault();
    }
    
    const commentElement = document.getElementById(`comment-${commentId}`);
    if (!commentElement) return;
    
    const editInput = commentElement.querySelector('.comment-edit-input');
    const editControls = commentElement.querySelector('.comment-edit-controls');
    const commentTextElement = commentElement.querySelector('.comment-text');
    
    if (commentTextElement) commentTextElement.style.display = 'block';
    if (editInput) editInput.remove();
    if (editControls) editControls.remove();
}
// Ẩn comment (chỉ ẩn trên giao diện client)
function hideComment(commentId) {
    const commentElement = document.getElementById(`comment-${commentId}`);
    if (commentElement) {
        commentElement.style.display = 'none';
        alert('Đã ẩn bình luận');
    }
}

// Báo cáo comment
function reportComment(commentId) {
    const reason = prompt('Vui lòng nhập lý do báo cáo bình luận này:');
    
    if (reason && reason.trim()) {
        // Gửi báo cáo đến server
        fetch(`${BASE_URL}/backend/api/community/comments/report.php`, {
            method: "POST",
            headers: { 
                "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8" 
            },
            body: `comment_id=${commentId}&reason=${encodeURIComponent(reason)}`
        })
        .then(res => res.json())
        .then(data => {
            if (data.success) {
                alert('✅ Đã gửi báo cáo bình luận');
            } else {
                alert('Lỗi: ' + (data.error || 'Không thể gửi báo cáo'));
            }
        })
        .catch(err => {
            console.error("Lỗi báo cáo comment:", err);
            alert("Lỗi: " + err.message);
        });
    }
}

// Đóng menu khi click ra ngoài
document.addEventListener('click', function(e) {
    if (!e.target.closest('.comment-menu-btn')) {
        document.querySelectorAll('.comment-menu-dropdown.show')
            .forEach(menu => menu.classList.remove('show'));
    }
});
(function() {
if (typeof window !== 'undefined') {
    // Export các hàm từ file này
    window.showReplyBox = showReplyBox;
    window.loadReplies = loadReplies;
    window.submitReply = submitReply;
    window.toggleCommentReaction = toggleCommentReaction;
    window.openCommentReactionPicker = openCommentReactionPicker;
    window.closeCommentReactionPicker = closeCommentReactionPicker;
    window.chooseCommentReaction = chooseCommentReaction;
    window.openCommentReactionUserModal = openCommentReactionUserModal;
    window.loadCommentReactionTab = loadCommentReactionTab;
    window.toggleFollowInPopup = toggleFollowInPopup;
    window.cleanCommentContent = cleanCommentContent;
    
    // Export các hàm menu - QUAN TRỌNG!
    window.toggleCommentMenu = toggleCommentMenu;
    window.editComment = editComment;
    window.saveCommentEdit = saveCommentEdit; // Đây là phiên bản KHÔNG ALERT
    window.cancelCommentEdit = cancelCommentEdit;
    window.deleteComment = deleteComment; // Đây là phiên bản KHÔNG ALERT (chỉ confirm)
    window.hideComment = hideComment;
    window.reportComment = reportComment;
    
    // Các hàm đã có trong community-main.js, chỉ export nếu chưa có
    if (!window.displayName) window.displayName = displayName;
    if (!window.buildAvatarURL) window.buildAvatarURL = buildAvatarURL;
    
    console.log('✅ Comment functions exported to global scope');
}
})();
/* ===== CONTENT FORMATTING UTILITIES ===== */
function formatCommentForEdit(content) {
    if (!content) return '';
    
    // Chuyển HTML về text với định dạng
    const temp = document.createElement('div');
    temp.innerHTML = content;
    
    // Chuyển <br> thành \n
    const brs = temp.querySelectorAll('br');
    brs.forEach(br => br.replaceWith('\n'));
    
    // Chuyển user-mention thành @username
    const mentions = temp.querySelectorAll('.user-mention');
    mentions.forEach(mention => {
        const username = mention.getAttribute('data-username') || 
                        mention.textContent.replace('@', '');
        mention.replaceWith(`@${username}`);
    });
    
    return temp.textContent || temp.innerText || '';
}

function formatCommentForDisplay(content) {
    if (!content) return '';
    
    // Giữ nguyên nếu đã là HTML với <br>
    if (content.includes('<br>') || content.includes('</span>')) {
        return content;
    }
    
    // Chuyển \n thành <br>
    return content.replace(/\n/g, '<br>');
}
async function hideComment(commentId, event) {
    if (event) {
        event.stopPropagation();
        event.preventDefault();
    }
    
    console.log(`🟡 Hiding comment ${commentId} for current user...`);
    
    const commentElement = document.getElementById(`comment-${commentId}`);
    if (!commentElement) return;
    
    // Đóng menu trước
    const menu = document.getElementById(`comment-menu-${commentId}`);
    if (menu) menu.classList.remove('show');
    
    // Hiệu ứng ẩn
    commentElement.style.opacity = '0.5';
    commentElement.style.transform = 'translateX(20px)';
    commentElement.style.transition = 'all 0.2s ease';
    
    try {
        const formData = new URLSearchParams();
        formData.append('comment_id', commentId);
        
        const res = await fetch(`${BASE_URL}/backend/api/community/comments/hide.php`, {
            method: "POST",
            headers: { 
                "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8" 
            },
            body: formData
        });
        
        const data = await res.json();
        console.log('🟢 Hide API response:', data);
        
        if (!data.success) {
            // Nếu ẩn thất bại, hiện lại comment
            commentElement.style.opacity = '1';
            commentElement.style.transform = 'translateX(0)';
            console.error('❌ Hide failed:', data.error);
            alert('Lỗi: ' + (data.error || 'Không thể ẩn comment'));
            return;
        }
        
        // Xóa comment khỏi DOM sau 200ms
        setTimeout(() => {
            commentElement.remove();
            console.log('✅ Comment hidden for current user');
            
            // Cập nhật số lượng comment
            updateCommentCountAfterHide(commentElement);
            
        }, 200);
        
    } catch (err) {
        commentElement.style.opacity = '1';
        commentElement.style.transform = 'translateX(0)';
        console.error("❌ Lỗi ẩn comment:", err);
        alert("Lỗi: " + err.message);
    }
}

function updateCommentCountAfterHide(commentElement) {
    // Tìm post chứa comment
    const postElement = commentElement.closest('.community-post');
    if (!postElement) return;
    
    // Tìm phần tử hiển thị số comment
    const commentCountElement = postElement.querySelector('.comment-count');
    if (!commentCountElement) return;
    
    // Giảm số lượng comment hiển thị
    const currentText = commentCountElement.textContent;
    const match = currentText.match(/\d+/);
    
    if (match) {
        const currentCount = parseInt(match[0]);
        if (currentCount > 1) {
            commentCountElement.textContent = `${currentCount - 1} bình luận`;
        } else if (currentCount === 1) {
            commentCountElement.textContent = '0 bình luận';
        }
    }
}
/* ===================================
   ADMIN REPORT & BAN SYSTEM
=================================== */

// Kiểm tra xem user có phải admin không
function isAdmin() {
    return window.CURRENT_USER_ROLE === 'Admin' || 
           (window.CURRENT_USER_DATA && window.CURRENT_USER_DATA.role === 'Admin');
}

// Hiển thị panel admin khi xem comment
function showAdminPanel(commentId) {
    if (!isAdmin()) return;
    
    const commentElement = document.getElementById(`comment-${commentId}`);
    if (!commentElement) return;
    
    // Ẩn panel admin khác nếu có
    hideAllAdminPanels();
    
    // Kiểm tra đã có panel chưa
    const existingPanel = commentElement.querySelector('.admin-panel');
    if (existingPanel) {
        existingPanel.remove();
        commentElement.classList.remove('comment-reported');
        return;
    }
    
    // Thêm badge admin
    if (!commentElement.querySelector('.admin-badge')) {
        const badge = document.createElement('div');
        badge.className = 'admin-badge';
        badge.textContent = 'ADMIN';
        commentElement.appendChild(badge);
    }
    
    // Tạo panel admin
    const panelHtml = `
        <div class="admin-panel" id="admin-panel-${commentId}">
            <h4>Xử lý báo cáo comment</h4>
            
            <div class="ban-options">
                <label>Thời gian cấm user (nếu chọn cấm):</label>
                <div class="ban-option" onclick="selectBanOption(${commentId}, 1)">
                    <input type="radio" name="ban-days-${commentId}" id="ban-1-${commentId}" value="1">
                    <label for="ban-1-${commentId}">1 ngày <span class="days-badge">1</span></label>
                </div>
                <div class="ban-option" onclick="selectBanOption(${commentId}, 3)">
                    <input type="radio" name="ban-days-${commentId}" id="ban-3-${commentId}" value="3">
                    <label for="ban-3-${commentId}">3 ngày <span class="days-badge">3</span></label>
                </div>
                <div class="ban-option" onclick="selectBanOption(${commentId}, 7)">
                    <input type="radio" name="ban-days-${commentId}" id="ban-7-${commentId}" value="7">
                    <label for="ban-7-${commentId}">7 ngày <span class="days-badge">7</span></label>
                </div>
                <div class="ban-option" onclick="selectBanOption(${commentId}, 30)">
                    <input type="radio" name="ban-days-${commentId}" id="ban-30-${commentId}" value="30">
                    <label for="ban-30-${commentId}">30 ngày <span class="days-badge">30</span></label>
                </div>
                <div class="ban-option" onclick="selectBanOption(${commentId}, 0)">
                    <input type="radio" name="ban-days-${commentId}" id="ban-permanent-${commentId}" value="0">
                    <label for="ban-permanent-${commentId}">Vĩnh viễn <span class="days-badge">∞</span></label>
                </div>
            </div>
            
            <div class="admin-actions">
                <button class="btn-admin btn-admin-delete" onclick="adminDeleteComment(${commentId})">
                    🗑️ Xóa comment
                </button>
                <button class="btn-admin btn-admin-ban" onclick="adminBanUser(${commentId})">
                    ⛔ Cấm user
                </button>
                <button class="btn-admin btn-admin-combined" onclick="adminDeleteAndBan(${commentId})">
                    🗑️⛔ Xóa + Cấm
                </button>
                <button class="btn-admin btn-admin-dismiss" onclick="adminDismissReport(${commentId})">
                    ✅ Bỏ qua
                </button>
            </div>
        </div>
    `;
    
    // Thêm panel vào comment
    commentElement.insertAdjacentHTML('beforeend', panelHtml);
    commentElement.classList.add('comment-reported');
    
    // Tự động chọn 7 ngày
    setTimeout(() => {
        selectBanOption(commentId, 7);
    }, 100);
}

// Ẩn tất cả panel admin
function hideAllAdminPanels() {
    document.querySelectorAll('.admin-panel').forEach(panel => {
        panel.remove();
    });
    document.querySelectorAll('.comment-reported').forEach(comment => {
        comment.classList.remove('comment-reported');
    });
    document.querySelectorAll('.admin-badge').forEach(badge => {
        badge.remove();
    });
}

// Chọn thời gian cấm
function selectBanOption(commentId, days) {
    const panel = document.getElementById(`admin-panel-${commentId}`);
    if (!panel) return;
    
    // Update UI
    const radio = panel.querySelector(`input[name="ban-days-${commentId}"][value="${days}"]`);
    if (radio) {
        radio.checked = true;
    }
    
    // Store selection
    window._banSelection = window._banSelection || {};
    window._banSelection[commentId] = days;
}

// Xóa comment (admin)
async function adminDeleteComment(commentId) {
    if (!confirm('Xác nhận xóa comment này?\nComment sẽ bị ẩn với tất cả người dùng.')) {
        return;
    }
    
    try {
        const res = await fetch(`${BASE_URL}/backend/api/admin/comments/process.php`, {
            method: "POST",
            headers: { 
                "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8" 
            },
            body: `comment_id=${commentId}&action=delete`
        });
        
        const data = await res.json();
        
        if (data.success) {
            alert('✅ ' + data.message);
            // Ẩn comment
            const commentElement = document.getElementById(`comment-${commentId}`);
            if (commentElement) {
                commentElement.style.display = 'none';
            }
            // Ẩn panel
            hideAllAdminPanels();
        } else {
            alert('❌ Lỗi: ' + data.error);
        }
        
    } catch (err) {
        console.error("Lỗi xóa comment:", err);
        alert("Lỗi: " + err.message);
    }
}
function renderCommentItem(c, postId) {
    console.log("🎨 Rendering comment:", c);
    
    // Kiểm tra dữ liệu đầu vào
    if (!c || typeof c !== 'object') {
        console.error("❌ Comment data không hợp lệ:", c);
        return '<div class="comment-error">Dữ liệu không hợp lệ</div>';
    }
    
    const u = c.user || {};
    const name = displayName(u);
    const username = u.Username || '';
    const userId = u.UserID || 0;
    const avatarText = name[0] ? name[0].toUpperCase() : '?';
    const avatarUrl = buildAvatarURL(u) || null;

    // 🟢 KIỂM TRA CÓ PHẢI COMMENT CỦA CHÍNH MÌNH KHÔNG
    const isOwnComment = window.CURRENT_USER_ID && parseInt(userId) === parseInt(window.CURRENT_USER_ID);
    
    // 🟢 KIỂM TRA CÓ PHẢI ADMIN KHÔNG
    const isAdmin = window.CURRENT_USER_ROLE === 'Admin';

    // 🟢 KIỂM TRA USER CÓ BỊ CẤM BÌNH LUẬN KHÔNG
    const isCommentBanned = c.is_comment_banned || false;
    const banReason = c.ban_reason || '';
    const banDuration = c.BanDuration || 0;
    const bannedAt = c.BannedAt || '';
    const bannedBy = c.banned_by_username || 'Admin';
    
    console.log("🟡 Comment ban status:", { 
        isCommentBanned, 
        banReason, 
        banDuration, 
        userId, 
        username 
    });

    // Lấy reactions
    const reactions = c.reactions || {};
    const summary = reactions.summary || {};
    const total = reactions.total || 0;
    const userReact = reactions.user || null;
    
    const ctime = c.CreatedAt ? c.CreatedAt.slice(0, 16) : "";
    const replyCount = c.ReplyCount || 0;

    // Xử lý content
    let contentHTML = c.Content || '';
    contentHTML = cleanCommentContent(contentHTML);
    
    console.log("🔍 Cleaned comment content:", contentHTML);

    // =============================================
    // 🟢 THÊM PHẦN HIỂN THỊ ẢNH CHO COMMENT
    // =============================================
    let imageHTML = '';
    if (c.ImageURL && c.HasImage) {
        const imageUrl = buildCommentImageURL(c.ImageURL);
        imageHTML = `
            <div class="comment-image-container">
                <div class="comment-image" onclick="openCommentImageModal('${imageUrl}')">
                    <img src="${imageUrl}" 
                         alt="Ảnh đính kèm"
                         loading="lazy"
                         ${c.ImageWidth ? `width="${c.ImageWidth}"` : ''}
                         ${c.ImageHeight ? `height="${c.ImageHeight}"` : ''}>
                </div>
            </div>
        `;
        console.log("🖼️ Added image to comment:", imageUrl);
    }

    const iconMap = {
        like: `${BASE_URL}/assets/images/like.png`,
        love: `${BASE_URL}/assets/images/love.png`,
        care: `${BASE_URL}/assets/images/care.png`,
        haha: `${BASE_URL}/assets/images/haha.png`,
        wow: `${BASE_URL}/assets/images/wow.png`,
        sad: `${BASE_URL}/assets/images/sad.png`,
        angry: `${BASE_URL}/assets/images/angry.png`,
    };

    // Hiển thị reaction icons
    const reactIconsHtml = total > 0 ?
        Object.entries(summary)
            .sort((a, b) => b[1] - a[1])
            .slice(0, 3)
            .map(([type]) => `
                <img class="cmt-react-icon"
                     src="${iconMap[type] || iconMap.like}"
                     onmouseenter="showCommentReactionUsersTooltip(${c.CommentID}, '${type}', event)"
                     onmouseleave="hideReactionUsersTooltip()"
                     onclick="openCommentReactionUserModal(${c.CommentID}, '${type}')">
            `).join("") : "";

    // 🟢 TẠO MENU 3 CHẤM CHO COMMENT - PHIÊN BẢN ĐƠN GIẢN
    let commentMenuHtml = '';
    
    // 1. COMMENT CỦA CHÍNH MÌNH: Chỉnh sửa + Xóa
    if (isOwnComment) {
        commentMenuHtml = `
            <div class="comment-menu">
                <span class="comment-menu-btn" onclick="toggleCommentMenu(${c.CommentID}, event)">
                    ⋮
                </span>
                <div class="comment-menu-dropdown" id="comment-menu-${c.CommentID}">
                    <button class="comment-menu-item" onclick="editComment(${c.CommentID}, event)">
                        <span class="material-icons" style="font-size:18px;">edit</span>
                        Chỉnh sửa
                    </button>
                    <div class="comment-menu-divider"></div>
                    <button class="comment-menu-item delete" onclick="deleteComment(${c.CommentID}, event)">
                        <span class="material-icons" style="font-size:18px;">delete</span>
                        Xóa
                    </button>
                </div>
            </div>
        `;
    }
    // 2. ADMIN XEM COMMENT NGƯỜI KHÁC: Xóa + Cấm bình luận
    else if (isAdmin && !isOwnComment) {
        commentMenuHtml = `
            <div class="comment-menu">
                <span class="comment-menu-btn" onclick="toggleCommentMenu(${c.CommentID}, event)">
                    ⋮
                </span>
                <div class="comment-menu-dropdown" id="comment-menu-${c.CommentID}">
                    <button class="comment-menu-item delete" onclick="adminDeleteComment(${c.CommentID}, event)">
                        <span class="material-icons" style="font-size:18px; color:#d32f2f;">delete</span>
                        <span style="color:#d32f2f; font-weight:600">Xóa comment</span>
                    </button>
                    <div class="comment-menu-divider"></div>
                    <button class="comment-menu-item ban" onclick="adminBanUserComment(${userId}, '${username}', event)">
                        <span class="material-icons" style="font-size:18px; color:#f57c00;">block</span>
                        <span style="color:#f57c00; font-weight:600">Cấm bình luận user</span>
                    </button>
                </div>
            </div>
        `;
    }
    // 3. USER THƯỜNG XEM COMMENT NGƯỜI KHÁC: Ẩn + Báo cáo
    else if (!isOwnComment) {
        commentMenuHtml = `
            <div class="comment-menu">
                <span class="comment-menu-btn" onclick="toggleCommentMenu(${c.CommentID}, event)">
                    ⋮
                </span>
                <div class="comment-menu-dropdown" id="comment-menu-${c.CommentID}">
                    <button class="comment-menu-item" onclick="hideComment(${c.CommentID}, event)">
                        <span class="material-icons" style="font-size:18px;">visibility_off</span>
                        Ẩn bình luận
                    </button>
                    <div class="comment-menu-divider"></div>
                    <button class="comment-menu-item report" onclick="reportComment(${c.CommentID}, event)">
                        <span class="material-icons" style="font-size:18px; color:#ff9800;">flag</span>
                        <span style="color:#ff9800;">Báo cáo bình luận</span>
                    </button>
                </div>
            </div>
        `;
    }

    // 🟢 THÊM BADGE CẤM VÀO TÊN USER NẾU BỊ CẤM VÀ LÀ ADMIN XEM
    let nameWithBadge = escapeHtml(name);
    
    if (isCommentBanned && isAdmin) {
        const badgeText = banDuration === 0 ? '🔴 CẤM VĨNH VIỄN' : `🔴 CẤM ${banDuration} NGÀY`;
        nameWithBadge = `
            <div style="display:flex;align-items:center;gap:6px;flex-wrap:wrap;">
                <span>${nameWithBadge}</span>
                <span class="ban-badge-admin" 
                      title="Lý do: ${escapeHtml(banReason)}\nBị cấm bởi: ${escapeHtml(bannedBy)}\nNgày cấm: ${formatDate(bannedAt)}"
                      style="background:#ff4444;color:white;padding:2px 8px;border-radius:12px;font-size:11px;font-weight:bold;cursor:help;display:inline-flex;align-items:center;gap:4px;">
                    <span style="font-size:14px;">⛔</span>
                    <span>${badgeText}</span>
                </span>
            </div>
        `;
        console.log("✅ Added ban badge for user:", username);
    }

    return `
    <div class="comment-item" 
         id="comment-${c.CommentID}" 
         data-user-id="${userId}" 
         data-username="${username}"
         data-fullname="${name}"
         data-is-banned="${isCommentBanned ? 1 : 0}"
         data-ban-reason="${escapeHtml(banReason)}"
         data-ban-duration="${banDuration}"
         data-has-image="${c.HasImage ? 1 : 0}"
         data-image-url="${c.ImageURL || ''}">
        
        <div class="comment-avatar" onclick="if(window.openUserProfile)window.openUserProfile('${username}')">
            ${avatarUrl ? `
                <img class="comment-avatar-img"
                     src="${avatarUrl}"
                     onerror="this.style.display='none'; this.nextElementSibling.style.display='flex';">` : ''}
            <div class="avatar-circle" style="${avatarUrl ? "display:none;" : ""}">
                ${avatarText}
            </div>
        </div>

        <div class="comment-body">
            <div class="comment-bubble">
                <div class="comment-name" onclick="if(window.openUserProfile)window.openUserProfile('${username}')">
                    ${nameWithBadge} <!-- ĐÃ THÊM BADGE VÀO ĐÂY -->
                </div>
                <div class="comment-text">${contentHTML}</div>
                
                <!-- 🟢 THÊM PHẦN HIỂN THỊ ẢNH CHO COMMENT -->
                ${imageHTML}
            </div>
            
            ${commentMenuHtml}

            <div class="comment-footer">
                <div class="comment-meta">
                    <span class="comment-time">${escapeHtml(ctime)}</span>

                    <div class="cmt-like-wrap">
                        <span class="cmt-action cmt-action-like ${userReact ? 'active' : ''}"
                              style="${userReact ? `color:${reactColorMap[userReact] || '#2078f4'}` : ''}"
                              onmouseenter="openCommentReactionPicker(${c.CommentID}, event)"
                              onclick="toggleCommentReaction(${c.CommentID}, 'like')">
                            ${userReact ? (reactTextMap[userReact] || 'Thích') : "Thích"}
                        </span>

                        <div class="cmt-react-picker"
                             id="cmt-react-picker-${c.CommentID}"
                             onmouseleave="closeCommentReactionPicker(${c.CommentID})">
                             ${['like','love','care','haha','wow','sad','angry'].map(type => `
                                <button class="cmt-react-emoji"
                                        onclick="event.stopPropagation(); chooseCommentReaction(${c.CommentID}, '${type}')">
                                    <img src="${BASE_URL}/assets/images/${type}.png">
                                </button>
                             `).join("")}
                        </div>
                    </div>

                    <span class="cmt-action"
                          onclick="if(window.showReplyBox)window.showReplyBox(${c.CommentID}, ${postId})">
                        Trả lời
                    </span>
                </div>

                <div class="comment-react-right" id="cmt-react-${c.CommentID}">
                    ${reactIconsHtml}
                    ${total > 0 ? `<span class="react-total">${total}</span>` : ""}
                </div>
            </div>

            ${replyCount > 0 ? `
                <div class="view-replies" onclick="if(window.loadReplies)window.loadReplies(${c.CommentID})">
                    Xem ${replyCount} phản hồi
                </div>
            ` : ""}

            <div class="reply-list"></div>

            <div class="reply-box" id="reply-box-${c.CommentID}" style="display:none; margin-left:45px;">
                <div class="reply-input" id="reply-input-${c.CommentID}" contenteditable="true"></div>
                <button class="reply-send-btn" onclick="handleReplySend(${c.PostID}, ${c.CommentID})">
                    <span class="material-icons">send</span>
                </button>
            </div>
        </div>
    </div>`;
}
// Cấm user (admin)
async function adminBanUser(commentId) {
    const panel = document.getElementById(`admin-panel-${commentId}`);
    if (!panel) return;
    
    const selectedBan = panel.querySelector(`input[name="ban-days-${commentId}"]:checked`);
    if (!selectedBan) {
        alert('Vui lòng chọn thời gian cấm');
        return;
    }
    
    const banDays = parseInt(selectedBan.value);
    const banText = banDays === 0 ? 'VĨNH VIỄN' : `${banDays} ngày`;
    
    if (!confirm(`Xác nhận CẤM USER ${banText}?\nUser sẽ không thể comment trong thời gian bị cấm.`)) {
        return;
    }
    
    try {
        const formData = new URLSearchParams();
        formData.append('comment_id', commentId);
        formData.append('action', 'ban');
        formData.append('ban_days', banDays);
        
        const res = await fetch(`${BASE_URL}/backend/api/admin/comments/process.php`, {
            method: "POST",
            headers: { 
                "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8" 
            },
            body: formData
        });
        
        const data = await res.json();
        
        if (data.success) {
            alert('✅ ' + data.message);
            hideAllAdminPanels();
        } else {
            alert('❌ Lỗi: ' + data.error);
        }
        
    } catch (err) {
        console.error("Lỗi cấm user:", err);
        alert("Lỗi: " + err.message);
    }
}

// Xóa và cấm (admin)
async function adminDeleteAndBan(commentId) {
    const panel = document.getElementById(`admin-panel-${commentId}`);
    if (!panel) return;
    
    const selectedBan = panel.querySelector(`input[name="ban-days-${commentId}"]:checked`);
    if (!selectedBan) {
        alert('Vui lòng chọn thời gian cấm');
        return;
    }
    
    const banDays = parseInt(selectedBan.value);
    const banText = banDays === 0 ? 'VĨNH VIỄN' : `${banDays} ngày`;
    
    if (!confirm(`Xác nhận XÓA COMMENT và CẤM USER ${banText}?\nHành động này không thể hoàn tác.`)) {
        return;
    }
    
    try {
        const formData = new URLSearchParams();
        formData.append('comment_id', commentId);
        formData.append('action', 'delete_and_ban');
        formData.append('ban_days', banDays);
        
        const res = await fetch(`${BASE_URL}/backend/api/admin/comments/process.php`, {
            method: "POST",
            headers: { 
                "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8" 
            },
            body: formData
        });
        
        const data = await res.json();
        
        if (data.success) {
            alert('✅ ' + data.message);
            // Ẩn comment
            const commentElement = document.getElementById(`comment-${commentId}`);
            if (commentElement) {
                commentElement.style.display = 'none';
            }
            // Ẩn panel
            hideAllAdminPanels();
        } else {
            alert('❌ Lỗi: ' + data.error);
        }
        
    } catch (err) {
        console.error("Lỗi xử lý:", err);
        alert("Lỗi: " + err.message);
    }
}

// Bỏ qua báo cáo (admin)
async function adminDismissReport(commentId) {
    if (!confirm('Bỏ qua báo cáo này?\nComment sẽ vẫn hiển thị bình thường.')) {
        return;
    }
    
    try {
        const res = await fetch(`${BASE_URL}/backend/api/admin/comments/process.php`, {
            method: "POST",
            headers: { 
                "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8" 
            },
            body: `comment_id=${commentId}&action=dismiss`
        });
        
        const data = await res.json();
        
        if (data.success) {
            alert('✅ ' + data.message);
            hideAllAdminPanels();
        } else {
            alert('❌ Lỗi: ' + data.error);
        }
        
    } catch (err) {
        console.error("Lỗi bỏ qua báo cáo:", err);
        alert("Lỗi: " + err.message);
    }
}

// Cập nhật hàm reportComment để hiển thị modal đẹp hơn
async function reportComment(commentId, event) {
    if (event) {
        event.stopPropagation();
        event.preventDefault();
    }
    
    // Tạo modal báo cáo
    const modalHtml = `
        <div class="report-modal-overlay" id="report-modal-${commentId}">
            <div class="report-modal">
                <div class="report-modal-header">
                    <h3>📝 Báo cáo bình luận</h3>
                    <button class="close-modal" onclick="closeReportModal(${commentId})">×</button>
                </div>
                <div class="report-modal-body">
                    <p><strong>Chọn lý do báo cáo:</strong></p>
                    <div class="report-types">
                        <label class="report-type">
                            <input type="radio" name="report-type-${commentId}" value="spam" checked>
                            <span>Spam hoặc quảng cáo</span>
                        </label>
                        <label class="report-type">
                            <input type="radio" name="report-type-${commentId}" value="abuse">
                            <span>Nội dung xúc phạm, bạo lực</span>
                        </label>
                        <label class="report-type">
                            <input type="radio" name="report-type-${commentId}" value="inappropriate">
                            <span>Nội dung không phù hợp</span>
                        </label>
                        <label class="report-type">
                            <input type="radio" name="report-type-${commentId}" value="other">
                            <span>Khác</span>
                        </label>
                    </div>
                    
                    <textarea 
                        class="report-reason" 
                        id="report-reason-${commentId}" 
                        placeholder="Mô tả chi tiết lý do báo cáo... (tối thiểu 10 ký tự)"
                        rows="4"></textarea>
                    
                    <div class="report-tips">
                        <small>💡 Báo cáo sẽ được gửi đến quản trị viên để xem xét.</small>
                    </div>
                </div>
                <div class="report-modal-footer">
                    <button class="btn btn-secondary" onclick="closeReportModal(${commentId})">
                        Hủy
                    </button>
                    <button class="btn btn-primary" onclick="submitReport(${commentId})">
                        Gửi báo cáo
                    </button>
                </div>
            </div>
        </div>
    `;
    
    // Thêm modal vào body
    const existingModal = document.getElementById(`report-modal-${commentId}`);
    if (existingModal) existingModal.remove();
    
    document.body.insertAdjacentHTML('beforeend', modalHtml);
    document.body.style.overflow = 'hidden';
}

function closeReportModal(commentId) {
    const modal = document.getElementById(`report-modal-${commentId}`);
    if (modal) modal.remove();
    document.body.style.overflow = '';
}

async function submitReport(commentId) {
    const reasonInput = document.getElementById(`report-reason-${commentId}`);
    const reason = reasonInput.value.trim();
    
    if (reason.length < 10) {
        alert('Vui lòng mô tả lý do báo cáo chi tiết hơn (ít nhất 10 ký tự)');
        reasonInput.focus();
        return;
    }
    
    // Lấy loại báo cáo
    const typeInputs = document.querySelectorAll(`input[name="report-type-${commentId}"]:checked`);
    const reportType = typeInputs.length > 0 ? typeInputs[0].value : 'other';
    
    try {
        const formData = new URLSearchParams();
        formData.append('comment_id', commentId);
        formData.append('reason', reason);
        formData.append('type', reportType);
        
        const res = await fetch(`${BASE_URL}/backend/api/community/comments/report.php`, {
            method: "POST",
            headers: { 
                "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8" 
            },
            body: formData
        });
        
        const data = await res.json();
        
        if (data.success) {
            alert('✅ ' + data.message);
            closeReportModal(commentId);
        } else {
            alert('❌ Lỗi: ' + data.error);
        }
        
    } catch (err) {
        console.error("Lỗi gửi báo cáo:", err);
        alert("Lỗi: " + err.message);
    }
}

// Thêm CSS cho modal báo cáo
const reportModalCSS = `
.report-modal-overlay {
    position: fixed;
    top: 0;
    left: 0;
    width: 100%;
    height: 100%;
    background: rgba(0,0,0,0.5);
    display: flex;
    align-items: center;
    justify-content: center;
    z-index: 999999;
}

.report-modal {
    background: white;
    border-radius: 12px;
    width: 90%;
    max-width: 500px;
    max-height: 90vh;
    overflow: hidden;
    box-shadow: 0 10px 40px rgba(0,0,0,0.2);
}

.report-modal-header {
    padding: 20px;
    border-bottom: 1px solid #e4e6eb;
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.report-modal-header h3 {
    margin: 0;
    font-size: 18px;
    color: #1c1e21;
}

.close-modal {
    background: none;
    border: none;
    font-size: 24px;
    cursor: pointer;
    color: #65676b;
    padding: 4px 8px;
    border-radius: 50%;
}

.close-modal:hover {
    background: #f0f2f5;
}

.report-modal-body {
    padding: 20px;
}

.report-types {
    display: flex;
    flex-direction: column;
    gap: 10px;
    margin-bottom: 20px;
}

.report-type {
    display: flex;
    align-items: center;
    padding: 10px;
    border-radius: 8px;
    cursor: pointer;
    transition: background 0.2s;
}

.report-type:hover {
    background: #f0f2f5;
}

.report-type input {
    margin-right: 10px;
    cursor: pointer;
}

.report-type span {
    font-size: 14px;
    color: #1c1e21;
}

.report-reason {
    width: 100%;
    padding: 12px;
    border: 1px solid #ddd;
    border-radius: 8px;
    font-family: inherit;
    font-size: 14px;
    resize: vertical;
    min-height: 100px;
    box-sizing: border-box;
    margin-bottom: 10px;
}

.report-reason:focus {
    outline: none;
    border-color: #1877f2;
    box-shadow: 0 0 0 2px rgba(24, 119, 242, 0.1);
}

.report-tips {
    color: #65676b;
    font-size: 12px;
    margin-top: 5px;
}

.report-modal-footer {
    padding: 20px;
    border-top: 1px solid #e4e6eb;
    display: flex;
    justify-content: flex-end;
    gap: 10px;
}

.report-modal-footer .btn {
    padding: 10px 20px;
    border-radius: 6px;
    border: none;
    cursor: pointer;
    font-size: 14px;
    font-weight: 500;
}

.btn-secondary {
    background: #e4e6eb;
    color: #050505;
}

.btn-primary {
    background: #1877f2;
    color: white;
}

.btn-primary:hover {
    background: #166fe5;
}
`;

// Thêm CSS vào head
if (!document.getElementById('report-modal-css')) {
    const style = document.createElement('style');
    style.id = 'report-modal-css';
    style.textContent = reportModalCSS;
    document.head.appendChild(style);
}

// Kiểm tra user bị cấm khi comment
async function checkUserBanBeforeComment() {
    try {
        const res = await fetch(`${BASE_URL}/backend/api/community/user/check_ban.php`);
        const data = await res.json();
        
        if (data.success && data.is_banned) {
            const banInfo = data.ban_info;
            const remaining = banInfo.remaining_days > 0 ? 
                `Còn ${banInfo.remaining_days} ngày` : 
                'Vĩnh viễn';
            
            alert(`⛔ Tài khoản của bạn đã bị tạm ngưng bình luận.\n\n` +
                  `Lý do: ${banInfo.reason}\n` +
                  `Thời hạn: ${remaining}\n` +
                  `Người cấm: ${banInfo.banned_by || 'Quản trị viên'}\n\n` +
                  `Liên hệ quản trị viên nếu cần hỗ trợ.`);
            
            return false; // Không cho comment
        }
        
        return true; // Cho phép comment
        
    } catch (err) {
        console.error('Lỗi kiểm tra ban:', err);
        return true; // Cho phép comment nếu có lỗi
    }
}

// Cập nhật hàm submitComment để kiểm tra ban
async function submitCommentWithBanCheck(e, postId) {
    // Kiểm tra ban trước
    const canComment = await checkUserBanBeforeComment();
    if (!canComment) {
        e.preventDefault();
        return;
    }
    
    // Gọi hàm submitComment gốc
    submitComment(e, postId);
}
async function submitCommentWithImage(e, postId) {
    e.preventDefault();
    
    const form = e.target;
    const input = form.querySelector('input[name="comment"]');
    const fileInput = document.getElementById(`comment-image-input-${postId}`);
    
    if (!input) return;
    
    const content = input.value.trim();
    
    // 🟢 KIỂM TRA: CÓ NỘI DUNG HOẶC CÓ ẢNH
    const hasContent = content !== "";
    const hasImage = fileInput && fileInput.files && fileInput.files.length > 0;
    
    if (!hasContent && !hasImage) {
        alert('Vui lòng nhập nội dung hoặc chọn ảnh');
        return;
    }
    
    // Tạo FormData để gửi ảnh
    const formData = new FormData();
    formData.append('post_id', postId);
    formData.append('content', content);
    
    // Thêm ảnh nếu có
    if (hasImage) {
        formData.append('image', fileInput.files[0]);
    }
    
    // Hiển thị loading
    const sendBtn = form.querySelector('.comment-send-btn');
    const originalHTML = sendBtn ? sendBtn.innerHTML : '';
    if (sendBtn) {
        sendBtn.innerHTML = '<span class="material-icons" style="animation: spin 1s linear infinite;">refresh</span>';
        sendBtn.disabled = true;
    }
    
    try {
        // 🟢 SỬ DỤNG CÙNG FILE create.php
        const res = await fetch(`${BASE_URL}/backend/api/community/comments/create.php`, {
            method: "POST",
            body: formData // KHÔNG cần headers với FormData
        });
        
        const data = await res.json();
        
        if (!data.success) {
            throw new Error(data.error || "Không thể gửi bình luận");
        }
        
        // Reset form
        input.value = '';
        
        // Xóa preview ảnh
        removeCommentImagePreview(postId);
        
        // Reset file input
        if (fileInput) {
            fileInput.value = '';
        }
        
        // 🟢 THÊM COMMENT MỚI VÀO DANH SÁCH
        addNewCommentToList(postId, data.comment);
        
        // Cập nhật số lượng comment
        updateCommentCount(postId, 1);
        
        console.log("✅ Comment đã được gửi thành công", data.comment);
        
    } catch (err) {
        console.error("Lỗi gửi comment:", err);
        alert("Lỗi: " + err.message);
    } finally {
        // Khôi phục nút gửi
        if (sendBtn) {
            sendBtn.innerHTML = originalHTML || '<span class="material-icons">send</span>';
            sendBtn.disabled = false;
        }
    }
}
function addNewCommentToList(postId, commentData) {
    const commentList = document.getElementById(`comment-list-${postId}`);
    if (!commentList) return;
    
    // Tạo HTML cho comment mới
    const commentHtml = renderCommentItem(commentData, postId);
    
    // Thêm vào đầu danh sách
    commentList.insertAdjacentHTML('afterbegin', commentHtml);
}
function removeCommentImagePreview(postId) {
    const previewContainer = document.getElementById(`comment-preview-${postId}`);
    const fileInput = document.getElementById(`comment-image-input-${postId}`);
    
    if (previewContainer) {
        previewContainer.innerHTML = '';
        previewContainer.style.display = 'none';
    }
    
    if (fileInput) {
        fileInput.value = '';
    }
    
    // Vô hiệu hóa nút gửi nếu không có nội dung
    const input = document.querySelector(`#comments-${postId} input[name="comment"]`);
    const sendBtn = document.querySelector(`#comments-${postId} .comment-send-btn`);
    
    if (sendBtn && (!input || input.value.trim() === '')) {
        sendBtn.classList.remove('active');
    }
}

// =============================================
// 🟢 HÀM MỞ MODAL XEM ẢNH COMMENT
// =============================================
function openCommentImageModal(imageUrl) {
    // Xóa modal cũ nếu có
    const oldModal = document.getElementById('comment-image-modal');
    if (oldModal) oldModal.remove();
    
    // Tạo modal mới
    const modal = document.createElement('div');
    modal.id = 'comment-image-modal';
    modal.className = 'comment-image-modal';
    modal.innerHTML = `
        <div class="comment-image-overlay" onclick="closeCommentImageModal()"></div>
        <div class="comment-image-container">
            <button class="comment-image-close" onclick="closeCommentImageModal()">×</button>
            <img src="${imageUrl}" alt="Ảnh bình luận" class="comment-full-image">
        </div>
    `;
    
    document.body.appendChild(modal);
    document.body.style.overflow = 'hidden';
}

function closeCommentImageModal() {
    const modal = document.getElementById('comment-image-modal');
    if (modal) {
        modal.remove();
        document.body.style.overflow = '';
    }
}
/* =======================
   ADMIN: CẤM BÌNH LUẬN USER - VỚI BANNER NOTIFICATION
======================= */
async function adminBanUserComment(userId, username, event) {
    if (event) {
        event.stopPropagation();
        event.preventDefault();
    }
    
    // Ẩn menu comment trước
    const menu = document.getElementById(`comment-menu-${userId}`);
    if (menu) menu.classList.remove('show');
    
    // Tạo modal banner cho admin nhập thông tin
    const modalHtml = `
        <div class="admin-ban-modal-overlay" id="ban-modal-${userId}">
            <div class="admin-ban-modal">
                <div class="admin-ban-header">
                    <div class="admin-ban-icon">
                        <span class="material-icons">block</span>
                    </div>
                    <h3>CẤM BÌNH LUẬN USER</h3>
                    <button class="admin-ban-close" onclick="closeBanModal(${userId})">×</button>
                </div>
                
                <div class="admin-ban-body">
                    <div class="ban-user-info">
                        <div class="ban-user-avatar">
                            <div class="avatar-circle">${username.charAt(0).toUpperCase()}</div>
                        </div>
                        <div class="ban-user-details">
                            <h4>${username}</h4>
                            <span>User ID: ${userId}</span>
                        </div>
                    </div>
                    
                    <div class="ban-form">
                        <div class="form-group">
                            <label for="ban-reason-${userId}">
                                <span class="material-icons">report</span>
                                Lý do cấm
                            </label>
                            <textarea 
                                id="ban-reason-${userId}" 
                                class="ban-reason-input" 
                                placeholder="Nhập lý do cấm bình luận..."
                                rows="3"
                            >Vi phạm chính sách bình luận</textarea>
                        </div>
                        
                        <div class="form-group">
                            <label for="ban-duration-${userId}">
                                <span class="material-icons">schedule</span>
                                Thời gian cấm
                            </label>
                            <div class="duration-options">
                                <button class="duration-btn" data-user-id="${userId}" data-days="1" onclick="selectDuration(${userId}, 1)">1 ngày</button>
                                <button class="duration-btn active" data-user-id="${userId}" data-days="7" onclick="selectDuration(${userId}, 7)">7 ngày</button>
                                <button class="duration-btn" data-user-id="${userId}" data-days="30" onclick="selectDuration(${userId}, 30)">30 ngày</button>
                                <button class="duration-btn permanent" data-user-id="${userId}" data-days="0" onclick="selectDuration(${userId}, 0)">Vĩnh viễn</button>
                            </div>
                            <input type="hidden" id="ban-duration-${userId}" value="7">
                        </div>
                        
                        <div class="ban-warning">
                            <span class="material-icons">warning</span>
                            <span>User sẽ không thể bình luận trong thời gian bị cấm.</span>
                        </div>
                    </div>
                </div>
                
                <div class="admin-ban-footer">
                    <button class="ban-btn cancel" onclick="closeBanModal(${userId})">
                        Hủy
                    </button>
                    <button class="ban-btn confirm" onclick="submitBanComment(${userId}, '${username}')">
                        <span class="material-icons">check_circle</span>
                        Xác nhận cấm
                    </button>
                </div>
            </div>
        </div>
    `;
    
    // Xóa modal cũ nếu có
    const oldModal = document.getElementById(`ban-modal-${userId}`);
    if (oldModal) oldModal.remove();
    
    // Thêm modal vào body
    document.body.insertAdjacentHTML('beforeend', modalHtml);
    document.body.style.overflow = 'hidden';
    
    // Focus vào textarea
    setTimeout(() => {
        const textarea = document.getElementById(`ban-reason-${userId}`);
        if (textarea) {
            textarea.focus();
            textarea.select();
        }
    }, 100);
}

// Hàm chọn thời gian
function selectDuration(userId, days) {
    // Sử dụng data attribute thay vì class với số
    const buttons = document.querySelectorAll(`.duration-btn[data-user-id="${userId}"]`);
    buttons.forEach(btn => btn.classList.remove('active'));
    
    const selectedBtn = document.querySelector(`.duration-btn[data-user-id="${userId}"][data-days="${days}"]`);
    if (selectedBtn) {
        selectedBtn.classList.add('active');
    }
    
    document.getElementById(`ban-duration-${userId}`).value = days;
}

// Hàm đóng modal
function closeBanModal(userId) {
    const modal = document.getElementById(`ban-modal-${userId}`);
    if (modal) {
        modal.classList.add('fade-out');
        setTimeout(() => {
            modal.remove();
            document.body.style.overflow = '';
        }, 300);
    }
}

async function submitBanComment(userId, username) {
    console.log('🟡 Starting ban process for user:', userId, username);
    
    const reasonInput = document.getElementById(`ban-reason-${userId}`);
    const durationInput = document.getElementById(`ban-duration-${userId}`);
    
    if (!reasonInput || !durationInput) {
        console.error('❌ Form elements not found');
        showBanResult('error', 'Lỗi form không hợp lệ');
        return;
    }
    
    const reason = reasonInput.value.trim();
    const duration = parseInt(durationInput.value) || 7;
    
    console.log('🟡 Ban parameters:', { reason, duration });
    
    if (!reason) {
        showBanResult('error', 'Vui lòng nhập lý do cấm');
        reasonInput.focus();
        return;
    }
    
    // Disable button và hiển thị loading
    const confirmBtn = document.querySelector(`#ban-modal-${userId} .ban-btn.confirm`);
    if (confirmBtn) {
        confirmBtn.disabled = true;
        confirmBtn.innerHTML = '<span class="material-icons">hourglass_empty</span> Đang xử lý...';
    }
    
    try {
        const formData = new URLSearchParams();
        formData.append('user_id', userId);
        formData.append('username', username);
        formData.append('reason', reason);
        formData.append('duration', duration);
        
        console.log('🟡 Sending ban request:', {
            url: `${BASE_URL}/backend/api/community/admin/ban_comment.php`,
            data: Object.fromEntries(formData)
        });
        
        const res = await fetch(`${BASE_URL}/backend/api/community/admin/ban_comment.php`, {
            method: "POST",
            headers: { 
                "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8" 
            },
            body: formData
        });
        
        console.log('🟡 Response status:', res.status, res.statusText);
        
        // Đọc response text trước
        const responseText = await res.text();
        console.log('🟡 Raw response:', responseText);
        
        let data;
        try {
            data = JSON.parse(responseText);
        } catch (parseError) {
            console.error('❌ JSON parse error:', parseError, responseText);
            throw new Error(`Server trả về dữ liệu không hợp lệ: ${responseText.substring(0, 200)}`);
        }
        
        console.log('🟢 Parsed response:', data);
        
        // Đóng modal sau khi thành công
        setTimeout(() => closeBanModal(userId), 100);
        
        if (data.success) {
            // Hiển thị banner kết quả
            showBanResult('success', data.message || `Đã cấm bình luận ${username} thành công`);
            
            // Cập nhật UI - thêm badge vào các comment của user này
            updateUserBanUI(userId, username, duration, reason);
            
        } else {
            console.error('❌ API returned error:', data);
            showBanResult('error', data.error || 'Không thể cấm user');
        }
        
    } catch (err) {
        console.error("❌ Lỗi cấm bình luận:", err);
        
        // Đóng modal
        closeBanModal(userId);
        
        // Hiển thị lỗi cụ thể
        let errorMessage = 'Lỗi kết nối đến server';
        if (err.message.includes('JSON')) {
            errorMessage = 'Server trả về dữ liệu không hợp lệ';
        } else if (err.message.includes('HTTP')) {
            errorMessage = `Lỗi server (${err.message})`;
        }
        
        showBanResult('error', errorMessage + '. Vui lòng kiểm tra console để biết chi tiết.');
    } finally {
        // Re-enable button
        if (confirmBtn) {
            confirmBtn.disabled = false;
            confirmBtn.innerHTML = '<span class="material-icons">check_circle</span> Xác nhận cấm';
        }
    }
}

// Hiển thị kết quả bằng banner đẹp
function showBanResult(type, message) {
    // Xóa banner cũ
    const oldBanner = document.getElementById('ban-result-banner');
    if (oldBanner) oldBanner.remove();
    
    const icons = {
        success: 'check_circle',
        error: 'error',
        warning: 'warning'
    };
    
    const colors = {
        success: '#4caf50',
        error: '#f44336',
        warning: '#ff9800'
    };
    
    const banner = document.createElement('div');
    banner.id = 'ban-result-banner';
    banner.className = `ban-result-banner ${type}`;
    banner.innerHTML = `
        <div class="ban-result-content">
            <span class="material-icons">${icons[type] || 'info'}</span>
            <span>${message}</span>
        </div>
        <button class="ban-result-close" onclick="this.parentElement.remove()">×</button>
    `;
    
    document.body.appendChild(banner);
    
    // Tự động ẩn sau 5 giây
    setTimeout(() => {
        if (banner.parentNode) {
            banner.classList.add('fade-out');
            setTimeout(() => banner.remove(), 300);
        }
    }, 5000);
}

// Cập nhật UI khi user bị cấm
function updateUserBanUI(userId, username, duration, reason) {
    // Tìm tất cả comment của user này
    const commentElements = document.querySelectorAll(`[data-user-id="${userId}"]`);
    
    commentElements.forEach(comment => {
        const nameElement = comment.querySelector('.comment-name');
        if (nameElement && !nameElement.querySelector('.ban-badge')) {
            const badge = document.createElement('span');
            badge.className = 'ban-badge';
            badge.title = `Đã cấm bình luận: ${reason}`;
            badge.innerHTML = `<span class="material-icons" style="font-size:14px;vertical-align:middle;">block</span> Cấm ${duration === 0 ? 'vĩnh viễn' : duration + ' ngày'}`;
            nameElement.appendChild(badge);
        }
        
        // Vô hiệu hóa nút trả lời nếu có
        const replyBtn = comment.querySelector('.cmt-action[onclick*="showReplyBox"]');
        if (replyBtn) {
            replyBtn.style.opacity = '0.5';
            replyBtn.style.cursor = 'not-allowed';
            replyBtn.title = 'User đã bị cấm bình luận';
            
            // Xóa onclick để không thể click
            replyBtn.removeAttribute('onclick');
            replyBtn.onclick = function(e) {
                e.preventDefault();
                e.stopPropagation();
                return false;
            };
        }
    });
    
    // Hiển thị toast notification nhỏ
    showMiniNotification(`${username} đã bị cấm bình luận`, 'admin');
}
function formatDate(dateString) {
    if (!dateString) return '';
    const date = new Date(dateString);
    const day = String(date.getDate()).padStart(2, '0');
    const month = String(date.getMonth() + 1).padStart(2, '0');
    const year = date.getFullYear();
    const hours = String(date.getHours()).padStart(2, '0');
    const minutes = String(date.getMinutes()).padStart(2, '0');
    return `${day}/${month}/${year} ${hours}:${minutes}`;
}
// Hiển thị notification nhỏ
function showMiniNotification(message, type = 'info') {
    const notification = document.createElement('div');
    notification.className = `mini-notification ${type}`;
    notification.innerHTML = `
        <span class="material-icons">${type === 'admin' ? 'admin_panel_settings' : 'info'}</span>
        <span>${message}</span>
    `;
    
    document.body.appendChild(notification);
    
    setTimeout(() => {
        notification.classList.add('slide-out');
        setTimeout(() => notification.remove(), 300);
    }, 3000);
}

// Export functions to global scope
if (typeof window !== 'undefined') {
    window.adminBanUserComment = adminBanUserComment;
    window.closeBanModal = closeBanModal;
    window.selectDuration = selectDuration;
    window.submitBanComment = submitBanComment;
}

// Export functions to global scope
if (typeof window !== 'undefined') {
    window.adminBanUserComment = adminBanUserComment;
}
// Export functions to global scope
if (typeof window !== 'undefined') {
    window.showAdminPanel = showAdminPanel;
    window.hideAllAdminPanels = hideAllAdminPanels;
    window.adminDeleteComment = adminDeleteComment;
    window.adminBanUser = adminBanUser;
    window.adminDeleteAndBan = adminDeleteAndBan;
    window.adminDismissReport = adminDismissReport;
    window.selectBanOption = selectBanOption;
    window.reportComment = reportComment;
    window.closeReportModal = closeReportModal;
    window.submitReport = submitReport;
    window.checkUserBanBeforeComment = checkUserBanBeforeComment;
    window.submitCommentWithBanCheck = submitCommentWithBanCheck;
    
    console.log('✅ Admin comment system loaded');
}