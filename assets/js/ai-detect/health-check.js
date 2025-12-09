/**************************************
 * GLOBAL VARIABLES
 **************************************/
let confirmCallback = null;
let currentFishId = document.getElementById('current-fish-id')
    ? document.getElementById('current-fish-id').value
    : null;

let chatHistory = [
    {
        role: "ai",
        content: "Chào bạn! Tôi là trợ lý AI. Dựa trên kết quả phân tích, bạn cần hỗ trợ gì thêm không?"
    }
];

/**************************************
 * UI ELEMENT PLACEHOLDERS
 **************************************/
let fileInput, dropZone, previewBox, previewImg, submitBtn, btnText, btnIcon,
    spinner, resultSection, emptyState, skeleton, chatMessages;

/**************************************
 * CUSTOM MODAL
 **************************************/
function showCustomModal(type, title, message, callback = null) {
    const modal = document.getElementById("custom-modal-overlay");
    if (!modal) return;

    const iconBg = document.getElementById("modal-icon-bg");
    const icon = document.getElementById("modal-icon");
    const titleEl = document.getElementById("modal-title");
    const bodyEl = document.getElementById("modal-message");
    const actionsEl = document.getElementById("modal-actions");

    titleEl.innerText = title;
    bodyEl.innerText = message;

    iconBg.className = "modal-icon-wrapper";
    icon.className = "material-icons-round";
    actionsEl.innerHTML = "";
    confirmCallback = null;

    if (type === "success" || type === "info" || type === "error") {
        iconBg.classList.add(type);
        icon.innerText =
            type === "success" ? "check_circle" : type === "error" ? "error" : "info";

        actionsEl.innerHTML = `
            <button onclick="closeModal('custom-modal-overlay')" class="btn-primary">Đã hiểu</button>
        `;

    } else if (type === "confirm") {
        iconBg.classList.add("confirm");
        icon.innerText = "help_outline";
        confirmCallback = callback;

        actionsEl.innerHTML = `
            <button onclick="closeModal('custom-modal-overlay')" class="btn-secondary">Hủy bỏ</button>
            <button onclick="executeConfirm()" class="btn-primary">Đồng ý</button>
        `;
    }

    modal.style.display = "flex";
}

function executeConfirm() {
    if (confirmCallback) confirmCallback();
    closeModal("custom-modal-overlay");
}

function closeModal(id) {
    const modal = document.getElementById(id);
    if (modal) modal.style.display = "none";
}

/**************************************
 * FILE INPUT + PREVIEW
 **************************************/
function initFileInput() {
    if (!fileInput) return;

    fileInput.addEventListener("change", () => {
        const file = fileInput.files[0];
        if (!file) {
            submitBtn.disabled = true;
            return;
        }

        if (file.size > 10 * 1024 * 1024) {
            showCustomModal("error", "Lỗi Ảnh", "Ảnh quá lớn! Vui lòng chọn ảnh dưới 10MB");
            fileInput.value = "";
            return;
        }

        if (!file.type.startsWith("image/")) {
            showCustomModal("error", "Lỗi Ảnh", "Vui lòng chọn file ảnh hợp lệ");
            fileInput.value = "";
            return;
        }

        const reader = new FileReader();
        reader.onload = (e) => {
            previewImg.src = e.target.result;
            dropZone.style.display = "none";
            previewBox.style.display = "block";
            submitBtn.disabled = false;
        };
        reader.readAsDataURL(file);
    });
}

/**************************************
 * DRAG & DROP
 **************************************/
function initDragDrop() {
    if (!dropZone) return;

    const prevent = (e) => {
        e.preventDefault();
        e.stopPropagation();
    };

    dropZone.addEventListener("dragenter", prevent);
    dropZone.addEventListener("dragover", prevent);
    dropZone.addEventListener("dragleave", prevent);
    dropZone.addEventListener("drop", prevent);

    dropZone.addEventListener("dragenter", () => dropZone.classList.add("dragover"));
    dropZone.addEventListener("dragover", () => dropZone.classList.add("dragover"));
    dropZone.addEventListener("dragleave", () => dropZone.classList.remove("dragover"));

    dropZone.addEventListener("drop", (e) => {
        dropZone.classList.remove("dragover");
        const files = e.dataTransfer.files;
        if (files.length) {
            fileInput.files = files;
            fileInput.dispatchEvent(new Event("change"));
        }
    });
}

/**************************************
 * FORM SUBMISSION (AJAX)
 **************************************/
