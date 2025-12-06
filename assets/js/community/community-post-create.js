// community-post-create.js
// ========= PHẦN ĐĂNG BÀI VÀ PREVIEW MEDIA =========

// Lưu file chọn
window.SELECTED_FILES = [];

// Helper function kiểm tra an toàn
function isVideoFileSafe(file) {
    if (!file || typeof file !== 'object') return false;
    if (!file.type) return false;
    
    try {
        const fileType = String(file.type);
        return fileType.startsWith && fileType.startsWith("video");
    } catch (error) {
        return false;
    }
}

// Khi chọn ảnh
document.addEventListener("DOMContentLoaded", () => {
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

    // Lấy form và thiết lập sự kiện submit
    const form = document.getElementById("community-post-form");
    if (form) {
        form.addEventListener("submit", submitCommunityPost);
    }
});

// Xoá 1 ảnh
function removePreviewImage(index) {
    window.SELECTED_FILES.splice(index, 1);
    
    // Gọi renderCreatePreview để cập nhật UI
    renderCreatePreview();
    
    // Focus vào input để tiếp tục nhập
    const postInput = document.getElementById("community-content");
    if (postInput) postInput.focus();
}

// ========= PREVIEW MEDIA KHI ĐĂNG BÀI =========
function renderCreatePreview() {
    const wrap = document.getElementById("community-media-preview");
    if (!wrap) return;

    const files = window.SELECTED_FILES;
    
    // Xóa nút "Hủy tất cả" cũ trước khi render
    const oldClearBtn = document.querySelector('.clear-all-preview');
    if (oldClearBtn) oldClearBtn.remove();
    
    // Reset preview
    wrap.innerHTML = "";
    wrap.className = "media-preview-grid";
    
    if (files.length === 0) {
        wrap.style.display = "none";
        wrap.style.marginTop = "0";
        return; // DỪNG Ở ĐÂY nếu không có file
    }
    
    wrap.style.display = "grid";
    wrap.style.marginTop = "10px";

    // Render layout
    if (files.length === 1) {
        wrap.classList.add("grid-1");
        renderCreateMediaItem(files[0], 0, wrap);
        
    } else if (files.length === 2) {
        wrap.classList.add("grid-2");
        files.forEach((file, i) => renderCreateMediaItem(file, i, wrap));
        
    } else if (files.length === 3) {
        wrap.classList.add("grid-3");
        files.forEach((file, i) => renderCreateMediaItem(file, i, wrap));
        
    } else if (files.length === 4) {
        wrap.classList.add("grid-4");
        files.forEach((file, i) => renderCreateMediaItem(file, i, wrap));
        
    } else {
        wrap.classList.add("grid-many");
        
        files.slice(0, 6).forEach((file, i) => {
            const isLast = i === 5;
            const remaining = files.length - 6;
            
            // KIỂM TRA FILE TỒN TẠI
            if (!file || typeof file !== 'object') {
                console.warn('File không hợp lệ, bỏ qua:', file);
                return;
            }
            
            const itemDiv = document.createElement("div");
            itemDiv.className = `media-preview-item ${isLast ? 'overlay-item' : ''}`;
            
            itemDiv.addEventListener('click', function(e) {
                if (e.target.classList.contains('remove-preview-btn')) return;
                openPreviewMediaViewer(i);
            });
            
            const url = URL.createObjectURL(file);
            // SỬ DỤNG HÀM KIỂM TRA AN TOÀN
            const isVideo = isVideoFileSafe(file);
            
            itemDiv.innerHTML = `
                ${isVideo ? 
                    `<video src="${url}" muted controls class="media-preview-media"></video>` : 
                    `<img src="${url}" class="media-preview-media" alt="Preview">`
                }
                ${isLast && remaining > 0 ? 
                    `<div class="more-overlay">
                        <div class="more-text">+${remaining}</div>
                    </div>` : 
                    ""
                }
                <button class="remove-preview-btn" onclick="removePreviewImage(${i}); event.stopPropagation();">×</button>
            `;
            
            wrap.appendChild(itemDiv);
        });
    }
    
    // Chỉ thêm nút "Hủy tất cả" khi có file
    if (files.length > 0) {
        const clearAllBtn = document.createElement("button");
        clearAllBtn.className = "clear-all-preview";
        clearAllBtn.type = "button";
        clearAllBtn.innerHTML = "✕ Hủy tất cả ảnh";
        
        clearAllBtn.addEventListener('click', function(e) {
            e.preventDefault();
            e.stopPropagation();
            
            window.SELECTED_FILES = [];
            
            // GỌI LẠI renderCreatePreview để tự động xóa nút và preview
            renderCreatePreview();
            
            return false;
        });
        
        wrap.parentNode.insertBefore(clearAllBtn, wrap.nextSibling);
    }
}

