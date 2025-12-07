// --- GLOBAL VARIABLES ---
let confirmCallback = null;
let currentFishId = document.getElementById('current-fish-id') ? document.getElementById('current-fish-id').value : null;
let chatHistory = [{
    role: "ai",
    content: "Chào bạn! Tôi là trợ lý AI. Dựa trên kết quả phân tích, bạn cần hỗ trợ gì thêm không?"
}];

// --- UI ELEMENTS ---
const fileInput = document.getElementById('image-input');
const dropZone = document.getElementById('drop-zone');
const previewBox = document.getElementById('preview-box');
const previewImg = document.getElementById('preview-img');
const submitBtn = document.getElementById('submit-btn');
const btnText = document.getElementById('btn-text');
const btnIcon = document.getElementById('btn-icon');
const spinner = document.getElementById('loading-spinner');
const resultSection = document.getElementById('result-section');
const emptyState = document.getElementById('empty-state');
const skeleton = document.getElementById('skeleton-loading');
const chatMessages = document.getElementById('chat-messages');

// ================= CUSTOM MODAL LOGIC =================
function showCustomModal(type, title, message, callback = null) {
    const modal = document.getElementById('custom-modal-overlay');
    if (!modal) return;

    const iconBg = document.getElementById('modal-icon-bg');
    const icon = document.getElementById('modal-icon');
    const titleEl = document.getElementById('modal-title');
    const bodyEl = document.getElementById('modal-message');
    const actionsEl = document.getElementById('modal-actions');

    titleEl.innerText = title;
    bodyEl.innerText = message;
    
    // Reset classes
    iconBg.className = 'modal-icon-wrapper';
    icon.className = 'material-icons-round';
    actionsEl.innerHTML = '';
    confirmCallback = null;

    if (type === 'success' || type === 'info' || type === 'error') {
        iconBg.classList.add(type);
        icon.innerText = type === 'success' ? 'check_circle' : (type === 'error' ? 'error' : 'info');
        actionsEl.innerHTML = '<button onclick="closeModal(\'custom-modal-overlay\')" class="btn-primary">Đã hiểu</button>';
    } else if (type === 'confirm') {
        iconBg.classList.add(type);
        icon.innerText = 'help_outline';
        confirmCallback = callback;
        actionsEl.innerHTML = `
            <button onclick="closeModal('custom-modal-overlay')" class="btn-secondary">Hủy bỏ</button>
            <button onclick="executeConfirm()" class="btn-primary">Đồng ý</button>
        `;
    }

    modal.style.display = 'flex';
}

function executeConfirm() {
    if (confirmCallback) confirmCallback();
    closeModal('custom-modal-overlay');
}

function closeModal(id) {
    const el = document.getElementById(id);
    if (el) el.style.display = 'none';
}

// --- FILE UPLOAD & PREVIEW ---
if (fileInput) {
    fileInput.addEventListener('change', function() {
        const file = this.files[0];
        if (file) {
            if (file.size > 10 * 1024 * 1024) {
                showCustomModal('error', 'Lỗi Ảnh', 'Ảnh quá lớn! Vui lòng chọn ảnh dưới 10MB');
                this.value = '';
                return;
            }
            
            if (!file.type.startsWith('image/')) {
                showCustomModal('error', 'Lỗi Ảnh', 'Vui lòng chọn file ảnh hợp lệ');
                this.value = '';
                return;
            }

            const reader = new FileReader();
            reader.onload = function(e) {
                if(previewImg) previewImg.src = e.target.result;
                if(dropZone) dropZone.style.display = 'none';
                if(previewBox) previewBox.style.display = 'block';
                if(submitBtn) submitBtn.disabled = false;
            };
            reader.readAsDataURL(file);
        } else {
            if(submitBtn) submitBtn.disabled = true;
        }
    });
}

