/**
 * Tệp này chứa logic:
 * 1. Khởi tạo HTML cho Chatbot Container (#chatbot-container)
 * 2. Logic Kéo thả và Snap cho Robot Icon (#ai-robot-launcher)
 * 3. Logic ẩn/hiện và Gửi/Nhận tin nhắn AI
 */
document.addEventListener("DOMContentLoaded", () => {
    
    // === 1. KHỞI TẠO CHATBOT CONTAINER TRONG DOM ===
    const chatbotHTML = `
        <div id="chatbot-container" class="fixed bottom-20 right-4 md:right-8 w-80 h-[400px] bg-white rounded-xl shadow-2xl flex flex-col overflow-hidden z-[1001] hidden border-2 border-orange-500">
            <div class="chat-header bg-orange-500 text-white p-3 font-bold flex justify-between items-center select-none">
                Trợ lý KoiCare (AI)
                <button id="chatbot-close" class="text-xl font-semibold hover:text-red-300 transition leading-none">×</button>
            </div>
            <div id="chatbot-messages" class="flex-1 p-3 overflow-y-auto space-y-3 custom-scrollbar">
                <!-- Nội dung tin nhắn sẽ được chèn vào đây -->
            </div>
            <div class="chat-input p-3 border-t border-slate-200 flex gap-2">
                <input type="text" id="chatbot-input" placeholder="Nhập câu hỏi của bạn..." 
                       class="flex-1 p-2 border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-orange-500 transition text-sm">
                <button id="chatbot-send" title="Gửi" class="w-10 h-10 bg-orange-500 hover:bg-orange-600 text-white rounded-lg flex items-center justify-center transition shrink-0">
                    <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="currentColor" class="w-4 h-4">
                        <path d="M2.01 21L23 12 2.01 3 2 10l15 2-15 2z"/>
                    </svg>
                </button>
            </div>
        </div>
    `;
    document.body.insertAdjacentHTML("beforeend", chatbotHTML);

    // Thêm style cho tin nhắn
    const style = document.createElement('style');
    style.textContent = `
        .custom-scrollbar::-webkit-scrollbar { width: 4px; }
        .custom-scrollbar::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 4px; }
        #chatbot-messages .msg { padding: 8px 12px; border-radius: 12px; max-width: 85%; }
        #chatbot-messages .msg.user { background-color: #f97316; color: white; margin-left: auto; border-bottom-right-radius: 2px; }
        #chatbot-messages .msg.bot { background-color: #f1f5f9; color: #1e293b; margin-right: auto; border-bottom-left-radius: 2px; }
        
        /* Style cho icon robot draggable */
        #ai-robot-launcher {
            z-index: 1000; 
            right: unset;
            bottom: unset;
            position: fixed;
            /* Transition mượt mà khi thả tay ra */
            transition: top 0.5s cubic-bezier(0.25, 0.8, 0.25, 1), left 0.5s cubic-bezier(0.25, 0.8, 0.25, 1);
            will-change: top, left; 
            touch-action: none; /* Ngăn cuộn trang khi kéo trên mobile */
        }
        #ai-robot-launcher.dragging {
            transition: none !important; /* Tắt transition khi đang kéo để không bị lag */
        }
        /* Hiệu ứng khi hover vào icon đang bị ẩn: hiện rõ lên một chút */
        #ai-robot-launcher:hover {
            opacity: 1;
            /* Có thể thêm scale nếu muốn */
        }
    `;
    document.head.appendChild(style);


    // === 2. LẤY ELEMENTS & KHAI BÁO BIẾN ===
    const launcher = document.getElementById("ai-robot-launcher"); 
    const container = document.getElementById("chatbot-container"); 
    const closeBtn = document.getElementById("chatbot-close");
    const msgBox = document.getElementById("chatbot-messages");
    const input = document.getElementById("chatbot-input");
    const sendBtn = document.getElementById("chatbot-send");

    let isDragging = false;
    let dragOffset = { x: 0, y: 0 };
    const launcherSize = 56; // Kích thước icon (56px)
    const SNAP_PADDING = 16; // Khoảng cách từ lề màn hình (px) - Giai đoạn 1 (khi mới thả tay)
    
    // Biến cho tính năng Auto Collapse (Giai đoạn 2)
    let snapTimeout;
    const SNAP_DELAY_MS = 3000; // 3 giây
    const HIDE_OFFSET = 20;     // Độ sâu khi nép âm (px). Icon 56px, nép 30px -> còn lộ 26px

    // === 3. LOGIC ẨN/HIỆN CHATBOT ===
    function toggleChatbotVisibility() {
        const isHidden = container.classList.contains("hidden");
        if (isHidden) {
            container.classList.remove("hidden");
            // Ẩn icon robot khi mở chat
            launcher.style.display = "none";
            clearTimeout(snapTimeout); // Ngăn chặn tự động thu gọn khi đang chat
            
            // Lời chào ban đầu
            if (!msgBox.dataset.greeted) {
                const greet = document.createElement("div");
                greet.className = "msg bot";
                greet.textContent = "Chào bạn! Tôi có thể giúp gì cho bạn hôm nay?";
                msgBox.appendChild(greet);
                msgBox.dataset.greeted = "true";
            }
            msgBox.scrollTop = msgBox.scrollHeight;
            input.focus();
        } else {
            container.classList.add("hidden");
            launcher.style.display = "flex";
            
            // Khi đóng chat: Snap ngay lập tức và hẹn giờ thu gọn
            snapToNearestEdge(launcher);
            snapTimeout = setTimeout(autoCollapseToEdge, SNAP_DELAY_MS);
        }
    }

    closeBtn.addEventListener("click", toggleChatbotVisibility);

    // === 4. LOGIC GỬI TIN NHẮN ===
    function sendMessage() {
        const text = input.value.trim();
        if (!text) return;

        // Thêm tin nhắn người dùng
        const userMsg = document.createElement("div");
        userMsg.className = "msg user";
        userMsg.textContent = text;
        msgBox.appendChild(userMsg);
        input.value = "";
        msgBox.scrollTop = msgBox.scrollHeight;

        // Thêm thông báo loading
        const loadingMsg = document.createElement("div");
        loadingMsg.className = "msg bot loading";
        loadingMsg.innerHTML = '<i class="fas fa-spinner fa-spin mr-2"></i> Đang soạn phản hồi...';
        msgBox.appendChild(loadingMsg);
        msgBox.scrollTop = msgBox.scrollHeight;

        // Gọi API
        fetch("/HeThongChamSocCaKoi/backend/api/ai/chatbot.php", {
            method: "POST",
            headers: { "Content-Type": "application/json" },
            body: JSON.stringify({ prompt: text }),
        })
        .then(res => res.json())
        .then(data => {
            msgBox.removeChild(loadingMsg);
            const reply = document.createElement("div");
            reply.className = "msg bot";
            reply.textContent =
                data.candidates?.[0]?.content?.parts?.[0]?.text ||
                "Xin lỗi, tôi chưa hiểu câu hỏi này.";
            msgBox.appendChild(reply);
            msgBox.scrollTop = msgBox.scrollHeight;
        })
        .catch(() => {
            msgBox.removeChild(loadingMsg);
            const err = document.createElement("div");
            err.className = "msg bot";
            err.textContent = "Lỗi kết nối đến AI. Vui lòng thử lại.";
            msgBox.appendChild(err);
            msgBox.scrollTop = msgBox.scrollHeight;
        });
    }

    sendBtn.addEventListener("click", sendMessage);
    input.addEventListener("keypress", e => { if (e.key === "Enter") sendMessage(); });

    // === 5. LOGIC KÉO THẢ & SNAP (QUAN TRỌNG) ===

    /**
     * Hàm tự động thu gọn "NÉP ÂM" vào cạnh màn hình
     */
    function autoCollapseToEdge() {
        // Nếu đang kéo, icon không tồn tại, hoặc chat đang mở thì không làm gì cả
        if (isDragging || !launcher || !container.classList.contains('hidden')) return;

        const w = window.innerWidth;
        const h = window.innerHeight;
        const x = launcher.offsetLeft;
        const y = launcher.offsetTop;

        const distL = x;
        const distR = w - (x + launcherSize);
        const distT = y;
        const distB = h - (y + launcherSize);
        const minDistance = Math.min(distL, distR, distT, distB);

        let newX = x, newY = y;

        // Logic: Kéo sát vào lề và thụt lùi thêm HIDE_OFFSET (30px)
        // Dùng offset âm (-) để đẩy icon ra ngoài vùng nhìn thấy
        
        if (minDistance === distL || Math.abs(x - SNAP_PADDING) < 5) {
            newX = -HIDE_OFFSET; // Nép âm trái
        } 
        else if (minDistance === distR || Math.abs(distR - SNAP_PADDING) < 5) {
            newX = w - launcherSize + HIDE_OFFSET; // Nép âm phải (tăng X lên)
        }
        else if (minDistance === distT || Math.abs(y - SNAP_PADDING) < 5) {
            newY = -HIDE_OFFSET; // Nép âm trên
        }
        else if (minDistance === distB || Math.abs(distB - SNAP_PADDING) < 5) {
            newY = h - launcherSize + HIDE_OFFSET; // Nép âm dưới (tăng Y lên)
        }

        launcher.style.left = newX + "px";
        launcher.style.top = newY + "px";
        localStorage.setItem("robotLauncherLeft", newX);
        localStorage.setItem("robotLauncherTop", newY);
    }

    /**
     * Hàm tính toán và đẩy icon về cạnh gần nhất (Trái, Phải, Trên, Dưới)
     * Trạng thái này là "CHỜ" trước khi nép âm (vẫn hiển thị rõ với PADDING)
     */
    function snapToNearestEdge(element) {
        if (!element) return;
        
        const w = window.innerWidth;
        const h = window.innerHeight;
        const x = element.offsetLeft;
        const y = element.offsetTop;

        // Tính khoảng cách tới 4 cạnh
        const distL = x;                         
        const distR = w - (x + launcherSize);    
        const distT = y;                         
        const distB = h - (y + launcherSize);    
        
        // Tìm khoảng cách nhỏ nhất trong 4 cạnh
        const minDistance = Math.min(distL, distR, distT, distB);
        
        let newX = x;
        let newY = y;
        
        if (minDistance === distL) { 
            newX = SNAP_PADDING;
        } else if (minDistance === distR) { 
            newX = w - launcherSize - SNAP_PADDING;
        } else if (minDistance === distT) { 
            newY = SNAP_PADDING;
        } else if (minDistance === distB) { 
            newY = h - launcherSize - SNAP_PADDING;
        }

        // Kiểm tra biên an toàn cho trục còn lại
        newX = Math.max(SNAP_PADDING, Math.min(newX, w - launcherSize - SNAP_PADDING));
        newY = Math.max(SNAP_PADDING, Math.min(newY, h - launcherSize - SNAP_PADDING));
        
        // Cập nhật vị trí
        element.style.left = newX + "px";
        element.style.top = newY + "px";

        // Lưu vào storage
        localStorage.setItem("robotLauncherLeft", newX);
        localStorage.setItem("robotLauncherTop", newY);
    }

    // Bắt đầu Kéo thả
    function startDrag(e) {
        if (e.type === 'mousedown' && e.button !== 0) return;

        isDragging = true;
        clearTimeout(snapTimeout); // Hủy hẹn giờ thu gọn khi bắt đầu kéo
        launcher.classList.add("dragging");

        const clientX = e.touches ? e.touches[0].clientX : e.clientX;
        const clientY = e.touches ? e.touches[0].clientY : e.clientY;

        dragOffset.x = clientX - launcher.getBoundingClientRect().left;
        dragOffset.y = clientY - launcher.getBoundingClientRect().top;
        
        launcher.dataset.isClick = 'true'; 

        document.addEventListener("mousemove", onDrag);
        document.addEventListener("mouseup", endDrag);
        document.addEventListener("touchmove", onDrag, { passive: false });
        document.addEventListener("touchend", endDrag);
    }

    // Di chuyển icon
    function onDrag(e) {
        if (!isDragging) return;

        if (e.preventDefault) e.preventDefault();
        launcher.dataset.isClick = 'false';

        const clientX = e.touches ? e.touches[0].clientX : e.clientX;
        const clientY = e.touches ? e.touches[0].clientY : e.clientY;

        let newX = clientX - dragOffset.x;
        let newY = clientY - dragOffset.y;

        const w = window.innerWidth;
        const h = window.innerHeight;

        newX = Math.max(0, Math.min(newX, w - launcherSize));
        newY = Math.max(0, Math.min(newY, h - launcherSize));

        launcher.style.left = newX + "px";
        launcher.style.top = newY + "px";
    }

    // Kết thúc Kéo thả
    function endDrag() {
        if (!isDragging) return;

        document.removeEventListener("mousemove", onDrag);
        document.removeEventListener("mouseup", endDrag);
        document.removeEventListener("touchmove", onDrag);
        document.removeEventListener("touchend", endDrag);

        launcher.classList.remove("dragging");
        isDragging = false;

        // Phase 1: Snap vào cạnh gần nhất (vẫn lộ rõ 100%)
        snapToNearestEdge(launcher);

        // Phase 2: Tự động thu gọn "nép âm" sau 3 giây
        snapTimeout = setTimeout(autoCollapseToEdge, SNAP_DELAY_MS);
    }

    // Xử lý Click
    function handleClick() {
        setTimeout(() => {
            if (launcher.dataset.isClick === 'true') {
                toggleChatbotVisibility();
            }
            launcher.dataset.isClick = 'true';
        }, 50);
    }

    launcher.removeEventListener("click", handleClick);
    launcher.addEventListener("click", handleClick);
    
    // Tùy chọn thêm: Khi di chuột vào icon đang nép, hiện nó ra?
    // Nếu muốn đơn giản thì bỏ qua, người dùng click vào phần lộ ra là được.
    launcher.addEventListener("mouseenter", () => {
         // Nếu đang nép (ẩn), di chuột vào sẽ hiện ra lại vị trí chờ (snap) để dễ bấm
         if (!isDragging && container.classList.contains("hidden")) {
             snapToNearestEdge(launcher);
             clearTimeout(snapTimeout);
         }
    });
    launcher.addEventListener("mouseleave", () => {
         if (!isDragging && container.classList.contains("hidden")) {
             snapTimeout = setTimeout(autoCollapseToEdge, SNAP_DELAY_MS);
         }
    });


    // === 6. KHỞI TẠO VỊ TRÍ LÚC DOM LOAD ===
    if (launcher) {
        launcher.addEventListener("mousedown", startDrag);
        launcher.addEventListener("touchstart", startDrag, { passive: false });
        
        const savedTop = localStorage.getItem("robotLauncherTop");
        const savedLeft = localStorage.getItem("robotLauncherLeft");

        if (savedTop !== null && savedLeft !== null) {
            launcher.style.top = savedTop + "px";
            launcher.style.left = savedLeft + "px";
            // Kéo icon ra hiển thị bình thường nếu trạng thái cũ là đang nép
            snapToNearestEdge(launcher); 
        } else {
            launcher.style.left = window.innerWidth - launcherSize - SNAP_PADDING + "px";
            launcher.style.top = window.innerHeight - launcherSize - SNAP_PADDING + "px";
        }
        
        // Đã xóa dòng: snapTimeout = setTimeout(autoCollapseToEdge, SNAP_DELAY_MS);
        // Để đảm bảo vừa vào trang icon sẽ hiển thị bình thường.

        window.addEventListener('resize', () => {
            snapToNearestEdge(launcher);
        });
    }
});