function initFormSubmit() {
    document.getElementById("scanForm").addEventListener("submit", handleFormSubmit);
}

async function handleFormSubmit(e) {
    e.preventDefault();

    if (!fileInput.files[0]) {
        showCustomModal("error", "Thiếu Ảnh", "Vui lòng tải ảnh lên để phân tích.");
        return;
    }

    if (skeleton) skeleton.style.display = "block";
    resultSection.innerHTML = "";
    emptyState.style.display = "none";
    
    // Hide disease widget during analysis
    const diseaseWidget = document.getElementById("disease-widget");
    if (diseaseWidget) diseaseWidget.style.display = "none";
    
    // Start laser scanning effect
    if (previewBox) previewBox.classList.add("scanning");

    submitBtn.disabled = true;
    btnText.textContent = "Đang phân tích...";
    btnIcon.style.display = "none";
    spinner.style.display = "block";

    const formData = new FormData();
    formData.append("image", fileInput.files[0]);

    try {
        const response = await fetch(
            "/HeThongChamSocCaKoi/backend/api/ai/detect.php",
            { method: "POST", body: formData }
        );

        const data = await response.json();
        if (!data.success) throw new Error(data.error || "Phân tích thất bại");

        renderResults(data);

    } catch (err) {
        showCustomModal("error", "Lỗi phân tích", err.message);
        resultSection.innerHTML = `
            <div class="alert-box error">
                <span class="material-icons-round">error</span>
                ${err.message}
            </div>`;
        
        // Show disease widget again on error
        const diseaseWidget = document.getElementById("disease-widget");
        if (diseaseWidget) diseaseWidget.style.display = "block";
        if (emptyState) emptyState.style.display = "block";
        
    } finally {
        skeleton.style.display = "none";
        submitBtn.disabled = false;
        btnText.textContent = "Phân tích ngay";
        btnIcon.style.display = "block";
        spinner.style.display = "none";
        
        // Stop laser scanning effect
        if (previewBox) previewBox.classList.remove("scanning");
    }
}

/**************************************
 * RENDER RESULTS
 **************************************/
