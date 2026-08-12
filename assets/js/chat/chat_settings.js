(function () {
    const API_URL = '/HeThongChamSocCaKoi/backend/api/chat/settings.php';
    const defaults = {
        auto_reply_enabled: 1,
        greeting_message: 'Shop đã nhận tin nhắn của bạn. Mình kiểm tra và phản hồi ngay nhé.',
        quick_replies: [
            'Shop đã nhận được tin nhắn, mình kiểm tra và phản hồi bạn ngay nhé.',
            'Bạn gửi thêm ảnh hoặc mã đơn để shop kiểm tra chính xác hơn nhé.',
            'Sản phẩm hiện còn hàng, shop có thể hỗ trợ tư vấn thêm nếu bạn cần.'
        ],
        stock_template: 'Shop đã nhận câu hỏi về tồn kho. Mình kiểm tra số lượng thực tế và phản hồi ngay.',
        shipping_template: 'Shop đã nhận câu hỏi về vận chuyển. Mình sẽ xác nhận thời gian giao theo địa chỉ của bạn.',
        promo_template: 'Shop đã nhận câu hỏi về ưu đãi. Bạn gửi thêm số lượng cần mua để shop kiểm tra giá tốt nhé.'
    };

    const $ = (selector) => document.querySelector(selector);
    const csrfToken = () => window.KCS_CHAT_SETTINGS_CSRF || '';
    let isSaving = false;
    let hydrating = false;

    const toast = (message, type = 'success') => {
        const stack = $('#chat-settings-toast');
        if (!stack) return;
        const item = document.createElement('div');
        item.className = `chat-settings-toast-item ${type}`;
        item.textContent = message;
        stack.appendChild(item);
        window.setTimeout(() => item.remove(), 3600);
    };

    const escapeHtml = (value) => String(value || '').replace(/[&<>"']/g, (char) => ({
        '&': '&amp;',
        '<': '&lt;',
        '>': '&gt;',
        '"': '&quot;',
        "'": '&#39;'
    }[char]));

    const setSaveState = (message, state = 'dirty') => {
        const el = $('#chat-settings-save-state');
        if (!el) return;
        el.textContent = message;
        el.classList.toggle('saved', state === 'saved');
    };

    const updateAutoReplyPill = () => {
        const pill = $('#auto-reply-state-pill');
        const checked = !!$('#auto_reply_enabled')?.checked;
        if (!pill) return;
        pill.textContent = checked ? 'Auto-reply đang bật' : 'Auto-reply đang tắt';
        pill.classList.toggle('is-off', !checked);
        pill.classList.toggle('is-on', checked);
    };

    const markDirty = () => {
        if (!hydrating) setSaveState('Có thay đổi chưa lưu', 'dirty');
    };

    const updatePreview = () => {
        const preview = $('#auto-reply-preview');
        if (!preview) return;
        const stock = ($('#stock_template')?.value || defaults.stock_template).trim();
        preview.textContent = stock || defaults.stock_template;
    };

    const addQuickReplyInput = (value = '', options = {}) => {
        const list = $('#quick-replies-list');
        if (!list) return;
        if (list.children.length >= 8) {
            toast('Tối đa 8 câu trả lời nhanh.', 'error');
            return;
        }

        const row = document.createElement('div');
        row.className = 'quick-reply-input';
        row.innerHTML = `
            <input type="text" maxlength="180" value="${escapeHtml(value)}" placeholder="Ví dụ: Shop kiểm tra tồn kho và báo bạn ngay.">
            <button type="button" aria-label="Xóa câu trả lời nhanh"><i class="fas fa-trash"></i></button>
        `;
        row.querySelector('input')?.addEventListener('input', markDirty);
        row.querySelector('button')?.addEventListener('click', () => {
            row.remove();
            markDirty();
        });
        list.appendChild(row);
        if (!options.silent) markDirty();
    };

    const setFormValues = (settings) => {
        hydrating = true;
        const data = { ...defaults, ...(settings || {}) };
        if ($('#auto_reply_enabled')) $('#auto_reply_enabled').checked = Number(data.auto_reply_enabled) === 1;
        if ($('#greeting_message')) $('#greeting_message').value = data.greeting_message || '';
        if ($('#stock_template')) $('#stock_template').value = data.stock_template || '';
        if ($('#shipping_template')) $('#shipping_template').value = data.shipping_template || '';
        if ($('#promo_template')) $('#promo_template').value = data.promo_template || '';

        const list = $('#quick-replies-list');
        if (list) list.innerHTML = '';
        const replies = Array.isArray(data.quick_replies) && data.quick_replies.length
            ? data.quick_replies
            : defaults.quick_replies;
        replies.slice(0, 8).forEach((reply) => addQuickReplyInput(reply, { silent: true }));
        updatePreview();
        updateAutoReplyPill();
        setSaveState('Đã đồng bộ với hệ thống', 'saved');
        hydrating = false;
    };

    const readFormValues = () => ({
        auto_reply_enabled: $('#auto_reply_enabled')?.checked ? 1 : 0,
        greeting_message: ($('#greeting_message')?.value || '').trim(),
        quick_replies: Array.from(document.querySelectorAll('.quick-reply-input input'))
            .map((input) => input.value.trim())
            .filter(Boolean)
            .slice(0, 8),
        stock_template: ($('#stock_template')?.value || '').trim(),
        shipping_template: ($('#shipping_template')?.value || '').trim(),
        promo_template: ($('#promo_template')?.value || '').trim()
    });

    const loadSettings = async () => {
        const reloadBtn = $('#reload-chat-settings');
        if (reloadBtn) reloadBtn.disabled = true;
        setSaveState('Đang tải cấu hình...', 'dirty');
        try {
            const res = await fetch(API_URL, { credentials: 'same-origin' });
            const data = await res.json();
            if (!res.ok || !data.success) {
                throw new Error(data.error || 'Không tải được cài đặt chat.');
            }
            setFormValues(data.settings || defaults);
        } catch (error) {
            setFormValues(defaults);
            setSaveState('Không tải được cấu hình, đang dùng mặc định', 'dirty');
            toast(error.message || 'Không tải được cài đặt chat.', 'error');
        } finally {
            if (reloadBtn) reloadBtn.disabled = false;
        }
    };

    const saveSettings = async (event = null, options = {}) => {
        if (event) event.preventDefault();
        if (isSaving) return;
        isSaving = true;
        setSaveState('Đang lưu...', 'dirty');

        const saveBtn = $('#save-chat-settings');
        if (saveBtn) saveBtn.disabled = true;
        try {
            const payload = readFormValues();
            const res = await fetch(API_URL, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-Token': csrfToken()
                },
                body: JSON.stringify(payload)
            });
            const data = await res.json();
            if (!res.ok || !data.success) {
                throw new Error(data.error || 'Không lưu được cài đặt chat.');
            }
            setFormValues(data.settings || payload);
            if (!options.silent) toast('Đã lưu cài đặt chat.');
        } catch (error) {
            setSaveState('Lưu thất bại, vui lòng thử lại', 'dirty');
            toast(error.message || 'Không lưu được cài đặt chat.', 'error');
        } finally {
            if (saveBtn) saveBtn.disabled = false;
            isSaving = false;
        }
    };

    document.addEventListener('DOMContentLoaded', () => {
        $('#chat-settings-form')?.addEventListener('submit', saveSettings);
        $('#reload-chat-settings')?.addEventListener('click', loadSettings);
        $('#add-quick-reply')?.addEventListener('click', () => addQuickReplyInput(''));
        $('#auto_reply_enabled')?.addEventListener('change', () => {
            updateAutoReplyPill();
            saveSettings(null, { silent: true });
        });
        document.querySelectorAll('[data-preset]').forEach((button) => {
            button.addEventListener('click', () => addQuickReplyInput(button.dataset.preset || ''));
        });
        ['#greeting_message', '#stock_template', '#shipping_template', '#promo_template'].forEach((selector) => {
            $(selector)?.addEventListener('input', () => {
                updatePreview();
                markDirty();
            });
        });
        loadSettings();
    });
}());
