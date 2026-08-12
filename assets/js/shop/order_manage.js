const TABS = {
    Pending: 'Chờ xác nhận',
    Processing: 'Chuẩn bị hàng',
    Shipped: 'Đang vận chuyển',
    Delivered: 'Đã giao / Chờ khách xác nhận',
    Completed: 'Hoàn thành',
    Dispute: 'Đang khiếu nại',
    AdminReview: 'Chờ Admin xử lý',
    Refunded: 'Đã hoàn tiền',
    Cancelled: 'Đã hủy'
};

const STATUS_META = {
    Pending: ['clock-3', 'blue'],
    Processing: ['package-search', 'indigo'],
    Shipped: ['truck', 'cyan'],
    Delivered: ['package-check', 'emerald'],
    Completed: ['circle-check', 'emerald'],
    Dispute: ['badge-alert', 'rose'],
    AdminReview: ['scale', 'amber'],
    Refunded: ['wallet-cards', 'slate'],
    Cancelled: ['circle-x', 'slate']
};

let currentTab = window.KCS_ORDER_INITIAL_TAB || 'Pending';
let currentDisputeOrder = null;
let cancelOrderId = 0;
let cancelOrderPaid = false;
let ordersData = [];
let globalStats = {};
let selectedOrderIds = new Set();

function icon(name, cls = 'w-4 h-4') {
    return `<i data-lucide="${name}" class="${cls}"></i>`;
}

function hydrateIcons() {
    if (window.lucide) window.lucide.createIcons();
}

function escapeHtml(value) {
    return String(value ?? '').replace(/[&<>"']/g, (char) => ({
        '&': '&amp;',
        '<': '&lt;',
        '>': '&gt;',
        '"': '&quot;',
        "'": '&#039;'
    }[char]));
}