function renderResults(data) {
    window.analysisResult = data;
    window.detectedDiseases = data.detections.map((d) => d.display_name);

    chatHistory = [
        { role: "ai", content: "Chào bạn! Tôi là trợ lý AI. Tôi có thể hỗ trợ gì thêm?" }
    ];

    let html = "";

    const count = data.detections.length;

    // Update badge
    const badge = document.getElementById("status-badge");
    if (badge) {
        badge.className = "status-badge";
        if (count > 0) {
            badge.classList.add("status-danger");
            badge.textContent = "Nghi ngờ bệnh";
        } else {
            badge.classList.add("status-safe");
            badge.textContent = "Cá khỏe mạnh";
        }
    }

    // Render detections
    data.detections.forEach((det, index) => {
        const severity = det.severity || 'Rất cao';
        const severityClass = severity.toLowerCase().replace(/\s+/g, '-');
        html += `
        <div class="detection-card critical">
            <div class="det-header">
                <div class="det-title-row">
                    <span class="material-icons-round warning-icon">warning</span>
                    <h3 class="det-name">${det.display_name}</h3>
                </div>
                <span class="det-conf">${Math.round(det.confidence * 100)}%</span>
            </div>
            <div class="severity-bar-container">
                <span class="severity-label">Mức độ nguy hiểm</span>
                <span class="severity-value">${severity}</span>
            </div>
            <div class="severity-bar ${severityClass}">
                <div class="severity-fill"></div>
            </div>
            <button class="accordion-toggle" onclick="toggleAccordion('det-${index}')">
                <span class="material-icons-round accordion-icon">expand_more</span>
                Xem chi tiết & Lưu ý quan trọng
            </button>
            <div class="accordion-content" id="det-${index}">
                <div class="det-advice-section">
                    <h4 class="advice-title">Lời khuyên ngắn gọn:</h4>
                    <div class="det-desc">${det.description || "Không có mô tả"}</div>
                </div>
                <div class="disclaimer-box">
                    <span class="material-icons-round">warning</span>
                    <div>
                        <strong>LƯU Ý QUAN TRỌNG:</strong>
                        <p>Đây chỉ là kết quả phân tích tự động từ AI dựa trên hình ảnh, <strong>không có giá trị thay thế chẩn đoán của bác sĩ thú y</strong>.</p>
                        <p style="margin:6px 0 0 0;">Độ chính xác phụ thuộc vào chất lượng ảnh (ánh sáng, góc chụp, độ nét).</p>
                        <p style="margin:6px 0 0 0;">Nếu cá có biểu hiện bơi lệch đổ, bỏ ăn hoặc tình trạng xấu đi nhanh, vui lòng liên hệ chuyên gia ngay lập tức.</p>
                    </div>
                </div>
            </div>
        </div>`;
    });

    // If no disease detected - show healthy card
    if (count === 0) {
        html += `
        <div class="detection-card healthy">
            <div class="det-header">
                <div class="det-title-row">
                    <span class="material-icons-round success-icon">check_circle</span>
                    <h3 class="det-name healthy">Cá khỏe mạnh</h3>
                </div>
                <span class="det-conf">Tốt</span>
            </div>
            <div class="severity-bar-container">
                <span class="severity-label">Tình trạng sức khỏe</span>
                <span class="severity-value healthy">Rất tốt</span>
            </div>
            <div class="severity-bar healthy">
                <div class="severity-fill"></div>
            </div>
            <div class="det-summary-text">AI không phát hiện dấu hiệu bệnh tật nào trên cơ thể cá. Cá có vẻ khỏe mạnh và không có vết thương hoặc bất thường nào đáng lo ngại.</div>
            <button class="accordion-toggle" onclick="toggleAccordion('det-healthy')">
                <span class="material-icons-round accordion-icon">expand_more</span>
                Xem chi tiết & Lưu ý quan trọng
            </button>
            <div class="accordion-content" id="det-healthy">
                <div class="disclaimer-box healthy">
                    <span class="material-icons-round">info</span>
                    <div>
                        <strong>LƯU Ý QUAN TRỌNG:</strong>
                        <p>Kết quả "khỏe mạnh" không đảm bảo 100% cá không có vấn đề. AI chỉ phân tích dựa trên hình ảnh bề ngoài.</p>
                        <p style="margin:6px 0 0 0;">Một số bệnh nội tạng, ký sinh trùng bên trong hoặc vấn đề về chất lượng nước có thể không nhìn thấy được qua ảnh.</p>
                        <p style="margin:6px 0 0 0;">Vẫn nên theo dõi hành vi cá hàng ngày: ăn uống, bơi lội, và kiểm tra định kỳ chất lượng nước.</p>
                    </div>
                </div>
            </div>
        </div>`;
    }

    // Annotated image
    html += `
        <div class="result-img-section">
            <p class="img-label">Vùng bệnh được AI đánh dấu:</p>
            <div class="result-img-box">
                <img src="data:image/jpg;base64,${data.annotated_image}">
            </div>
        </div>`;

    // Save button
    html += `
        <button class="save-result-btn" id="save-result-btn"
            onclick="saveResultToProfile()"
            style="display:${currentFishId ? "flex" : "none"};">
            <span class="material-icons-round">save</span>
            Lưu vào hồ sơ cá
        </button>`;

    // Gemini + Chat
    html += `
    <div class="gemini-section">
        <button class="btn-gemini" onclick="getGeminiAdvice()">
            <span class="material-icons-round">auto_awesome</span>
            Lập phác đồ điều trị
        </button>

        <div id="gemini-advice-box" class="gemini-result-box"></div>

        <div class="chat-container">
            <div class="chat-header">
                <span class="material-icons-round">smart_toy</span> Trợ lý AI
            </div>
            <div class="chat-messages" id="chat-messages"></div>
            <div class="chat-input-area">
                <input id="chat-input" class="chat-input" placeholder="Hỏi về bệnh...">
                <button class="btn-send" onclick="sendChatMessage()">
                    <span class="material-icons-round">send</span>
                </button>
            </div>
        </div>
    </div>`;

    if (resultSection) {
        resultSection.innerHTML = html;
        resultSection.style.display = "block";
    }
    
    // Render chat after HTML is inserted
    setTimeout(() => renderChatMessages(), 100);
}

/**************************************
 * CHATBOT — UNIFIED appendMessage()
 **************************************/
function appendMessage(text, sender) {
    const msgContainer = document.getElementById("chat-messages");
    const div = document.createElement("div");

    const id = crypto.randomUUID();

    if (sender === "ai") div.className = "msg msg-ai";
    else if (sender === "user") div.className = "msg msg-user";
    else if (sender === "loading") div.className = "msg msg-loading";

    div.id = id;
    div.innerHTML = text;

    msgContainer.appendChild(div);
    msgContainer.scrollTop = msgContainer.scrollHeight;

    return id;
}