// Hàm render từng media item (ĐỔI TÊN ĐỂ TRÁNH XUNG ĐỘT)
function renderCreateMediaItem(file, index, container) {
    // KIỂM TRA FILE TỒN TẠI
    if (!file || typeof file !== 'object') {
        console.warn('File không hợp lệ trong renderCreateMediaItem:', file);
        return;
    }
    
    const url = URL.createObjectURL(file);
    // SỬ DỤNG HÀM KIỂM TRA AN TOÀN
    const isVideo = isVideoFileSafe(file);
    
    const itemDiv = document.createElement("div");
    itemDiv.className = "media-preview-item";
    
    // Thêm data attribute để lưu thông tin
    itemDiv.dataset.index = index;
    itemDiv.dataset.isVideo = isVideo;
    itemDiv.dataset.url = url;
    
    // Thêm event click để mở viewer
    itemDiv.addEventListener('click', function(e) {
        // Không mở viewer nếu click vào nút xóa
        if (e.target.classList.contains('remove-preview-btn')) {
            return;
        }
        openPreviewMediaViewer(index);
    });
    
    itemDiv.innerHTML = `
        ${isVideo ? 
            `<video src="${url}" muted controls class="media-preview-media"></video>` : 
            `<img src="${url}" class="media-preview-media" alt="Preview">`
        }
        <button class="remove-preview-btn" onclick="removePreviewImage(${index}); event.stopPropagation();">×</button>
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

    try {
        const res = await fetch("/HeThongChamSocCaKoi/backend/api/community/posts/create.php", {
            method: "POST",
            body: fd
        });

        const data = await res.json();

        btn.disabled = false;
        btn.innerText = "Đăng bài";

        if (data.success) {
            // RESET HOÀN TOÀN FORM
            form.reset();
            window.SELECTED_FILES = [];
            
            // RESET PREVIEW
            const previewWrap = document.getElementById("community-media-preview");
            if (previewWrap) {
                previewWrap.innerHTML = "";
                previewWrap.className = "media-preview-grid";
                previewWrap.style.display = "none";
            }
            
            // XÓA NÚT "HỦY TẤT CẢ"
            const clearBtn = document.querySelector('.clear-all-preview');
            if (clearBtn) clearBtn.remove();
            
            // RESET INPUT FILE
            const mediaInput = document.getElementById("community-media");
            if (mediaInput) mediaInput.value = "";
            
            // TẢI LẠI FEED (KHÔNG THÔNG BÁO)
            loadCommunityFeed();
            
        } else {
            alert("Lỗi: " + data.error);
        }
    } catch (error) {
        btn.disabled = false;
        btn.innerText = "Đăng bài";
        console.error("Lỗi khi đăng bài:", error);
    }
}

function openPreviewMediaViewer(startIndex = 0) {
    const files = window.SELECTED_FILES;
    if (!files || files.length === 0) return;
    
    // Tạo media items từ TẤT CẢ files
    const mediaItems = files.map((file, index) => {
        const url = URL.createObjectURL(file);
        const isVideo = isVideoFileSafe(file); // Sử dụng hàm an toàn
        return {
            type: isVideo ? "video" : "image",
            src: url,
            index: index
        };
    });
    
    // Lưu vào global variable
    window._previewMediaSlider = {
        list: mediaItems,
        index: startIndex
    };
    
    // Tạo viewer
    const old = document.getElementById("preview-media-viewer");
    if (old) old.remove();
    
    const wrap = document.createElement("div");
    wrap.id = "preview-media-viewer";
    wrap.className = "preview-media-viewer";
    
    wrap.innerHTML = `
        <div class="pmv-overlay" onclick="closePreviewMediaViewer()"></div>
        
        <div class="pmv-container">
            <button class="pmv-close" onclick="closePreviewMediaViewer()">✕</button>
            
            <div class="pmv-nav">
                <button class="pmv-prev" onclick="prevPreviewMedia()">❮</button>
                <button class="pmv-next" onclick="nextPreviewMedia()">❯</button>
            </div>
            
            <div class="pmv-media-container" id="pmv-media-container">
                <!-- Media sẽ được load ở đây -->
            </div>
            
            <div class="pmv-thumbnails" id="pmv-thumbnails">
                <!-- Thumbnails -->
            </div>
        </div>
    `;
    
    document.body.appendChild(wrap);
    updatePreviewMediaSlider();
    updatePreviewThumbnails();
    
    // Chặn scroll body
    document.body.style.overflow = "hidden";
}

// Cập nhật media chính
function updatePreviewMediaSlider() {
    const container = document.getElementById("pmv-media-container");
    if (!container || !window._previewMediaSlider) return;
    
    const slider = window._previewMediaSlider;
    const current = slider.list[slider.index];
    
    container.innerHTML = '';
    
    if (current.type === "image") {
        const img = document.createElement("img");
        img.className = "pmv-main-image";
        img.src = current.src;
        img.alt = `Ảnh ${slider.index + 1}`;
        container.appendChild(img);
    } else {
        const video = document.createElement("video");
        video.className = "pmv-main-video";
        video.src = current.src;
        video.controls = true;
        video.autoplay = true;
        container.appendChild(video);
    }
    
    // Cập nhật số thứ tự
    const counter = document.querySelector('.pmv-counter');
    if (counter) {
        counter.textContent = `${slider.index + 1}/${slider.list.length}`;
    }
}

// Cập nhật thumbnails
function updatePreviewThumbnails() {
    const thumbContainer = document.getElementById("pmv-thumbnails");
    if (!thumbContainer || !window._previewMediaSlider) return;
    
    const slider = window._previewMediaSlider;
    
    thumbContainer.innerHTML = slider.list.map((item, index) => `
        <div class="pmv-thumb ${index === slider.index ? 'active' : ''}" 
             onclick="goToPreviewMedia(${index})">
            ${item.type === "image" ? 
                `<img src="${item.src}" alt="Thumb ${index + 1}">` : 
                `<div class="pmv-thumb-video">
                    <video src="${item.src}" muted></video>
                    <span class="pmv-play-icon">▶</span>
                </div>`
            }
        </div>
    `).join('');
}

// Navigation functions
function prevPreviewMedia() {
    if (!window._previewMediaSlider) return;
    const s = window._previewMediaSlider;
    s.index = (s.index - 1 + s.list.length) % s.list.length;
    updatePreviewMediaSlider();
    updatePreviewThumbnails();
}

function nextPreviewMedia() {
    if (!window._previewMediaSlider) return;
    const s = window._previewMediaSlider;
    s.index = (s.index + 1) % s.list.length;
    updatePreviewMediaSlider();
    updatePreviewThumbnails();
}

function goToPreviewMedia(index) {
    if (!window._previewMediaSlider) return;
    window._previewMediaSlider.index = index;
    updatePreviewMediaSlider();
    updatePreviewThumbnails();
}

function closePreviewMediaViewer() {
    const viewer = document.getElementById("preview-media-viewer");
    if (viewer) viewer.remove();
    
    // Giải phóng URL objects để tránh memory leak
    if (window._previewMediaSlider && window._previewMediaSlider.list) {
        window._previewMediaSlider.list.forEach(item => {
            if (item.src && item.src.startsWith('blob:')) {
                URL.revokeObjectURL(item.src);
            }
        });
    }
    
    window._previewMediaSlider = null;
    document.body.style.overflow = "";
}

// ========= HÀM MỞ MEDIA VIEWER CHO FEED =========
// Hàm này để dùng cho feed (có thể giữ trong main.js hoặc copy sang đây nếu cần)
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

function closeMediaViewer() {
    const v = document.getElementById("media-viewer");
    if (v) v.remove();
}