function escapeAttr(value) {
    return escapeHtml(value).replace(/`/g, '&#096;');
}

function formatPrice(value) {
    const amount = Number(value || 0);
    return new Intl.NumberFormat('vi-VN').format(amount) + ' đ';
}

function formatDate(value) {
    if (!value) return '--';
    const date = new Date(String(value).replace(' ', 'T'));
    if (Number.isNaN(date.getTime())) return escapeHtml(value);
    return date.toLocaleString('vi-VN', {
        day: '2-digit',
        month: '2-digit',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit'
    });
}

function toast(message, type = 'success', detail = '') {
    const container = document.getElementById('toast-container');
    if (!container) return;

    const item = document.createElement('div');
    const styles = {
        success: ['#dcfce7', '#15803d', 'check-circle-2'],
        error: ['#ffe4e6', '#be123c', 'circle-alert'],
        info: ['#e0f2fe', '#0369a1', 'info'],
        warning: ['#ffedd5', '#c2410c', 'triangle-alert']
    };
    const [bg, fg, iconName] = styles[type] || styles.info;
    item.style.cssText = `
        display:flex; gap:10px; align-items:flex-start; padding:13px 14px;
        border-radius:14px; border:1px solid rgba(15,23,42,.08);
        background:${bg}; color:${fg}; box-shadow:0 16px 34px rgba(15,23,42,.14);
        font-weight:850; line-height:1.35;
    `;
    item.innerHTML = `
        ${icon(iconName, 'w-5 h-5')}
        <span>
            <span style="display:block">${escapeHtml(message)}</span>
            ${detail ? `<small style="display:block;margin-top:3px;font-weight:650;color:rgba(15,23,42,.68)">${escapeHtml(detail)}</small>` : ''}
        </span>
    `;
    container.appendChild(item);
    hydrateIcons();
    setTimeout(() => item.remove(), 4200);
}

function confirmAction({
    title = 'Xác nhận thao tác',
    message = '',
    detail = '',
    confirmText = 'Xác nhận',
    tone = 'safe'
} = {}) {
    return new Promise((resolve) => {
        const oldModal = document.getElementById('orderConfirmModal');
        if (oldModal) oldModal.remove();

        const modal = document.createElement('section');
        modal.id = 'orderConfirmModal';
        modal.className = 'order-modal-overlay';
        modal.setAttribute('role', 'dialog');
        modal.setAttribute('aria-modal', 'true');
        modal.style.display = 'flex';
        modal.innerHTML = `
            <div class="order-modal-card">
                <div class="order-modal-head">
                    <div>
                        <h2 class="order-modal-title">${escapeHtml(title)}</h2>
                        <p class="order-modal-subtitle">${escapeHtml(message)}</p>
                    </div>
                    <button class="order-modal-close" type="button" data-confirm-cancel aria-label="Đóng">
                        ${icon('x')}
                    </button>
                </div>
                ${detail ? `
                    <div class="order-modal-body">
                        <div class="order-modal-warning ${tone === 'danger' ? 'refund' : 'no-refund'}">
                            ${icon(tone === 'danger' ? 'triangle-alert' : 'info')}
                            <span>${escapeHtml(detail)}</span>
                        </div>
                    </div>
                ` : ''}
                <div class="order-modal-foot">
                    <button type="button" class="order-modal-primary ${tone === 'danger' ? 'danger' : 'safe'}" data-confirm-ok>
                        ${icon('check-circle-2')} <span>${escapeHtml(confirmText)}</span>
                    </button>
                    <button type="button" class="order-modal-secondary" data-confirm-cancel>Hủy</button>
                </div>
            </div>
        `;
        document.body.appendChild(modal);
        hydrateIcons();

        const done = (value) => {
            modal.remove();
            resolve(value);
        };
        modal.addEventListener('click', (event) => {
            if (event.target === modal || event.target.closest('[data-confirm-cancel]')) done(false);
            if (event.target.closest('[data-confirm-ok]')) done(true);
        });
    });
}

function findOrderById(id) {
    return ordersData.find(order => Number(order.OrderID) === Number(id)) || null;
}

function closeModal(id) {
    const modal = document.getElementById(id);
    if (modal) modal.style.display = 'none';
    if (id === 'resolveModal') currentDisputeOrder = null;
}

window.closeModal = closeModal;

async function loadOrders(status) {
    currentTab = status;
    selectedOrderIds.clear();

    const listContainer = document.getElementById('order-list');
    if (listContainer) {
        listContainer.innerHTML = `
            <div class="order-loading-state">
                ${icon('loader-circle', 'w-7 h-7 animate-spin')}
                <strong>Đang tải đơn hàng...</strong>
            </div>
        `;
        hydrateIcons();
    }

    try {
        const params = new URLSearchParams({ tab: status });
        const response = await fetch(`/HeThongChamSocCaKoi/backend/api/shop/orders/get_orders_by_status.php?${params.toString()}`);
        const data = await response.json();
        if (!response.ok || !data.success) {
            throw new Error(data.error || `HTTP ${response.status}`);
        }
        ordersData = data.orders || [];
    } catch (error) {
        console.error(error);
        ordersData = [];
        toast('Không tải được danh sách đơn', 'error', error.message);
    }

    await updateStats();
    renderOrderList(status);
}

window.updateStats = async function updateStats() {
    try {
        const response = await fetch('/HeThongChamSocCaKoi/backend/api/shop/orders/get_shop_stats.php');
        const data = await response.json();
        if (!response.ok || !data.success) {
            throw new Error(data.error || `HTTP ${response.status}`);
        }

        globalStats = data.stats || {};
        setText('stat-pending', globalStats.pending_count ?? 0);
        setText('stat-shipped', globalStats.shipped_count ?? 0);
        setText('stat-dispute', globalStats.dispute_count ?? 0);
        setText('stat-paid-overdue', globalStats.paid_pending_overdue_count ?? 0);
        setText('stat-monthly-revenue', formatPrice(globalStats.monthly_revenue || 0));
        setText('stat-monthly-growth', `${globalStats.growth_rate_pct || '0%'} so với tháng trước`);
    } catch (error) {
        console.error(error);
    }
};

function setText(id, value) {
    const el = document.getElementById(id);
    if (el) el.textContent = value;
}

window.initApp = function initApp() {
    const urlParams = new URLSearchParams(window.location.search);
    currentTab = urlParams.get('tab') || window.KCS_ORDER_INITIAL_TAB || 'Pending';
    renderTabs();
    loadOrders(currentTab);
    hydrateIcons();

    window.addEventListener('click', (event) => {
        if (event.target.classList.contains('order-modal-overlay')) {
            event.target.style.display = 'none';
        }
    });
};

function renderTabs() {
    const tabsContainer = document.getElementById('status-tabs');
    if (!tabsContainer) return;

    tabsContainer.innerHTML = Object.entries(TABS).map(([key, label]) => {
        const isActive = key === currentTab;
        return `
            <button type="button"
                    data-status="${key}"
                    onclick="handleTabClick('${key}')"
                    class="seller-tab-btn ${isActive ? 'active' : ''}">
                ${escapeHtml(label)}
            </button>
        `;
    }).join('');
}

window.handleTabClick = function handleTabClick(newStatus) {
    if (newStatus === currentTab) return;
    currentTab = newStatus;
    history.pushState({ tab: newStatus }, '', `${window.location.pathname}?tab=${encodeURIComponent(newStatus)}`);
    renderTabs();
    loadOrders(newStatus);
};

function renderOrderList(status) {
    const listContainer = document.getElementById('order-list');
    const noOrdersEl = document.getElementById('no-orders');
    const currentTabNameEl = document.getElementById('current-tab-name');
    if (!listContainer || !noOrdersEl || !currentTabNameEl) return;

    currentTabNameEl.textContent = TABS[status] || status;
    renderBulkActions(status);

    if (!ordersData.length) {
        listContainer.innerHTML = '';
        noOrdersEl.style.display = 'block';
        renderBulkActions(status, true);
        hydrateIcons();
        return;
    }

    noOrdersEl.style.display = 'none';
    listContainer.innerHTML = ordersData.map(orderCardHTML).join('');
    hydrateIcons();
    updateBulkActions();
}

function getSla(order) {
    const age = Number(order.AgeHours || 0);
    const paid = order.PaymentStatus === 'PAID';

    if (order.Status === 'Pending' && !paid) {
        if (Number(order.IsPaymentOverdue) === 1 || age >= 24) {
            return ['danger', 'Quá 24 giờ chưa thanh toán', 'Có thể hủy như đơn treo, không hoàn tiền.'];
        }
        if (age >= 20) {
            return ['warning', 'Sắp quá hạn thanh toán', `Còn khoảng ${Math.max(0, 24 - age)} giờ trước mốc 24 giờ.`];
        }
        return ['neutral', 'Chờ khách thanh toán', 'Chưa chuyển sang chuẩn bị hàng.'];
    }

    if (order.Status === 'Pending' && paid) {
        if (Number(order.IsSlaOverdue) === 1 || age >= 12) {
            return ['danger', 'Đã thanh toán, quá SLA xác nhận', 'Nên xác nhận hoặc liên hệ khách ngay.'];
        }
        return ['good', 'Đã thanh toán, chờ xác nhận', 'Có thể chuyển sang chuẩn bị hàng.'];
    }

    if (order.Status === 'Processing') {
        if (Number(order.IsSlaOverdue) === 1 || age >= 48) {
            return ['warning', 'Chuẩn bị hàng quá 48 giờ', 'Cần cập nhật vận chuyển hoặc nhắn khách.'];
        }
        return ['neutral', 'Đang chuẩn bị hàng', 'Hoàn tất đóng gói rồi bàn giao vận chuyển.'];
    }

    if (order.Status === 'Shipped') {
        if (Number(order.IsSlaOverdue) === 1) {
            return ['warning', 'Đã quá thời gian dự kiến đến', 'Cần kiểm tra nhà xe/đơn vị vận chuyển.'];
        }
        return ['neutral', 'Đang vận chuyển', 'Chờ nhà xe/đơn vị vận chuyển báo đã giao tới khách.'];
    }

    if (order.Status === 'Dispute') {
        return [Number(order.IsSlaOverdue) === 1 ? 'danger' : 'warning', 'Đang khiếu nại', 'Ngưng thao tác vận chuyển, tập trung phản hồi và bằng chứng.'];
    }

    return ['neutral', 'Theo dõi', 'Không cần thao tác gấp ở bước này.'];
}

function orderCardHTML(order) {
    const paid = order.PaymentStatus === 'PAID';
    const [slaClass, slaTitle, slaText] = getSla(order);
    const itemSummary = order.ItemSummary || `${Number(order.ItemQty || 0)} sản phẩm`;

    return `
        <article class="seller-order-card ${slaClass}" id="order-card-${Number(order.OrderID)}">
            <div class="seller-order-main">
                <div class="seller-order-idblock">
                    ${order.Status === 'Shipped' ? `
                        <label class="seller-bulk-check" onclick="event.stopPropagation()">
                            <input type="checkbox" class="bulk-order-check" value="${Number(order.OrderID)}" onchange="toggleBulkOrder(this)">
                            Chọn
                        </label>
                    ` : ''}
                    <span>Mã đơn</span>
                    <strong>#${Number(order.OrderID)}</strong>
                    <small>${formatDate(order.OrderDate)}</small>
                    ${getStatusBadge(order)}
                </div>

                <div class="seller-order-customer">
                    <span>Khách hàng</span>
                    <strong>${escapeHtml(order.ReceiverName || 'Khách hàng')}</strong>
                    <button type="button"
                            class="seller-order-chat"
                            data-customer-id="${Number(order.UserID || 0)}"
                            data-customer-name="${escapeAttr(order.ReceiverName || 'Khách hàng')}"
                            onclick="chatOrderCustomer(this)">
                        ${icon('message-square', 'w-3.5 h-3.5')} Chat
                    </button>
                    <small>${escapeHtml(order.ReceiverPhone || 'Chưa có SĐT')}</small>
                    <p>${escapeHtml(order.ReceiverAddress || 'Chưa có địa chỉ')}</p>
                </div>

                <div class="seller-order-items">
                    <span>Sản phẩm</span>
                    <strong>${escapeHtml(itemSummary)}</strong>
                    <small>${Number(order.ItemLines || 0)} dòng hàng · ${Number(order.ItemQty || 0)} sản phẩm</small>
                    <div class="seller-order-shipping">
                        ${order.ShippingCarrier
                            ? `${icon('truck', 'w-4 h-4')} <span>${escapeHtml(order.ShippingCarrier)} · ${escapeHtml(order.ShippingCode || 'chưa có mã')}</span>`
                            : `${icon('package', 'w-4 h-4')} <span>Chưa có thông tin vận chuyển</span>`}
                    </div>
                </div>

                <div class="seller-order-money">
                    <span>Tổng tiền</span>
                    <strong>${formatPrice(order.TotalAmount)}</strong>
                    <div class="seller-order-badges">
                        ${getPaymentBadge(order)}
                        <em>${escapeHtml(order.PaymentMethod || '--')}</em>
                    </div>
                    <div class="seller-sla ${slaClass}">
                        ${icon(slaClass === 'danger' ? 'circle-alert' : (slaClass === 'warning' ? 'triangle-alert' : 'info'), 'w-4 h-4')}
                        <span><b>${escapeHtml(slaTitle)}</b>${escapeHtml(slaText)}</span>
                    </div>
                </div>
            </div>

            <div class="seller-order-actions">
                <a class="seller-action-btn dark" href="/HeThongChamSocCaKoi/frontend/shop/order_detail.php?id=${Number(order.OrderID)}">
                    ${icon('eye')} Chi tiết
                </a>
                ${orderActionsHTML(order, paid)}
            </div>
        </article>
    `;
}

function orderActionsHTML(order, paid) {
    const id = Number(order.OrderID);

    if (order.Status === 'Pending') {
        return `
            <button class="seller-action-btn danger" type="button" onclick="confirmCancel(${id})">
                ${icon(paid ? 'refresh-ccw' : 'x-circle')} ${paid ? 'Từ chối & hoàn tiền' : 'Hủy đơn treo'}
            </button>
            ${paid ? `
                <button class="seller-action-btn primary" type="button" data-order-id="${id}" onclick="changeStatus(this, 'Processing', 'Shop xác nhận đơn đã thanh toán và bắt đầu chuẩn bị hàng')">
                    ${icon('check')} Xác nhận
                </button>
            ` : `
                <button class="seller-action-btn disabled" type="button" disabled>
                    ${icon('hourglass')} Chờ thanh toán
                </button>
            `}
        `;
    }

    if (order.Status === 'Processing') {
        return `
            <button class="seller-action-btn danger-soft" type="button" onclick="confirmCancel(${id})">
                ${icon('ban')} Hủy & hoàn tiền
            </button>
            <button class="seller-action-btn primary" type="button" onclick="openShipModal(${id})">
                ${icon('send')} Bàn giao vận chuyển
            </button>
        `;
    }

    if (order.Status === 'Shipped') {
        return `
            <button class="seller-action-btn primary" type="button" data-order-id="${id}" onclick="markDelivered(this)">
                ${icon('package-check')} Nhà xe báo đã giao
            </button>
        `;
    }

    if (order.Status === 'Dispute') {
        return `
            <button class="seller-action-btn danger" type="button" onclick="openResolveModal(findOrderById(${id}))">
                ${icon('shield-alert')} Xử lý khiếu nại
            </button>
        `;
    }

    return '';
}

function getStatusBadge(order) {
    const status = order.Status || 'Pending';
    const [iconName, color] = STATUS_META[status] || ['help-circle', 'slate'];
    return `<span class="seller-status-badge ${color}">${icon(iconName, 'w-3.5 h-3.5')} ${escapeHtml(TABS[status] || status)}</span>`;
}

function getPaymentBadge(order) {
    const paid = order.PaymentStatus === 'PAID';
    return `<span class="seller-payment-badge ${paid ? 'paid' : 'unpaid'}">${paid ? 'Đã thanh toán' : 'Chưa thanh toán'}</span>`;
}

function renderBulkActions(status, forceHide = false) {
    const bulkEl = document.getElementById('bulk-actions');
    if (!bulkEl) return;

    if (forceHide || status !== 'Shipped') {
        bulkEl.classList.add('hidden');
        bulkEl.innerHTML = '';
        return;
    }

    bulkEl.classList.remove('hidden');
    bulkEl.innerHTML = `
        <div class="seller-bulk-panel">
            <div>
                <strong>Cập nhật nhà xe báo giao hàng</strong>
                <p>Chọn các đơn đã được nhà xe/đơn vị vận chuyển xác nhận đã giao tới khách.</p>
            </div>
            <div class="seller-bulk-actions">
                <label>
                    <input type="checkbox" id="bulk-select-all" onchange="toggleSelectAllShipped(this)">
                    Chọn tất cả
                </label>
                <span id="bulk-selected-count">Đã chọn 0 đơn</span>
                <button id="bulk-delivered-btn" class="seller-action-btn primary" type="button" onclick="bulkMarkDelivered()" disabled>
                    ${icon('package-check')} Nhà xe báo đã giao
                </button>
            </div>
        </div>
    `;
    hydrateIcons();
}

window.toggleBulkOrder = function toggleBulkOrder(checkbox) {
    const id = parseInt(checkbox.value, 10);
    if (!id) return;
    if (checkbox.checked) selectedOrderIds.add(id);
    else selectedOrderIds.delete(id);
    updateBulkActions();
};

window.toggleSelectAllShipped = function toggleSelectAllShipped(checkbox) {
    document.querySelectorAll('.bulk-order-check').forEach((item) => {
        item.checked = checkbox.checked;
        const id = parseInt(item.value, 10);
        if (!id) return;
        if (checkbox.checked) selectedOrderIds.add(id);
        else selectedOrderIds.delete(id);
    });
    updateBulkActions();
};

function updateBulkActions() {
    const checks = Array.from(document.querySelectorAll('.bulk-order-check'));
    const selectedVisible = checks.filter(item => selectedOrderIds.has(parseInt(item.value, 10)));
    setText('bulk-selected-count', `Đã chọn ${selectedVisible.length} đơn`);
    const actionBtn = document.getElementById('bulk-delivered-btn');
    if (actionBtn) actionBtn.disabled = selectedVisible.length === 0;
    const selectAll = document.getElementById('bulk-select-all');
    if (selectAll) {
        selectAll.checked = checks.length > 0 && selectedVisible.length === checks.length;
        selectAll.indeterminate = selectedVisible.length > 0 && selectedVisible.length < checks.length;
    }
}

window.chatOrderCustomer = function chatOrderCustomer(btn) {
    const customerId = Number(btn.dataset.customerId || 0);
    const name = btn.dataset.customerName || 'Khách hàng';
    if (customerId && window.openGlobalChatWith) {
        window.openGlobalChatWith(customerId, name);
    }
};

window.changeStatus = async function changeStatus(btnEl, newStatus, reason) {
    const orderId = parseInt(btnEl.dataset.orderId || '0', 10);
    if (!orderId) return;

    const original = btnEl.innerHTML;
    btnEl.disabled = true;
    btnEl.innerHTML = `${icon('loader-circle', 'w-4 h-4 animate-spin')} Đang xử lý`;
    hydrateIcons();

    try {
        const response = await fetch('/HeThongChamSocCaKoi/backend/api/shop/order_process/change_status.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ order_id: orderId, status: newStatus, reason })
        });
        const res = await response.json();
        if (!response.ok || !res.success) throw new Error(res.error || `HTTP ${response.status}`);
        await loadOrders(currentTab);
        toast(`Đơn #${orderId} đã chuyển sang ${TABS[newStatus] || newStatus}`, 'success');
    } catch (error) {
        toast(`Không thể cập nhật đơn #${orderId}`, 'error', error.message);
    } finally {
        btnEl.disabled = false;
        btnEl.innerHTML = original;
        hydrateIcons();
    }
};