// --- DRAG & DROP (Viết lại tường minh để tránh lỗi cú pháp) ---
function initDragDrop() {
    if (!dropZone) return;

    function preventDefaults(e) {
        e.preventDefault();
        e.stopPropagation();
    }

    // Thêm event listener riêng lẻ thay vì dùng loop mảng để tránh lỗi ASI
    dropZone.addEventListener('dragenter', preventDefaults, false);
    dropZone.addEventListener('dragover', preventDefaults, false);
    dropZone.addEventListener('dragleave', preventDefaults, false);
    dropZone.addEventListener('drop', preventDefaults, false);

    dropZone.addEventListener('dragenter', function() {
        dropZone.classList.add('dragover');
    });

    dropZone.addEventListener('dragover', function() {
        dropZone.classList.add('dragover');
    });

    dropZone.addEventListener('dragleave', function() {
        dropZone.classList.remove('dragover');
    });

    dropZone.addEventListener('drop', function(e) {
        dropZone.classList.remove('dragover');
        const files = e.dataTransfer.files;
        if (files.length && fileInput) {
            fileInput.files = files;
            // Kích hoạt event change thủ công
            const event = new Event('change');
            fileInput.dispatchEvent(event);
        }
    });
}
// Gọi hàm khởi tạo
initDragDrop();


// --- FORM SUBMISSION ---
const form = document.getElementById('scanForm');
if (form) {
    form.addEventListener('submit', handleFormSubmit);
}

async function handleFormSubmit(e) {
    e.preventDefault();
    
    if (!fileInput.files[0]) {
        showCustomModal('error', 'Thiếu Ảnh', 'Vui lòng tải lên ảnh cá Koi để phân tích.');
        return;
    }

    if (skeleton) skeleton.style.display = 'block';
    if (resultSection) resultSection.innerHTML = '';
    if (emptyState) emptyState.style.display = 'none';
    
    submitBtn.disabled = true;
    btnText.textContent = "Đang phân tích...";
    btnIcon.style.display = 'none';
    spinner.style.display = 'block';

    const formData = new FormData();
    formData.append('image', fileInput.files[0]);
    
    try {
        const response = await fetch('/HeThongChamSocCaKoi/backend/api/ai/detect.php', {
            method: 'POST',
            body: formData
        });

        const data = await response.json();
        
        if (!data.success) {
            throw new Error(data.message || data.error || 'Phản hồi không hợp lệ từ AI Server.');
        }

        renderResults(data);

    } catch (error) {
        console.error("Analysis Error:", error);
        showCustomModal('error', 'Lỗi Phân Tích', `Không thể hoàn tất phân tích. Lỗi: ${error.message}`);
        
        if (resultSection) resultSection.innerHTML = `
            <div class="alert-box error" style="display:flex;">
                <span class="material-icons-round">error</span>
                <b>Lỗi Phân Tích:</b> ${error.message}
            </div>
        `;
        if (emptyState) emptyState.style.display = 'none';
        
    } finally {
        if (skeleton) skeleton.style.display = 'none';
        submitBtn.disabled = false;
        btnText.textContent = "Phân tích ngay";
        btnIcon.style.display = 'block';
        spinner.style.display = 'none';
        
        if (resultSection && resultSection.children.length > 0) {
            resultSection.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }
    }
}

