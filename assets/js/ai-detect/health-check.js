// --- UI ELEMENTS ---
const fileInput = document.getElementById('image-input');
const dropZone = document.getElementById('drop-zone');
const previewBox = document.getElementById('preview-box');
const previewImg = document.getElementById('preview-img');
const submitBtn = document.getElementById('submit-btn');
const btnText = document.getElementById('btn-text');
const btnIcon = document.getElementById('btn-icon');
const spinner = document.getElementById('loading-spinner');

// --- FILE UPLOAD & PREVIEW ---
fileInput.addEventListener('change', function() {
    const file = this.files[0];
    if (file) {
        // Validate file size
        if (file.size > 10 * 1024 * 1024) {
            alert('Ảnh quá lớn! Vui lòng chọn ảnh dưới 10MB');
            return;
        }
        
        // Validate file type
        if (!file.type.startsWith('image/')) {
            alert('Vui lòng chọn file ảnh hợp lệ');
            return;
        }

        const reader = new FileReader();
        reader.onload = function(e) {
            previewImg.src = e.target.result;
            dropZone.style.display = 'none';
            previewBox.style.display = 'block';
        }
        reader.readAsDataURL(file);
    }
});

// --- DRAG & DROP ---
['dragenter', 'dragover', 'dragleave', 'drop'].forEach(eventName => {
    dropZone.addEventListener(eventName, preventDefaults, false);
});

function preventDefaults(e) {
    e.preventDefault();
    e.stopPropagation();
}

['dragenter', 'dragover'].forEach(eventName => {
    dropZone.addEventListener(eventName, () => {
        dropZone.classList.add('dragover');
    });
});

['dragleave', 'drop'].forEach(eventName => {
    dropZone.addEventListener(eventName, () => {
        dropZone.classList.remove('dragover');
    });
});

dropZone.addEventListener('drop', (e) => {
    const files = e.dataTransfer.files;
    if (files.length) {
        fileInput.files = files;
        fileInput.dispatchEvent(new Event('change'));
    }
});

// --- FORM SUBMISSION ---
const form = document.getElementById('scanForm');
form.addEventListener('submit', function() {

     // Show Skeleton Loading (if exists)
    const skeleton = document.getElementById("skeleton-loading");
    if (skeleton) skeleton.style.display = "block";
    // Hide old result if exists
    const resultSection = document.getElementById("result-section");
    if (resultSection) resultSection.style.display = "none";

    const emptyState = document.getElementById("empty-state");
    if (emptyState) emptyState.style.display = "none";
    
     // Button loading UI
    submitBtn.disabled = true;
    btnText.textContent = "Đang phân tích...";
    btnIcon.style.display = 'none';
    spinner.style.display = 'block';
});

// --- GEMINI AI FUNCTIONS ---

// 1. Get Treatment Plan
async function getGeminiAdvice() {
    const btn = document.getElementById('btn-get-advice');
    const box = document.getElementById('gemini-advice-box');
    const overlay = document.getElementById('gemini-overlay');

     // SHOW OVERLAY LOADING
    overlay.style.display = "flex";

    btn.disabled = true;
    
    try {
        const response = await fetch('/HeThongChamSocCaKoi/backend/api/ai/gemini_health.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json'
            },
            body: JSON.stringify({
                action: 'treatment',
                diseases: detectedDiseases
            })
        });

        const data = await response.json();

        if (!data.success) {
            throw new Error(data.error || 'Không thể lấy phác đồ điều trị');
        }

        let clean = data.response
            .replace(/```html/gi, "")
            .replace(/```/g, "")
            .trim();

        box.innerHTML = clean;
        box.style.display = 'block';
        
        // Smooth scroll to result
        box.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    } catch (error) {
        box.innerHTML = `
            <p style="color:#dc2626">
                <b>⚠️ Lỗi kết nối Gemini:</b> ${error.message}
            </p>
            <p style="margin-top: 10px;">Vui lòng thử lại sau hoặc kiểm tra kết nối internet.</p>
        `;
        box.style.display = 'block';
    } finally {
        overlay.style.display = "none"; 
        btn.disabled = false;
        btn.innerHTML = '<span class="material-icons-round">auto_awesome</span> Lập lại phác đồ';
    }
}