function renderChatMessages() {
    const box = document.getElementById("chat-messages");
    if (!box) return;
    
    box.innerHTML = "";
    chatHistory.forEach((m) => {
        const div = document.createElement("div");
        div.className = "msg " + (m.role === "user" ? "msg-user" : "msg-ai");
        div.innerHTML = m.content;
        box.appendChild(div);
    });
    box.scrollTop = box.scrollHeight;
}

/**************************************
 * ▶️ ADDING THE MISSING FUNCTION HERE
 **************************************/
function initChatInput() {
    const chatInput = document.getElementById("chat-input");
    if (!chatInput) return;

    chatInput.addEventListener("keydown", function (e) {
        if (e.key === "Enter") {
            e.preventDefault();
            sendChatMessage();
        }
    });
}

/**************************************
 * SEND CHAT MESSAGE
 **************************************/
async function sendChatMessage() {
    const input = document.getElementById("chat-input");
    const text = input.value.trim();
    if (!text) return;

    appendMessage(text, "user");
    chatHistory.push({ role: "user", content: text });

    input.value = "";
    input.disabled = true;

    const loadingId = appendMessage(
        `<div class="typing-loader"><div></div><div></div><div></div></div>`,
        "loading"
    );

    try {
        const response = await fetch(
            "/HeThongChamSocCaKoi/backend/api/ai/gemini_health.php",
            {
                method: "POST",
                headers: { "Content-Type": "application/json" },
                body: JSON.stringify({
                    action: "chat",
                    diseases: window.detectedDiseases || [],
                    message: text
                })
            }
        );

        const data = await response.json();
        const bubble = document.getElementById(loadingId);

        if (!data.success) throw new Error(data.error);

        bubble.className = "msg msg-ai";
        bubble.innerHTML = data.response;
        chatHistory.push({ role: "ai", content: data.response });

    } catch (err) {
        document.getElementById(loadingId).innerHTML = "Lỗi kết nối!";
    } finally {
        input.disabled = false;
        input.focus();
    }
}

/**************************************
 * GEMINI – TREATMENT PLAN
 **************************************/
async function getGeminiAdvice() {
    const box = document.getElementById("gemini-advice-box");
    const overlay = document.getElementById("gemini-overlay");

    overlay.style.display = "flex";

    try {
        const res = await fetch(
            "/HeThongChamSocCaKoi/backend/api/ai/gemini_health.php",
            {
                method: "POST",
                headers: { "Content-Type": "application/json" },
                body: JSON.stringify({
                    action: "treatment",
                    diseases: window.detectedDiseases || []
                })
            }
        );

        const data = await res.json();
        if (!data.success) throw new Error(data.error);

        box.innerHTML = `<h4>📋 Phác đồ điều trị:</h4>${data.response}`;
        box.style.display = "block";
        box.scrollIntoView({ behavior: "smooth" });

    } catch (err) {
        box.innerHTML = `<p style="color:red;">${err.message}</p>`;
    } finally {
        overlay.style.display = "none";
    }
}

/**************************************
 * LIGHTBOX IMAGE
 **************************************/
function initImageLightbox() {
    document.addEventListener("click", (e) => {
        if (!e.target.matches(".result-img-box img")) return;

        const lightbox = document.createElement("div");
        lightbox.style.cssText = `
            position:fixed; inset:0; background:rgba(0,0,0,0.9);
            display:flex; justify-content:center; align-items:center;
            cursor:zoom-out; z-index:9999;
        `;

        const img = document.createElement("img");
        img.src = e.target.src;
        img.style.cssText = `
            max-width:90vw; max-height:90vh; border-radius:8px;
        `;

        lightbox.appendChild(img);
        document.body.appendChild(lightbox);
        lightbox.addEventListener("click", () => lightbox.remove());
    });
}

/**************************************
 * SAVE RESULT TO FISH PROFILE
 **************************************/
