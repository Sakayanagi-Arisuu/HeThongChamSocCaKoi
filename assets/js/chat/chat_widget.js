/**
 * CHAT WIDGET LOGIC - PREMIUM REALTIME VERSION
 * Đường dẫn: /HeThongChamSocCaKoi/assets/js/chat/chat_widget.js
 */

console.log("%c--- CHAT WIDGET LOADED (PREMIUM) ---", "background: #0ea5e9; color: white; padding: 4px; border-radius: 4px;");

let currentPartnerId = 0;
let chatInterval = null;
let isChatOpen = false;
let lastMsgCount = 0; // Để check tin nhắn mới
const BASE_URL = '/HeThongChamSocCaKoi/backend/api/chat';

// Ảnh mặc định
const DEFAULT_AVATAR = 'data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHZpZXdCb3g9IjAgMCAyNCAyNCIgZmlsbD0ibm9uZSIgc3Ryb2tlPSIjOTRhM2I4IiBzdHJva2Utd2lkdGg9IjIiIHN0cm9rZS1saW5lY2FwPSJyb3VuZCIgc3Ryb2tlLWxpbmVqb2luPSJyb3VuZCI+PGNpcmNsZSBjeD0iMTIiIGN5PSI4IiByPSI0Ij48L2NpcmNsZT48cGF0aCBkPSJNMjAgMjF2LTIgYSA0IDQgMCAwIDAtNC00SThhNCA0IDAgMCAwLTQtNHYyIj48L3BhdGg+PC9zdmc+';

// Âm thanh thông báo (Ding nhẹ)
const notiSound = new Audio('https://assets.mixkit.co/active_storage/sfx/2869/2869-preview.mp3');

// 1. Mở cửa sổ chat
function openChatWith(partnerId, partnerName) {
    const w = document.getElementById('chat-window');
    if (!w) return;

    w.style.display = 'flex';
    isChatOpen = true;

    const inbox = document.getElementById('chat-inbox');
    const detail = document.getElementById('chat-detail');
    
    if (inbox) inbox.classList.remove('active');
    if (detail) detail.style.display = 'flex';

    const titleEl = document.getElementById('chat-title');
    if (titleEl) titleEl.innerText = partnerName;

    currentPartnerId = partnerId;
    lastMsgCount = 0; // Reset đếm tin
    loadMessages();
    startPolling();
}

// 2. Toggle bật/tắt
function toggleChatWindow() {
    const w = document.getElementById('chat-window');
    if (!w) return;

    if (w.style.display === 'flex') {
        w.style.display = 'none';
        isChatOpen = false;
        stopPolling();
    } else {
        w.style.display = 'flex';
        isChatOpen = true;
        backToInbox();
    }
}

// 3. Quay lại inbox
function backToInbox() {
    document.getElementById('chat-detail').style.display = 'none';
    const listArea = document.getElementById('chat-inbox');
    if (listArea) {
        listArea.classList.add('active');
    }
    
    document.getElementById('chat-title').innerText = 'Tin nhắn';
    currentPartnerId = 0;
    lastMsgCount = 0;
    
    loadConversations();
    stopPolling();
}

// 4. API: Tải danh sách hội thoại
function loadConversations() {
    const url = `${BASE_URL}/get_conversations.php?t=${new Date().getTime()}`;
    
    fetch(url)
        .then(res => res.ok ? res.json() : [])
        .then(data => {
            const listArea = document.getElementById('chat-inbox');
            if (!listArea || !Array.isArray(data)) return;

            if (data.length === 0) {
                listArea.innerHTML = '<div style="padding:40px 20px; text-align:center; color:#94a3b8;"><div style="font-size:40px; margin-bottom:10px;">💬</div>Chưa có cuộc trò chuyện nào.</div>';
                return;
            }

            listArea.innerHTML = data.map(item => {
                const avatarSrc = item.PartnerAvatar && item.PartnerAvatar.trim() !== '' ? item.PartnerAvatar : DEFAULT_AVATAR;
                // Style cho tin chưa đọc
                const unreadStyle = (item.UnreadCount > 0) ? 'font-weight:700; color:#0f172a;' : 'color:#64748b;';
                const bgStyle = (item.UnreadCount > 0) ? 'background:#f0f9ff; border-color:#bae6fd;' : '';

                return `
                <div class="conv-item" style="${bgStyle}" onclick="openChatWith(${item.PartnerID}, '${item.PartnerName}')">
                    <img src="${avatarSrc}" class="conv-avatar" onerror="this.onerror=null; this.src='${DEFAULT_AVATAR}'">
                    <div style="flex:1; overflow:hidden;">
                        <div style="font-weight:700; font-size:14px; color:#334155;">${item.PartnerName}</div>
                        <div style="font-size:13px; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; ${unreadStyle}">
                            ${item.LastMessage || 'Đã gửi một ảnh'}
                        </div>
                    </div>
                    <div style="font-size:11px; color:#94a3b8; font-weight:500;">
                        ${item.TimeAgo}
                    </div>
                </div>
                `;
            }).join('');
        })
        .catch(err => console.warn("Conv load err:", err));
}