// 2. Chatbot
async function sendChatMessage() {
    const input = document.getElementById('chat-input');
    const msgContainer = document.getElementById('chat-messages');
    const userText = input.value.trim();
    
    if (!userText) return;

    // Add user message
    appendMessage(userText, 'user');
    input.value = '';

    // AI loading bubble
    const loadingId = appendMessage(
    `<div class="typing-loader">
        <div></div><div></div><div></div>
    </div>`,
    "loading"
    );


    try {
        const response = await fetch('/HeThongChamSocCaKoi/backend/api/ai/gemini_health.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json'
            },
            body: JSON.stringify({
                action: 'chat',
                diseases: detectedDiseases,
                message: userText
            })
        });

        const data = await response.json();

        if (!data.success) {
            throw new Error(data.error || 'Không nhận được phản hồi');
        }

        const aiBubble = document.getElementById(loadingId);
        if (aiBubble) {
            aiBubble.className = "msg msg-ai"; // đổi class
            aiBubble.innerHTML = data.response; // thay nội dung
        }

    } catch (error) {
        document.getElementById(loadingId).innerHTML = "Xin lỗi, tôi đang gặp sự cố kết nối. Vui lòng thử lại.";
    }
}

// --- ENTER TO SEND CHAT MESSAGE ---
const chatInput = document.getElementById('chat-input');

if (chatInput) {
    chatInput.addEventListener('keydown', function (e) {
        if (e.key === "Enter" && !e.shiftKey) {
            e.preventDefault();
            sendChatMessage();
        }
    });
}
function appendMessage(text, sender) {
    const msgContainer = document.getElementById('chat-messages');
    const div = document.createElement('div');

    const id = crypto.randomUUID(); // 🔥 KHÔNG BAO GIỜ TRÙNG

    if (sender === 'ai') {
        div.className = 'msg msg-ai';
    } 
    else if (sender === 'user') {
        div.className = 'msg msg-user';
    } 
    else if (sender === 'loading') {
        div.className = 'msg msg-loading'; // ⭐ class riêng
    }

    div.id = id;
    div.innerHTML = text;

    msgContainer.appendChild(div);
    msgContainer.scrollTop = msgContainer.scrollHeight;

    return id;
}


/*function handleEnter(e) {
    if (e.key === 'Enter') {
        sendChatMessage();
    }
}*/

// --- DETAIL TOGGLE (ACCORDION) ---
function toggleDetail(element) {
    const content = element.nextElementSibling;
    const isActive = content.classList.contains('active');
    
    // Toggle classes
    element.classList.toggle('active');
    content.classList.toggle('active');
    
    // Update text and icon
    const textNode = element.childNodes[element.childNodes.length - 1];
    if (isActive) {
        textNode.textContent = ' Xem chi tiết';
    } else {
        textNode.textContent = ' Thu gọn';
    }
}

// --- IMAGE LIGHTBOX (BONUS) ---
document.addEventListener('click', (e) => {
    if (e.target.matches('.result-img-box img')) {
        openLightbox(e.target.src);
    }
});

function openLightbox(src) {
    const lightbox = document.createElement('div');
    lightbox.style.cssText = `
        position: fixed;
        top: 0;
        left: 0;
        right: 0;
        bottom: 0;
        background: rgba(0,0,0,0.9);
        display: flex;
        align-items: center;
        justify-content: center;
        z-index: 9999;
        cursor: zoom-out;
        animation: fadeIn 0.2s ease;
    `;
    
    const img = document.createElement('img');
    img.src = src;
    img.style.cssText = `
        max-width: 90vw;
        max-height: 90vh;
        border-radius: 8px;
        box-shadow: 0 20px 60px rgba(0,0,0,0.5);
    `;
    
    lightbox.appendChild(img);
    document.body.appendChild(lightbox);
    
    lightbox.addEventListener('click', () => {
        lightbox.style.animation = 'fadeOut 0.2s ease';
        setTimeout(() => lightbox.remove(), 200);
    });
}

/* --- KEYBOARD SHORTCUTS ---
document.addEventListener('keydown', (e) => {
    // Ctrl/Cmd + Enter to submit form
    if ((e.ctrlKey || e.metaKey) && e.key === 'Enter') {
        if (!submitBtn.disabled && fileInput.files.length) {
            form.submit();
        }
    }
});*/

// --- SMOOTH SCROLL TO RESULTS ON PAGE LOAD ---
if (document.getElementById('result-section')) {
    setTimeout(() => {
        document.getElementById('result-section').scrollIntoView({ 
            behavior: 'smooth', 
            block: 'nearest' 
        });
    }, 300);
}