window.confirmCancel = function confirmCancel(id) {
    const order = findOrderById(id);
    cancelOrderId = Number(id);
    cancelOrderPaid = (order && order.PaymentStatus === 'PAID');

    const warning = document.getElementById('cancelWarning');
    const title = document.getElementById('cancelModalTitle');
    const subtitle = document.getElementById('cancelModalSubtitle');
    const submitBtn = document.getElementById('cancelSubmitBtn');

    if (title) title.textContent = cancelOrderPaid ? 'Hủy đơn đã thanh toán' : 'Hủy đơn chưa thanh toán';
    if (subtitle) {
        subtitle.textContent = cancelOrderPaid
            ? `Đơn #${cancelOrderId} sẽ được hoàn tiền vào ví khách sau khi hủy.`
            : `Đơn #${cancelOrderId} chưa ghi nhận thanh toán nên chỉ chuyển sang đã hủy.`;
    }
    if (warning) {
        warning.className = `order-modal-warning ${cancelOrderPaid ? 'refund' : 'no-refund'}`;
        warning.innerHTML = cancelOrderPaid
            ? `${icon('refresh-ccw')}<span>Đơn này đã thanh toán. Hệ thống sẽ hoàn ${formatPrice(order.TotalAmount)} vào ví KoiPay của khách.</span>`
            : `${icon('info')}<span>Đơn này chưa thanh toán. Hủy đơn sẽ không hoàn tiền và không ảnh hưởng số dư khách.</span>`;
    }
    if (submitBtn) {
        submitBtn.className = `order-modal-primary ${cancelOrderPaid ? 'danger' : 'safe'}`;
        submitBtn.innerHTML = cancelOrderPaid
            ? `${icon('refresh-ccw')}<span>Hủy đơn & hoàn tiền</span>`
            : `${icon('x-circle')}<span>Hủy đơn chưa thanh toán</span>`;
    }

    const reason = document.getElementById('cancelReason');
    if (reason) reason.value = '';
    const modal = document.getElementById('cancelModal');
    if (modal) modal.style.display = 'flex';
    hydrateIcons();
};