// 5. API: Tải tin nhắn (Có hiệu ứng âm thanh)
function loadMessages() {
    if (!currentPartnerId || !isChatOpen) return;

    fetch(`${BASE_URL}/get_messages.php?partner_id=${currentPartnerId}&t=${new Date().getTime()}`)
        .then(res => res.ok ? res.json() : [])
        .then(msgs => {
            if (!Array.isArray(msgs)) return;

            const area = document.getElementById('chat-messages');
            if (!area) return;

            // --- LOGIC REALTIME SOUND ---
            // Nếu số lượng tin nhắn tăng lên VÀ tin nhắn cuối cùng không phải của tôi
            if (msgs.length > lastMsgCount && lastMsgCount !== 0) {
                const lastMsg = msgs[msgs.length - 1];
                if (!lastMsg.is_me) {
                    playNotificationSound();
                }
            }
            lastMsgCount = msgs.length; 
            // -----------------------------

            const isAtBottom = area.scrollHeight - area.scrollTop <= area.clientHeight + 150;

            const html = msgs.map(m => `
                <div class="msg ${m.is_me ? 'me' : 'them'}">
                    <div>${escapeHtml(m.Content)}</div>
                    <div class="msg-time">${formatTime(m.CreatedAt)}</div>
                </div>
            `).join('');

            // Chỉ render lại nếu có thay đổi để tránh nháy
            if (area.innerHTML !== html) {
                area.innerHTML = html;
                if (isAtBottom) scrollToBottom();
            }
        })
        .catch(err => console.warn("Msg load err:", err));
}

// 6. API: Gửi tin nhắn (Optimistic UI - Hiện ngay lập tức)
function sendMsg() {
    const input = document.getElementById('chat-input');
    const txt = input.value.trim();
    if (!txt || !currentPartnerId) return;

    // 1. Hiển thị ngay lập tức (Fake UI) để cảm giác mượt
    const area = document.getElementById('chat-messages');
    const tempHtml = `
        <div class="msg me" style="opacity:0.7">
            <div>${escapeHtml(txt)}</div>
            <div class="msg-time">Đang gửi...</div>
        </div>
    `;
    area.insertAdjacentHTML('beforeend', tempHtml);
    scrollToBottom();
    
    // Clear input
    input.value = '';
    input.focus();

    const fd = new FormData();
    fd.append('receiver_id', currentPartnerId);
    fd.append('content', txt);

    fetch(`${BASE_URL}/send_message.php`, {
        method: 'POST',
        body: fd
    })
    .then(res => res.json())
    .then(data => {
        if (data.success) {
            loadMessages(); // Load lại để đồng bộ ID và thời gian thật
        } else {
            alert('Lỗi gửi tin: ' + (data.error || 'Unknown'));
        }
    })
    .catch(err => console.error("Send Error:", err));
}

// --- UTILS ---

function startPolling() {
    if (chatInterval) clearInterval(chatInterval);
    chatInterval = setInterval(loadMessages, 3000); // 3s poll
}

function stopPolling() {
    if (chatInterval) clearInterval(chatInterval);
    chatInterval = null;
}

function scrollToBottom() {
    const area = document.getElementById('chat-messages');
    if (area) {
        area.scrollTo({ top: area.scrollHeight, behavior: 'smooth' });
    }
}

function playNotificationSound() {
    try {
        notiSound.currentTime = 0;
        notiSound.play().catch(e => console.log("Audio play blocked by browser policy"));
    } catch (e) {}
}

function escapeHtml(text) {
    if (!text) return "";
    return text.replace(/&/g, "&amp;").replace(/</g, "&lt;").replace(/>/g, "&gt;").replace(/"/g, "&quot;").replace(/'/g, "&#039;");
}

function formatTime(dateString) {
    const d = new Date(dateString);
    return d.getHours() + ':' + (d.getMinutes()<10?'0':'') + d.getMinutes();
}