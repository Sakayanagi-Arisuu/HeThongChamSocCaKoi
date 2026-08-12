/**
 * CHAT WIDGET LOGIC - FIXED: DISPLAY & MODAL
 * Path: /HeThongChamSocCaKoi/assets/js/chat/chat_widget.js
 */

console.log("%c--- CHAT WIDGET LOADED (DISPLAY FIXED) ---", "background: #0891b2; color: white; padding: 4px;");

const CONFIG = {
    BASE_URL: '/HeThongChamSocCaKoi/backend/api/chat',
    DEFAULT_AVATAR: 'data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHZpZXdCb3g9IjAgMCAyNCAyNCIgZmlsbD0ibm9uZSIgc3Ryb2tlPSIjOTRhM2I4IiBzdHJva2Utd2lkdGg9IjIiIHN0cm9rZS1saW5lY2FwPSJyb3VuZCIgc3Ryb2tlLWxpbmVqb2luPSJyb3VuZCI+PGNpcmNsZSBjeD0iMTIiIGN5PSI4IiByPSI0Ij48L2NpcmNsZT48cGF0aCBkPSJNMjAgMjF2LTIgYSA0IDQgMCAwIDAtNC00SThhNCA0IDAgMCAwLTQtNHYyIj48L3BhdGg+PC9zdmc+',
    DEFAULT_PRODUCT_IMAGE: '/HeThongChamSocCaKoi/assets/images/default_product.png',
    SOUND_URL: 'https://assets.mixkit.co/active_storage/sfx/2869/2869-preview.mp3',
    MAX_FILE_SIZE: 50 * 1024 * 1024
};

// ĐỔI TÊN state -> chatState ĐỂ TRÁNH TRÙNG LẶP
let chatState = {
    currentPartnerId: 0,
    chatInterval: null,
    inboxInterval: null,
    isChatOpen: false,
    lastMsgCount: 0,
    selectedFiles: [],
    fileCounter: 0,
    productContext: null,
    currentPartnerAvatar: '',
    currentConversationId: 0,
    typingSentAt: 0,
    conversationMap: {},
    activeMenuId: null,
    backgroundInboxInterval: null,
    pendingRecallMsgId: null // ID tin nhắn đang chờ xác nhận thu hồi
};

const notiSound = new Audio(CONFIG.SOUND_URL);

const getChatUserRole = () => {
    const container = document.getElementById('chat-widget-container');
    return String(container?.dataset?.chatRole || window.role || '').toLowerCase();
};

const getChatCsrfToken = () => {
    const container = document.getElementById('chat-widget-container');
    return String(container?.dataset?.chatCsrf || '');
};

const isSellerChatRole = () => ['shop', 'admin'].includes(getChatUserRole());

const getInboxTitle = () => isSellerChatRole() ? 'Tin nhắn khách hàng' : 'Hỗ Trợ Khách Hàng';
const getInboxSubtitle = () => isSellerChatRole() ? 'Hộp thư Seller Center' : 'Tư vấn mua sắm KoiCareS';

const updateGlobalUnreadBadge = (count = 0) => {
    const badge = document.getElementById('unread-count-global');
    if (!badge) return;
    const total = Number(count || 0);
    badge.innerText = total > 9 ? '9+' : String(total);
    badge.style.display = total > 0 ? 'block' : 'none';
};

const setChatPresence = (meta = {}) => {
    const subtitle = document.getElementById('chat-subtitle');
    const dot = document.querySelector('#chat-widget-container .chat-status-dot');
    const isOnline = !!meta.partner_online;
    if (dot) dot.classList.toggle('offline', !isOnline);
    if (subtitle && chatState.currentPartnerId && meta.partner_status_text) {
        subtitle.innerText = meta.partner_status_text;
    }
};

const renderTypingIndicator = (typingUsers = []) => {
    const area = document.getElementById('chat-messages');
    if (!area) return;
    const old = document.getElementById('chat-typing-indicator');
    if (old) old.remove();
    if (!Array.isArray(typingUsers) || typingUsers.length === 0) return;

    const label = typingUsers.length === 1
        ? `${typingUsers[0].name || 'Đối phương'} đang nhập`
        : 'Đối phương đang nhập';
    const el = document.createElement('div');
    el.id = 'chat-typing-indicator';
    el.className = 'chat-typing-indicator';
    el.innerHTML = `
        <span>${chatEscapeHtml(label)}</span>
        <span class="chat-typing-dots"><span></span><span></span><span></span></span>
    `;
    area.appendChild(el);
};

const updateQuickReplies = (replies = []) => {
    const wrap = document.getElementById('chat-quick-replies');
    if (!wrap || !isSellerChatRole()) return;
    if (!Array.isArray(replies) || replies.length === 0) return;
    wrap.innerHTML = replies.slice(0, 8).map(reply => {
        const safe = chatEscapeHtml(String(reply || '').trim());
        if (!safe) return '';
        return `<button type="button" data-chat-quick-reply="${safe}">${safe.length > 28 ? safe.slice(0, 28) + '...' : safe}</button>`;
    }).join('');
    wrap.querySelectorAll('[data-chat-quick-reply]').forEach(button => {
        button.addEventListener('click', () => sendQuickReply(button.dataset.chatQuickReply || ''));
    });
};

const loadChatSettings = (partnerId = 0) => {
    const query = isSellerChatRole() ? '' : `?shop_id=${encodeURIComponent(partnerId)}`;
    fetch(`${CONFIG.BASE_URL}/settings.php${query}`)
        .then(res => res.json())
        .then(data => {
            if (data && data.success && data.settings) {
                updateQuickReplies(data.settings.quick_replies || []);
            }
        })
        .catch(() => {});
};