window.submitShopCancel = async function submitShopCancel() {
    const reasonEl = document.getElementById('cancelReason');
    const btnEl = document.getElementById('cancelSubmitBtn');
    const reason = reasonEl ? reasonEl.value.trim() : '';

    if (!reason) {
        toast('Vui lòng nhập lý do hủy đơn', 'warning');
        if (reasonEl) reasonEl.focus();
        return;
    }

    const original = btnEl ? btnEl.innerHTML : '';
    if (btnEl) {
        btnEl.disabled = true;
        btnEl.innerHTML = `${icon('loader-circle', 'w-4 h-4 animate-spin')} Đang hủy đơn`;
        hydrateIcons();
    }

    try {
        const response = await fetch('/HeThongChamSocCaKoi/backend/api/shop/order_process/shop_cancel.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ order_id: cancelOrderId, reason })
        });
        const res = await response.json();
        if (!response.ok || !res.success) throw new Error(res.error || `HTTP ${response.status}`);

        closeModal('cancelModal');
        await loadOrders(currentTab);
        if (res.refunded) {
            toast(`Đã hủy đơn #${cancelOrderId} và hoàn tiền`, 'success', `Số tiền hoàn: ${formatPrice(res.amount || 0)}`);
        } else {
            toast(`Đã hủy đơn #${cancelOrderId}`, 'success', 'Đơn chưa thanh toán nên không phát sinh hoàn tiền.');
        }
    } catch (error) {
        toast(`Không thể hủy đơn #${cancelOrderId}`, 'error', error.message);
    } finally {
        if (btnEl) {
            btnEl.disabled = false;
            btnEl.innerHTML = original;
        }
        if (reasonEl) reasonEl.value = '';
        hydrateIcons();
    }
};

