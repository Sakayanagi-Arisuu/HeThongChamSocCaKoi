// community-post-edit.js
// ========= PHẦN CHỈNH SỬA BÀI VIẾT, ĐỐI TƯỢNG XEM, XÓA BÀI VIẾT =========

// Biến toàn cục
window._editRemovedMedia = [];
window._editNewFiles = [];
window._editOldMedia = [];
window._editSelectedPrivacy = "public";
// Import hàm từ community-main.js nếu có
if (typeof getSafeAvatarURL === 'undefined' && typeof window !== 'undefined') {
    window.getSafeAvatarURL = function(avatarPath) {
        const BASE = window.BASE_URL || '/HeThongChamSocCaKoi';
        
        if (!avatarPath || avatarPath.trim() === '' || 
            avatarPath === "undefined" || avatarPath === "null") {
            return `${BASE}/assets/images/default-avatar.png`;
        }
        
        // Nếu đã là URL đầy đủ
        if (avatarPath.startsWith('http://') || avatarPath.startsWith('https://')) {
            return avatarPath;
        }
        
        // Nếu bắt đầu bằng / (absolute path)
        if (avatarPath.startsWith('/')) {
            return avatarPath;
        }
        
        // Nếu có chứa uploads/avatars/
        if (avatarPath.includes('uploads/avatars/')) {
            return `${BASE}/${avatarPath}`;
        }
        
        // Mặc định: thư mục uploads/avatars/
        return `${BASE}/uploads/avatars/${avatarPath}`;
    };
}
/* ========= CHỈNH SỬA BÀI VIẾT ========= */
async function editPost(postId, isDetailPage = false) {
    const old = document.getElementById("edit-modal");
    if (old) old.remove();

    const postEl = document.querySelector(`[data-post-id="${postId}"]`);
    if (!postEl) return;

    // Lấy thông tin hiện tại
    let caption = "";
    let privacy = "public";
    
    // Bài bình thường
    const normalContent = postEl.querySelector(".post-content");
    if (normalContent) {
        caption = normalContent.innerText.trim();
    }
    
    // Bài chia sẻ
    const sharedCaption = postEl.querySelector(".shared-caption");
    if (sharedCaption) {
        caption = sharedCaption.innerText.trim();
    }
    
    // Lấy privacy từ API
    try {
        const res = await fetch(`${BASE_URL}/backend/api/community/posts/get.php?id=${postId}`);
        const data = await res.json();
        if (data && data.post && data.post.Privacy) {
            privacy = data.post.Privacy;
        }
    } catch (err) {
        console.error("Lỗi lấy privacy:", err);
    }

    // 🟢 FIX: Xử lý avatar ĐÚNG CÁCH - Lấy từ bài viết như post-detail.js
    let username = window.CURRENT_USERNAME || "Bạn";
    let avatar = "";

    // PHƯƠNG ÁN TỐT NHẤT: Lấy avatar từ post element hiện tại (giống post-detail.js)
    console.log("🔍 Tìm avatar cho edit modal...");
    
    // 1. Tìm avatar trong post hiện tại
    const avatarImg = postEl.querySelector('.post-avatar-img');
    const avatarCircle = postEl.querySelector('.avatar-circle');
    
    if (avatarImg && avatarImg.src) {
        // Nếu có ảnh avatar
        avatar = avatarImg.src;
        console.log("✅ Lấy avatar từ post-avatar-img:", avatar);
    } else if (postEl.querySelector('.post-avatar')) {
        // Nếu có div avatar, lấy từ background-image hoặc text
        const avatarDiv = postEl.querySelector('.post-avatar');
        if (avatarDiv.style.backgroundImage) {
            const bg = avatarDiv.style.backgroundImage;
            avatar = bg.replace(/url\(['"]?(.*?)['"]?\)/, '$1');
            console.log("✅ Lấy avatar từ background-image:", avatar);
        }
    }
    
    // 2. Nếu vẫn không có, dùng CURRENT_USER_AVATAR với xử lý đúng
    if (!avatar || avatar === "" || avatar === "undefined") {
        const avatarPath = window.CURRENT_USER_AVATAR || "";
        console.log("🟡 Dùng CURRENT_USER_AVATAR:", avatarPath);
        
        if (avatarPath && avatarPath.trim() !== '' && avatarPath !== "undefined" && avatarPath !== "null") {
            // Xử lý đường dẫn giống như post-detail.js
            if (avatarPath.startsWith('http://') || avatarPath.startsWith('https://')) {
                avatar = avatarPath;
            } else if (avatarPath.startsWith('/')) {
                // Absolute path - thêm origin
                avatar = window.location.origin + avatarPath;
            } else if (avatarPath.includes('uploads/avatars/')) {
                // Có chứa đường dẫn uploads
                if (!avatarPath.includes(BASE_URL)) {
                    avatar = `${BASE_URL}/${avatarPath}`;
                } else {
                    avatar = avatarPath;
                }
            } else if (!avatarPath.includes('/') && !avatarPath.includes('\\')) {
                // Chỉ là tên file
                avatar = `${BASE_URL}/uploads/avatars/${avatarPath}`;
            } else {
                avatar = avatarPath;
            }
        }
    }
    
    // 3. Fallback: Tạo avatar từ chữ cái đầu của username
    if (!avatar || avatar === "" || avatar === "undefined") {
        const initial = username.charAt(0).toUpperCase();
        const colors = ['0084ff', '44bec7', 'ffc300', 'fa3c4c', 'd696bb'];
        const colorIndex = username.length % colors.length;
        avatar = `https://ui-avatars.com/api/?name=${encodeURIComponent(initial)}&background=${colors[colorIndex]}&color=fff&size=100&bold=true`;
        console.log("🟡 Tạo avatar từ chữ:", initial);
    }

    // 🟢 THÊM: Xử lý avatar lỗi với onerror
    const avatarFallback = `https://ui-avatars.com/api/?name=${encodeURIComponent(username.charAt(0))}&background=0084ff&color=fff&size=100`;
    const avatarWithFallback = `onerror="this.onerror=null; this.src='${avatarFallback}'"`;

    console.log("✅ Edit modal avatar final:", {
        username: username,
        avatar: avatar,
        hasFallback: avatar !== avatarFallback
    });

    // KHỞI TẠO BIẾN TẠM
    window._editRemovedMedia = [];
    window._editNewFiles = [];
    window._editSelectedPrivacy = privacy;
    
    console.log("🟡 Edit post initialized:", {
        postId,
        captionLength: caption.length,
        privacy,
        avatar,
        username,
        isDetailPage,
        removedMedia: window._editRemovedMedia.length,
        newFiles: window._editNewFiles.length
    });

    // Tạo modal giống composer
    const modal = document.createElement("div");
    modal.id = "edit-modal";
    modal.className = "edit-modal";
    
    modal.innerHTML = `
        <div class="edit-overlay" onclick="document.getElementById('edit-modal').remove()"></div>
        
        <div class="edit-composer">
            <!-- Header -->
            <div class="edit-header">
                <h3>Chỉnh sửa bài viết</h3>
                <button class="edit-close" onclick="document.getElementById('edit-modal').remove()">×</button>
            </div>
            
            <!-- User info - GIỐNG COMPOSER -->
            <div class="edit-user-info">
                <img src="${avatar}" class="edit-user-avatar" alt="${username}" 
                     ${avatarWithFallback}>
                <div class="edit-user-details">
                    <div class="edit-username">${escapeHtml(username)}</div>
                    <div class="edit-privacy-select" onclick="toggleEditPrivacyMenu()">
                        <span class="edit-privacy-icon" id="edit-privacy-icon">${getPrivacyIcon(privacy)}</span>
                        <span class="edit-privacy-text" id="edit-privacy-text">${getPrivacyText(privacy)}</span>
                        <span class="material-icons">arrow_drop_down</span>
                    </div>
                    <div class="edit-privacy-menu" id="edit-privacy-menu" style="display:none;">
                        <div class="edit-privacy-option" onclick="selectEditPrivacy('public')">
                            <span class="privacy-icon">🌍</span>
                            <div>
                                <div class="privacy-label">Công khai</div>
                                <div class="privacy-desc">Mọi người đều có thể xem</div>
                            </div>
                        </div>
                        <div class="edit-privacy-option" onclick="selectEditPrivacy('followers')">
                            <span class="privacy-icon">👥</span>
                            <div>
                                <div class="privacy-label">Người theo dõi</div>
                                <div class="privacy-desc">Chỉ người theo dõi bạn</div>
                            </div>
                        </div>
                        <div class="edit-privacy-option" onclick="selectEditPrivacy('private')">
                            <span class="privacy-icon">🔒</span>
                            <div>
                                <div class="privacy-label">Chỉ mình tôi</div>
                                <div class="privacy-desc">Chỉ bạn có thể xem</div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Content textarea - GIỐNG COMPOSER -->
            <div class="edit-content-area">
                <textarea 
                    id="edit-content" 
                    class="edit-textarea" 
                    placeholder="${username} ơi, bạn đang nghĩ gì thế?"
                    rows="3"
                >${escapeHtml(caption)}</textarea>
            </div>
            
            <!-- Media preview - GIỐNG COMPOSER PREVIEW -->
            <div class="edit-media-preview" id="edit-media-preview"></div>
            
            <!-- Footer actions - GIỐNG COMPOSER -->
            <div class="edit-footer-actions">
                <div class="edit-action-left">
                    <label class="edit-add-media-btn">
                        <input type="file" id="edit-add-media" accept="image/*,video/*" multiple hidden>
                        <span class="material-icons">photo_library</span>
                        <span>Ảnh/Video</span>
                    </label>
                </div>
                
                <div class="edit-action-right">
                    <button class="edit-cancel-btn" onclick="document.getElementById('edit-modal').remove()">
                        Hủy
                    </button>
                    <button class="edit-save-btn" onclick="submitEditPost(${postId})">
                        Lưu thay đổi
                    </button>
                </div>
            </div>
        </div>
    `;

    document.body.appendChild(modal);
    
    // Load media cũ
    loadEditMedia(postId);
    
    // Setup events
    setupEditEvents(postId);
    
    // Focus vào textarea
    setTimeout(() => {
        const textarea = document.getElementById("edit-content");
        if (textarea) textarea.focus();
    }, 100);
}

// Hàm helper cho privacy
function getPrivacyIcon(privacy) {
    switch(privacy) {
        case 'public': return '🌍';
        case 'followers': return '👥';
        case 'private': return '🔒';
        default: return '🌍';
    }
}

function getPrivacyText(privacy) {
    switch(privacy) {
        case 'public': return 'Công khai';
        case 'followers': return 'Người theo dõi';
        case 'private': return 'Chỉ mình tôi';
        default: return 'Công khai';
    }
}

// Privacy menu functions
function toggleEditPrivacyMenu() {
    const menu = document.getElementById("edit-privacy-menu");
    if (menu) {
        menu.style.display = menu.style.display === 'block' ? 'none' : 'block';
    }
}

function selectEditPrivacy(privacy) {
    const icon = document.getElementById("edit-privacy-icon");
    const text = document.getElementById("edit-privacy-text");
    const menu = document.getElementById("edit-privacy-menu");
    
    if (icon) icon.textContent = getPrivacyIcon(privacy);
    if (text) text.textContent = getPrivacyText(privacy);
    if (menu) menu.style.display = 'none';
    
    // Lưu privacy đã chọn
    window._editSelectedPrivacy = privacy;
    console.log("🟡 Selected privacy:", privacy);
}

async function loadEditMedia(postId) {
    const wrap = document.getElementById("edit-media-preview");
    if (!wrap) return;
    
    wrap.innerHTML = '<div class="edit-loading">Đang tải ảnh...</div>';
    
    try {
        const res = await fetch(`${BASE_URL}/backend/api/community/posts/get_media.php?post_id=${postId}`);
        const data = await res.json();
        
        if (!data.media || !data.media.length) {
            wrap.innerHTML = '';
            wrap.style.display = 'none';
            console.log("🟡 No media found");
            return;
        }
        
        // Lưu media cũ
        window._editOldMedia = data.media.map(m => ({
            MediaID: parseInt(m.MediaID),
            FilePath: m.FilePath,
            MediaType: m.MediaType,
            PostID: m.PostID
        }));
        
        // Reset mảng
        window._editRemovedMedia = [];
        window._editNewFiles = [];
        
        // Render với layout đúng
        renderEditMediaPreview(window._editOldMedia);
        
    } catch (err) {
        console.error("Lỗi load edit media:", err);
        wrap.innerHTML = '<div class="edit-error">Lỗi tải ảnh</div>';
    }
}

function renderEditMediaPreview(mediaList) {
    const wrap = document.getElementById("edit-media-preview");
    if (!wrap) return;
    
    wrap.innerHTML = "";
    wrap.className = "edit-media-preview media-preview-grid";
    wrap.style.display = "grid";
    wrap.style.marginTop = "10px";
    
    const count = mediaList.length;
    
    if (count === 0) {
        wrap.style.display = "none";
        return;
    }
    
    // SỬA: Áp dụng layout giống với feed
    if (count === 1) {
        wrap.classList.add("grid-1");
        mediaList.forEach((m, i) => renderEditMediaItem(m, i, wrap));
        
    } else if (count === 2) {
        wrap.classList.add("grid-2");
        mediaList.forEach((m, i) => renderEditMediaItem(m, i, wrap));
        
    } else if (count === 3) {
        wrap.classList.add("grid-3");
        mediaList.forEach((m, i) => renderEditMediaItem(m, i, wrap));
        
    } else if (count === 4) {
        wrap.classList.add("grid-4");
        mediaList.forEach((m, i) => renderEditMediaItem(m, i, wrap));
        
    } else if (count >= 5) {
        // QUAN TRỌNG: Layout cho 5+ ảnh giống feed
        wrap.classList.add("grid-many");
        
        // Hiển thị tối đa 6 ảnh
        const displayCount = Math.min(count, 6);
        
        for (let i = 0; i < displayCount; i++) {
            const media = mediaList[i];
            const isLast = i === 5; // Ảnh thứ 6
            const remaining = count - 6;
            
            const itemDiv = document.createElement("div");
            itemDiv.className = `media-preview-item ${isLast && remaining > 0 ? 'overlay-item' : ''}`;
            itemDiv.dataset.mediaId = media.MediaID;
            itemDiv.dataset.index = i;
            
            // Thêm event click để mở viewer
            itemDiv.addEventListener('click', function(e) {
                if (e.target.classList.contains('remove-preview-btn')) {
                    return;
                }
                openEditMediaViewer(i);
            });
            
            const url = media.FilePath.startsWith("http") 
                ? media.FilePath 
                : window.location.origin + media.FilePath;
            const isVideo = media.MediaType === "video";
            
            itemDiv.innerHTML = `
                ${isVideo ? 
                    `<video src="${url}" class="media-preview-media" controls></video>` : 
                    `<img src="${url}" class="media-preview-media">`
                }
                ${isLast && remaining > 0 ? 
                    `<div class="more-overlay">
                        <div class="more-text">+${remaining}</div>
                    </div>` : 
                    ""
                }
                <button class="remove-preview-btn" onclick="removeEditMedia(this, ${media.MediaID})">×</button>
            `;
            
            wrap.appendChild(itemDiv);
        }
    }
}

// THAY THẾ hàm renderEditMediaItem cũ bằng phiên bản mới này
function renderEditMediaItem(media, index, container) {
    const itemDiv = document.createElement("div");
    itemDiv.className = "media-preview-item";
    itemDiv.dataset.mediaId = media.MediaID;
    itemDiv.dataset.index = index;
    
    // 🟢 QUAN TRỌNG: Thêm event click để mở viewer
    itemDiv.addEventListener('click', function(e) {
        // Ngăn chặn nếu click vào nút xóa
        if (e.target.classList.contains('remove-preview-btn') || 
            e.target.closest('.remove-preview-btn')) {
            return;
        }
        // Mở viewer với đúng index
        openEditMediaViewer(index);
    });
    
    const url = media.FilePath.startsWith("http") 
        ? media.FilePath 
        : window.location.origin + media.FilePath;
    const isVideo = media.MediaType === "video";
    
    itemDiv.innerHTML = `
        ${isVideo ? 
            `<video src="${url}" class="media-preview-media" controls></video>` : 
            `<img src="${url}" class="media-preview-media">`
        }
        <button class="remove-preview-btn" 
                onclick="removeEditMedia(this, ${media.MediaID}); event.stopPropagation();">×</button>
    `;
    
    container.appendChild(itemDiv);
    console.log("🟡 Rendered media item with ID:", media.MediaID);
}

// Setup events
function setupEditEvents(postId) {
    // File input change - QUAN TRỌNG
    const fileInput = document.getElementById("edit-add-media");
    if (fileInput) {
        fileInput.addEventListener("change", function(e) {
            if (!this.files || this.files.length === 0) return;
            
            // KHỞI TẠO MẢNG NẾU CHƯA CÓ
            if (!window._editNewFiles) window._editNewFiles = [];
            if (!window._editRemovedMedia) window._editRemovedMedia = [];
            
            // THÊM FILE VÀO MẢNG
            const newFiles = Array.from(this.files);
            window._editNewFiles = window._editNewFiles.concat(newFiles);
            
            console.log("🟡 Added new files:", newFiles.length);
            console.log("🟡 Total new files:", window._editNewFiles.length);
            
            // RENDER PREVIEW
            renderEditMediaPreviewAfterRemoval();
            
            // RESET INPUT
            this.value = "";
        });
    }
    
    // Click outside để đóng privacy menu
    document.addEventListener("click", function(e) {
        const privacySelect = document.querySelector(".edit-privacy-select");
        const privacyMenu = document.getElementById("edit-privacy-menu");
        
        if (privacySelect && privacyMenu && 
            !privacySelect.contains(e.target) && 
            !privacyMenu.contains(e.target)) {
            privacyMenu.style.display = "none";
        }
    });
    
    // THÊM: Event click để xem ảnh đầy đủ
    const previewWrap = document.getElementById("edit-media-preview");
    if (previewWrap) {
        previewWrap.addEventListener('click', function(e) {
            if (e.target.classList.contains('remove-preview-btn') || 
                e.target.closest('.remove-preview-btn')) {
                
                const btn = e.target.classList.contains('remove-preview-btn') 
                    ? e.target 
                    : e.target.closest('.remove-preview-btn');
                
                const item = btn.closest('.media-preview-item');
                if (!item) return;
                
                e.preventDefault();
                e.stopPropagation();
                
                console.log("🟡 Remove button clicked!");
                console.log("🟡 Button:", btn);
                console.log("🟡 Item:", item);
                console.log("🟡 Item dataset:", item.dataset);
                
                // Lấy mediaId từ dataset
                const mediaId = item.dataset.mediaId;
                console.log("🟡 MediaId from dataset:", mediaId);
                
                if (mediaId && mediaId !== 'undefined') {
                    // Đây là media cũ
                    removeEditMedia(btn, parseInt(mediaId));
                } else {
                    // Đây có thể là file mới
                    const index = item.dataset.index;
                    console.log("🟡 Might be new file, index:", index);
                    removeEditNewFile(btn, parseInt(index));
                }
            }
        });
    }
    
    // KHỞI TẠO PRIVACY MẶC ĐỊNH
    if (!window._editSelectedPrivacy) {
        const privacyText = document.getElementById("edit-privacy-text");
        if (privacyText) {
            const text = privacyText.textContent.trim();
            if (text === "Công khai") window._editSelectedPrivacy = "public";
            else if (text === "Người theo dõi") window._editSelectedPrivacy = "followers";
            else if (text === "Chỉ mình tôi") window._editSelectedPrivacy = "private";
            else window._editSelectedPrivacy = "public";
        }
    }
}

// Xóa file mới
function removeEditNewFile(btn, fileIndex) {
    console.log("🟡 removeEditNewFile called with index:", fileIndex);
    
    if (!window._editNewFiles || window._editNewFiles.length === 0) {
        console.log("⚠️ No new files to remove");
        return;
    }
    
    // TÌM ĐÚNG FILE THEO INDEX
    if (fileIndex >= 0 && fileIndex < window._editNewFiles.length) {
        // Giải phóng blob URL
        const item = btn.closest('.media-preview-item');
        if (item) {
            const media = item.querySelector('img, video');
            if (media && media.src && media.src.startsWith('blob:')) {
                URL.revokeObjectURL(media.src);
            }
        }
        
        // Xóa khỏi mảng
        window._editNewFiles.splice(fileIndex, 1);
        console.log("✅ Removed new file at index", fileIndex);
        console.log("🟡 Remaining new files:", window._editNewFiles.length);
    }
    
    // Xóa element khỏi DOM
    const item = btn.closest('.media-preview-item');
    if (item) {
        item.remove();
    }
    
    // Cập nhật layout
    updateEditGridLayout();
}

function removeEditMedia(btn, identifier) {
    console.log("🟡 removeEditMedia called with:", identifier);
    
    // Khởi tạo mảng nếu chưa có
    if (!window._editRemovedMedia) window._editRemovedMedia = [];
    if (!window._editNewFiles) window._editNewFiles = [];
    
    const item = btn.closest('.media-preview-item');
    if (!item) {
        console.error("❌ Không tìm thấy media item");
        return;
    }
    
    // Xác định loại media
    if (typeof identifier === 'number' || (!isNaN(identifier) && identifier > 100)) {
        // Media cũ (MediaID là số)
        const mediaId = parseInt(identifier);
        console.log("🟡 Removing OLD media with ID:", mediaId);
        
        if (!window._editRemovedMedia.includes(mediaId)) {
            window._editRemovedMedia.push(mediaId);
            console.log("✅ Added to removed list:", mediaId);
        }
    } else if (typeof identifier === 'string' && identifier.startsWith('new_')) {
        // File mới
        const index = parseInt(identifier.split('_')[1]);
        console.log("🟡 Removing NEW file at index:", index);
        
        if (index >= 0 && index < window._editNewFiles.length) {
            // Giải phóng blob URL
            const media = item.querySelector('img, video');
            if (media && media.src && media.src.startsWith('blob:')) {
                URL.revokeObjectURL(media.src);
            }
            
            // Xóa khỏi mảng
            window._editNewFiles.splice(index, 1);
            console.log("✅ Removed new file at index", index);
        }
    }
    
    // Render lại preview
    renderEditMediaPreviewAfterRemoval();
}

function renderEditMediaPreviewAfterRemoval() {
    console.log("🟡 renderEditMediaPreviewAfterRemoval called");
    console.log("🟡 _editOldMedia:", window._editOldMedia);
    console.log("🟡 _editRemovedMedia:", window._editRemovedMedia);
    console.log("🟡 _editNewFiles:", window._editNewFiles);
    
    const allMedia = [];
    
    // 1. Media cũ chưa bị xóa
    if (window._editOldMedia) {
        window._editOldMedia.forEach(media => {
            if (window._editRemovedMedia && window._editRemovedMedia.includes(media.MediaID)) {
                console.log("🟡 Skipping removed media:", media.MediaID);
                return;
            }
            allMedia.push({
                ...media,
                isOld: true
            });
        });
    }
    
    // 2. File mới
    if (window._editNewFiles) {
        window._editNewFiles.forEach((file, index) => {
            allMedia.push({
                isNew: true,
                file: file,
                index: index,
                MediaType: file.type.startsWith('video') ? 'video' : 'image'
            });
        });
    }
    
    console.log("🟡 Total media after filter:", allMedia.length);
    
    // SỬA: Gọi hàm render đúng layout Facebook 6+n
    renderEditMediaPreviewFacebookStyle(allMedia);
}

// CẬP NHẬT: Hàm render layout 6 cố định
// THÊM PHẦN NÀY vào hàm renderEditMediaPreviewFacebookStyle() sau khi tạo itemDiv
// (trong vòng for loop)
function renderEditMediaPreviewFacebookStyle(mediaList) {
    const wrap = document.getElementById("edit-media-preview");
    if (!wrap) return;
    
    wrap.innerHTML = "";
    wrap.className = "edit-media-preview media-preview-grid";
    wrap.style.display = "grid";
    wrap.style.marginTop = "10px";
    
    const count = mediaList.length;
    
    if (count === 0) {
        wrap.style.display = "none";
        return;
    }
    
    // LAYOUT CHO 6+ ẢNH
    if (count >= 5) {
        wrap.classList.add("grid-6-fixed");
        
        // Hiển thị tối đa 6 ảnh
        const displayCount = Math.min(count, 6);
        
        for (let i = 0; i < displayCount; i++) {
            const media = mediaList[i];
            const isLast = i === 5; // Ô thứ 6
            const remaining = count - 6;
            
            const itemDiv = document.createElement("div");
            itemDiv.className = "media-preview-item";
            
            if (isLast) {
                itemDiv.classList.add('overlay-item');
            }
            
            // ĐẶT ĐÚNG CLASS CHO VỊ TRÍ
            if (i === 0) itemDiv.classList.add('big-item');
            if (i === 2 || i === 3) itemDiv.classList.add('top-right-item');
            if (i === 5) itemDiv.classList.add('bottom-right-item');
            
            if (media.isOld) {
                itemDiv.dataset.mediaId = media.MediaID;
            } else {
                itemDiv.dataset.fileIndex = media.index;
            }
            
            itemDiv.dataset.index = i;
            
            // 🟢 QUAN TRỌNG: Thêm event click để mở viewer
            itemDiv.addEventListener('click', function(e) {
                // Ngăn chặn nếu click vào nút xóa
                if (e.target.classList.contains('remove-preview-btn') || 
                    e.target.closest('.remove-preview-btn') ||
                    e.target.classList.contains('more-overlay') ||
                    e.target.closest('.more-overlay')) {
                    return;
                }
                // Mở viewer với đúng index
                openEditMediaViewer(i);
            });
            
            // Render media
            if (media.isOld) {
                // Media cũ
                const url = media.FilePath.startsWith("http") 
                    ? media.FilePath 
                    : window.location.origin + media.FilePath;
                const isVideo = media.MediaType === "video";
                
                itemDiv.innerHTML = `
                    ${isVideo ? 
                        `<video src="${url}" class="media-preview-media" controls></video>` : 
                        `<img src="${url}" class="media-preview-media">`
                    }
                    ${isLast && remaining > 0 ? 
                        `<div class="more-overlay">
                            <div class="more-text">+${remaining}</div>
                        </div>` : 
                        ""
                    }
                    <button class="remove-preview-btn" 
                            onclick="removeEditMedia(this, ${media.MediaID}); event.stopPropagation();">×</button>
                `;
            } else {
                // File mới
                try {
                    const url = URL.createObjectURL(media.file);
                    const isVideo = media.file.type.startsWith("video");
                    
                    itemDiv.innerHTML = `
                        ${isVideo ? 
                            `<video src="${url}" class="media-preview-media" controls></video>` : 
                            `<img src="${url}" class="media-preview-media">`
                        }
                        ${isLast && remaining > 0 ? 
                            `<div class="more-overlay">
                                <div class="more-text">+${remaining}</div>
                            </div>` : 
                            ""
                        }
                        <button class="remove-preview-btn" 
                                onclick="removeEditMedia(this, 'new_${media.index}'); event.stopPropagation();">×</button>
                    `;
                } catch (error) {
                    console.error("❌ Error creating object URL:", error);
                    itemDiv.innerHTML = `
                        <div class="media-preview-error">
                            ❌ Lỗi hiển thị
                        </div>
                        ${isLast && remaining > 0 ? 
                            `<div class="more-overlay">
                                <div class="more-text">+${remaining}</div>
                            </div>` : 
                            ""
                        }
                        <button class="remove-preview-btn" 
                                onclick="removeEditMedia(this, 'new_${media.index}'); event.stopPropagation();">×</button>
                    `;
                }
            }
            
            wrap.appendChild(itemDiv);
        }
    } else {
        // Layout cho 1-4 ảnh (giữ nguyên)
        if (count === 1) {
            wrap.classList.add("grid-1");
        } else if (count === 2) {
            wrap.classList.add("grid-2");
        } else if (count === 3) {
            wrap.classList.add("grid-3");
        } else if (count === 4) {
            wrap.classList.add("grid-4");
        }
        
        mediaList.forEach((media, index) => {
            renderSingleEditMediaItem(media, index, wrap);
        });
    }
    
    console.log("✅ Edit preview rendered with Facebook layout:", count, "items");
}

// HÀM PHỤ: Render single media item
// THAY THẾ hàm renderSingleEditMediaItem cũ
function renderSingleEditMediaItem(media, index, container) {
    const itemDiv = document.createElement("div");
    itemDiv.className = "media-preview-item";
    itemDiv.dataset.index = index;
    
    if (media.isOld) {
        itemDiv.dataset.mediaId = media.MediaID;
    } else {
        itemDiv.dataset.fileIndex = media.index;
    }
    
    // 🟢 QUAN TRỌNG: Thêm event click để mở viewer
    itemDiv.addEventListener('click', function(e) {
        // Ngăn chặn nếu click vào nút xóa
        if (e.target.classList.contains('remove-preview-btn') || 
            e.target.closest('.remove-preview-btn')) {
            return;
        }
        // Mở viewer với đúng index
        openEditMediaViewer(index);
    });
    
    if (media.isOld) {
        // Media cũ
        const url = media.FilePath.startsWith("http") 
            ? media.FilePath 
            : window.location.origin + media.FilePath;
        const isVideo = media.MediaType === "video";
        
        itemDiv.innerHTML = `
            ${isVideo ? 
                `<video src="${url}" class="media-preview-media" controls></video>` : 
                `<img src="${url}" class="media-preview-media">`
            }
            <button class="remove-preview-btn" 
                    onclick="removeEditMedia(this, ${media.MediaID}); event.stopPropagation();">×</button>
        `;
    } else {
        // File mới
        try {
            const url = URL.createObjectURL(media.file);
            const isVideo = media.file.type.startsWith("video");
            
            itemDiv.innerHTML = `
                ${isVideo ? 
                    `<video src="${url}" class="media-preview-media" controls></video>` : 
                    `<img src="${url}" class="media-preview-media">`
                }
                <button class="remove-preview-btn" 
                        onclick="removeEditMedia(this, 'new_${media.index}'); event.stopPropagation();">×</button>
            `;
        } catch (error) {
            console.error("❌ Error creating object URL:", error);
            itemDiv.innerHTML = `
                <div class="media-preview-error">
                    ❌ Lỗi hiển thị
                </div>
                <button class="remove-preview-btn" 
                        onclick="removeEditMedia(this, 'new_${media.index}'); event.stopPropagation();">×</button>
            `;
        }
    }
    
    container.appendChild(itemDiv);
}

// Update grid layout
function updateEditGridLayout() {
    const wrap = document.getElementById("edit-media-preview");
    if (!wrap) return;
    
    const items = wrap.querySelectorAll('.media-preview-item');
    const count = items.length;
    
    // Reset classes
    wrap.className = "edit-media-preview media-preview-grid";
    wrap.style.display = "grid";
    
    if (count === 0) {
        wrap.style.display = "none";
        return;
    }
    
    // Áp dụng layout giống composer
    if (count === 1) {
        wrap.classList.add("grid-1");
    } else if (count === 2) {
        wrap.classList.add("grid-2");
    } else if (count === 3) {
        wrap.classList.add("grid-3");
    } else if (count === 4) {
        wrap.classList.add("grid-4");
    } else {
        wrap.classList.add("grid-many");
        
        // Xử lý overlay cho ảnh thứ 6
        if (count > 5) {
            items.forEach((item, i) => {
                if (i === 5) {
                    item.classList.add('overlay-item');
                    const remaining = count - 6;
                    if (remaining > 0 && !item.querySelector('.more-overlay')) {
                        const overlay = document.createElement("div");
                        overlay.className = "more-overlay";
                        overlay.innerHTML = `<div class="more-text">+${remaining}</div>`;
                        item.appendChild(overlay);
                    }
                }
            });
        }
    }
}

async function submitEditPost(postId) {
    console.log("🟡 ========== SUBMIT EDIT ==========");
    
    // 1. LẤY DỮ LIỆU TỪ FORM
    const contentEl = document.getElementById("edit-content");
    if (!contentEl) {
        console.error("❌ Không tìm thấy edit-content");
        return;
    }
    
    const content = contentEl.value.trim();
    const privacy = window._editSelectedPrivacy || "public";
    
    // 2. KIỂM TRA CÓ DỮ LIỆU KHÔNG
    const hasOldMedia = window._editOldMedia && window._editOldMedia.length > 0;
    const hasNewFiles = window._editNewFiles && window._editNewFiles.length > 0;
    
    if (!content && !hasOldMedia && !hasNewFiles) {
        alert("Hãy nhập nội dung hoặc chọn ảnh.");
        return;
    }
    
    // 3. TẠO FormData
    const fd = new FormData();
    fd.append("post_id", postId);
    fd.append("content", content);
    fd.append("privacy", privacy);
    
    // 4. THÊM MEDIA BỊ XÓA
    if (window._editRemovedMedia && window._editRemovedMedia.length > 0) {
        const removedJson = JSON.stringify(window._editRemovedMedia);
        console.log("🟡 Removing media:", removedJson);
        fd.append("remove_media", removedJson);
    }
    
    // 5. THÊM FILE MỚI
    if (window._editNewFiles && window._editNewFiles.length > 0) {
        console.log("🟡 Adding", window._editNewFiles.length, "new files");
        window._editNewFiles.forEach((file) => {
            fd.append(`add_media[]`, file);
        });
    }
    
    // 6. LẤY NÚT VÀ THAY ĐỔI TRẠNG THÁI
    const btn = document.querySelector(".edit-save-btn");
    if (!btn) return;
    
    const originalText = btn.textContent;
    btn.disabled = true;
    btn.textContent = "Đang lưu...";
    
    try {
        // 7. GỬI REQUEST
        console.log("🟡 Sending request...");
        const res = await fetch(`${BASE_URL}/backend/api/community/posts/update.php`, {
            method: "POST",
            body: fd
        });
        
        console.log("🟡 Response status:", res.status);
        const data = await res.json();
        console.log("🟢 Server response:", data);
        
        if (data.success) {
            console.log("✅ Edit successful!");
            
            // ĐÓNG MODAL
            const modal = document.getElementById("edit-modal");
            if (modal) modal.remove();
            
            // 🟢 CẬP NHẬT UI NGAY LẬP TỨC
            await updatePostUI(postId, data);
            
            // Hiển thị thông báo thành công
            showPostNotification("✅ Đã cập nhật bài viết");
            
        } else {
            console.error("❌ Edit failed:", data.error);
            alert("❌ " + (data.error || "Không thể cập nhật bài viết."));
        }
        
    } catch (err) {
        console.error("Edit error:", err);
        alert("❌ Lỗi kết nối: " + err.message);
        
    } finally {
        // LUÔN RESET NÚT
        btn.disabled = false;
        btn.textContent = originalText;
        console.log("🟡 ========== SUBMIT EDIT END ==========");
    }
}

/**
 * 🟢 HÀM CẬP NHẬT UI BÀI VIẾT NGAY LẬP TỨC
 */
async function updatePostUI(postId, responseData) {
    console.log("🟡 Updating post UI for:", postId, responseData);
    
    const postElement = document.querySelector(`[data-post-id="${postId}"]`);
    if (!postElement) {
        console.error("❌ Không tìm thấy post element");
        return;
    }
    
    // 1. Cập nhật content
    const contentElement = postElement.querySelector(".post-content");
    const sharedCaption = postElement.querySelector(".shared-caption");
    
    if (contentElement) {
        contentElement.textContent = responseData.post.Content;
    }
    if (sharedCaption) {
        sharedCaption.textContent = responseData.post.Content;
    }
    
    // 2. Cập nhật privacy
    postElement.setAttribute("data-privacy", responseData.privacy);
    
    // 3. Cập nhật thời gian chỉnh sửa
    const timeElement = postElement.querySelector(".post-time");
    if (timeElement && responseData.post.UpdatedAt) {
        const updatedDate = new Date(responseData.post.UpdatedAt);
        const formattedTime = updatedDate.toLocaleString('vi-VN', {
            hour: '2-digit',
            minute: '2-digit',
            day: '2-digit',
            month: '2-digit',
            year: 'numeric'
        });
        timeElement.textContent = formattedTime + " (đã chỉnh sửa)";
    }
    
    // 4. Cập nhật media nếu có
    if (responseData.media && responseData.media.length > 0) {
        updatePostMedia(postElement, responseData.media);
    } else {
        // Nếu không có media, xóa container
        const mediaContainer = postElement.querySelector(".post-media-grid");
        if (mediaContainer) {
            mediaContainer.remove();
        }
    }
    
    // 5. Thêm hiệu ứng visual feedback
    postElement.classList.add('post-updated');
    setTimeout(() => {
        postElement.classList.remove('post-updated');
    }, 2000);
    
    console.log("✅ Post UI updated successfully");
}

/**
 * 🟢 HÀM CẬP NHẬT MEDIA CỦA BÀI VIẾT
 */
function updatePostMedia(postElement, mediaList) {
    console.log("🟡 Updating post media with:", mediaList);
    
    // Tìm hoặc tạo media container
    let mediaContainer = postElement.querySelector(".post-media-grid");
    
    // Nếu là shared post
    if (!mediaContainer) {
        const sharedBody = postElement.querySelector(".shared-body");
        if (sharedBody) {
            mediaContainer = sharedBody.querySelector(".post-media-grid");
            if (!mediaContainer) {
                mediaContainer = document.createElement("div");
                mediaContainer.className = "post-media-grid";
                sharedBody.appendChild(mediaContainer);
            }
        } else {
            // Tạo container mới
            const contentDiv = postElement.querySelector(".post-content");
            if (contentDiv) {
                mediaContainer = document.createElement("div");
                mediaContainer.className = "post-media-grid";
                contentDiv.after(mediaContainer);
            }
        }
    }
    
    if (!mediaContainer) {
        console.error("❌ Không tìm thấy nơi để đặt media");
        return;
    }
    
    // Xóa media cũ
    mediaContainer.innerHTML = "";
    
    // Thêm media mới
    const count = mediaList.length;
    
    if (count === 0) {
        mediaContainer.style.display = "none";
        return;
    }
    
    mediaContainer.style.display = "grid";
    
    // Áp dụng layout Facebook-style
    if (count === 1) {
        mediaContainer.className = "post-media-grid grid-1";
        renderMediaItem(mediaContainer, mediaList[0], 0);
    } 
    else if (count === 2) {
        mediaContainer.className = "post-media-grid grid-2";
        mediaList.forEach((media, index) => renderMediaItem(mediaContainer, media, index));
    }
    else if (count === 3) {
        mediaContainer.className = "post-media-grid grid-3";
        mediaList.forEach((media, index) => renderMediaItem(mediaContainer, media, index));
    }
    else if (count === 4) {
        mediaContainer.className = "post-media-grid grid-4";
        mediaList.forEach((media, index) => renderMediaItem(mediaContainer, media, index));
    }
    else if (count >= 5) {
        mediaContainer.className = "post-media-grid grid-many";
        
        const displayCount = Math.min(count, 6);
        
        for (let i = 0; i < displayCount; i++) {
            const media = mediaList[i];
            const isLast = i === 5;
            const remaining = count - 6;
            
            const mediaItem = document.createElement("div");
            mediaItem.className = `media-item media-${i} ${isLast && remaining > 0 ? 'overlay-item' : ''}`;
            mediaItem.dataset.mediaIndex = i;
            
            // Tạo URL đầy đủ
            const fullUrl = media.FilePath.startsWith('http') 
                ? media.FilePath 
                : window.location.origin + media.FilePath;
            
            if (media.MediaType === "video") {
                const video = document.createElement("video");
                video.src = fullUrl;
                video.controls = true;
                video.className = "media-preview";
                mediaItem.appendChild(video);
            } else {
                const img = document.createElement("img");
                img.src = fullUrl;
                img.alt = "Ảnh bài viết";
                img.className = "media-preview";
                img.loading = "lazy";
                mediaItem.appendChild(img);
            }
            
            if (isLast && remaining > 0) {
                const moreText = document.createElement("div");
                moreText.className = "more-text";
                moreText.textContent = `+${remaining}`;
                mediaItem.appendChild(moreText);
            }
            
            // Thêm event click để mở viewer
            mediaItem.addEventListener('click', (e) => {
                if (!e.target.classList.contains('more-text')) {
                    openMediaViewer(fullUrl, postElement.dataset.postId, i);
                }
            });
            
            mediaContainer.appendChild(mediaItem);
        }
    }
    
    console.log("✅ Post media updated with", count, "items");
}
// TÌM HÀM renderMediaItem TRONG community-post-edit.js VÀ SỬA:

function renderMediaItem(file, dataUrl, index) {
    // THÊM KIỂM TRA ĐẦU VÀO
    if (!file || typeof file !== 'object') {
        console.warn('File không hợp lệ trong renderMediaItem:', file);
        return '';
    }
    
    // 🟢 FIX: KIỂM TRA AN TOÀN TRƯỚC KHI GỌI startsWith
    const fileType = file.type ? String(file.type) : '';
    const isVideo = fileType && fileType.startsWith ? fileType.startsWith("video") : false;
    
    try {
        if (isVideo) {
            return `
                <video src="${dataUrl}" muted controls class="media-preview-media"></video>
                <button class="remove-preview-btn" onclick="removeMedia(${index}); event.stopPropagation();">×</button>
            `;
        } else {
            return `
                <img src="${dataUrl}" class="media-preview-media" alt="Preview ${index + 1}">
                <button class="remove-preview-btn" onclick="removeMedia(${index}); event.stopPropagation();">×</button>
            `;
        }
    } catch (error) {
        console.error('Lỗi trong renderMediaItem:', error);
        return '';
    }
}
/**
 * Hiển thị thông báo cho post actions
 */
function showPostNotification(message, type = 'success') {
    // Xóa thông báo cũ nếu có
    const oldNotification = document.getElementById('post-notification');
    if (oldNotification) oldNotification.remove();
    
    // Tạo thông báo mới
    const notification = document.createElement('div');
    notification.id = 'post-notification';
    notification.className = `post-notification ${type}`;
    
    const icons = {
        success: 'check_circle',
        error: 'error',
        warning: 'warning',
        info: 'info'
    };
    
    notification.innerHTML = `
        <span class="material-icons post-notification-icon">${icons[type] || 'info'}</span>
        <span>${message}</span>
    `;
    
    document.body.appendChild(notification);
    
    // Tự động ẩn sau 3 giây
    setTimeout(() => {
        if (notification.parentNode) {
            notification.style.opacity = '0';
            notification.style.transform = 'translateY(-20px)';
            setTimeout(() => notification.remove(), 300);
        }
    }, 3000);
}

/* ========= ĐỐI TƯỢNG XEM (CHANGE PRIVACY) ========= */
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

    // Lấy nút và thay đổi trạng thái
    const saveBtn = document.querySelector('.pm-btn.save');
    if (saveBtn) {
        const originalText = saveBtn.textContent;
        saveBtn.disabled = true;
        saveBtn.textContent = "Đang lưu...";
    }

    try {
        const res = await fetch(`${BASE_URL}/backend/api/community/posts/update_privacy.php`, {
            method: "POST",
            body: fd
        });

        const data = await res.json();

        if (!data.success) {
            alert(data.error);
            return;
        }

        // ĐÓNG MODAL
        closePrivacyModal();
        
        // CẬP NHẬT UI NGAY LẬP TỨC
        updatePostPrivacyUI(postId, window.SELECTED_PRIVACY);
        
        // Hiển thị thông báo
        showPostNotification("✅ Đã cập nhật quyền riêng tư");

    } catch (error) {
        console.error("Error saving privacy:", error);
        alert("Lỗi: " + error.message);
    } finally {
        // Reset nút
        if (saveBtn) {
            saveBtn.disabled = false;
            saveBtn.textContent = "Lưu";
        }
    }
}

/**
 * Cập nhật UI quyền riêng tư ngay lập tức
 */
function updatePostPrivacyUI(postId, newPrivacy) {
    console.log("🟡 Updating privacy UI for post:", postId, "to:", newPrivacy);
    
    const postElement = document.querySelector(`[data-post-id="${postId}"]`);
    if (!postElement) {
        console.error("❌ Không tìm thấy post element");
        return;
    }
    
    // 1. Cập nhật data attribute
    postElement.setAttribute("data-privacy", newPrivacy);
    
    // 2. Cập nhật biểu tượng privacy nếu có (cho bài viết chi tiết)
    const privacyIcon = postElement.querySelector(".privacy-icon");
    if (privacyIcon) {
        const iconMap = {
            'public': '🌍',
            'followers': '👥',
            'private': '🔒'
        };
        privacyIcon.textContent = iconMap[newPrivacy] || '🌍';
    }
    
    // 3. Cập nhật text privacy nếu có
    const privacyText = postElement.querySelector(".privacy-text");
    if (privacyText) {
        const textMap = {
            'public': 'Công khai',
            'followers': 'Người theo dõi',
            'private': 'Chỉ mình tôi'
        };
        privacyText.textContent = textMap[newPrivacy] || 'Công khai';
    }
    
    console.log("✅ Privacy UI updated");
}

function closePrivacyModal() {
    const m = document.getElementById("privacy-modal");
    if (m) m.remove();
}

/* ========= XÓA BÀI VIẾT ========= */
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
function openEditMediaViewer(startIndex = 0) {
    // Thu thập tất cả media (cũ + mới)
    const allMedia = [];
    
    // 1. Media cũ chưa bị xóa
    if (window._editOldMedia && window._editRemovedMedia) {
        window._editOldMedia.forEach((media, index) => {
            // Bỏ qua media đã bị xóa
            if (window._editRemovedMedia.includes(media.MediaID)) {
                return;
            }
            
            const url = media.FilePath.startsWith("http") 
                ? media.FilePath 
                : window.location.origin + media.FilePath;
            
            allMedia.push({
                type: media.MediaType === "video" ? "video" : "image",
                src: url,
                isOld: true,
                mediaId: media.MediaID,
                index: allMedia.length
            });
        });
    }
    
    // 2. File mới
    if (window._editNewFiles) {
        window._editNewFiles.forEach((file, index) => {
            const url = URL.createObjectURL(file);
            const isVideo = file.type.startsWith("video");
            
            allMedia.push({
                type: isVideo ? "video" : "image",
                src: url,
                isNew: true,
                fileIndex: index,
                index: allMedia.length
            });
        });
    }
    
    if (allMedia.length === 0) return;
    
    // Điều chỉnh startIndex nếu cần
    let adjustedIndex = startIndex;
    if (adjustedIndex >= allMedia.length) {
        adjustedIndex = 0;
    }
    
    // Lưu vào global
    window._editMediaViewer = {
        list: allMedia,
        index: adjustedIndex
    };
    
    // Tạo viewer
    const old = document.getElementById("edit-media-viewer");
    if (old) old.remove();
    
    const wrap = document.createElement("div");
    wrap.id = "edit-media-viewer";
    wrap.className = "edit-media-viewer";
    
    wrap.innerHTML = `
        <div class="emv-overlay" onclick="closeEditMediaViewer()"></div>
        
        <div class="emv-container">
            <button class="emv-close" onclick="closeEditMediaViewer()">✕</button>
            
            <div class="emv-counter" id="emv-counter"></div>
            
            <div class="emv-nav">
                <button class="emv-prev" onclick="prevEditMedia()">❮</button>
                <button class="emv-next" onclick="nextEditMedia()">❯</button>
            </div>
            
            <div class="emv-media-container" id="emv-media-container"></div>
            
            <div class="emv-thumbnails" id="emv-thumbnails"></div>
        </div>
    `;
    
    document.body.appendChild(wrap);
    updateEditMediaViewer();
    updateEditThumbnails();
    
    // Chặn scroll body
    document.body.style.overflow = "hidden";
}

// Cập nhật viewer
function updateEditMediaViewer() {
    const container = document.getElementById("emv-media-container");
    const counter = document.getElementById("emv-counter");
    
    if (!container || !counter || !window._editMediaViewer) return;
    
    const viewer = window._editMediaViewer;
    const current = viewer.list[viewer.index];
    
    // Clear container
    container.innerHTML = '';
    
    // Update counter
    counter.textContent = `${viewer.index + 1}/${viewer.list.length}`;
    
    // Tạo media element
    if (current.type === "image") {
        const img = document.createElement("img");
        img.className = "emv-main-image";
        img.src = current.src;
        img.alt = `Ảnh ${viewer.index + 1}`;
        container.appendChild(img);
    } else {
        const video = document.createElement("video");
        video.className = "emv-main-video";
        video.src = current.src;
        video.controls = true;
        video.autoplay = true;
        container.appendChild(video);
    }
}

// Cập nhật thumbnails
function updateEditThumbnails() {
    const thumbContainer = document.getElementById("emv-thumbnails");
    if (!thumbContainer || !window._editMediaViewer) return;
    
    const viewer = window._editMediaViewer;
    
    thumbContainer.innerHTML = viewer.list.map((item, index) => `
        <div class="emv-thumb ${index === viewer.index ? 'active' : ''}" 
             onclick="goToEditMedia(${index})">
            ${item.type === "image" ? 
                `<img src="${item.src}" alt="Thumb ${index + 1}">` : 
                `<div class="emv-thumb-video">
                    <video src="${item.src}" muted></video>
                    <span class="emv-play-icon">▶</span>
                </div>`
            }
        </div>
    `).join('');
}

// Navigation functions
function prevEditMedia() {
    if (!window._editMediaViewer) return;
    const viewer = window._editMediaViewer;
    viewer.index = (viewer.index - 1 + viewer.list.length) % viewer.list.length;
    updateEditMediaViewer();
    updateEditThumbnails();
}

function nextEditMedia() {
    if (!window._editMediaViewer) return;
    const viewer = window._editMediaViewer;
    viewer.index = (viewer.index + 1) % viewer.list.length;
    updateEditMediaViewer();
    updateEditThumbnails();
}

function goToEditMedia(index) {
    if (!window._editMediaViewer) return;
    window._editMediaViewer.index = index;
    updateEditMediaViewer();
    updateEditThumbnails();
}

function closeEditMediaViewer() {
    const viewer = document.getElementById("edit-media-viewer");
    if (viewer) viewer.remove();
    
    // Giải phóng blob URLs
    if (window._editMediaViewer && window._editMediaViewer.list) {
        window._editMediaViewer.list.forEach(item => {
            if (item.isNew && item.src && item.src.startsWith('blob:')) {
                URL.revokeObjectURL(item.src);
            }
        });
    }
    
    window._editMediaViewer = null;
    document.body.style.overflow = "";
}
/**
 * Thêm CSS cho post notification
 */
function addPostNotificationStyles() {
    if (document.getElementById('post-notification-styles')) return;
    
    const style = document.createElement('style');
    style.id = 'post-notification-styles';
    style.textContent = `
        /* Post notification */
        .post-notification {
            position: fixed;
            top: 20px;
            right: 20px;
            background: #4caf50;
            color: white;
            padding: 15px 20px;
            border-radius: 8px;
            box-shadow: 0 6px 20px rgba(0, 0, 0, 0.2);
            z-index: 99999;
            display: flex;
            align-items: center;
            gap: 10px;
            animation: slideInRight 0.3s ease;
        }
        
        .post-notification.error {
            background: #f44336;
        }
        
        .post-notification.warning {
            background: #ff9800;
        }
        
        .post-notification.info {
            background: #2196f3;
        }
        
        .post-notification-icon {
            font-size: 20px;
        }
        
        @keyframes slideInRight {
            from {
                transform: translateX(100%);
                opacity: 0;
            }
            to {
                transform: translateX(0);
                opacity: 1;
            }
        }
        
        /* Animation cho post update */
        .post-updated {
            animation: highlightPost 2s ease;
        }
        
        @keyframes highlightPost {
            0% {
                background: rgba(33, 150, 243, 0.1);
                box-shadow: 0 0 0 0 rgba(33, 150, 243, 0.5);
            }
            50% {
                background: rgba(33, 150, 243, 0.2);
                box-shadow: 0 0 0 10px rgba(33, 150, 243, 0);
            }
            100% {
                background: transparent;
                box-shadow: none;
            }
        }
        
        /* Privacy badge cho bài viết chi tiết */
        .privacy-badge {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            background: #f0f2f5;
            padding: 4px 8px;
            border-radius: 12px;
            font-size: 12px;
            color: #65676b;
            margin-left: 8px;
        }
        
        .privacy-badge.public {
            background: #e3f2fd;
            color: #1976d2;
        }
        
        .privacy-badge.followers {
            background: #f3e5f5;
            color: #7b1fa2;
        }
        
        .privacy-badge.private {
            background: #ffebee;
            color: #d32f2f;
        }
    `;
    
    document.head.appendChild(style);
}

// Gọi hàm thêm styles
document.addEventListener('DOMContentLoaded', function() {
    addPostNotificationStyles();
});