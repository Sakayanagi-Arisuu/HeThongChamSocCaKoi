const customerVoucherState = {
    savedOnly: false,
    items: []
};

function customerVoucherEscape(value) {
    return String(value || '').replace(/[&<>"']/g, char => ({
        '&': '&amp;',
        '<': '&lt;',
        '>': '&gt;',
        '"': '&quot;',
        "'": '&#039;'
    })[char]);
}

function customerVoucherMoney(value) {
    return Number(value || 0).toLocaleString('vi-VN');
}

function customerVoucherCleanText(value, fallback) {
    const cleaned = String(value || '')
        .replace(/\r/g, '\n')
        .split(/\n+/)
        .map(line => line.replace(/\[[^\]]{1,32}\]\s*/g, '').trim())
        .filter(Boolean);
    const unique = [...new Set(cleaned)];
    const readable = unique.find(line => line.length > 8 && !/^[A-Z0-9_-]+$/.test(line));
    return readable || unique[0] || fallback;
}

function customerVoucherLabel(voucher) {
    if (voucher.DiscountType === 'percent') {
        return `-${customerVoucherMoney(voucher.DiscountValue)}%`;
    }
    return `-${customerVoucherMoney(voucher.DiscountValue)}đ`;
}

function customerVoucherToast(message, type = 'success') {
    let stack = document.getElementById('toast-stack');
    if (!stack) {
        stack = document.createElement('div');
        stack.id = 'toast-stack';
        stack.className = 'toast-stack';
        document.body.appendChild(stack);
    }
    const toast = document.createElement('div');
    toast.className = `commerce-toast ${type}`;
    toast.innerHTML = `<i class="fas fa-${type === 'error' ? 'circle-xmark' : 'circle-check'}"></i><span>${customerVoucherEscape(message)}</span>`;
    stack.appendChild(toast);
    window.setTimeout(() => toast.remove(), 3200);
}

function customerVoucherCard(voucher) {
    const saved = Number(voucher.IsSaved) === 1;
    const eligible = Number(voucher.Eligible) === 1;
    const shop = voucher.Scope === 'shop';
    const minimum = Number(voucher.MinOrderAmount || 0);
    const maxDiscount = Number(voucher.MaxDiscountAmount || 0);
    const expires = new Date(String(voucher.EndDate).replace(' ', 'T')).toLocaleDateString('vi-VN');
    const scopeName = shop
        ? (voucher.ShopName || 'Voucher của shop')
        : 'Voucher toàn sàn KoiCareS';
    const title = customerVoucherCleanText(voucher.Note, `Ưu đãi mã ${voucher.Code}`);

    return `
        <article class="customer-voucher-card ${shop ? 'shop' : 'system'}" data-voucher-id="${Number(voucher.VoucherID)}">
            <div class="customer-voucher-value">
                <strong>${customerVoucherLabel(voucher)}</strong>
                <span>${shop ? 'SHOP VOUCHER' : 'TOÀN SÀN'}</span>
            </div>
            <div class="customer-voucher-info">
                <span class="customer-voucher-scope">${customerVoucherEscape(scopeName)}</span>
                <h3>${customerVoucherEscape(title)}</h3>
                <div class="customer-voucher-meta">
                    ${minimum > 0 ? `Đơn tối thiểu ${customerVoucherMoney(minimum)}đ` : 'Không yêu cầu giá trị đơn'}
                    ${maxDiscount > 0 ? ` · Giảm tối đa ${customerVoucherMoney(maxDiscount)}đ` : ''}
                    · HSD ${expires}
                </div>
                <div class="customer-voucher-actions">
                    <span class="customer-voucher-code">${customerVoucherEscape(voucher.Code)}</span>
                    <button type="button"
                        class="customer-voucher-save ${saved ? 'saved' : ''}"
                        data-save-voucher="${Number(voucher.VoucherID)}"
                        data-saved="${saved ? '1' : '0'}"
                        ${eligible ? '' : 'disabled'}
                        title="${eligible ? '' : customerVoucherEscape(voucher.IneligibleReason || 'Voucher chưa phù hợp')}">
                        ${eligible ? (saved ? 'Đã lưu' : 'Lưu mã') : customerVoucherEscape(voucher.IneligibleReason || 'Không phù hợp')}
                    </button>
                </div>
            </div>
        </article>
    `;
}