window.openShipModal = function openShipModal(orderId) {
    const input = document.getElementById('shipOrderId');
    if (input) input.value = orderId;
    const modal = document.getElementById('shipModal');
    if (modal) modal.style.display = 'flex';
    hydrateIcons();
};

window.submitShipping = async function submitShipping(event) {
    event.preventDefault();
    const formEl = event.target;
    const orderId = document.getElementById('shipOrderId')?.value || '';
    const btnEl = document.getElementById('shipSubmitBtn');
    const original = btnEl ? btnEl.innerHTML : '';

    if (btnEl) {
        btnEl.disabled = true;
        btnEl.innerHTML = `${icon('loader-circle', 'w-4 h-4 animate-spin')} Đang cập nhật`;
        hydrateIcons();
    }

    try {
        const response = await fetch('/HeThongChamSocCaKoi/backend/api/shop/order_process/update_shipping.php', {
            method: 'POST',
            body: new FormData(formEl)
        });
        const res = await response.json();
        if (!response.ok || !res.success) throw new Error(res.error || `HTTP ${response.status}`);
        closeModal('shipModal');
        formEl.reset();
        await loadOrders(currentTab);
        toast(`Đã cập nhật vận chuyển cho đơn #${orderId}`, 'success');
    } catch (error) {
        toast(`Không thể cập nhật vận chuyển đơn #${orderId}`, 'error', error.message);
    } finally {
        if (btnEl) {
            btnEl.disabled = false;
            btnEl.innerHTML = original;
        }
        hydrateIcons();
    }
};

