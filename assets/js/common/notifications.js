// FILE: assets/js/common/notifications.js
// Xử lý chuông thông báo & Polling dữ liệu

(function() {
    const notiBtn = document.getElementById('noti-btn');
    const notiBadge = document.getElementById('noti-badge');
    const apiBase = '/HeThongChamSocCaKoi/backend/api/notifications/';
    let notiDropdown = null;

    // 1. Tạo Dropdown Menu
    function createDropdown() {
        const div = document.createElement('div');
        div.className = 'noti-dropdown';
        div.style.cssText = `
            position: absolute; top: 50px; right: 20px;
            width: 320px; background: white; border-radius: 12px;
            box-shadow: 0 10px 30px rgba(0,0,0,0.15); border: 1px solid #e2e8f0;
            display: none; z-index: 1000; overflow: hidden;
        `;
        div.innerHTML = `
            <div style="padding: 12px 16px; border-bottom: 1px solid #f1f5f9; display:flex; justify-content:space-between; align-items:center;">
                <h4 style="margin:0; font-size:14px; font-weight:700;">Thông báo</h4>
                <button id="noti-mark-all" style="border:none; background:none; color:#3b82f6; font-size:12px; cursor:pointer;">Đọc tất cả</button>
            </div>
            <div id="noti-list" style="max-height: 350px; overflow-y: auto;"></div>
        `;
        document.body.appendChild(div);
        
        // Event mark all
        div.querySelector('#noti-mark-all').addEventListener('click', markAllRead);
        
        return div;
    }

    // 2. Fetch Notifications
    async function fetchNoti() {
        try {
            const res = await fetch(apiBase + 'list.php');
            const data = await res.json();
            if (data.success) {
                renderBadge(data.unread_count);
                renderList(data.items);
            }
        } catch (e) {
            console.error("Noti fetch error", e);
        }
    }

    // 3. Render Badge
    function renderBadge(count) {
        if (count > 0) {
            notiBadge.style.display = 'block';
            // Scale effect animation if new
        } else {
            notiBadge.style.display = 'none';
        }
    }

    // 4. Render List
    function renderList(items) {
        const list = notiDropdown.querySelector('#noti-list');
        if (!items || items.length === 0) {
            list.innerHTML = '<div style="padding:20px; text-align:center; color:#94a3b8; font-size:13px;">Không có thông báo mới</div>';
            return;
        }

        list.innerHTML = items.map(n => `
            <div class="noti-item ${n.IsRead == 0 ? 'unread' : ''}" data-id="${n.NotiID}" 
                 style="padding:12px 16px; border-bottom:1px solid #f8fafc; cursor:pointer; transition:bg 0.2s; position:relative;"
                 onclick="window.openNotiLink('${n.Link}', ${n.NotiID})">
                <div style="display:flex; gap:10px;">
                    <div style="width:8px; height:8px; border-radius:50%; background:${getIconColor(n.Type)}; margin-top:6px; flex-shrink:0;"></div>
                    <div>
                        <div style="font-size:13px; font-weight:600; color:#334155; margin-bottom:2px;">${n.Title}</div>
                        <div style="font-size:12px; color:#64748b; line-height:1.4;">${n.Message}</div>
                        <div style="font-size:10px; color:#94a3b8; margin-top:4px;">${formatTime(n.CreatedAt)}</div>
                    </div>
                </div>
            </div>
        `).join('');
    }

    function getIconColor(type) {
        if(type === 'danger') return '#ef4444';
        if(type === 'warning') return '#f59e0b';
        if(type === 'success') return '#22c55e';
        return '#3b82f6';
    }

    function formatTime(sqlTime) {
        const d = new Date(sqlTime);
        return d.toLocaleDateString('vi-VN') + ' ' + d.toLocaleTimeString('vi-VN', {hour:'2-digit', minute:'2-digit'});
    }

    // 5. Action Mark Read
    async function markRead(id) {
        await fetch(apiBase + 'mark_read.php', {
            method: 'POST',
            headers: {'Content-Type': 'application/x-www-form-urlencoded'},
            body: 'id=' + id
        });
        fetchNoti(); // Refresh
    }

    async function markAllRead() {
        await markRead('all');
    }

    // Global helper to open link
    window.openNotiLink = function(link, id) {
        markRead(id);
        if (link && link !== 'null') window.location.href = link;
    };

    // Init
    if (notiBtn) {
        notiDropdown = createDropdown();
        
        notiBtn.addEventListener('click', (e) => {
            e.stopPropagation();
            const rect = notiBtn.getBoundingClientRect();
            notiDropdown.style.top = (rect.bottom + 10) + 'px';
            notiDropdown.style.right = (window.innerWidth - rect.right) + 'px'; // Align right
            notiDropdown.style.display = notiDropdown.style.display === 'block' ? 'none' : 'block';
        });

        // Close when click outside
        document.addEventListener('click', (e) => {
            if (!notiDropdown.contains(e.target) && !notiBtn.contains(e.target)) {
                notiDropdown.style.display = 'none';
            }
        });

        // Polling
        fetchNoti();
        setInterval(fetchNoti, 60000); // 60s check
    }
})();