async function saveResultToProfile() {
    if (!currentFishId) {
        showCustomModal("error", "Lỗi", "Bạn chưa chọn cá để lưu hồ sơ.");
        return;
    }

    const btn = document.getElementById("save-result-btn");
    btn.disabled = true;

    try {
        const response = await fetch(
            "/HeThongChamSocCaKoi/backend/api/ai/save_analysis.php",
            {
                method: "POST",
                headers: { "Content-Type": "application/json" },
                body: JSON.stringify({
                    fish_id: currentFishId,
                    result: window.analysisResult,
                    diseases: window.detectedDiseases,
                    summary:
                        window.detectedDiseases.length > 0
                            ? window.detectedDiseases.join(", ")
                            : "Cá khỏe mạnh"
                })
            }
        );

        const data = await response.json();
        if (!data.success) throw new Error(data.error);

        showCustomModal(
            "success",
            "Đã lưu thành công",
            "Kết quả đã được lưu vào hồ sơ bệnh án cá."
        );

        btn.innerHTML = `<span class="material-icons-round">check_circle</span> Đã lưu`;

    } catch (err) {
        showCustomModal("error", "Lỗi", err.message);
        btn.disabled = false;

    }
}

/**************************************
 * SELECT FISH (LOAD LIST)
 **************************************/
async function loadKoiList() {
    try {
        const res = await fetch(
            "/HeThongChamSocCaKoi/backend/api/customer/kois/list_by_user.php"
        );
        const data = await res.json();

        if (!data.success) throw new Error("Không thể tải danh sách cá");

        const list = document.getElementById("fish-list-container");

        list.innerHTML = data.kois
            .map(
                (koi) => `
            <div class="fish-option"
                onclick="selectFish(${koi.FishID}, '${koi.Name}', '${koi.ImageURL || ""}')">

                <img src="${koi.ImageURL ||
                    "https://placehold.co/100"}" class="w-12 h-12 rounded-full">
                
                <div>
                    <div class="font-bold">${koi.Name}</div>
                    <div class="text-xs text-slate-500">${koi.PondName}</div>
                </div>
            </div>`
            )
            .join("");

        document.getElementById("select-fish-modal").style.display = "flex";

    } catch (err) {
        showCustomModal("error", "Lỗi", err.message);
    }
}

function selectFish(id, name, img) {
    currentFishId = id;

    closeModal("select-fish-modal");

    document.getElementById("fish-context-card").style.display = "flex";
    document.getElementById("fish-name-display").textContent = name;
    document.getElementById("fish-avatar").src = img || "https://placehold.co/100";
    document.getElementById("current-fish-id").value = id;

    showCustomModal("success", "Đã chọn cá", `Đang khám cho: ${name}`);
}
function initFishSelection() {
    const selectBtn = document.getElementById("btn-select-fish");
    const fishId = document.getElementById("current-fish-id")?.value;

    if (!fishId || fishId === "") {
        if (selectBtn) {
            selectBtn.style.display = "inline-flex";
            selectBtn.addEventListener("click", loadKoiList);
        }
    } else {
        if (selectBtn) selectBtn.style.display = "none";
    }

    const saveBtn = document.getElementById("save-result-btn");
    if (saveBtn) {
        saveBtn.style.display = fishId ? "flex" : "none";
    }
}
/**************************************
 * DOM READY
 **************************************/
document.addEventListener("DOMContentLoaded", () => {
    fileInput = document.getElementById("image-input");
    dropZone = document.getElementById("drop-zone");
    previewBox = document.getElementById("preview-box");
    previewImg = document.getElementById("preview-img");
    submitBtn = document.getElementById("submit-btn");
    btnText = document.getElementById("btn-text");
    btnIcon = document.getElementById("btn-icon");
    spinner = document.getElementById("loading-spinner");
    resultSection = document.getElementById("result-section");
    emptyState = document.getElementById("empty-state");
    skeleton = document.getElementById("skeleton-loading");
    chatMessages = document.getElementById("chat-messages");

    initFileInput();
    initDragDrop();
    initFormSubmit();
    initChatInput();   /* ← GIỜ ĐÃ TỒN TẠI */
    initFishSelection();
    initImageLightbox();
});

/**************************************
 * EXPORT GLOBAL FUNCTIONS
 **************************************/
window.getGeminiAdvice = getGeminiAdvice;
window.sendChatMessage = sendChatMessage;
window.saveResultToProfile = saveResultToProfile;
window.closeModal = closeModal;
window.selectFish = selectFish;
window.executeConfirm = executeConfirm;
window.toggleAccordion = toggleAccordion;

/**************************************
 * ACCORDION TOGGLE
 **************************************/
function toggleAccordion(id) {
    const content = document.getElementById(id);
    const button = content.previousElementSibling;
    const icon = button.querySelector('.accordion-icon');
    
    if (content.classList.contains('active')) {
        content.classList.remove('active');
        icon.textContent = 'expand_more';
    } else {
        content.classList.add('active');
        icon.textContent = 'expand_less';
    }
}