window.bulkMarkDelivered = async function bulkMarkDelivered() {
    const ids = Array.from(selectedOrderIds);
    if (!ids.length) return;
    const accepted = await confirmAction({
        title: 'Ghi nhận nhà xe báo đã giao?',
        message: `Bạn đang chuyển ${ids.length} đơn sang trạng thái chờ khách kiểm tra.`,
        detail: 'Chỉ thực hiện khi nhà xe/đơn vị vận chuyển đã báo giao tới địa chỉ nhận hàng. Sau bước này khách mới có thể xác nhận đã nhận hoặc gửi khiếu nại.',
        confirmText: 'Ghi nhận đã giao',
        tone: 'safe'
    });
    if (!accepted) return;

    const btn = document.getElementById('bulk-delivered-btn');
    const original = btn ? btn.innerHTML : '';
    if (btn) {
        btn.disabled = true;
        btn.innerHTML = `${icon('loader-circle', 'w-4 h-4 animate-spin')} Đang cập nhật`;
        hydrateIcons();
    }

    let successCount = 0;
    const failed = [];
    for (const orderId of ids) {
        try {
            const response = await fetch('/HeThongChamSocCaKoi/backend/api/shop/order_process/mark_delivered.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ order_id: orderId })
            });
            const res = await response.json();
            if (!response.ok || !res.success) throw new Error(res.error || `HTTP ${response.status}`);
            successCount++;
        } catch (error) {
            failed.push(`#${orderId}: ${error.message}`);
        }
    }

    selectedOrderIds.clear();
    await loadOrders(currentTab);

    if (btn) {
        btn.disabled = false;
        btn.innerHTML = original;
    }
    if (failed.length) {
        console.warn('Bulk delivered failed:', failed);
        toast(`Đã cập nhật ${successCount}/${ids.length} đơn`, 'warning', 'Một số đơn lỗi, xem console để kiểm tra.');
    } else {
        toast(`Đã ghi nhận ${successCount} đơn nhà xe báo đã giao`, 'success');
    }
};

