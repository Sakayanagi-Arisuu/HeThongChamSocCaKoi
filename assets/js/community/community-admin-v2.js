(function () {
    'use strict';

    const cfg = window.KCSCommunityAdmin || {};
    const apiBase = '/HeThongChamSocCaKoi/backend/api/community/v2/admin/';
    const state = {
        data: null,
        pendingAction: null,
        pendingBan: null,
    };

    const $ = (selector, root = document) => root.querySelector(selector);
    const $$ = (selector, root = document) => Array.from(root.querySelectorAll(selector));

    function escapeHtml(value) {
        return String(value ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function formatTime(value) {
        if (!value) return '';
        const date = new Date(String(value).replace(' ', 'T'));
        if (Number.isNaN(date.getTime())) return escapeHtml(value);
        return date.toLocaleString('vi-VN', { hour: '2-digit', minute: '2-digit', day: '2-digit', month: '2-digit', year: 'numeric' });
    }

    async function request(endpoint, options = {}) {
        const headers = new Headers(options.headers || {});
        const method = String(options.method || 'GET').toUpperCase();
        let body = options.body;
        if (!['GET', 'HEAD'].includes(method)) {
            headers.set('X-CSRF-Token', cfg.csrf || '');
            headers.set('Content-Type', 'application/json');
            body = JSON.stringify(body || {});
        }
        const response = await fetch(apiBase + endpoint, {
            method,
            headers,
            body,
            credentials: 'same-origin',
        });
        const payload = await response.json().catch(() => ({}));
        if (!response.ok || payload.success === false) {
            throw new Error(payload.error || payload.message || 'Không xử lý được yêu cầu.');
        }
        return payload;
    }

    function toast(message, type = 'success') {
        let stack = $('#community-toast-stack');
        if (!stack) {
            stack = document.createElement('div');
            stack.id = 'community-toast-stack';
            stack.className = 'kc-toast-stack';
            stack.setAttribute('aria-live', 'polite');
            document.body.appendChild(stack);
        }
        const item = document.createElement('div');
        item.className = `kc-toast is-${type}`;
        item.textContent = message;
        stack.appendChild(item);
        setTimeout(() => item.remove(), 3600);
    }

    function avatar(user) {
        if (user && user.avatar) {
            return `<img class="kc-avatar" src="${escapeHtml(user.avatar)}" alt="Ảnh đại diện ${escapeHtml(user.name || user.username || '')}" loading="lazy" decoding="async">`;
        }
        const name = String((user && (user.name || user.username)) || 'K');
        return `<span class="kc-avatar-fallback" aria-hidden="true">${escapeHtml(name.charAt(0).toUpperCase() || 'K')}</span>`;
    }

    function statusBadge(label, tone = 'neutral') {
        return `<span class="kc-admin-status is-${tone}">${escapeHtml(label)}</span>`;
    }

    async function loadOverview() {
        const summary = $('#community-admin-summary');
        if (summary) {
            summary.innerHTML = '<div class="kc-loading-card"></div><div class="kc-loading-card"></div><div class="kc-loading-card"></div>';
        }
        try {
            state.data = await request('overview.php');
            renderAll();
        } catch (error) {
            toast(error.message, 'error');
            if (summary) summary.innerHTML = `<div class="kc-empty">${escapeHtml(error.message)}</div>`;
        }
    }

    function renderAll() {
        renderSummary(state.data.summary || {});
        renderPostReports(state.data.post_reports || []);
        renderCommentReports(state.data.comment_reports || []);
        renderPosts(state.data.posts || []);
        renderBans(state.data.bans || []);
    }

    function renderSummary(summary) {
        const target = $('#community-admin-summary');
        if (!target) return;
        const cards = [
            ['Bài đang hoạt động', summary.active_posts || 0, 'fa-regular fa-newspaper'],
            ['Báo cáo bài chờ xử lý', summary.pending_post_reports || 0, 'fa-regular fa-flag'],
            ['Báo cáo bình luận', summary.pending_comment_reports || 0, 'fa-regular fa-comments'],
            ['Bài bị ẩn', summary.hidden_posts || 0, 'fa-regular fa-eye-slash'],
            ['Bài khóa bình luận', summary.locked_posts || 0, 'fa-solid fa-lock'],
            ['Tài khoản bị hạn chế', summary.active_bans || 0, 'fa-solid fa-user-lock'],
        ];
        target.innerHTML = cards.map(([label, value, icon]) => `
            <article class="kc-admin-stat">
                <i class="${icon}" aria-hidden="true"></i>
                <span>${escapeHtml(label)}</span>
                <strong>${Number(value).toLocaleString('vi-VN')}</strong>
            </article>
        `).join('');
    }

    function renderPostReports(reports) {
        const target = $('#community-post-reports');
        if (!target) return;
        if (!reports.length) {
            target.innerHTML = '<div class="kc-empty">Chưa có báo cáo bài viết.</div>';
            return;
        }
        target.innerHTML = reports.map((report) => reportCard(report, 'post')).join('');
    }

    function renderCommentReports(reports) {
        const target = $('#community-comment-reports');
        if (!target) return;
        if (!reports.length) {
            target.innerHTML = '<div class="kc-empty">Chưa có báo cáo bình luận.</div>';
            return;
        }
        target.innerHTML = reports.map((report) => reportCard(report, 'comment')).join('');
    }

    function reportCard(report, kind) {
        const author = report.author || {};
        const reporter = report.reporter || {};
        const content = kind === 'post' ? (report.post && (report.post.title || report.post.content)) : (report.comment && report.comment.content);
        const statusTone = report.status === 'pending' ? 'warning' : report.status === 'reviewed' ? 'success' : 'neutral';
        const detailUrl = `/HeThongChamSocCaKoi/frontend/community/post_detail.php?id=${encodeURIComponent(report.post_id)}`;
        return `
            <article class="kc-admin-item">
                <div class="kc-admin-item-head">
                    ${avatar(author)}
                    <div>
                        <strong>${escapeHtml(author.name || author.username || 'Người dùng')}</strong>
                        <p>${escapeHtml(author.role || '')} · bị báo cáo bởi ${escapeHtml(reporter.name || reporter.username || 'người dùng')}</p>
                    </div>
                    ${statusBadge(report.status, statusTone)}
                </div>
                <div class="kc-admin-item-body">
                    <p class="kc-admin-content">${escapeHtml(content || 'Nội dung trống hoặc đã bị xóa.')}</p>
                    <p><strong>Lý do:</strong> ${escapeHtml(report.reason)} · <strong>Loại:</strong> ${escapeHtml(report.type)} · ${escapeHtml(formatTime(report.created_at))}</p>
                </div>
                <div class="kc-admin-actions">
                    <a class="kc-btn kc-btn-soft" href="${detailUrl}" target="_blank" rel="noopener noreferrer"><i class="fa-regular fa-eye"></i> Xem</a>
                    <button class="kc-btn kc-btn-primary" type="button" data-admin-action="report" data-kind="${kind}" data-report-id="${report.id}" data-status="reviewed" data-apply-action="none">Đánh dấu đã xử lý</button>
                    <button class="kc-btn kc-btn-soft" type="button" data-admin-action="report" data-kind="${kind}" data-report-id="${report.id}" data-status="dismissed" data-apply-action="none">Bỏ qua</button>
                    ${kind === 'post'
                        ? `<button class="kc-btn kc-btn-danger" type="button" data-admin-action="report" data-kind="post" data-report-id="${report.id}" data-status="reviewed" data-apply-action="hide_post">Ẩn bài</button>
                           <button class="kc-btn kc-btn-danger" type="button" data-admin-action="report" data-kind="post" data-report-id="${report.id}" data-status="reviewed" data-apply-action="delete_post">Gỡ bài</button>`
                        : `<button class="kc-btn kc-btn-danger" type="button" data-admin-action="report" data-kind="comment" data-report-id="${report.id}" data-status="reviewed" data-apply-action="hide_comment">Ẩn bình luận</button>
                           <button class="kc-btn kc-btn-danger" type="button" data-admin-action="report" data-kind="comment" data-report-id="${report.id}" data-status="reviewed" data-apply-action="delete_comment">Gỡ bình luận</button>`}
                    <button class="kc-btn kc-btn-danger" type="button" data-admin-action="ban" data-user-id="${author.id}" data-user-name="${escapeHtml(author.name || author.username || '')}" data-post-id="${report.post_id || ''}" data-comment-id="${report.comment_id || ''}">
                        <i class="fa-solid fa-user-lock"></i> Hạn chế user
                    </button>
                </div>
            </article>
        `;
    }

    function renderPosts(posts) {
        const target = $('#community-admin-posts');
        if (!target) return;
        if (!posts.length) {
            target.innerHTML = '<div class="kc-empty">Chưa có bài viết.</div>';
            return;
        }
        target.innerHTML = posts.map((post) => {
            const author = post.author || {};
            return `
                <article class="kc-admin-item">
                    <div class="kc-admin-item-head">
                        ${avatar(author)}
                        <div>
                            <strong>#${post.id} · ${escapeHtml(post.title || post.content || 'Bài viết không có tiêu đề')}</strong>
                            <p>${escapeHtml(author.name || author.username || '')} · ${escapeHtml(post.post_type)} · ${escapeHtml(formatTime(post.created_at))}</p>
                        </div>
                        <div class="kc-admin-status-stack">
                            ${statusBadge(post.status, post.status === 'active' ? 'success' : 'neutral')}
                            ${post.hidden ? statusBadge('Đang ẩn', 'danger') : ''}
                            ${post.locked ? statusBadge('Khóa BL', 'warning') : ''}
                            ${post.pinned ? statusBadge('Đang ghim', 'success') : ''}
                        </div>
                    </div>
                    <div class="kc-admin-item-body">
                        <p class="kc-admin-content">${escapeHtml(post.content || 'Nội dung trống hoặc đã bị xóa.')}</p>
                        <p>${post.reaction_count || 0} lượt thích · ${post.comment_count || 0} bình luận · ${post.report_count || 0} báo cáo</p>
                    </div>
                    <div class="kc-admin-actions">
                        <a class="kc-btn kc-btn-soft" href="/HeThongChamSocCaKoi/frontend/community/post_detail.php?id=${post.id}" target="_blank" rel="noopener noreferrer">Xem</a>
                        <button class="kc-btn kc-btn-soft" type="button" data-admin-action="post" data-post-id="${post.id}" data-post-action="${post.hidden ? 'unhide' : 'hide'}">${post.hidden ? 'Bỏ ẩn' : 'Ẩn'}</button>
                        <button class="kc-btn kc-btn-soft" type="button" data-admin-action="post" data-post-id="${post.id}" data-post-action="${post.locked ? 'unlock' : 'lock'}">${post.locked ? 'Mở bình luận' : 'Khóa bình luận'}</button>
                        <button class="kc-btn kc-btn-soft" type="button" data-admin-action="post" data-post-id="${post.id}" data-post-action="${post.pinned ? 'unpin' : 'pin'}">${post.pinned ? 'Bỏ ghim' : 'Ghim'}</button>
                        <button class="kc-btn kc-btn-danger" type="button" data-admin-action="post" data-post-id="${post.id}" data-post-action="${post.status === 'deleted' ? 'restore' : 'delete'}">${post.status === 'deleted' ? 'Khôi phục' : 'Gỡ bài'}</button>
                        <button class="kc-btn kc-btn-danger" type="button" data-admin-action="ban" data-user-id="${author.id}" data-user-name="${escapeHtml(author.name || author.username || '')}" data-post-id="${post.id}">
                            Hạn chế user
                        </button>
                    </div>
                </article>
            `;
        }).join('');
    }

    function renderBans(bans) {
        const target = $('#community-admin-bans');
        if (!target) return;
        if (!bans.length) {
            target.innerHTML = '<div class="kc-empty">Không có tài khoản đang bị hạn chế.</div>';
            return;
        }
        target.innerHTML = bans.map((ban) => {
            const user = ban.user || {};
            return `
                <article class="kc-admin-item">
                    <div class="kc-admin-item-head">
                        ${avatar(user)}
                        <div>
                            <strong>${escapeHtml(user.name || user.username || 'Người dùng')}</strong>
                            <p>${escapeHtml(user.role || '')} · ${escapeHtml(ban.ban_type)} · ${ban.is_temporary ? `hết hạn ${escapeHtml(formatTime(ban.expires_at))}` : 'vô thời hạn'}</p>
                        </div>
                        ${statusBadge('Đang hạn chế', 'danger')}
                    </div>
                    <div class="kc-admin-item-body">
                        <p class="kc-admin-content">${escapeHtml(ban.reason || '')}</p>
                        <p>Admin: ${escapeHtml((ban.admin && ban.admin.name) || '')} · ${escapeHtml(formatTime(ban.banned_at))}</p>
                    </div>
                    <div class="kc-admin-actions">
                        <button class="kc-btn kc-btn-primary" type="button" data-admin-action="unban" data-user-id="${user.id}">Mở hạn chế</button>
                        <a class="kc-btn kc-btn-soft" href="/HeThongChamSocCaKoi/frontend/community/user_posts.php?u=${encodeURIComponent(user.username || '')}" target="_blank" rel="noopener noreferrer">Xem hồ sơ</a>
                    </div>
                </article>
            `;
        }).join('');
    }

    function openModal(modal) {
        if (!modal) return;
        modal.hidden = false;
        const first = $('textarea, input, select, button', modal);
        if (first) setTimeout(() => first.focus(), 20);
    }

    function closeModal(modal) {
        if (!modal) return;
        modal.hidden = true;
    }

    function openActionModal(payload) {
        state.pendingAction = payload;
        const title = $('#community-admin-action-title');
        const msg = $('#community-admin-action-message');
        const reason = $('#community-admin-action-reason');
        if (title) title.textContent = payload.title || 'Xử lý nội dung';
        if (msg) msg.textContent = payload.message || 'Xác nhận thao tác kiểm duyệt.';
        if (reason) reason.value = '';
        openModal($('#community-admin-action-modal'));
    }

    function openBanModal(payload) {
        state.pendingBan = payload;
        const target = $('#community-admin-ban-target');
        const reason = $('#community-admin-ban-reason');
        if (target) target.textContent = `Bạn đang hạn chế tài khoản: ${payload.name || `#${payload.userId}`}.`;
        if (reason) reason.value = '';
        openModal($('#community-admin-ban-modal'));
    }

    async function submitAction(form) {
        if (!state.pendingAction) return;
        const fd = new FormData(form);
        const reason = String(fd.get('reason') || '').trim();
        try {
            if (state.pendingAction.type === 'post') {
                await request('moderate_post.php', {
                    method: 'POST',
                    body: {
                        post_id: state.pendingAction.postId,
                        action: state.pendingAction.action,
                        reason,
                    },
                });
            } else {
                await request('moderate_report.php', {
                    method: 'POST',
                    body: {
                        report_kind: state.pendingAction.kind,
                        report_id: state.pendingAction.reportId,
                        status: state.pendingAction.status,
                        apply_action: state.pendingAction.applyAction,
                        admin_notes: reason,
                    },
                });
            }
            closeModal($('#community-admin-action-modal'));
            toast('Đã xử lý moderation.', 'success');
            await loadOverview();
        } catch (error) {
            toast(error.message, 'error');
        }
    }

    async function submitBan(form) {
        if (!state.pendingBan) return;
        const fd = new FormData(form);
        try {
            await request('ban_user.php', {
                method: 'POST',
                body: {
                    target_user_id: state.pendingBan.userId,
                    post_id: state.pendingBan.postId || 0,
                    comment_id: state.pendingBan.commentId || 0,
                    ban_type: fd.get('ban_type'),
                    scope: fd.get('scope'),
                    duration_days: fd.get('duration_days'),
                    reason: fd.get('reason'),
                },
            });
            closeModal($('#community-admin-ban-modal'));
            toast('Đã hạn chế tài khoản.', 'success');
            await loadOverview();
        } catch (error) {
            toast(error.message, 'error');
        }
    }

    async function unban(userId) {
        openActionModal({
            type: 'unban',
            title: 'Mở hạn chế tài khoản',
            message: 'Xác nhận mở hạn chế cộng đồng cho tài khoản này?',
            userId,
        });
        state.pendingAction.submit = async function () {
            await request('unban_user.php', { method: 'POST', body: { target_user_id: userId } });
        };
    }

    function bindEvents() {
        $('#community-admin-refresh')?.addEventListener('click', loadOverview);
        $$('.kc-admin-tabs [data-admin-tab]').forEach((button) => {
            button.addEventListener('click', () => {
                $$('.kc-admin-tabs [data-admin-tab]').forEach((item) => item.classList.remove('is-active'));
                button.classList.add('is-active');
                $$('[data-admin-panel]').forEach((panel) => {
                    panel.hidden = panel.dataset.adminPanel !== button.dataset.adminTab;
                });
            });
        });

        $$('[data-close-admin-modal]').forEach((button) => {
            button.addEventListener('click', () => closeModal(button.closest('.kc-modal')));
        });
        $$('.kc-modal').forEach((modal) => {
            modal.addEventListener('click', (event) => {
                if (event.target === modal) closeModal(modal);
            });
        });
        $('#community-admin-action-form')?.addEventListener('submit', async (event) => {
            event.preventDefault();
            if (state.pendingAction && typeof state.pendingAction.submit === 'function') {
                try {
                    await state.pendingAction.submit();
                    closeModal($('#community-admin-action-modal'));
                    toast('Đã xử lý moderation.', 'success');
                    await loadOverview();
                } catch (error) {
                    toast(error.message, 'error');
                }
                return;
            }
            submitAction(event.currentTarget);
        });
        $('#community-admin-ban-form')?.addEventListener('submit', (event) => {
            event.preventDefault();
            submitBan(event.currentTarget);
        });

        document.addEventListener('click', (event) => {
            const el = event.target.closest('[data-admin-action]');
            if (!el) return;
            const action = el.dataset.adminAction;
            if (action === 'post') {
                openActionModal({
                    type: 'post',
                    postId: Number(el.dataset.postId || 0),
                    action: el.dataset.postAction || '',
                    title: 'Xử lý bài viết',
                    message: `Xác nhận thao tác "${el.dataset.postAction}" cho bài #${el.dataset.postId}?`,
                });
            } else if (action === 'report') {
                openActionModal({
                    type: 'report',
                    kind: el.dataset.kind || 'post',
                    reportId: Number(el.dataset.reportId || 0),
                    status: el.dataset.status || 'reviewed',
                    applyAction: el.dataset.applyAction || 'none',
                    title: 'Xử lý báo cáo',
                    message: `Xác nhận xử lý báo cáo #${el.dataset.reportId}?`,
                });
            } else if (action === 'ban') {
                openBanModal({
                    userId: Number(el.dataset.userId || 0),
                    name: el.dataset.userName || '',
                    postId: Number(el.dataset.postId || 0),
                    commentId: Number(el.dataset.commentId || 0),
                });
            } else if (action === 'unban') {
                unban(Number(el.dataset.userId || 0));
            }
        });
    }

    document.addEventListener('DOMContentLoaded', () => {
        bindEvents();
        loadOverview();
    });
})();