const notifyTyping = () => {
    if (!chatState.currentPartnerId || !chatState.isChatOpen) return;
    const now = Date.now();
    if (now - chatState.typingSentAt < 2200) return;
    chatState.typingSentAt = now;

    const fd = new FormData();
    fd.append('partner_id', chatState.currentPartnerId);
    fd.append('_csrf', getChatCsrfToken());
    if (chatState.currentConversationId) {
        fd.append('conversation_id', chatState.currentConversationId);
    }
    fetch(`${CONFIG.BASE_URL}/typing.php`, { method: 'POST', body: fd }).catch(() => {});
};

// --- TOAST NOTIFICATION SYSTEM ---
window.showToast = (message, type = 'info') => {
    let container = document.getElementById('chat-toast-container');
    if (!container) {
        container = document.createElement('div');
        container.id = 'chat-toast-container';
        document.body.appendChild(container);
    }

    const toast = document.createElement('div');
    toast.className = `chat-toast ${type}`;
    
    let icon = '';
    if (type === 'success') icon = '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"></polyline></svg>';
    else if (type === 'error') icon = '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"></circle><line x1="12" y1="8" x2="12" y2="12"></line><line x1="12" y1="16" x2="12.01" y2="16"></line></svg>';
    else icon = '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"></circle><line x1="12" y1="16" x2="12" y2="12"></line><line x1="12" y1="8" x2="12.01" y2="8"></line></svg>';

    toast.innerHTML = `${icon} <span>${chatEscapeHtml(message)}</span>`;
    container.appendChild(toast);

    requestAnimationFrame(() => {
        toast.classList.add('show');
    });

    setTimeout(() => {
        toast.classList.remove('show');
        setTimeout(() => {
            if (toast.parentNode) toast.parentNode.removeChild(toast);
        }, 300); 
    }, 3000);
};

// --- HELPER FUNCTIONS ---
const getFileIcon = (fileName) => {
    if (!fileName) return '📎';
    const ext = fileName.split('.').pop().toLowerCase();
    const icons = {
        pdf: '📄', doc: '📝', docx: '📝', xls: '📊', xlsx: '📊',
        zip: '📦', rar: '📦', jpg: '🖼️', jpeg: '🖼️', png: '🖼️', gif: '🖼️', 
        mp4: '🎬', mov: '🎬', avi: '🎬', mkv: '🎬',
        mp3: '🎵', wav: '🎵', ogg: '🎵', m4a: '🎵'
    };
    return icons[ext] || '📎';
};