window.markDelivered = async function markDelivered(btnEl) {
    const orderId = parseInt(btnEl.dataset.orderId || '0', 10);
    if (!orderId) return;
    const accepted = await confirmAction({
        title: `Ghi nhận nhà xe báo đã giao đơn #${orderId}?`,
        message: 'Thao tác này chuyển đơn sang bước khách kiểm tra và xác nhận.',
        detail: 'Không dùng bước này khi shop mới bàn giao cho nhà xe. Chỉ dùng khi nhà xe/shipper báo hàng đã tới địa chỉ nhận.',
        confirmText: 'Ghi nhận đã giao',
        tone: 'safe'
    });
    if (!accepted) return;

    const original = btnEl.innerHTML;
    btnEl.disabled = true;
    btnEl.innerHTML = `${icon('loader-circle', 'w-4 h-4 animate-spin')} Đang cập nhật`;
    hydrateIcons();

    try {
        const response = await fetch('/HeThongChamSocCaKoi/backend/api/shop/order_process/mark_delivered.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ order_id: orderId })
        });
        const res = await response.json();
        if (!response.ok || !res.success) throw new Error(res.error || `HTTP ${response.status}`);
        await loadOrders(currentTab);
        toast(`Đơn #${orderId} đã ghi nhận nhà xe báo đã giao`, 'success');
    } catch (error) {
        toast(`Không thể cập nhật đơn #${orderId}`, 'error', error.message);
    } finally {
        btnEl.disabled = false;
        btnEl.innerHTML = original;
        hydrateIcons();
    }
};