// --- RENDER RESULTS ---
function renderResults(data) {
    window.analysisResult = data;
    window.detectedDiseases = data.detections.map(d => d.class_name);
    
    chatHistory = [{
        role: "ai",
        content: "Chào bạn! Tôi là trợ lý AI. Dựa trên kết quả phân tích, bạn cần hỗ trợ gì thêm không?"
    }];
    renderChatMessages();

    let htmlContent = '';
    const detectionCount = data.detections.length;
    
    const statusBadge = document.getElementById('status-badge');
    if (statusBadge) {
        statusBadge.className = 'status-badge';
        if (detectionCount > 0) {
            statusBadge.classList.add('status-danger');
            statusBadge.textContent = 'Nghi ngờ có bệnh';
        } else {
            statusBadge.classList.add('status-safe');
            statusBadge.textContent = 'Cá khỏe mạnh';
        }
    }
    
    if (detectionCount > 0) {
        htmlContent += `
            <div class="warning-box-sticky" id="disease-warning-box">
                <div class="title">
                    <span class="material-icons-round">warning</span>
                    Phát hiện <strong>${detectionCount}</strong> dấu hiệu nghi ngờ!
                </div>
                <div class="message">
                    Vui lòng: 
                    <ul style="list-style-type:disc; margin-left: 20px; font-weight:600; font-size: 0.9em;">
                        <li>Cách ly cá (nếu nghi ngờ bệnh lây lan).</li>
                        <li>Bấm "Lưu hồ sơ bệnh án" để ghi lại lịch sử.</li>
                        <li>Lập phác đồ điều trị bằng AI.</li>
                    </ul>
                </div>
            </div>
        `;
        const saveBtn = document.getElementById('save-result-btn');
        if (saveBtn) saveBtn.style.display = currentFishId ? 'flex' : 'none';
        
    } else {
        htmlContent += `
            <div class="success-box">
                <span class="material-icons-round">check_circle</span>
                <div>
                    <strong>Không phát hiện dấu hiệu bệnh</strong>
                    <p>Cá có vẻ khỏe mạnh! Hãy tiếp tục quan sát và duy trì chất lượng nước tốt.</p>
                </div>
            </div>
        `;
        const saveBtn = document.getElementById('save-result-btn');
        if (saveBtn) saveBtn.style.display = currentFishId ? 'flex' : 'none';
    }
    
    if (detectionCount > 0) {
        data.detections.forEach(det => {
            htmlContent += `
                <div class="detection-card critical">
                    <div class="det-title" style="color: #ef4444;">
                        <span>${det.class_name}</span>
                        <span class="det-conf">Độ tin cậy: ${Math.round(det.confidence * 100)}%</span>
                    </div>
                    <div class="det-desc">${det.description || 'Cần kiểm tra kỹ'}</div>
                </div>
            `;
        });
    } else {
        htmlContent += `
            <div class="detection-card">
                <div class="det-title" style="color: var(--primary);">Đánh giá tổng quan</div>
                <div class="det-desc">AI không nhận thấy tổn thương hay bất thường trên thân, mắt, vây hoặc da cá trong ảnh.</div>
            </div>
        `;
    }

    htmlContent += `
        <div class="result-img-section">
            <p class="img-label">Kết quả AI phân tích (Click để phóng to):</p>
            <div class="result-img-box">
                <img src="data:image/jpg;base64,${data.annotated_image}" alt="Detected">
            </div>
        </div>
    `;

    htmlContent += `
        <button class="save-result-btn" id="save-result-btn" onclick="saveResultToProfile()" style="display:${currentFishId ? 'flex' : 'none'};">
            <span class="material-icons-round">save</span> Lưu vào hồ sơ bệnh án
        </button>

        <div class="gemini-section">
            <button id="btn-get-advice" class="btn-gemini" onclick="getGeminiAdvice()">
                <span class="material-icons-round">auto_awesome</span>
                Lập phác đồ điều trị bằng AI
            </button>
            <div id="gemini-advice-box" class="gemini-result-box"></div>
            <div class="chat-container">
                <div class="chat-header">
                    <span class="material-icons-round">smart_toy</span> Trợ lý AI (Koi Doctor)
                </div>
                <div class="chat-messages" id="chat-messages"></div>
                <div class="chat-input-area">
                    <input id="chat-input" class="chat-input" placeholder="Hỏi thêm về bệnh...">
                    <button class="btn-send" onclick="sendChatMessage()">
                        <span class="material-icons-round">send</span>
                    </button>
                </div>
            </div>
        </div>
    `;

    resultSection.innerHTML = htmlContent;
    renderChatMessages();
}

// --- GEMINI & CHAT ---
async function getGeminiAdvice() {
    const btn = document.getElementById('btn-get-advice');
    const box = document.getElementById('gemini-advice-box');
    const overlay = document.getElementById('gemini-overlay');

    if (!window.detectedDiseases || window.detectedDiseases.length === 0) {
        box.innerHTML = '<h4>💡 Tư vấn của Koi Doctor AI:</h4><p>Cá khỏe mạnh! Tuy nhiên, bạn có thể hỏi AI về các biện pháp phòng ngừa.</p>';
        box.style.display = 'block';
        box.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        return;
    }

    overlay.style.display = "flex";
    btn.disabled = true;
    
    try {
        const response = await fetch('/HeThongChamSocCaKoi/backend/api/ai/gemini_health.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                action: 'treatment',
                diseases: window.detectedDiseases
            })
        });

        const data = await response.json();
        if (!data.success) throw new Error(data.error || 'Lỗi API');

        const clean = data.response.replace(/```html/gi, "").replace(/```/g, "").trim();
        box.innerHTML = `<h4>📋 Phác đồ điều trị AI:</h4>${clean}`;
        box.style.display = 'block';
        box.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    } catch (error) {
        box.innerHTML = `<p style="color:#dc2626"><b>⚠️ Lỗi:</b> ${error.message}</p>`;
        box.style.display = 'block';
    } finally {
        overlay.style.display = "none"; 
        btn.disabled = false;
        btn.innerHTML = '<span class="material-icons-round">auto_awesome</span> Lập lại phác đồ';
    }
}

