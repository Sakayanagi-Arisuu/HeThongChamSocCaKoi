// Helper: thời gian tương đối
function timeAgoFromDatetime(dtString) {
  if (!dtString) return 'Chưa hoạt động';
  let t = new Date(dtString);
  if (isNaN(t.getTime())) t = new Date(dtString.replace(' ', 'T'));
  if (isNaN(t.getTime())) return 'Chưa hoạt động';
  const diff = Math.floor((Date.now() - t.getTime()) / 1000);
  if (diff < 60) return 'Online';
  if (diff < 60*60) return Math.floor(diff/60) + ' phút trước';
  if (diff < 60*60*24) return Math.floor(diff/(60*60)) + ' giờ trước';
  return Math.floor(diff/(60*60*24)) + ' ngày trước';
}
function isOnline(dtString, minutesThreshold = 5) {
  if (!dtString) return false;
  let t = new Date(dtString);
  if (isNaN(t.getTime())) t = new Date(dtString.replace(' ', 'T'));
  if (isNaN(t.getTime())) return false;
  const diffMin = (Date.now() - t.getTime()) / 60000;
  return diffMin <= minutesThreshold;
}

// State
let UM_STATE = {
  page: 1,
  per_page: 20,
  q: '',
  role: '',
  provider: '',
  is_active: '',
  order_by: 'UserID',
  order_dir: 'DESC'
};

