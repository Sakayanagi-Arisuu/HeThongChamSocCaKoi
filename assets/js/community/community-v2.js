(function () {
    'use strict';

    const cfg = window.KCSCommunity || {};
    const apiBase = '/HeThongChamSocCaKoi/backend/api/community/v2/';
    const reactionIconBase = '/HeThongChamSocCaKoi/assets/images/';
    const reactions = [
        { type: 'like', label: 'Thích', icon: 'like.png', color: '#1877f2' },
        { type: 'love', label: 'Yêu thích', icon: 'love.png', color: '#f55376' },
        { type: 'care', label: 'Quan tâm', icon: 'care.png', color: '#f59e0b' },
        { type: 'haha', label: 'Haha', icon: 'haha.png', color: '#f59e0b' },
        { type: 'wow', label: 'Wow', icon: 'wow.png', color: '#f97316' },
        { type: 'sad', label: 'Buồn', icon: 'sad.png', color: '#3b82f6' },
        { type: 'angry', label: 'Phẫn nộ', icon: 'angry.png', color: '#e03023' },
    ];
    const state = {
        page: 1,
        hasMore: true,
        loading: false,
        query: '',
        scope: cfg.mode === 'profile' ? 'user' : (cfg.mode === 'detail' ? 'detail' : 'all'),
        commentsLoaded: new Set(),
        pendingReport: null,
        pendingConfirm: null,
        reactionDetails: null,
        reactionDetailsActive: 'all',
        reactionPressTimer: null,
        skipReactionClick: false,
        selectedMediaFiles: [],
        mediaObjectUrls: [],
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

    function textToHtml(value) {
        return escapeHtml(value).replace(/\n/g, '<br>');
    }

    function profileUrl(author) {
        if (author && author.id) {
            return `/HeThongChamSocCaKoi/frontend/users/public_profile.php?id=${encodeURIComponent(author.id)}`;
        }
        if (author && author.username) {
            return `/HeThongChamSocCaKoi/frontend/community/user_posts.php?u=${encodeURIComponent(author.username)}`;
        }
        return '/HeThongChamSocCaKoi/frontend/community/index.php';
    }

    function reactionMeta(type) {
        return reactions.find((item) => item.type === type) || reactions[0];
    }

    function reactionIconHtml(type, label = '') {
        const meta = reactionMeta(type);
        return `<img class="kc-reaction-icon" src="${reactionIconBase}${meta.icon}" alt="${escapeHtml(label || meta.label)}" loading="lazy" decoding="async">`;
    }

    function reactionActionContent(type) {
        if (!type) {
            return '<i class="fa-regular fa-heart"></i><span>Thích</span>';
        }
        const meta = reactionMeta(type);
        return `${reactionIconHtml(meta.type, meta.label)}<span style="color:${meta.color}">${escapeHtml(meta.label)}</span>`;
    }

    function reactionPickerHtml(postId) {
        return `
            <div class="kc-reaction-picker" role="menu" aria-label="Chọn cảm xúc">
                ${reactions.map((item) => `
                    <button class="kc-reaction-choice" type="button" data-action="reaction-choice" data-post-id="${postId}" data-reaction-type="${item.type}" role="menuitem" aria-label="${escapeHtml(item.label)}" style="--reaction-color:${item.color}">
                        ${reactionIconHtml(item.type, item.label)}
                        <span>${escapeHtml(item.label)}</span>
                    </button>
                `).join('')}
            </div>
        `;
    }

    function reactionSummaryInner(reactionMap, total) {
        const count = Number(total || 0);
        if (count <= 0) {
            return '<span class="kc-reaction-empty">Chưa có cảm xúc</span>';
        }
        const topTypes = reactions
            .map((item) => ({ type: item.type, count: Number((reactionMap || {})[item.type] || 0) }))
            .filter((item) => item.count > 0)
            .sort((a, b) => b.count - a.count)
            .slice(0, 3);
        const iconTypes = topTypes.length ? topTypes : [{ type: 'like', count }];
        return `
            <span class="kc-reaction-icons" aria-hidden="true">
                ${iconTypes.map((item) => reactionIconHtml(item.type)).join('')}
            </span>
            <strong>${count}</strong> lượt cảm xúc
        `;
    }

    function reactionSummaryHtml(post) {
        const total = Number(post.reaction_count || 0);
        return `
            <button class="kc-reaction-summary" type="button" data-action="reaction-details" data-post-id="${post.id}" data-reaction-summary="${post.id}" aria-label="Xem chi tiết cảm xúc bài viết"${total <= 0 ? ' disabled' : ''}>
                ${reactionSummaryInner(post.reactions || {}, total)}
            </button>
        `;
    }

    function reactionTabsHtml(counts, activeType) {
        const total = Object.values(counts || {}).reduce((sum, value) => sum + Number(value || 0), 0);
        const tabs = [
            { type: 'all', label: 'Tất cả', count: total, color: '#0f2433', icon: '' },
            ...reactions
                .map((item) => ({ ...item, count: Number((counts || {})[item.type] || 0) }))
                .filter((item) => item.count > 0),
        ];
        return tabs.map((item) => `
            <button class="kc-reaction-tab ${activeType === item.type ? 'is-active' : ''}" type="button" data-action="reaction-detail-tab" data-reaction-type="${item.type}" style="--reaction-color:${item.color}" aria-pressed="${activeType === item.type ? 'true' : 'false'}">
                ${item.icon ? reactionIconHtml(item.type, item.label) : ''}
                <span>${escapeHtml(item.label)}</span>
                <strong>${item.count}</strong>
            </button>
        `).join('');
    }

    function reactionUserHtml(item) {
        const user = item.user || {};
        const meta = reactionMeta(item.type);
        const isSelf = cfg.currentUser && Number(cfg.currentUser.id || 0) === Number(user.id || 0);
        const followButton = !isSelf && user.id
            ? `<button class="kc-btn kc-btn-soft kc-reaction-follow-btn ${item.is_following ? 'is-following' : ''}" type="button" data-action="follow" data-target-user-id="${user.id}" data-following="${item.is_following ? '1' : '0'}">
                    <i class="fa-solid ${item.is_following ? 'fa-user-check' : 'fa-user-plus'}"></i>
                    <span>${item.is_following ? 'Đang theo dõi' : 'Theo dõi'}</span>
               </button>`
            : '';
        return `
            <article class="kc-reaction-user">
                <a class="kc-reaction-user-avatar" href="${profileUrl(user)}" aria-label="Xem trang cá nhân của ${escapeHtml(user.name || user.username || 'thành viên')}">
                    ${avatarHtml(user)}
                    ${reactionIconHtml(item.type, meta.label)}
                </a>
                <div class="kc-reaction-user-info">
                    <a href="${profileUrl(user)}">${escapeHtml(user.name || user.username || 'Thành viên')}</a>
                    <span>${escapeHtml(user.title || (user.role === 'Shop' ? 'Gian hàng KoiCareS' : user.role === 'Admin' ? 'Hệ thống KoiCareS' : 'Thành viên cộng đồng'))}</span>
                </div>
                ${followButton}
            </article>
        `;
    }

    function renderReactionDetails(activeType = 'all') {
        const data = state.reactionDetails;
        const tabs = $('#community-reaction-tabs');
        const list = $('#community-reaction-list');
        const note = $('#community-reaction-note');
        if (!data || !tabs || !list || !note) return;

        state.reactionDetailsActive = activeType;
        const counts = data.counts || {};
        const total = Object.values(counts).reduce((sum, value) => sum + Number(value || 0), 0);
        tabs.innerHTML = reactionTabsHtml(counts, activeType);

        const rows = (data.reactions || []).filter((item) => activeType === 'all' || item.type === activeType);
        const activeMeta = activeType === 'all' ? null : reactionMeta(activeType);
        note.textContent = activeMeta
            ? `${rows.length} người đã thả ${activeMeta.label.toLowerCase()} cho bài viết này.`
            : `Có ${total} lượt cảm xúc trên bài viết này.`;
        list.innerHTML = rows.length
            ? rows.map(reactionUserHtml).join('')
            : '<div class="kc-empty">Chưa có ai ở nhóm cảm xúc này.</div>';
    }

    async function openReactionDetails(postId) {
        if (!postId) return;
        const modal = $('#community-reaction-modal');
        const list = $('#community-reaction-list');
        const tabs = $('#community-reaction-tabs');
        const note = $('#community-reaction-note');
        if (!modal || !list || !tabs || !note) return;

        state.reactionDetails = null;
        state.reactionDetailsActive = 'all';
        tabs.innerHTML = '';
        note.textContent = 'Đang tải chi tiết cảm xúc...';
        list.innerHTML = '<div class="kc-loading">Đang tải danh sách người đã thả cảm xúc...</div>';
        openModal(modal);

        try {
            const payload = await request(`reactions.php?post_id=${encodeURIComponent(postId)}`);
            state.reactionDetails = payload;
            renderReactionDetails('all');
        } catch (error) {
            note.textContent = '';
            list.innerHTML = emptyHtml(error.message || 'Không tải được chi tiết cảm xúc.');
        }
    }

    function avatarHtml(user, sizeClass = '') {
        const avatar = user && user.avatar ? String(user.avatar) : '';
        const name = user && (user.name || user.username) ? String(user.name || user.username) : 'KoiCareS';
        const initial = name.trim().charAt(0).toUpperCase() || 'K';
        if (avatar) {
            return `<img class="kc-avatar ${sizeClass}" src="${escapeHtml(avatar)}" alt="Ảnh đại diện ${escapeHtml(name)}" loading="lazy" decoding="async">`;
        }
        return `<span class="kc-avatar-fallback ${sizeClass}" aria-hidden="true">${escapeHtml(initial)}</span>`;
    }

    function roleBadge(author) {
        if (!author) return '';
        if (author.role === 'Admin') {
            return '<span class="kc-badge kc-badge-admin"><i class="fa-solid fa-shield-halved"></i> Hệ thống</span>';
        }
        if (author.role === 'Shop') {
            return '<span class="kc-badge kc-badge-shop"><i class="fa-solid fa-store"></i> Gian hàng</span>';
        }
        return '<span class="kc-badge"><i class="fa-solid fa-user"></i> Thành viên</span>';
    }

    function postTypeLabel(type) {
        const map = {
            discussion: 'Thảo luận',
            question: 'Hỏi đáp',
            shop_update: 'Tin shop',
            announcement: 'Thông báo',
        };
        return map[type] || 'Thảo luận';
    }

    function formatTime(value) {
        if (!value) return '';
        const date = new Date(String(value).replace(' ', 'T'));
        if (Number.isNaN(date.getTime())) return escapeHtml(value);
        const diff = Math.max(0, Date.now() - date.getTime());
        const minute = 60 * 1000;
        const hour = 60 * minute;
        const day = 24 * hour;
        if (diff < minute) return 'Vừa xong';
        if (diff < hour) return `${Math.floor(diff / minute)} phút trước`;
        if (diff < day) return `${Math.floor(diff / hour)} giờ trước`;
        if (diff < 7 * day) return `${Math.floor(diff / day)} ngày trước`;
        return date.toLocaleDateString('vi-VN', { day: '2-digit', month: '2-digit', year: 'numeric' });
    }

    async function request(endpoint, options = {}) {
        const headers = new Headers(options.headers || {});
        const method = String(options.method || 'GET').toUpperCase();
        let body = options.body;

        if (!['GET', 'HEAD'].includes(method)) {
            headers.set('X-CSRF-Token', cfg.csrf || '');
            if (body && !(body instanceof FormData) && typeof body !== 'string') {
                headers.set('Content-Type', 'application/json');
                body = JSON.stringify(body);
            }
        }

        const response = await fetch(apiBase + endpoint, {
            method,
            headers,
            body,
            credentials: 'same-origin',
        });
        const payload = await response.json().catch(() => ({}));
        if (!response.ok || payload.success === false) {
            throw new Error(payload.error || payload.message || 'Thao tác chưa thực hiện được.');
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

    function setLoading(button, loading) {
        if (!button) return;
        if (loading) {
            button.dataset.originalText = button.innerHTML;
            button.disabled = true;
            button.innerHTML = '<i class="fa-solid fa-circle-notch fa-spin"></i> Đang xử lý';
        } else {
            button.disabled = false;
            if (button.dataset.originalText) {
                button.innerHTML = button.dataset.originalText;
            }
        }
    }

    function buildFeedEndpoint() {
        const params = new URLSearchParams();
        params.set('page', String(state.page));
        params.set('limit', cfg.mode === 'detail' ? '1' : '10');
        if (state.query) params.set('q', state.query);
        if (cfg.mode === 'detail') {
            params.set('post_id', String(cfg.detailPostId || 0));
        } else if (cfg.mode === 'profile') {
            params.set('scope', 'user');
            params.set('user', cfg.profileUsername || '');
        } else {
            params.set('scope', state.scope);
        }
        return `feed.php?${params.toString()}`;
    }

    function setLoadMoreLoading(button, loading) {
        if (!button) return;
        if (loading) {
            if (!button.dataset.originalText) {
                button.dataset.originalText = button.innerHTML;
            }
            button.disabled = true;
            button.innerHTML = '<i class="fa-solid fa-circle-notch fa-spin" aria-hidden="true"></i> Đang tải bài viết';
            return;
        }
        button.disabled = false;
        if (button.dataset.originalText) {
            button.innerHTML = button.dataset.originalText;
            delete button.dataset.originalText;
        }
    }

    async function loadFeed(reset = false) {
        const feed = $('#community-feed');
        const loadMore = $('#community-load-more');
        if (!feed || state.loading) return;
        if (reset) {
            state.page = 1;
            state.hasMore = true;
            state.commentsLoaded.clear();
            feed.innerHTML = '<div class="kc-loading-card"></div><div class="kc-loading-card"></div>';
        }
        if (!state.hasMore) {
            if (loadMore) {
                setLoadMoreLoading(loadMore, false);
                loadMore.hidden = true;
            }
            return;
        }

        state.loading = true;
        if (loadMore) {
            if (reset) {
                loadMore.hidden = true;
            } else {
                setLoadMoreLoading(loadMore, true);
            }
        }
        try {
            const payload = await request(buildFeedEndpoint());
            if (cfg.mode === 'profile' && payload.profile) {
                hydrateProfile(payload.profile);
            }
            const posts = payload.posts || [];
            const replace = reset || state.page === 1;
            renderPosts(posts, replace);
            if (!posts.length && !replace) {
                state.hasMore = false;
                toast('Đã tải hết bài viết.', 'success');
            } else {
                state.hasMore = Boolean(payload.has_more);
            }
            state.page += 1;
            if (loadMore) {
                loadMore.hidden = !state.hasMore || cfg.mode === 'detail';
                setLoadMoreLoading(loadMore, false);
            }
        } catch (error) {
            if (reset) feed.innerHTML = '';
            feed.insertAdjacentHTML('beforeend', emptyHtml(error.message || 'Không tải được cộng đồng.'));
            if (loadMore) loadMore.hidden = true;
        } finally {
            state.loading = false;
            if (loadMore && !loadMore.hidden) {
                setLoadMoreLoading(loadMore, false);
            }
        }
    }

    function renderPosts(posts, replace) {
        const feed = $('#community-feed');
        if (!feed) return;
        if (replace) feed.innerHTML = '';
        if (!posts.length && replace) {
            feed.innerHTML = emptyHtml(cfg.mode === 'detail' ? 'Bài viết không tồn tại hoặc đã bị ẩn.' : 'Chưa có bài viết phù hợp.');
            return;
        }
        const html = posts.map(postCardHtml).join('');
        feed.insertAdjacentHTML('beforeend', html);
        hydrateMediaOrientations(feed);
        scheduleReadMoreSync(feed);
    }

    function emptyHtml(message) {
        return `<div class="kc-empty"><strong>${escapeHtml(message)}</strong><p>Hãy thử đổi bộ lọc hoặc đăng một bài mới để bắt đầu cuộc trò chuyện.</p></div>`;
    }

    function mediaHtml(media) {
        if (!Array.isArray(media) || media.length === 0) return '';
        const items = media.slice(0, 6).map((item) => {
            const url = escapeHtml(item.url || '');
            if (!url) return '';
            if (item.type === 'video') {
                return `<video src="${url}" controls preload="metadata" data-community-media data-media-kind="video"></video>`;
            }
            return `<img src="${url}" alt="Ảnh bài viết cộng đồng" loading="lazy" decoding="async" data-community-media data-media-kind="image">`;
        }).join('');
        return `<div class="kc-media-grid" data-count="${Math.min(media.length, 6)}">${items}</div>`;
    }

    function hydrateMediaOrientations(root = document) {
        $$('[data-community-media]', root).forEach((media) => {
            if (media.dataset.orientation) return;

            const apply = () => {
                const width = media.naturalWidth || media.videoWidth || 0;
                const height = media.naturalHeight || media.videoHeight || 0;
                if (!width || !height) return;
                media.dataset.orientation = height > width * 1.15
                    ? 'portrait'
                    : width > height * 1.35
                        ? 'landscape'
                        : 'square';
            };

            if (media.tagName === 'IMG') {
                if (media.complete) {
                    apply();
                } else {
                    media.addEventListener('load', apply, { once: true });
                }
                return;
            }

            if (media.readyState >= 1) {
                apply();
            } else {
                media.addEventListener('loadedmetadata', apply, { once: true });
            }
        });
    }

    function linkHtml(url) {
        if (!url) return '';
        let domain = url;
        try {
            domain = new URL(url).hostname;
        } catch (error) {
            domain = url;
        }
        return `
            <a class="kc-link-preview" href="${escapeHtml(url)}" target="_blank" rel="noopener noreferrer">
                <span class="kc-icon-btn" aria-hidden="true"><i class="fa-solid fa-link"></i></span>
                <span>
                    <strong>Liên kết đính kèm</strong><br>
                    <small>${escapeHtml(domain)}</small>
                </span>
            </a>
        `;
    }

    function shouldContentBeCollapsible(value) {
        const text = String(value || '').trim();
        if (!text) return false;
        const visibleLines = text.split(/\r?\n/).filter((line) => line.trim() !== '').length;
        return text.length > 260 || visibleLines > 4;
    }

    function hasMeaningfulOverflow(content) {
        const style = window.getComputedStyle(content);
        const lineHeight = Number.parseFloat(style.lineHeight) || 24;
        return content.scrollHeight > content.clientHeight + Math.max(12, lineHeight * 0.55);
    }

    function syncReadMoreButtons(root = document) {
        $$('[data-post-content]', root).forEach((content) => {
            const postId = content.dataset.postContent;
            const button = $(`[data-action="expand-post"][data-post-id="${postId}"]`);
            if (!button || content.classList.contains('is-expanded')) return;
            content.classList.add('is-collapsed');
            const shouldShow = hasMeaningfulOverflow(content);
            button.hidden = !shouldShow;
            if (!shouldShow) {
                content.classList.remove('is-collapsed');
            }
        });
    }

    function scheduleReadMoreSync(root = document) {
        window.requestAnimationFrame(() => {
            syncReadMoreButtons(root);
            window.setTimeout(() => syncReadMoreButtons(root), 120);
        });
    }

    function expandPost(button) {
        const postId = button.dataset.postId || '';
        const content = $(`[data-post-content="${postId}"]`);
        if (!content) return;
        content.classList.remove('is-collapsed');
        content.classList.add('is-expanded');
        button.hidden = true;
    }

    function postCardHtml(post) {
        const author = post.author || {};
        const detailUrl = `/HeThongChamSocCaKoi/frontend/community/post_detail.php?id=${encodeURIComponent(post.id)}`;
        const authorProfileUrl = profileUrl(author);
        const reactionActive = post.user_reaction ? 'is-active' : '';
        const pinned = post.is_pinned ? '<span class="kc-badge kc-badge-pin"><i class="fa-solid fa-thumbtack"></i> Ghim</span>' : '';
        const canDelete = post.is_owner || (cfg.currentUser && cfg.currentUser.role === 'Admin');
        const isDetail = cfg.mode === 'detail';
        const contentCanCollapse = !isDetail && shouldContentBeCollapsible(post.content);
        const followButton = author.id && author.id !== (cfg.currentUser && cfg.currentUser.id)
            ? `<button class="kc-icon-btn kc-follow-btn ${post.is_following ? 'is-following' : ''}" type="button" data-action="follow" data-target-user-id="${author.id}" data-following="${post.is_following ? '1' : '0'}" aria-label="${post.is_following ? 'Bỏ theo dõi' : 'Theo dõi'}" title="${post.is_following ? 'Đang theo dõi' : 'Theo dõi'}">${post.is_following ? '<i class="fa-solid fa-user-check"></i>' : '<i class="fa-solid fa-user-plus"></i>'}</button>`
            : '';

        return `
            <article class="kc-post-card ${isDetail ? 'is-detail' : ''}" data-post-card="${post.id}" data-author-id="${author.id || ''}">
                <div class="kc-post-inner">
                    <header class="kc-post-header">
                        <a href="${authorProfileUrl}" aria-label="Xem trang của ${escapeHtml(author.name || '')}">
                            ${avatarHtml(author)}
                        </a>
                        <div class="kc-post-author">
                            <a href="${authorProfileUrl}">${escapeHtml(author.name || author.username || 'Thành viên')}</a>
                            <div class="kc-post-meta">
                                ${roleBadge(author)}
                                <span class="kc-badge">${escapeHtml(postTypeLabel(post.post_type))}</span>
                                ${pinned}
                                <span>${escapeHtml(formatTime(post.created_at))}</span>
                                <span>${post.privacy === 'private' ? 'Riêng tư' : post.privacy === 'followers' ? 'Người theo dõi' : 'Công khai'}</span>
                            </div>
                        </div>
                        <div class="kc-post-menu">
                            ${followButton}
                            <button class="kc-icon-btn" type="button" data-action="copy-link" data-url="${detailUrl}" aria-label="Sao chép liên kết"><i class="fa-solid fa-link"></i></button>
                            <button class="kc-icon-btn" type="button" data-action="report" data-post-id="${post.id}" aria-label="Báo cáo bài viết"><i class="fa-regular fa-flag"></i></button>
                            ${canDelete ? `<button class="kc-icon-btn" type="button" data-action="delete" data-post-id="${post.id}" aria-label="Xóa bài viết"><i class="fa-regular fa-trash-can"></i></button>` : ''}
                        </div>
                    </header>
                    ${post.title ? `<h2 class="kc-post-title"><a href="${detailUrl}">${escapeHtml(post.title)}</a></h2>` : ''}
                    ${post.content ? `<div class="kc-post-content ${contentCanCollapse ? 'is-collapsed' : ''}" data-post-content="${post.id}">${textToHtml(post.content)}</div>` : ''}
                    ${contentCanCollapse ? `<button class="kc-read-more" type="button" data-action="expand-post" data-post-id="${post.id}" hidden>Xem thêm</button>` : ''}
                    ${linkHtml(post.link_url)}
                    ${mediaHtml(post.media)}
                    <div class="kc-post-stats">
                        ${reactionSummaryHtml(post)}
                        <span><strong data-comment-count="${post.id}">${post.comment_count || 0}</strong> bình luận</span>
                    </div>
                    <div class="kc-post-actions" aria-label="Hành động bài viết">
                        <div class="kc-reaction-wrap">
                            ${reactionPickerHtml(post.id)}
                            <button class="kc-action-btn ${reactionActive}" type="button" data-action="reaction" data-post-id="${post.id}" data-reaction-type="${escapeHtml(post.user_reaction || 'like')}">
                                ${reactionActionContent(post.user_reaction || '')}
                            </button>
                        </div>
                        <button class="kc-action-btn" type="button" data-action="toggle-comments" data-post-id="${post.id}">
                            <i class="fa-regular fa-comment"></i> Bình luận
                        </button>
                        <a class="kc-action-btn" href="${detailUrl}">
                            <i class="fa-regular fa-eye"></i> Chi tiết
                        </a>
                    </div>
                </div>
                <section class="kc-comments" data-comments-panel="${post.id}" hidden>
                    <div class="kc-comment-list" data-comments-list="${post.id}"></div>
                    <form class="kc-comment-form" data-comment-form="${post.id}">
                        <input type="text" name="content" maxlength="1500" autocomplete="off" placeholder="Viết bình luận chuyên nghiệp..." aria-label="Nội dung bình luận">
                        <button class="kc-btn kc-btn-primary" type="submit"><i class="fa-solid fa-paper-plane"></i> Gửi</button>
                    </form>
                </section>
            </article>
        `;
    }

    function updateReactionSummary(postId, reactionMap, total) {
        const summary = $(`[data-reaction-summary="${postId}"]`);
        if (!summary) return;
        const count = Number(total || 0);
        summary.disabled = count <= 0;
        summary.innerHTML = reactionSummaryInner(reactionMap || {}, count);
    }

    async function toggleReaction(button, selectedType = '') {
        const postId = Number(button.dataset.postId || 0);
        if (!postId) return;
        const type = selectedType || button.dataset.reactionType || 'like';
        button.disabled = true;
        button.classList.add('is-loading');
        button.innerHTML = '<i class="fa-solid fa-circle-notch fa-spin"></i><span>Đang gửi</span>';
        try {
            const payload = await request('toggle_reaction.php', {
                method: 'POST',
                body: { post_id: postId, type },
            });
            const activeType = payload.user_reaction || '';
            button.dataset.reactionType = activeType || 'like';
            button.classList.toggle('is-active', Boolean(activeType));
            button.innerHTML = reactionActionContent(activeType);
            updateReactionSummary(postId, payload.reactions || {}, payload.reaction_count || 0);
        } catch (error) {
            toast(error.message, 'error');
            button.innerHTML = reactionActionContent(button.classList.contains('is-active') ? (button.dataset.reactionType || 'like') : '');
        } finally {
            button.disabled = false;
            button.classList.remove('is-loading');
        }
    }

    async function loadComments(postId) {
        const list = $(`[data-comments-list="${postId}"]`);
        if (!list) return;
        list.innerHTML = '<div class="kc-loading">Đang tải bình luận...</div>';
        try {
            const payload = await request(`comments.php?post_id=${encodeURIComponent(postId)}`);
            const comments = payload.comments || [];
            list.innerHTML = comments.length ? comments.map(commentHtml).join('') : '<div class="kc-empty">Chưa có bình luận nào.</div>';
            state.commentsLoaded.add(String(postId));
        } catch (error) {
            list.innerHTML = emptyHtml(error.message);
        }
    }

    function commentHtml(comment) {
        const author = comment.author || {};
        return `
            <article class="kc-comment">
                ${avatarHtml(author)}
                <div class="kc-comment-bubble">
                    <div class="kc-comment-author">${escapeHtml(author.name || author.username || 'Thành viên')}</div>
                    <p class="kc-comment-text">${textToHtml(comment.content || '')}</p>
                    <div class="kc-post-meta">${escapeHtml(formatTime(comment.created_at))}</div>
                </div>
            </article>
        `;
    }

    async function submitComment(form) {
        const postId = Number(form.dataset.commentForm || 0);
        const input = $('input[name="content"]', form);
        const content = input ? input.value.trim() : '';
        if (!postId || !content) return;
        const button = $('button[type="submit"]', form);
        setLoading(button, true);
        try {
            const payload = await request('comments.php', {
                method: 'POST',
                body: { post_id: postId, content },
            });
            input.value = '';
            const countEl = $(`[data-comment-count="${postId}"]`);
            if (countEl) countEl.textContent = String(payload.comment_count || 0);
            await loadComments(postId);
        } catch (error) {
            toast(error.message, 'error');
        } finally {
            setLoading(button, false);
        }
    }

    function toggleComments(postId) {
        const panel = $(`[data-comments-panel="${postId}"]`);
        if (!panel) return;
        panel.hidden = !panel.hidden;
        if (!panel.hidden && !state.commentsLoaded.has(String(postId))) {
            loadComments(postId);
        }
    }

    function syncFeedTabs(scope) {
        $$('.kc-feed-tab').forEach((item) => {
            item.classList.toggle('is-active', (item.dataset.scope || 'all') === scope);
        });
    }

    function clearMediaObjectUrls() {
        state.mediaObjectUrls.forEach((url) => URL.revokeObjectURL(url));
        state.mediaObjectUrls = [];
    }

    function syncMediaInputFiles(input) {
        if (!input || typeof DataTransfer === 'undefined') return;
        const transfer = new DataTransfer();
        state.selectedMediaFiles.forEach((file) => transfer.items.add(file));
        input.files = transfer.files;
    }

    function resetMediaPreview(form = document) {
        clearMediaObjectUrls();
        state.selectedMediaFiles = [];
        const input = $('#community-media-input', form);
        if (input) input.value = '';
        const preview = $('#community-media-preview', form);
        if (preview) {
            preview.innerHTML = '';
            delete preview.dataset.count;
        }
    }

    function renderMediaPreview(form = document) {
        const preview = $('#community-media-preview', form);
        if (!preview) return;

        clearMediaObjectUrls();
        preview.dataset.count = String(state.selectedMediaFiles.length);
        if (!state.selectedMediaFiles.length) {
            preview.innerHTML = '';
            delete preview.dataset.count;
            return;
        }

        preview.innerHTML = state.selectedMediaFiles.map((file, index) => {
            const url = URL.createObjectURL(file);
            const isVideo = file.type.startsWith('video/');
            const kindLabel = isVideo ? 'Video' : 'Ảnh';
            state.mediaObjectUrls.push(url);
            return `
                <article class="kc-media-preview-card ${isVideo ? 'is-video' : 'is-image'}" aria-label="Xem trước ${kindLabel.toLowerCase()} ${index + 1}">
                    <button class="kc-media-preview-remove" type="button" data-action="remove-media-preview" data-preview-index="${index}" aria-label="Xóa ${escapeHtml(file.name)}">
                        <i class="fa-solid fa-xmark"></i>
                    </button>
                    <div class="kc-media-preview-frame">
                        ${isVideo
                            ? `<video src="${url}" muted playsinline preload="metadata" data-community-preview-media></video><span class="kc-media-preview-type"><i class="fa-solid fa-play"></i> ${kindLabel}</span>`
                            : `<img src="${url}" alt="Xem trước ${escapeHtml(file.name)}" data-community-preview-media>`}
                    </div>
                </article>
            `;
        }).join('');
        hydratePreviewMedia(preview);
    }

    function hydratePreviewMedia(root = document) {
        $$('[data-community-preview-media]', root).forEach((media) => {
            const card = media.closest('.kc-media-preview-card');
            const apply = () => {
                const width = media.naturalWidth || media.videoWidth || 0;
                const height = media.naturalHeight || media.videoHeight || 0;
                if (!width || !height) return;

                const ratio = height / width;
                const orientation = ratio > 1.55
                    ? 'portrait-tall'
                    : ratio > 1.08
                        ? 'portrait'
                        : width / height > 1.45
                            ? 'landscape'
                            : 'square';

                media.dataset.orientation = orientation;
                if (card) {
                    card.dataset.orientation = orientation;
                    if (media.tagName === 'IMG' && media.src) {
                        card.style.setProperty('--preview-bg', `url("${media.src}")`);
                    }
                }
            };

            if (media.tagName === 'IMG') {
                if (media.complete) {
                    apply();
                } else {
                    media.addEventListener('load', apply, { once: true });
                }
                return;
            }

            if (media.readyState >= 1) {
                apply();
            } else {
                media.addEventListener('loadedmetadata', apply, { once: true });
            }
        });
    }

    function handleMediaInput(input) {
        const incomingFiles = Array.from(input.files || []);
        state.selectedMediaFiles = incomingFiles.slice(0, 6);
        syncMediaInputFiles(input);
        renderMediaPreview(input.closest('form') || document);
        if (incomingFiles.length > 6) {
            toast('Chỉ giữ tối đa 6 tệp đầu tiên.', 'error');
        }
    }

    function removeMediaPreview(index) {
        if (index < 0 || index >= state.selectedMediaFiles.length) return;
        state.selectedMediaFiles.splice(index, 1);
        const form = $('#community-post-form') || document;
        const input = $('#community-media-input', form);
        syncMediaInputFiles(input);
        renderMediaPreview(form);
    }

    async function submitPost(form) {
        const submit = $('button[type="submit"]', form);
        setLoading(submit, true);
        try {
            const data = new FormData(form);
            await request('create_post.php', { method: 'POST', body: data });
            closeModal($('#community-post-modal'));
            form.reset();
            resetMediaPreview(form);
            toast('Đã đăng bài cộng đồng.', 'success');
            if (cfg.mode !== 'detail') {
                await loadFeed(true);
            }
        } catch (error) {
            toast(error.message, 'error');
        } finally {
            setLoading(submit, false);
        }
    }

    function openModal(modal) {
        if (!modal) return;
        modal.hidden = false;
        const focusable = $('input, textarea, select, button', modal);
        if (focusable) setTimeout(() => focusable.focus(), 20);
    }

    function closeModal(modal) {
        if (!modal) return;
        modal.hidden = true;
    }

    function hydrateProfile(profile) {
        const name = $('#community-profile-name');
        const meta = $('#community-profile-meta');
        const bio = $('#community-profile-bio');
        const avatar = $('#community-profile-avatar');
        const cover = $('#community-profile-cover');
        if (name) name.textContent = profile.name || profile.username || '';
        if (meta) meta.textContent = `${profile.role === 'Shop' ? 'Gian hàng' : profile.role === 'Admin' ? 'Hệ thống' : 'Thành viên'} · ${profile.title || 'Cộng đồng KoiCareS'}`;
        if (bio) bio.textContent = profile.bio || 'Chưa có giới thiệu.';
        if (avatar && profile.avatar) avatar.src = profile.avatar;
        if (cover && profile.cover) cover.style.setProperty('--profile-cover', `url("${profile.cover}")`);
    }

    function renderFollowButton(button, isFollowing, loading = false) {
        if (!button) return;
        const compact = button.classList.contains('kc-icon-btn') && !button.classList.contains('kc-reaction-follow-btn');
        button.classList.toggle('is-following', Boolean(isFollowing));
        button.classList.toggle('is-loading', Boolean(loading));
        button.dataset.following = isFollowing ? '1' : '0';
        button.disabled = Boolean(loading);

        if (loading) {
            button.innerHTML = compact
                ? '<i class="fa-solid fa-circle-notch fa-spin"></i>'
                : '<i class="fa-solid fa-circle-notch fa-spin"></i><span>Đang xử lý</span>';
            button.setAttribute('aria-label', 'Đang xử lý theo dõi');
            button.setAttribute('title', 'Đang xử lý');
            return;
        }

        const icon = `<i class="fa-solid ${isFollowing ? 'fa-user-check' : 'fa-user-plus'}"></i>`;
        button.innerHTML = compact
            ? icon
            : `${icon}<span>${isFollowing ? 'Đang theo dõi' : 'Theo dõi'}</span>`;
        button.setAttribute('aria-label', isFollowing ? 'Bỏ theo dõi' : 'Theo dõi');
        button.setAttribute('title', isFollowing ? 'Đang theo dõi' : 'Theo dõi');
    }

    async function toggleFollow(button) {
        const targetId = Number(button.dataset.targetUserId || 0);
        if (!targetId) return;
        const relatedButtons = $$(`[data-action="follow"][data-target-user-id="${targetId}"]`);
        const previousStates = new Map(relatedButtons.map((item) => [
            item,
            item.dataset.following === '1' || item.classList.contains('is-following'),
        ]));
        relatedButtons.forEach((item) => renderFollowButton(item, previousStates.get(item), true));
        try {
            const payload = await request('follow.php', {
                method: 'POST',
                body: { target_user_id: targetId },
            });
            relatedButtons.forEach((item) => renderFollowButton(item, Boolean(payload.is_following), false));
            toast(payload.is_following ? 'Đã theo dõi tài khoản này.' : 'Đã bỏ theo dõi.', 'success');
        } catch (error) {
            relatedButtons.forEach((item) => renderFollowButton(item, previousStates.get(item), false));
            toast(error.message, 'error');
        }
    }

    function openReport(postId, commentId = 0) {
        state.pendingReport = { postId, commentId };
        const form = $('#community-report-form');
        if (form) form.reset();
        openModal($('#community-report-modal'));
    }

    async function submitReport(form) {
        if (!state.pendingReport) return;
        const submit = $('button[type="submit"]', form);
        const reason = String((new FormData(form)).get('reason') || '').trim();
        const type = String((new FormData(form)).get('type') || 'other');
        setLoading(submit, true);
        try {
            await request('report.php', {
                method: 'POST',
                body: {
                    post_id: state.pendingReport.postId,
                    comment_id: state.pendingReport.commentId,
                    reason,
                    type,
                },
            });
            closeModal($('#community-report-modal'));
            toast('Đã gửi báo cáo. Đội quản trị sẽ kiểm tra.', 'success');
        } catch (error) {
            toast(error.message, 'error');
        } finally {
            setLoading(submit, false);
        }
    }

    function openConfirm(message, onConfirm) {
        state.pendingConfirm = onConfirm;
        const text = $('#community-confirm-message');
        if (text) text.textContent = message;
        openModal($('#community-confirm-modal'));
    }

    async function deletePost(postId) {
        openConfirm('Xóa bài viết này khỏi cộng đồng? Hành động này không hiển thị lại trên feed.', async () => {
            try {
                await request('delete_post.php', { method: 'POST', body: { post_id: postId } });
                const card = $(`[data-post-card="${postId}"]`);
                if (card) card.remove();
                toast('Đã xóa bài viết.', 'success');
            } catch (error) {
                toast(error.message, 'error');
            }
        });
    }

    async function copyLink(url) {
        const absolute = new URL(url, window.location.origin).href;
        try {
            await navigator.clipboard.writeText(absolute);
            toast('Đã sao chép liên kết bài viết.', 'success');
        } catch (error) {
            toast(absolute, 'success');
        }
    }

    function bindEvents() {
        $('#community-open-composer')?.addEventListener('click', () => openModal($('#community-post-modal')));
        $('#community-quick-composer')?.addEventListener('click', () => openModal($('#community-post-modal')));
        $$('[data-close-modal]').forEach((button) => {
            button.addEventListener('click', () => closeModal(button.closest('.kc-modal')));
        });
        $$('.kc-modal').forEach((modal) => {
            modal.addEventListener('click', (event) => {
                if (event.target === modal) closeModal(modal);
            });
        });

        $('#community-post-form')?.addEventListener('submit', (event) => {
            event.preventDefault();
            submitPost(event.currentTarget);
        });
        $('#community-report-form')?.addEventListener('submit', (event) => {
            event.preventDefault();
            submitReport(event.currentTarget);
        });
        $('#community-confirm-ok')?.addEventListener('click', async () => {
            const action = state.pendingConfirm;
            closeModal($('#community-confirm-modal'));
            state.pendingConfirm = null;
            if (typeof action === 'function') await action();
        });

        $('#community-media-input')?.addEventListener('change', (event) => {
            handleMediaInput(event.currentTarget);
        });

        $$('.kc-feed-tab').forEach((button) => {
            button.addEventListener('click', () => {
                state.scope = button.dataset.scope || 'all';
                syncFeedTabs(state.scope);
                loadFeed(true);
            });
        });

        let searchTimer = null;
        $('#community-search')?.addEventListener('input', (event) => {
            clearTimeout(searchTimer);
            searchTimer = setTimeout(() => {
                state.query = event.target.value.trim();
                loadFeed(true);
            }, 320);
        });

        $('#community-load-more')?.addEventListener('click', () => loadFeed(false));
        syncFeedTabs(state.scope);
        window.addEventListener('resize', () => scheduleReadMoreSync(document));

        document.addEventListener('submit', (event) => {
            const form = event.target.closest('[data-comment-form]');
            if (!form) return;
            event.preventDefault();
            submitComment(form);
        });

        document.addEventListener('pointerdown', (event) => {
            const reactionButton = event.target.closest('[data-action="reaction"]');
            if (!reactionButton) return;
            clearTimeout(state.reactionPressTimer);
            state.skipReactionClick = false;
            state.reactionPressTimer = setTimeout(() => {
                reactionButton.closest('.kc-reaction-wrap')?.classList.add('is-picker-open');
                state.skipReactionClick = true;
            }, 420);
        });

        document.addEventListener('pointerup', () => {
            clearTimeout(state.reactionPressTimer);
        });

        document.addEventListener('pointercancel', () => {
            clearTimeout(state.reactionPressTimer);
        });

        document.addEventListener('pointerover', (event) => {
            const wrap = event.target.closest('.kc-reaction-wrap');
            if (!wrap) return;
            $$('.kc-reaction-wrap.is-picker-open').forEach((item) => {
                if (item !== wrap) item.classList.remove('is-picker-open');
            });
            wrap.classList.add('is-picker-open');
        });

        document.addEventListener('pointerout', (event) => {
            const wrap = event.target.closest('.kc-reaction-wrap');
            if (!wrap) return;
            const next = event.relatedTarget;
            if (next && wrap.contains(next)) return;
            window.setTimeout(() => {
                if (!wrap.matches(':hover') && !wrap.contains(document.activeElement)) {
                    wrap.classList.remove('is-picker-open');
                }
            }, 220);
        });

        document.addEventListener('click', (event) => {
            const actionEl = event.target.closest('[data-action]');
            if (!event.target.closest('.kc-reaction-wrap')) {
                $$('.kc-reaction-wrap.is-picker-open').forEach((wrap) => wrap.classList.remove('is-picker-open'));
            }
            if (!actionEl) return;
            const action = actionEl.dataset.action;
            if (action === 'remove-media-preview') {
                removeMediaPreview(Number(actionEl.dataset.previewIndex || -1));
            } else if (action === 'reaction') {
                if (state.skipReactionClick) {
                    state.skipReactionClick = false;
                    return;
                }
                toggleReaction(actionEl);
            } else if (action === 'reaction-choice') {
                const wrap = actionEl.closest('.kc-reaction-wrap');
                const button = wrap ? $('[data-action="reaction"]', wrap) : null;
                if (button) {
                    wrap.classList.remove('is-picker-open');
                    toggleReaction(button, actionEl.dataset.reactionType || 'like');
                }
            } else if (action === 'reaction-details') {
                openReactionDetails(Number(actionEl.dataset.postId || 0));
            } else if (action === 'reaction-detail-tab') {
                renderReactionDetails(actionEl.dataset.reactionType || 'all');
            } else if (action === 'expand-post') {
                expandPost(actionEl);
            } else if (action === 'toggle-comments') {
                toggleComments(Number(actionEl.dataset.postId || 0));
            } else if (action === 'follow') {
                toggleFollow(actionEl);
            } else if (action === 'report') {
                openReport(Number(actionEl.dataset.postId || 0), Number(actionEl.dataset.commentId || 0));
            } else if (action === 'delete') {
                deletePost(Number(actionEl.dataset.postId || 0));
            } else if (action === 'copy-link') {
                copyLink(actionEl.dataset.url || window.location.href);
            }
        });
    }

    document.addEventListener('DOMContentLoaded', () => {
        bindEvents();
        loadFeed(true);
        if (document.fonts && document.fonts.ready) {
            document.fonts.ready.then(() => scheduleReadMoreSync(document)).catch(() => {});
        }
    });
})();