async function loadCustomerVouchers() {
    const grid = document.getElementById('customer-voucher-grid');
    if (!grid) return;

    const params = new URLSearchParams();
    if (customerVoucherState.savedOnly) params.set('saved_only', '1');
    const context = window.CUSTOMER_VOUCHER_PAGE || {};
    if (context.shopId) params.set('shop_id', context.shopId);
    if (context.orderId) params.set('order_id', context.orderId);

    grid.innerHTML = '<div class="customer-voucher-empty"><i class="fas fa-spinner fa-spin"></i><span>Đang tải voucher...</span></div>';
    try {
        const response = await fetch(`/HeThongChamSocCaKoi/backend/api/shop/vouchers/customer_list.php?${params}`);
        const data = await response.json();
        if (!response.ok || !data.success) throw new Error(data.error || 'Không tải được voucher');

        customerVoucherState.items = data.items || [];
        grid.innerHTML = customerVoucherState.items.map(customerVoucherCard).join('');
        const empty = document.getElementById('customer-voucher-empty');
        if (empty) empty.hidden = customerVoucherState.items.length > 0;
        const count = document.getElementById('voucher-market-count');
        if (count) count.textContent = `${customerVoucherState.items.length} voucher đang khả dụng`;
        bindVoucherSaveButtons();
    } catch (error) {
        grid.innerHTML = '';
        const empty = document.getElementById('customer-voucher-empty');
        if (empty) {
            empty.hidden = false;
            const strong = empty.querySelector('strong');
            if (strong) strong.textContent = error.message || 'Không tải được voucher';
        }
    }
}

async function saveCustomerVoucher(voucherId, button) {
    const config = window.CUSTOMER_VOUCHER_PAGE || {};
    if (!config.loggedIn) {
        location.href = config.loginUrl || '/HeThongChamSocCaKoi/frontend/auth/login_normal.php';
        return;
    }

    const isSaved = button && button.dataset.saved === '1';
    if (button) button.disabled = true;
    try {
        const response = await fetch('/HeThongChamSocCaKoi/backend/api/shop/vouchers/save.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                voucher_id: Number(voucherId),
                action: isSaved ? 'remove' : 'save'
            })
        });
        const data = await response.json();
        if (!response.ok || !data.success) throw new Error(data.error || 'Không thể cập nhật voucher');

        customerVoucherToast(data.message || 'Đã cập nhật ví voucher');
        document.querySelectorAll(`[data-save-voucher="${Number(voucherId)}"]`).forEach(target => {
            target.dataset.saved = data.saved ? '1' : '0';
            target.classList.toggle('saved', Boolean(data.saved));
            target.textContent = data.saved ? 'Đã lưu' : 'Lưu mã';
            target.disabled = false;
        });

        if (customerVoucherState.savedOnly && !data.saved) {
            loadCustomerVouchers();
        }
    } catch (error) {
        if (button) button.disabled = false;
        customerVoucherToast(error.message || 'Không thể cập nhật voucher', 'error');
    }
}

function bindVoucherSaveButtons() {
    document.querySelectorAll('[data-save-voucher]').forEach(button => {
        if (button.dataset.bound === '1') return;
        button.dataset.bound = '1';
        button.addEventListener('click', () => saveCustomerVoucher(button.dataset.saveVoucher, button));
    });
}

document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('[data-voucher-filter]').forEach(button => {
        button.addEventListener('click', () => {
            document.querySelectorAll('[data-voucher-filter]').forEach(item => item.classList.remove('active'));
            button.classList.add('active');
            customerVoucherState.savedOnly = button.dataset.voucherFilter === 'saved';
            loadCustomerVouchers();
        });
    });
    bindVoucherSaveButtons();
    loadCustomerVouchers();
});