async function loadUsersTable() {
  const params = new URLSearchParams({
    page: UM_STATE.page,
    per_page: UM_STATE.per_page,
    q: UM_STATE.q,
    role: UM_STATE.role,
    provider: UM_STATE.provider,
    is_active: UM_STATE.is_active,
    order_by: UM_STATE.order_by,
    order_dir: UM_STATE.order_dir
  });
  const url = '/HeThongChamSocCaKoi/backend/api/admin/users_management/list.php?' + params.toString();

  try {
    const res = await fetch(url);
    const text = await res.text();
    const data = JSON.parse(text);
    if (data.error) throw new Error(data.error);

    const wrap = document.getElementById('users-table');
    const rows = data.items || [];

    // header actions
    let html = `
      <div class="um-toolbar">
        <input id="um-search" placeholder="Tìm tên, email, username..." value="${UM_STATE.q || ''}">
        <select id="um-role">
          <option value="">Tất cả role</option>
          <option value="Admin" ${UM_STATE.role==='Admin'?'selected':''}>Admin</option>
          <option value="Shop" ${UM_STATE.role==='Shop'?'selected':''}>Shop</option>
          <option value="Customer" ${UM_STATE.role==='Customer'?'selected':''}>Customer</option>
        </select>
        <select id="um-provider">
          <option value="">Tất cả provider</option>
          <option value="local" ${UM_STATE.provider==='local'?'selected':''}>local</option>
          <option value="google" ${UM_STATE.provider==='google'?'selected':''}>google</option>
          <option value="facebook" ${UM_STATE.provider==='facebook'?'selected':''}>facebook</option>
          <option value="github" ${UM_STATE.provider==='github'?'selected':''}>github</option>
        </select>
        <select id="um-active">
          <option value="">Tất cả trạng thái</option>
          <option value="1" ${UM_STATE.is_active==='1'?'selected':''}>Đang hoạt động</option>
          <option value="0" ${UM_STATE.is_active==='0'?'selected':''}>Bị vô hiệu hóa</option>
        </select>
        <button class="um-btn" id="um-apply-filter">Lọc</button>
      </div>

      <table class="um-table">
        <thead>
          <tr>
            ${thSortable('UserID','ID')}
            ${thSortable('FullName','Họ tên')}
            ${thSortable('Email','Email')}
            ${thSortable('Username','Username')}
            ${thSortable('Role','Role')}
            ${thSortable('AuthProvider','Provider')}
            <th>Trạng thái</th>
            ${thSortable('LastSeen','Hoạt động')}
            <th>Hành động</th>
          </tr>
        </thead>
        <tbody>
    `;

    function thSortable(col, label) {
      const active = UM_STATE.order_by === col;
      const dir = active ? UM_STATE.order_dir : '';
      const arrow = active ? (dir === 'ASC' ? '▲' : '▼') : '';
      return `<th class="sortable" data-col="${col}">${label} <span class="arrow">${arrow}</span></th>`;
    }

    for (const u of rows) {
      const online = isOnline(u.LastSeen);
      const statusBadge = online
        ? `<span class="status-badge online">Online</span>`
        : `<span class="status-badge offline">${timeAgoFromDatetime(u.LastSeen)}</span>`;

      const activeBadge = (u.IsActive == 1)
        ? `<span class="pill pill-on">Active</span>`
        : `<span class="pill pill-off">Disabled</span>`;

      const toggleBtn = (u.IsActive == 1)
        ? `<button class="action-btn danger" onclick="toggleActive(${u.UserID}, 'disable')">Disable</button>`
        : `<button class="action-btn" onclick="toggleActive(${u.UserID}, 'enable')">Enable</button>`;

      html += `
        <tr>
          <td>${u.UserID}</td>
          <td>${escapeHtml(u.FullName || '')}</td>
          <td>${escapeHtml(u.Email || '')}</td>
          <td>${escapeHtml(u.Username || '')}</td>
          <td>${escapeHtml(u.Role || '')}</td>
          <td>${escapeHtml(u.AuthProvider || '')}</td>
          <td>${activeBadge}</td>
          <td>${statusBadge}</td>
          <td class="actions">
            ${toggleBtn}
          </td>
        </tr>
      `;
    }

    html += `
        </tbody>
      </table>
      ${renderPager(data.total, data.page, data.per_page)}
    `;

    wrap.innerHTML = html;

    // bind filter
    document.getElementById('um-apply-filter').onclick = () => {
      UM_STATE.q = document.getElementById('um-search').value.trim();
      UM_STATE.role = document.getElementById('um-role').value;
      UM_STATE.provider = document.getElementById('um-provider').value;
      UM_STATE.is_active = document.getElementById('um-active').value;
      UM_STATE.page = 1;
      loadUsersTable();
    };

    // bind sort
    wrap.querySelectorAll('th.sortable').forEach(th => {
      th.addEventListener('click', () => {
        const col = th.dataset.col;
        if (UM_STATE.order_by === col) {
          UM_STATE.order_dir = (UM_STATE.order_dir === 'ASC') ? 'DESC' : 'ASC';
        } else {
          UM_STATE.order_by = col;
          UM_STATE.order_dir = 'ASC';
        }
        loadUsersTable();
      });
    });

    // bind pager
    const prevBtn = document.getElementById('um-pg-prev');
    const nextBtn = document.getElementById('um-pg-next');
    if (prevBtn) prevBtn.onclick = () => { if (UM_STATE.page > 1) { UM_STATE.page--; loadUsersTable(); } };
    if (nextBtn) nextBtn.onclick = () => { UM_STATE.page++; loadUsersTable(); };

  } catch (e) {
    document.getElementById('users-table').innerHTML = `<p class="um-error">${e.message}</p>`;
  }
}

function renderPager(total, page, per) {
  const from = (total === 0) ? 0 : (per*(page-1)+1);
  const to = Math.min(total, per*page);
  return `
    <div class="um-pager">
      <div class="um-pager-info">Hiển thị ${from}-${to} / ${total}</div>
      <div class="um-pager-actions">
        <button id="um-pg-prev" class="um-btn" ${page<=1?'disabled':''}>Trước</button>
        <button id="um-pg-next" class="um-btn" ${(to>=total)?'disabled':''}>Sau</button>
      </div>
    </div>
  `;
}

function escapeHtml(s) {
  return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;');
}

async function toggleActive(userId, action) {
  if (!confirm(`${action === 'disable' ? 'Vô hiệu hóa' : 'Kích hoạt'} tài khoản #${userId}?`)) return;
  try {
    const fd = new FormData();
    fd.append('UserID', userId);
    fd.append('action', action);
    const res = await fetch('/HeThongChamSocCaKoi/backend/api/admin/users_management/toggle_active.php', {
      method: 'POST',
      body: fd
    });
    const data = await res.json();
    if (data.success) {
      loadUsersTable();
    } else {
      alert(data.error || 'Lỗi thao tác');
    }
  } catch (e) {
    alert('Lỗi: ' + e.message);
  }
}

document.addEventListener('DOMContentLoaded', loadUsersTable);