async function sendChatMessage() {
    const input = document.getElementById('chat-input');
    const userText = input.value.trim();
    if (!userText) return;

    appendMessage(userText, 'user');
    chatHistory.push({ role: "user", content: userText });
    input.value = '';
    input.disabled = true;
    
    const loadingId = appendMessage('<div class="typing-loader"><div></div><div></div><div></div></div>', "loading");

    try {
        const response = await fetch('/HeThongChamSocCaKoi/backend/api/ai/gemini_health.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                action: 'chat',
                diseases: window.detectedDiseases || [],
                message: userText
            })
        });

        const data = await response.json();
        if (!data.success) throw new Error(data.error);

        const aiBubble = document.getElementById(loadingId);
        if (aiBubble) {
            aiBubble.className = "msg msg-ai";
            aiBubble.innerHTML = data.response;
            chatHistory.push({ role: "ai", content: data.response });
        }
    } catch (error) {
        document.getElementById(loadingId).innerHTML = "Lỗi kết nối. Vui lòng thử lại.";
    } finally {
        input.disabled = false;
        input.focus();
        chatMessages.scrollTop = chatMessages.scrollHeight;
    }
}

function renderChatMessages() {
    if(!chatMessages) return;
    chatMessages.innerHTML = '';
    chatHistory.forEach(msg => {
        const div = document.createElement('div');
        div.className = `msg ${msg.role === 'user' ? 'msg-user' : 'msg-ai'}`;
        div.innerHTML = msg.content;
        chatMessages.appendChild(div);
    });
    chatMessages.scrollTop = chatMessages.scrollHeight;
}

function appendMessage(text, sender) {
    if(!chatMessages) return;
    const div = document.createElement('div');
    const id = 'msg-' + Math.random().toString(36).substr(2, 9);
    div.className = `msg ${sender === 'user' ? 'msg-user' : (sender === 'loading' ? 'msg-loading' : 'msg-ai')}`;
    div.id = id;
    div.innerHTML = text;
    chatMessages.appendChild(div);
    chatMessages.scrollTop = chatMessages.scrollHeight;
    return id;
}

// --- INIT & UTILS ---
if (document.getElementById('chat-input')) {
    document.getElementById('chat-input').addEventListener('keydown', function (e) {
        if (e.key === "Enter" && !e.shiftKey) {
            e.preventDefault();
            sendChatMessage();
        }
    });
}

document.addEventListener('click', (e) => {
    if (e.target.matches('.result-img-box img')) {
        const lightbox = document.createElement('div');
        lightbox.style.cssText = `position:fixed;top:0;left:0;right:0;bottom:0;background:rgba(0,0,0,0.95);display:flex;align-items:center;justify-content:center;z-index:9999;cursor:zoom-out;animation:fadeIn 0.2s ease;`;
        const img = document.createElement('img');
        img.src = e.target.src;
        img.style.cssText = `max-width:95vw;max-height:95vh;border-radius:8px;box-shadow:0 20px 60px rgba(0,0,0,0.7);object-fit:contain;`;
        lightbox.appendChild(img);
        document.body.appendChild(lightbox);
        lightbox.addEventListener('click', () => { setTimeout(() => lightbox.remove(), 100); });
    }
});