function parseEvidenceItems(rawEvidence) {
    if (!rawEvidence) return [];
    try {
        const parsed = JSON.parse(rawEvidence);
        if (Array.isArray(parsed)) {
            return parsed.map((item) => {
                if (typeof item === 'string') return { url: item, name: item.split('/').pop() || 'Bằng chứng' };
                if (item && typeof item === 'object') {
                    const url = item.url || item.path || '';
                    return { url, name: item.name || item.original_name || url.split('/').pop() || 'Bằng chứng' };
                }
                return null;
            }).filter(Boolean);
        }
    } catch (error) {
        return [{ url: rawEvidence, name: rawEvidence.split('/').pop() || 'Bằng chứng' }];
    }
    return [{ url: rawEvidence, name: rawEvidence.split('/').pop() || 'Bằng chứng' }];
}

window.openResolveModal = function openResolveModal(orderData) {
    if (!orderData) {
        toast('Không đọc được dữ liệu khiếu nại', 'error');
        return;
    }
    currentDisputeOrder = orderData;
    const reasonEl = document.getElementById('disputeReasonText');
    if (reasonEl) reasonEl.textContent = orderData.DisputeReason || 'Khách chưa ghi lý do chi tiết.';

    const evidenceItems = parseEvidenceItems(orderData.DisputeEvidence);
    const evidenceList = document.getElementById('disputeEvidenceList');
    if (evidenceList) {
        evidenceList.innerHTML = evidenceItems.length
            ? evidenceItems.map((item, index) => `
                <a href="${escapeAttr(item.url)}" target="_blank" style="display:flex;justify-content:space-between;gap:12px;padding:10px 12px;border:1px solid #e7eff3;border-radius:12px;background:#f8fbfc;color:#0d2233;text-decoration:none">
                    <span>${index + 1}. ${escapeHtml(item.name)}</span>
                    <b>Mở</b>
                </a>
            `).join('')
            : '<div style="color:#7b8fa1">Chưa có file bằng chứng.</div>';
    }
    const modal = document.getElementById('resolveModal');
    if (modal) modal.style.display = 'flex';
    hydrateIcons();
};

window.submitResolve = async function submitResolve(action) {
    const orderId = Number(currentDisputeOrder?.OrderID || 0);
    const replyEl = document.getElementById('disputeReply');
    const reply = replyEl ? replyEl.value.trim() : '';
    if (!orderId) {
        toast('Chưa chọn được đơn khiếu nại', 'error');
        return;
    }

    const btn = action === 'refund' ? document.getElementById('resolveRefundBtn') : document.getElementById('resolveRejectBtn');
    const original = btn ? btn.innerHTML : '';
    if (btn) {
        btn.disabled = true;
        btn.innerHTML = `${icon('loader-circle', 'w-4 h-4 animate-spin')} Đang gửi`;
        hydrateIcons();
    }

    try {
        const response = await fetch('/HeThongChamSocCaKoi/backend/api/shop/order_process/resolve_dispute.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ order_id: orderId, action, reply })
        });
        const res = await response.json();
        if (!response.ok || !res.success) throw new Error(res.error || `HTTP ${response.status}`);
        closeModal('resolveModal');
        if (replyEl) replyEl.value = '';
        await loadOrders(currentTab);
        toast(action === 'refund' ? `Đã hoàn tiền đơn #${orderId}` : `Đã chuyển đơn #${orderId} cho Admin`, 'success', res.message || '');
    } catch (error) {
        toast(`Không thể xử lý khiếu nại đơn #${orderId}`, 'error', error.message);
    } finally {
        if (btn) {
            btn.disabled = false;
            btn.innerHTML = original;
        }
        hydrateIcons();
    }
};

document.addEventListener('DOMContentLoaded', () => {
    window.initApp();
});