const chatEscapeHtml = (unsafe) => {
    if (typeof unsafe !== 'string') return "";
    return unsafe.replace(/&/g, "&amp;").replace(/</g, "&lt;").replace(/>/g, "&gt;").replace(/"/g, "&quot;").replace(/'/g, "&#039;");
};

const formatTime = (dateString) => {
    try {
        const d = new Date(dateString);
        return d.toLocaleTimeString('vi-VN', { hour: '2-digit', minute: '2-digit' });
    } catch { return ''; }
};

const normalizeChatAssetUrl = (url) => {
    const raw = String(url || '').trim();
    if (!raw) return '';
    if (/^(https?:)?\/\//i.test(raw) || raw.startsWith('data:') || raw.startsWith('blob:')) return raw;
    if (raw.startsWith('/')) return `${location.origin}${raw}`;
    return `${location.origin}/${raw.replace(/^\/+/, '')}`;
};

const getChatAvatarUrl = (url, fallback = '/HeThongChamSocCaKoi/assets/images/logo_koi6.png') => {
    const raw = String(url || '').trim();
    if (!raw) return fallback;
    if (/^(https?:)?\/\//i.test(raw) || raw.startsWith('data:') || raw.startsWith('blob:')) return raw;
    if (raw.startsWith('/HeThongChamSocCaKoi/')) return raw;
    if (raw.startsWith('/uploads/')) return `/HeThongChamSocCaKoi${raw}`;
    if (raw.startsWith('/')) return raw;
    return `/HeThongChamSocCaKoi/${raw.replace(/^\/+/, '')}`;
};

const getPartnerAvatarFromContext = (context = null) => {
    const ctx = context || {};
    return getChatAvatarUrl(ctx.partnerAvatar || ctx.shopAvatar || ctx.avatarUrl || ctx.AvatarURL || '');
};

const updateChatHeaderAvatar = (context = null) => {
    const img = document.getElementById('chat-header-avatar-img');
    if (!img) return;
    const avatar = getPartnerAvatarFromContext(context);
    chatState.currentPartnerAvatar = avatar;
    img.src = avatar;
};

const isDefaultProductImage = (url) => !url || String(url).includes('default_product');

const extractProductIdFromUrl = (url) => {
    const raw = String(url || '').trim();
    if (!raw) return 0;

    try {
        const parsed = new URL(raw, location.origin);
        const id = Number(parsed.searchParams.get('id') || 0);
        if (id > 0) return id;
    } catch (e) {}

    const match = raw.match(/[?&]id=(\d+)/i);
    return match ? Number(match[1] || 0) : 0;
};

const renderTextContent = (content) => {
    const text = String(content || '');
    if (!text) return '';

    const urlRegex = /(https?:\/\/[^\s<>"']+)/gi;
    const html = text.split(urlRegex).map(part => {
        if (/^https?:\/\//i.test(part)) {
            const safeUrl = chatEscapeHtml(part);
            return `<a class="chat-inline-link" href="${safeUrl}" target="_blank" rel="noopener noreferrer">${safeUrl}</a>`;
        }
        return chatEscapeHtml(part);
    }).join('');

    return `<div class="chat-text-content">${html}</div>`;
};

const parseAutoReply = (content) => {
    const raw = String(content || '');
    if (!raw.startsWith('[AUTO_REPLY]')) {
        return { isAuto: false, text: raw };
    }
    return {
        isAuto: true,
        text: raw.replace(/^\[AUTO_REPLY\]\s*/i, '').trim()
    };
};

const parseProductPayload = (content, allowUrlOnly = false) => {
    if (!content) return null;

    if (typeof content === 'object') return content;

    const raw = String(content).trim();
    if (!raw) return null;

    try {
        const parsed = JSON.parse(raw);
        if (parsed && typeof parsed === 'object') return parsed;
    } catch (e) {}

    const looksLikeProductPrompt = /m[ìi]nh\s+mu[oố]n\s+h[oỏ]i\s+v[eề]\s+s[aả]n\s+ph[aẩ]m/i.test(raw);
    const urlMatch = raw.match(/https?:\/\/\S+/i);
    if (!urlMatch || (!allowUrlOnly && !looksLikeProductPrompt)) return null;

    const beforeUrl = raw.slice(0, urlMatch.index)
        .replace(/m[ìi]nh\s+mu[oố]n\s+h[oỏ]i\s+v[eề]\s+s[aả]n\s+ph[aẩ]m\s*:?\s*/i, '')
        .trim();

    return {
        type: 'product',
        productId: extractProductIdFromUrl(urlMatch[0]),
        productName: beforeUrl || 'Sản phẩm đang hỏi',
        productUrl: urlMatch[0],
        imageUrl: CONFIG.DEFAULT_PRODUCT_IMAGE,
        price: ''
    };
};

const buildProductPayloadFromContext = (ctx) => {
    const productUrl = ctx.productUrl
        ? normalizeChatAssetUrl(ctx.productUrl)
        : location.href;
    const imageUrl = ctx.imageUrl || ctx.productImage || CONFIG.DEFAULT_PRODUCT_IMAGE;
    const numericPrice = Number(ctx.productPrice || ctx.priceValue || 0);

    return {
        type: 'product',
        productId: Number(ctx.productId || ctx.ProductID || 0),
        productName: ctx.productName || ctx.Name || 'Sản phẩm đang xem',
        productUrl,
        imageUrl: normalizeChatAssetUrl(imageUrl),
        price: ctx.price || (numericPrice > 0 ? numericPrice.toLocaleString('vi-VN') + ' đ' : ''),
        shopName: ctx.shopName || ctx.ShopName || '',
        shopAvatar: getChatAvatarUrl(ctx.shopAvatar || ctx.partnerAvatar || ''),
        sourceShopId: Number(ctx.sourceShopId || ctx.ShopID || ctx.shopId || 0)
    };
};

const buildShopPublicUrl = (partnerId, context = null) => {
    const ctx = context || {};
    const role = getChatUserRole();
    if (role === 'shop' || role === 'admin') return '';

    if (Object.prototype.hasOwnProperty.call(ctx, 'sourceShopId') && Number(ctx.sourceShopId || 0) <= 0) {
        return '/HeThongChamSocCaKoi/frontend/customer/shopping/shop.php?shop_id=system';
    }

    const sourceShopId = Number(ctx.sourceShopId || ctx.ShopID || ctx.shopId || partnerId || 0);
    if (sourceShopId <= 0) return '';
    return `/HeThongChamSocCaKoi/frontend/customer/shopping/shop.php?shop_id=${encodeURIComponent(sourceShopId)}`;
};

const updateChatHeaderLink = (partnerId, partnerName, context = null) => {
    const title = document.getElementById('chat-title');
    if (!title) return;

    const shopUrl = buildShopPublicUrl(partnerId, context);
    title.textContent = partnerName || 'Hỗ Trợ Khách Hàng';
    if (shopUrl) {
        title.setAttribute('href', shopUrl);
        title.setAttribute('title', 'Xem gian hàng');
        title.classList.add('is-link');
        title.onclick = null;
    } else {
        title.setAttribute('href', '#');
        title.removeAttribute('title');
        title.classList.remove('is-link');
        title.onclick = (event) => event.preventDefault();
    }
};

const isProductVisualMessage = (message) => {
    const type = String(message.MsgType || 'text').toLowerCase();
    if (message.ProductPreview) return true;
    if (type === 'product_link') return true;
    return !!parseProductPayload(message.Content, false);
};

const enrichProductPayload = (payload, preview = null) => {
    const base = parseProductPayload(payload, true) || {};
    const dbPreview = preview && typeof preview === 'object' ? preview : {};
    const product = { ...base };
    const ctx = chatState.productContext || {};
    const ctxProductId = Number(ctx.productId || ctx.ProductID || 0);

    if (!product.productId) {
        product.productId = Number(dbPreview.productId || extractProductIdFromUrl(product.productUrl || product.url || '') || 0);
    }

    if (dbPreview.productId && Number(dbPreview.productId) === Number(product.productId || dbPreview.productId)) {
        Object.keys(dbPreview).forEach(key => {
            if (
                product[key] === undefined ||
                product[key] === null ||
                product[key] === '' ||
                (key === 'imageUrl' && isDefaultProductImage(product[key])) ||
                (key === 'price' && !product[key])
            ) {
                product[key] = dbPreview[key];
            }
        });
    }

    if (ctxProductId > 0 && Number(product.productId || 0) === ctxProductId) {
        if (!product.productName || product.productName === 'Sản phẩm đang hỏi') product.productName = ctx.productName || ctx.Name;
        if (isDefaultProductImage(product.imageUrl)) product.imageUrl = ctx.imageUrl || ctx.productImage;
        if (!product.price) product.price = ctx.price;
        if (!product.shopName) product.shopName = ctx.shopName || ctx.ShopName;
        if (!product.sourceShopId && ctx.sourceShopId !== undefined) product.sourceShopId = Number(ctx.sourceShopId || 0);
    }

    return product;
};

const renderProductMessage = (payload, preview = null) => {
    const product = enrichProductPayload(payload, preview);
    const productName = chatEscapeHtml(product.productName || product.name || 'Sản phẩm đang hỏi');
    const productPrice = chatEscapeHtml(product.price || product.productPriceText || '');
    const productUrl = normalizeChatAssetUrl(product.productUrl || product.url || '');
    const imageUrl = normalizeChatAssetUrl(product.imageUrl || product.productImage || CONFIG.DEFAULT_PRODUCT_IMAGE);
    const idText = product.productId ? `#${chatEscapeHtml(String(product.productId))}` : '';
    const safeProductUrl = chatEscapeHtml(productUrl || '#');
    const stockStatus = chatEscapeHtml(product.stockStatus || '');
    const categoryName = chatEscapeHtml(product.categoryName || '');
    const shopName = chatEscapeHtml(product.shopName || '');
    const stockClass = stockStatus === 'Hết hàng' ? 'is-out' : '';

    return `
        <div class="chat-product-message">
            <div class="chat-product-caption">Mình muốn hỏi về sản phẩm này</div>
            <a class="chat-product-card-msg" href="${safeProductUrl}" target="_blank" rel="noopener noreferrer">
                <img src="${chatEscapeHtml(imageUrl)}" alt="${productName}" loading="lazy" onerror="this.src='${CONFIG.DEFAULT_PRODUCT_IMAGE}'">
                <div class="chat-product-card-body">
                    <div class="chat-product-card-title" title="${productName}">${productName}</div>
                    <div class="chat-product-card-meta">
                        ${productPrice ? `<span>${productPrice}</span>` : ''}
                        ${idText ? `<span>${idText}</span>` : ''}
                    </div>
                    ${(stockStatus || categoryName || shopName) ? `
                        <div class="chat-product-card-submeta">
                            ${stockStatus ? `<span class="chat-stock-pill ${stockClass}">${stockStatus}</span>` : ''}
                            ${categoryName ? `<span>${categoryName}</span>` : (shopName ? `<span>${shopName}</span>` : '')}
                        </div>
                    ` : ''}
                </div>
                <span class="chat-product-card-action">Xem</span>
            </a>
        </div>
    `;
};

const renderMessageContent = (message) => {
    const type = String(message.MsgType || 'text').toLowerCase();
    const attachmentsHtml = renderAttachments(message.Attachments);
    const autoReply = parseAutoReply(message.Content);

    if (message.ProductPreview) {
        const productPayload = parseProductPayload(message.Content, true) || message.ProductPreview;
        return `${attachmentsHtml}${renderProductMessage(productPayload, message.ProductPreview)}`;
    }

    if (type === 'product_link') {
        const productPayload = parseProductPayload(message.Content, true);
        return `${attachmentsHtml}${productPayload ? renderProductMessage(productPayload, message.ProductPreview) : renderTextContent(message.Content)}`;
    }

    const productFromOldText = parseProductPayload(message.Content, false);
    if (productFromOldText) {
        return `${attachmentsHtml}${renderProductMessage(productFromOldText, message.ProductPreview)}`;
    }

    const autoLabel = autoReply.isAuto
        ? '<div class="chat-auto-reply-label"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 8V4H8"></path><rect x="4" y="8" width="16" height="12" rx="3"></rect><path d="M2 14h2"></path><path d="M20 14h2"></path><path d="M9 13h.01"></path><path d="M15 13h.01"></path></svg>Tự động</div>'
        : '';
    return `${attachmentsHtml}${autoLabel}${autoReply.text ? renderTextContent(autoReply.text) : ''}`;
};

const playNotificationSound = () => {
    try { notiSound.currentTime = 0; notiSound.play().catch(() => {}); } catch (e) {}
};

// --- FILE HANDLING ---
window.handleFileSelection = (event) => {
    const files = event.target.files;
    if (!files.length) return;
    Array.from(files).forEach(file => {
        if (file.size > CONFIG.MAX_FILE_SIZE) {
            showToast(`File ${file.name} quá lớn (Max 50MB).`, 'error');
            return;
        }
        file.uniqueId = chatState.fileCounter++;
        chatState.selectedFiles.push(file);
    });
    updateAttachmentsPreview();
    event.target.value = null; 
};

window.removeFile = (fileId) => {
    chatState.selectedFiles = chatState.selectedFiles.filter(f => f.uniqueId !== fileId);
    updateAttachmentsPreview();
};

const updateAttachmentsPreview = () => {
    const previewArea = document.getElementById('attachments-preview');
    if (!previewArea) return;
    if (chatState.selectedFiles.length === 0) {
        previewArea.innerHTML = '';
        previewArea.style.display = 'none';
        return;
    }
    previewArea.style.display = 'flex';
    previewArea.innerHTML = chatState.selectedFiles.map(file => `
        <div class="attachment-tag">
            <span>${getFileIcon(file.name)} ${chatEscapeHtml(file.name)}</span>
            <span class="remove-attachment" onclick="removeFile(${file.uniqueId})">&times;</span>
        </div>
    `).join('');
};

const renderAttachments = (attachments) => {
    if (!attachments || !Array.isArray(attachments) || attachments.length === 0) return '';
    const items = attachments.map(att => {
        if (!att || !att.name) return '';
        const title = chatEscapeHtml(att.name);
        const url = att.url;
        const ext = att.name.split('.').pop().toLowerCase();
        
        const isImage = (att.type === 'image') || ['jpg','jpeg','png','gif','webp'].includes(ext);
        if (isImage) return `<div class="msg-image-item" onclick="window.open('${url}', '_blank')"><img src="${url}" alt="${title}" loading="lazy"></div>`;
        
        const isVideo = ['mp4', 'webm', 'ogg', 'mov', 'mkv'].includes(ext);
        if (isVideo) return `<div class="msg-video-item" style="max-width:100%; margin-top:4px;"><video controls preload="metadata"><source src="${url}" type="video/${ext === 'mov' ? 'mp4' : ext}"><source src="${url}" type="video/mp4"></video></div>`;

        const isAudio = ['mp3', 'wav', 'mpeg', 'm4a'].includes(ext);
        if (isAudio) return `<div class="msg-audio-item" style="margin-top:4px; width:100%; min-width:200px;"><audio controls><source src="${url}" type="audio/${ext === 'mp3' ? 'mpeg' : ext}"></audio></div>`;

        return `<div class="msg-file-item" onclick="window.open('${url}', '_blank')"><div style="font-size:24px; line-height:1;">${getFileIcon(att.name)}</div><div style="flex:1; overflow:hidden;"><div style="font-weight:600; font-size:13px; overflow:hidden; text-overflow:ellipsis; white-space:nowrap;">${title}</div><div style="font-size:11px; opacity:0.8;">Nhấn để tải về</div></div></div>`;
    }).join('');
    return `<div class="file-attachment-container">${items}</div>`;
};

// --- MENU HANDLING (3 DOTS) ---
window.toggleMsgMenu = (event, menuId) => {
    event.stopPropagation();
    const menu = document.getElementById(menuId);
    if (!menu) return;

    if (chatState.activeMenuId && chatState.activeMenuId !== menuId) {
        const oldMenu = document.getElementById(chatState.activeMenuId);
        if (oldMenu) {
            oldMenu.classList.remove('show');
            oldMenu.closest('.msg-options-wrapper')?.classList.remove('menu-open');
        }
    }

    if (menu.classList.contains('show')) {
        menu.classList.remove('show');
        menu.closest('.msg-options-wrapper')?.classList.remove('menu-open');
        chatState.activeMenuId = null;
    } else {
        menu.classList.add('show');
        menu.closest('.msg-options-wrapper')?.classList.add('menu-open');
        chatState.activeMenuId = menuId;
    }
};

document.addEventListener('click', (e) => {
    if (chatState.activeMenuId) {
        const menu = document.getElementById(chatState.activeMenuId);
        if (menu && !menu.contains(e.target) && !e.target.closest('.msg-options-btn')) {
            menu.classList.remove('show');
            menu.closest('.msg-options-wrapper')?.classList.remove('menu-open');
            chatState.activeMenuId = null;
        }
    }
});

// --- CORE FUNCTIONS ---

window.openGlobalChatWith = (partnerId, partnerName, productContext = null) => {
    const w = document.getElementById('chat-window');
    const inbox = document.getElementById('chat-inbox');
    const detail = document.getElementById('chat-detail');
    if (!w || !inbox || !detail) return;

    const hasProductContext = !!(productContext && (
        productContext.productId ||
        productContext.ProductID ||
        productContext.productName ||
        productContext.Name ||
        productContext.productUrl ||
        productContext.imageUrl ||
        productContext.productImage ||
        productContext.price
    ));

    w.classList.add('open');
    chatState.isChatOpen = true;
    inbox.classList.remove('active');
    detail.style.display = 'flex';
    updateChatHeaderLink(partnerId, partnerName, productContext);
    updateChatHeaderAvatar(productContext);
    const subtitle = document.getElementById('chat-subtitle');
    if (subtitle) {
        subtitle.innerText = isSellerChatRole()
            ? (hasProductContext ? 'Đang tư vấn theo sản phẩm' : 'Hội thoại với khách hàng')
            : (hasProductContext ? 'Đang tư vấn sản phẩm bạn chọn' : 'Hội thoại với shop');
    }

    chatState.currentPartnerId = partnerId;
    chatState.currentConversationId = 0;
    chatState.productContext = hasProductContext ? productContext : null;
    chatState.lastMsgCount = 0;
    chatState.selectedFiles = [];
    chatState.typingSentAt = 0;
    updateAttachmentsPreview();
    updateProductContextCard();
    loadChatSettings(partnerId);

    document.getElementById('chat-messages').innerHTML = '';
    loadMessages();
    startChatPolling();
    stopInboxPolling();
};

window.openProductChatWithShop = (context = {}) => {
    const shopId = Number(context.shopId || context.ShopID || 0);
    if (!shopId) {
        showToast('Chưa xác định được shop của sản phẩm.', 'error');
        return;
    }

    const shopName = context.shopName || context.ShopName || 'Shop KoiCareS';
    window.openGlobalChatWith(shopId, shopName, context);
};

window.openGlobalChatFromConversation = (partnerId) => {
    const item = chatState.conversationMap[String(partnerId)];
    if (!item) return;
    window.openGlobalChatWith(Number(item.PartnerID || partnerId), item.PartnerName || 'Shop KoiCareS', {
        partnerAvatar: item.PartnerAvatar || CONFIG.DEFAULT_AVATAR,
        shopAvatar: item.PartnerAvatar || CONFIG.DEFAULT_AVATAR,
        shopName: item.PartnerName || 'Shop KoiCareS',
        shopId: Number(item.PartnerID || partnerId)
    });
};

const updateProductContextCard = () => {
    const card = document.getElementById('chat-product-context');
    if (!card) return;

    const ctx = chatState.productContext;
    if (!ctx || !chatState.currentPartnerId) {
        card.classList.remove('show');
        return;
    }

    const img = document.getElementById('chat-product-image');
    const name = document.getElementById('chat-product-name');
    const price = document.getElementById('chat-product-price');

    if (img) img.src = ctx.imageUrl || ctx.productImage || CONFIG.DEFAULT_PRODUCT_IMAGE;
    if (name) name.textContent = ctx.productName || 'Sản phẩm đang xem';
    if (price) price.textContent = ctx.price || '';
    card.classList.add('show');
};

window.sendProductContextMessage = () => {
    const ctx = chatState.productContext;
    if (!ctx || !chatState.currentPartnerId) return;

    const payload = buildProductPayloadFromContext(ctx);
    window.sendMsg({
        msgType: 'product_link',
        content: JSON.stringify(payload),
        productPayload: payload
    });
};

window.openGlobalChatInbox = () => {
    const w = document.getElementById('chat-window');
    const inbox = document.getElementById('chat-inbox');
    const detail = document.getElementById('chat-detail');
    if (!w || !inbox || !detail) return;

    w.classList.add('open');
    chatState.isChatOpen = true;
    stopChatPolling();
    chatState.currentPartnerId = 0;
    chatState.currentConversationId = 0;
    chatState.productContext = null;
    chatState.currentPartnerAvatar = '';
    updateProductContextCard();

    detail.style.display = 'none';
    inbox.classList.add('active');
    updateChatHeaderLink(0, getInboxTitle(), null);
    updateChatHeaderAvatar(null);
    const subtitle = document.getElementById('chat-subtitle');
    if (subtitle) subtitle.innerText = getInboxSubtitle();

    loadConversations();
    startInboxPolling();
};

window.openChatWith = (partnerId, partnerName, productContext = null) => {
    window.openGlobalChatWith(partnerId, partnerName, productContext);
};

window.toggleGlobalChat = () => {
    const w = document.getElementById('chat-window');
    if (!w) return;
    w.classList.toggle('open');
    chatState.isChatOpen = w.classList.contains('open');
    if (!chatState.isChatOpen) {
        stopChatPolling();
        stopInboxPolling();
        chatState.currentPartnerId = 0;
        chatState.currentConversationId = 0;
        chatState.productContext = null;
        chatState.currentPartnerAvatar = '';
        updateProductContextCard();
    } else {
        if (chatState.currentPartnerId) {
            startChatPolling();
        } else {
            window.openGlobalChatInbox();
        }
    }
};

window.navigateGlobalBackToInbox = () => {
    stopChatPolling();
    chatState.currentPartnerId = 0;
    chatState.currentConversationId = 0;
    chatState.productContext = null;
    chatState.currentPartnerAvatar = '';
    updateProductContextCard();
    document.getElementById('chat-detail').style.display = 'none';
    document.getElementById('chat-inbox').classList.add('active');
    updateChatHeaderLink(0, getInboxTitle(), null);
    updateChatHeaderAvatar(null);
    const subtitle = document.getElementById('chat-subtitle');
    if (subtitle) subtitle.innerText = getInboxSubtitle();
    
    loadConversations();
    startInboxPolling();
};

// --- NEW RECALL LOGIC WITH MODAL ---
window.recallMessage = (msgId) => {
    // Thay vì dùng confirm() mặc định, mở modal
    chatState.pendingRecallMsgId = msgId;
    const modal = document.getElementById('chat-confirm-modal');
    if (modal) modal.classList.add('show');
    
    // Đóng menu 3 chấm nếu đang mở
    if (chatState.activeMenuId) {
        const menu = document.getElementById(chatState.activeMenuId);
        if(menu) {
            menu.classList.remove('show');
            menu.closest('.msg-options-wrapper')?.classList.remove('menu-open');
        }
        chatState.activeMenuId = null;
    }
};

window.closeRecallModal = () => {
    chatState.pendingRecallMsgId = null;
    const modal = document.getElementById('chat-confirm-modal');
    if (modal) modal.classList.remove('show');
};

window.executeRecall = () => {
    const msgId = chatState.pendingRecallMsgId;
    if (!msgId) return;

    // Đóng modal trước khi gọi API
    closeRecallModal();

    const fd = new FormData();
    fd.append('message_id', msgId);
    fd.append('_csrf', getChatCsrfToken());
    fetch(`${CONFIG.BASE_URL}/recall_message.php`, { method: 'POST', body: fd })
        .then(res => res.json())
        .then(data => {
            if (data.success) {
                const msgEl = document.getElementById(`msg-${msgId}`);
                if (msgEl) {
                    msgEl.classList.add('recalled');
                    const bubble = msgEl.querySelector('.chat-msg-bubble');
                    if (bubble) bubble.innerHTML = '<div style="color:#94a3b8; font-style:italic; font-size:13px;"><i class="fas fa-ban mr-1"></i> Tin nhắn đã thu hồi</div>';
                    
                    const optBtn = msgEl.querySelector('.msg-options-wrapper');
                    if(optBtn) optBtn.remove();
                }
                showToast('Thu hồi tin nhắn thành công', 'success');
            } else {
                showToast('Lỗi: ' + (data.error || 'Không thể thu hồi'), 'error');
            }
        })
        .catch(err => {
            showToast('Lỗi kết nối server', 'error');
        });
};

// --- DATA FETCHING & POLLING ---

window.loadConversations = () => {
    const listArea = document.getElementById('chat-inbox');
    if (!listArea) return;

    fetch(`${CONFIG.BASE_URL}/get_conversations.php?t=${Date.now()}`)
        .then(res => res.json())
        .then(data => {
            if (!Array.isArray(data) || data.length === 0) {
                chatState.conversationMap = {};
                updateGlobalUnreadBadge(0);
                if (!chatState.isChatOpen) return;
                listArea.innerHTML = `
                    <div class="chat-inbox-empty">
                        <div class="chat-inbox-empty-icon">
                            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15a4 4 0 0 1-4 4H8l-5 3V7a4 4 0 0 1 4-4h10a4 4 0 0 1 4 4z"></path></svg>
                        </div>
                        <strong>Chưa có hội thoại</strong>
                        <span>${isSellerChatRole() ? 'Khi khách bấm Chat với shop, hội thoại sẽ xuất hiện ở đây để shop trả lời ngay.' : 'Vào trang sản phẩm và bấm chat với shop để được tư vấn nhanh hơn.'}</span>
                    </div>
                `;
                return;
            }
            const totalUnread = data.reduce((sum, item) => sum + Number(item.UnreadCount || 0), 0);
            chatState.conversationMap = {};
            updateGlobalUnreadBadge(totalUnread);
            if (!chatState.isChatOpen) return;
            listArea.innerHTML = data.map(item => {
                chatState.conversationMap[String(item.PartnerID)] = item;
                const isActive = item.UnreadCount > 0 ? 'is-unread' : '';
                const roleLabel = isSellerChatRole() ? 'Khách' : 'Shop';
                const onlineClass = item.PartnerOnline ? 'online' : '';
                const statusText = item.PartnerStatusText || (item.PartnerOnline ? 'Đang online' : 'Offline');
                return `
                <div class="conv-item ${isActive}" onclick="openGlobalChatFromConversation(${Number(item.PartnerID || 0)})">
                    <img src="${item.PartnerAvatar}" class="conv-avatar" onerror="this.src='${CONFIG.DEFAULT_AVATAR}'">
                    <div class="conv-info">
                        <div class="conv-name-row">
                            <div class="conv-name">${chatEscapeHtml(item.PartnerName)}</div>
                            <span class="conv-role-pill">${roleLabel}</span>
                        </div>
                        <div class="conv-status-line">
                            <span class="conv-status-mini ${onlineClass}"></span>
                            <div class="conv-message">${chatEscapeHtml(statusText)} · ${chatEscapeHtml(item.LastMessage || 'File đính kèm')}</div>
                        </div>
                    </div>
                    <div class="conv-right">
                        <div class="conv-time">${item.TimeAgo}</div>
                        ${item.UnreadCount > 0 ? `<span style="background:#ef4444; color:white; font-size:10px; padding:2px 6px; border-radius:10px;">${item.UnreadCount}</span>` : ''}
                    </div>
                </div>`;
            }).join('');
        })
        .catch((err) => {});
};

window.loadMessages = () => {
    if (!chatState.currentPartnerId || !chatState.isChatOpen) return;

    fetch(`${CONFIG.BASE_URL}/get_messages.php?partner_id=${chatState.currentPartnerId}&t=${Date.now()}`)
        .then(res => res.json())
        .then(payload => {
            const msgs = Array.isArray(payload)
                ? payload
                : (Array.isArray(payload?.messages) ? payload.messages : []);
            const meta = Array.isArray(payload) ? {} : (payload?.meta || {});
            chatState.currentConversationId = Number(meta.conversation_id || chatState.currentConversationId || 0);
            setChatPresence(meta);

            const area = document.getElementById('chat-messages');
            if (!area) return;

            if (!Array.isArray(msgs) || msgs.length === 0) {
                const hint = isSellerChatRole()
                    ? 'Bạn có thể gửi lời chào, cập nhật tình trạng đơn hoặc tư vấn nhanh cho khách tại đây.'
                    : (chatState.productContext
                        ? 'Bạn có thể gửi sản phẩm này kèm câu hỏi để shop tư vấn nhanh hơn.'
                        : 'Hãy gửi lời nhắn đầu tiên để bắt đầu cuộc trò chuyện.');
                area.innerHTML = `<div class="chat-empty-state"><strong>Chưa có tin nhắn</strong>${hint}</div>`;
                chatState.lastMsgCount = 0;
                renderTypingIndicator(meta.typing_users || []);
                return;
            }

            const emptyState = area.querySelector('.chat-empty-state');
            if (emptyState) emptyState.remove();
            renderTypingIndicator([]);

            if (msgs.length > chatState.lastMsgCount && chatState.lastMsgCount !== 0) {
                const lastMsg = msgs[msgs.length - 1];
                if (!lastMsg.is_me) playNotificationSound();
            }
            chatState.lastMsgCount = msgs.length;

            const isAtBottom = area.scrollHeight - area.scrollTop <= area.clientHeight + 150;

            msgs.forEach(m => {
                const msgId = `msg-${m.MessageID}`;
                const existingEl = document.getElementById(msgId);
                const isRecalled = m.IsRecalled == 1;

                let contentHtml = '';
                const isProductVisual = !isRecalled && isProductVisualMessage(m);
                if (isRecalled) {
                    contentHtml = `<div style="color:#94a3b8; font-style:italic; font-size:13px;"><i class="fas fa-ban mr-1"></i> Tin nhắn đã thu hồi</div>`;
                } else {
                    contentHtml = renderMessageContent(m);
                }

                // --- 3 DOTS MENU LOGIC ---
                let optionsHtml = '';
                if (m.is_me && !isRecalled) {
                    const menuId = `menu-${m.MessageID}`;
                    optionsHtml = `
                        <div class="msg-options-wrapper">
                            <button type="button" class="msg-options-btn" aria-label="Tùy chọn tin nhắn" onclick="toggleMsgMenu(event, '${menuId}')">
                                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <circle cx="12" cy="12" r="1"></circle>
                                <circle cx="12" cy="5" r="1"></circle>
                                <circle cx="12" cy="19" r="1"></circle>
                                </svg>
                            </button>
                            <div class="msg-options-menu" id="${menuId}">
                                <div class="msg-option-item recall" onclick="recallMessage(${m.MessageID})">
                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="1 4 1 10 7 10"></polyline><polyline points="23 20 23 14 17 14"></polyline><path d="M20.49 9A9 9 0 0 0 5.64 5.64L1 10m22 4l-4.64 4.36A9 9 0 0 1 3.51 15"></path></svg>
                                    Thu hồi
                                </div>
                            </div>
                        </div>
                    `;
                }

                if (existingEl) {
                    if (isRecalled && !existingEl.classList.contains('recalled')) {
                        existingEl.classList.add('recalled');
                        const bubble = existingEl.querySelector('.chat-msg-bubble');
                        if (bubble) bubble.innerHTML = contentHtml;
                        const opts = existingEl.querySelector('.msg-options-wrapper');
                        if(opts) opts.remove();
                    }
                } else {
                    const isMe = m.is_me;
                    const senderAvatar = getChatAvatarUrl(m.SenderAvatar || chatState.currentPartnerAvatar || CONFIG.DEFAULT_AVATAR);
                    const avatarHtml = !isMe
                        ? `<img class="msg-avatar" src="${chatEscapeHtml(senderAvatar)}" alt="${chatEscapeHtml(m.SenderName || 'Shop')}" onerror="this.src='${CONFIG.DEFAULT_AVATAR}'">`
                        : '';
                    const msgDiv = document.createElement('div');
                    msgDiv.id = msgId;
                    msgDiv.className = `msg-container ${isMe ? 'me' : 'them'} ${isRecalled ? 'recalled' : ''}`;
                    
                    msgDiv.innerHTML = `
                        <div class="msg-bubble-row">
                            ${avatarHtml}
                            <div class="chat-msg-bubble ${isProductVisual ? 'product-bubble' : ''}">
                                ${contentHtml}
                            </div>
                            ${optionsHtml}
                        </div>
                        <div class="msg-meta">
                            <span class="msg-time-detail">${formatTime(m.CreatedAt)}</span>
                            ${m.is_me && !isRecalled ? '<span class="msg-delivery">Đã gửi</span>' : ''}
                        </div>
                    `;
                    area.appendChild(msgDiv);
                }
            });

            renderTypingIndicator(meta.typing_users || []);
            if (isAtBottom) scrollToBottom();
        })
        .catch(() => {});
};

window.sendMsg = (options = {}) => {
    const input = document.getElementById('chat-input');
    const isStructuredMessage = !!(options && options.msgType);
    const msgType = isStructuredMessage ? String(options.msgType || 'text') : 'text';
    const txt = isStructuredMessage ? String(options.content || '').trim() : String(input?.value || '').trim();
    const files = isStructuredMessage ? [] : chatState.selectedFiles;
    const productPayload = options.productPayload || parseProductPayload(txt, msgType === 'product_link');

    if (!txt && files.length === 0) return;
    if (!chatState.currentPartnerId) return;

    const area = document.getElementById('chat-messages');
    const emptyState = area ? area.querySelector('.chat-empty-state') : null;
    if (emptyState) emptyState.remove();
    const mockAtt = files.map(f => ({ type: 'image', name: f.name, url: URL.createObjectURL(f) })); 
    
    const tempId = `temp-${Date.now()}`;
    const tempDiv = document.createElement('div');
    tempDiv.id = tempId;
    tempDiv.className = "msg-container me pending";
    const previewHtml = msgType === 'product_link' && productPayload
        ? renderProductMessage(productPayload)
        : renderTextContent(txt);
    tempDiv.innerHTML = `
        <div class="msg-bubble-row">
            <div class="chat-msg-bubble ${msgType === 'product_link' ? 'product-bubble' : ''}">
                <div class="chat-send-state">
                    <span class="sending-spinner"></span> Đang gửi...
                </div>
                ${renderAttachments(mockAtt)}
                ${previewHtml}
            </div>
        </div>
        <div class="msg-meta"><span class="msg-time-detail">Vừa xong</span><span class="msg-delivery sending">Đang gửi</span></div>
    `;
    area.appendChild(tempDiv);
    scrollToBottom();

    if (!isStructuredMessage) {
        input.value = '';
        chatState.selectedFiles = [];
        updateAttachmentsPreview();
    }

    const fd = new FormData();
    fd.append('receiver_id', chatState.currentPartnerId);
    fd.append('content', txt);
    fd.append('msg_type', msgType);
    fd.append('_csrf', getChatCsrfToken());
    files.forEach(f => fd.append('files[]', f));

    fetch(`${CONFIG.BASE_URL}/send_message.php`, { method: 'POST', body: fd })
        .then(res => res.json())
        .then(data => {
            if (!data || !data.success) {
                throw new Error(data && data.error ? data.error : 'Khong gui duoc tin nhan');
            }
            if (Number(data.conversation_id || 0) > 0) {
                chatState.currentConversationId = Number(data.conversation_id);
            }
            const el = document.getElementById(tempId);
            if(el) el.remove();
            chatState.lastMsgCount = Math.max(0, chatState.lastMsgCount - 1);
            window.requestAnimationFrame(() => loadMessages());
        })
        .catch(() => {
            const el = document.getElementById(tempId);
            if(el) el.innerHTML = `<div class="chat-msg-bubble" style="background:#fee2e2; color:#b91c1c;">Lỗi gửi tin.</div>`;
            showToast('Lỗi gửi tin nhắn', 'error');
        });
};

window.sendQuickReply = (message) => {
    const input = document.getElementById('chat-input');
    if (input) input.value = message;
    window.sendMsg();
};

const startChatPolling = () => {
    stopChatPolling();
    chatState.chatInterval = setInterval(loadMessages, 1000); 
};
const stopChatPolling = () => {
    if (chatState.chatInterval) clearInterval(chatState.chatInterval);
    chatState.chatInterval = null;
};

const startInboxPolling = () => {
    stopInboxPolling();
    chatState.inboxInterval = setInterval(loadConversations, 1000); 
};
const stopInboxPolling = () => {
    if (chatState.inboxInterval) clearInterval(chatState.inboxInterval);
    chatState.inboxInterval = null;
};

const scrollToBottom = () => {
    const area = document.getElementById('chat-messages');
    if (area) area.scrollTo({ top: area.scrollHeight, behavior: 'smooth' });
};

const startBackgroundInboxPolling = () => {
    if (chatState.backgroundInboxInterval) return;
    chatState.backgroundInboxInterval = setInterval(() => {
        if (!chatState.isChatOpen) loadConversations();
    }, 15000);
};

document.addEventListener('click', (event) => {
    const trigger = event.target.closest('[data-open-chat-inbox], [data-open-shop-chat]');
    if (!trigger) return;
    event.preventDefault();
    window.openGlobalChatInbox();
});

const initChatWidgetEntryPoints = () => {
    loadConversations();
    startBackgroundInboxPolling();

    const input = document.getElementById('chat-input');
    if (input && input.dataset.typingBound !== '1') {
        input.dataset.typingBound = '1';
        input.addEventListener('input', notifyTyping);
    }

    const params = new URLSearchParams(window.location.search);
    if (params.get('open_chat') === '1' || window.location.hash === '#messages') {
        setTimeout(() => window.openGlobalChatInbox(), 120);
    }
};

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initChatWidgetEntryPoints);
} else {
    initChatWidgetEntryPoints();
}