async function saveResultToProfile() {
    const btn = document.querySelector('.save-result-btn');
    if(!currentFishId) {
        showCustomModal('error', 'Lỗi', "Không tìm thấy thông tin cá! Vui lòng chọn cá.");
        return;
    }
    if (!window.analysisResult || !window.analysisResult.success) {
        showCustomModal('error', 'Lỗi Lưu', "Không có kết quả hợp lệ.");
        return;
    }
    
    const originalText = btn.innerHTML;
    btn.innerHTML = `<div class="spinner-sm" style="margin-right:10px;"></div> Đang lưu...`;
    btn.disabled = true;

    try {
        const summary = (window.detectedDiseases && window.detectedDiseases.length > 0)
            ? "Phát hiện bệnh: " + window.detectedDiseases.join(', ')
            : "Cá khỏe mạnh";

        const response = await fetch('/HeThongChamSocCaKoi/backend/api/ai/save_analysis.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                fish_id: currentFishId,
                result: window.analysisResult,
                diseases: window.detectedDiseases,
                summary: summary
            })
        });
        const data = await response.json();
        
        if(data.success) {
            btn.innerHTML = `<span class="material-icons-round">check_circle</span> Đã lưu!`;
            showCustomModal('confirm', 'Lưu thành công', 'Hồ sơ đã được lưu. Quay lại trang quản lý?', () => {
                 window.location.href = document.querySelector('.back-button')?.href.split('?')[0] || '/HeThongChamSocCaKoi/frontend/customer/kois.php';
            });
        } else {
            throw new Error(data.error);
        }
    } catch(err) {
        showCustomModal('error', 'Lỗi', err.message);
        btn.innerHTML = originalText;
        btn.disabled = false;
    }
}

// Fish Selection Logic
let koiList = [];
async function loadKoiList() {
    try {
        const response = await fetch('/HeThongChamSocCaKoi/backend/api/customer/kois/list_by_user.php');
        const data = await response.json();
        if(data.success) {
            koiList = data.kois;
            const modal = document.getElementById('select-fish-modal');
            const listContainer = document.getElementById('fish-list-container');
            if(listContainer) {
                if(koiList.length === 0) listContainer.innerHTML = '<p class="text-center text-slate-500">Chưa có cá nào.</p>';
                else {
                    listContainer.innerHTML = koiList.map(koi => `
                        <div class="fish-option" onclick="selectFish(${koi.FishID}, '${koi.Name}', '${koi.ImageURL || ''}')">
                            <img src="${koi.ImageURL || 'https://placehold.co/100'}" class="w-12 h-12 rounded-full object-cover">
                            <div><div class="font-bold text-slate-800">${koi.Name}</div><div class="text-xs text-slate-500">${koi.PondName}</div></div>
                        </div>
                    `).join('');
                }
            }
            if(modal) modal.style.display = 'flex';
        }
    } catch(err) {
        showCustomModal('error', 'Lỗi', 'Không thể tải danh sách cá.');
    }
}

function selectFish(id, name, imgUrl) {
    currentFishId = id;
    closeModal('select-fish-modal');
    
    const contextCard = document.getElementById('fish-context-card');
    if(contextCard) {
        contextCard.style.display = 'flex';
        document.getElementById('fish-avatar').src = imgUrl || 'https://placehold.co/100';
        document.getElementById('fish-name-display').textContent = name;
        const hiddenInput = document.getElementById('current-fish-id');
        if(hiddenInput) hiddenInput.value = id;
    }
    
    const saveBtn = document.getElementById('save-result-btn');
    if (saveBtn) saveBtn.style.display = 'flex';
    
    showCustomModal('success', 'Đã chọn', `Đang khám cho cá: ${name}`);
}

// Init
document.addEventListener('DOMContentLoaded', () => {
    if (!currentFishId || currentFishId === 'null') {
        const selectBtn = document.getElementById('btn-select-fish');
        if (selectBtn) {
            selectBtn.style.display = 'inline-flex';
            selectBtn.addEventListener('click', loadKoiList);
        }
        const saveBtn = document.getElementById('save-result-btn');
        if (saveBtn) saveBtn.style.display = 'none';
        
        if (emptyState) {
            emptyState.innerHTML = `<div class="material-icons-round empty-icon">image_search</div><p style="font-weight:700;">Bạn chưa chọn cá Koi để khám.</p>`;
        }
    }
});

// Expose global functions
window.getGeminiAdvice = getGeminiAdvice;
window.sendChatMessage = sendChatMessage;
window.saveResultToProfile = saveResultToProfile;
window.closeModal = closeModal;
window.selectFish = selectFish;
window.executeConfirm = executeConfirm;