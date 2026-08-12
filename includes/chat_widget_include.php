<?php
require_once __DIR__ . '/security/csrf.php';

$chatWidgetRole = $role ?? ($_SESSION['role'] ?? 'guest');
$isShopChatWidget = in_array($chatWidgetRole, ['Shop', 'Admin'], true);
$chatWidgetTitle = $isShopChatWidget ? 'Tin nhắn khách hàng' : 'Hỗ Trợ Khách Hàng';
$chatWidgetSubtitle = $isShopChatWidget ? 'Hộp thư Seller Center' : 'Tư vấn mua sắm KoiCareS';
$chatWidgetCsrf = kcs_csrf_token('chat');
?>
<!-- D:\Xampp\htdocs\HeThongChamSocCaKoi\includes\chat_widget_include.php -->
<style>
    @import url('https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap');
    
    /* --- CSS SCOPING --- */
    #chat-widget-container {
        font-family: 'Inter', sans-serif; 
        position: fixed; 
        bottom: 24px; 
        right: 24px; 
        z-index: 99999; 
        display: flex;
        flex-direction: column;
        align-items: flex-end; 
        
        /* Variables */
        --chat-primary: #0891b2;
        --chat-primary-grad: linear-gradient(135deg, #0f9eb6, #047b95);
        --chat-bg: #f6f8fb;
        --chat-white: #ffffff;
        --chat-text: #1e293b;
        --chat-gray: #64748b;
        --chat-border: #e2e8f0;
        --chat-shadow: 0 18px 45px rgba(15, 23, 42, 0.18);
        --chat-accent: #f97316;
    }

    #chat-widget-container * {
        box-sizing: border-box;
    }
    
    /* Toggle Button */
    #chat-widget-container .chat-toggle {
        width: 60px; height: 60px; 
        background: var(--chat-primary-grad);
        border-radius: 50%;
        display: flex; align-items: center; justify-content: center; 
        color: white; cursor: pointer; 
        box-shadow: 0 4px 14px rgba(6, 182, 212, 0.4);
        transition: transform 0.2s;
    }
    #chat-widget-container .chat-toggle:hover { transform: scale(1.05); }
    #chat-widget-container .chat-window.open ~ .chat-toggle { display: none; }
    #chat-widget-container .chat-toggle-label {
        display: none;
        font-size: 13px;
        font-weight: 800;
        line-height: 1.15;
        white-space: nowrap;
    }
    #chat-widget-container.is-shop-chat .chat-toggle {
        width: auto;
        min-width: 194px;
        height: 56px;
        border-radius: 999px;
        padding: 0 18px;
        gap: 10px;
        justify-content: flex-start;
        background: linear-gradient(135deg, #096a73, #0891b2);
        box-shadow: 0 12px 26px rgba(8, 145, 178, 0.28);
    }
    #chat-widget-container.is-shop-chat .chat-toggle:hover { transform: translateY(-2px); }
    #chat-widget-container.is-shop-chat .chat-toggle-label { display: inline-flex; }
    #chat-widget-container.is-shop-chat .unread-badge-global {
        top: -6px;
        right: -4px;
    }
    
    #chat-widget-container .unread-badge-global {
        position: absolute; top: 0; right: 0; 
        background: #ef4444; color: white;
        font-size: 11px; font-weight: 700;
        padding: 3px 6px; border-radius: 99px; 
        border: 2px solid white; display: none;
    }

    /* Window */
    #chat-widget-container .chat-window {
        display: none; 
        width: 392px;
        height: 620px;
        max-height: 85vh; 
        background: var(--chat-white);
        border-radius: 18px;
        box-shadow: var(--chat-shadow);
        flex-direction: column; 
        overflow: hidden; 
        border: 1px solid rgba(148, 163, 184, 0.28);
        margin-bottom: 16px;
        animation: chatSlideUp 0.3s cubic-bezier(0.16, 1, 0.3, 1);
        position: relative; /* Để modal absolute theo window */
    }
    @keyframes chatSlideUp { from { opacity: 0; transform: translateY(20px); } to { opacity: 1; transform: translateY(0); } }
    #chat-widget-container .chat-window.open { display: flex; }

    /* Header */
    #chat-widget-container .chat-header {
        background: var(--chat-primary-grad); 
        color: white; padding: 14px 14px;
        display: flex; justify-content: space-between; align-items: center; 
        flex-shrink: 0;
    }
    #chat-widget-container .chat-header-info { display: flex; align-items: center; gap: 10px; min-width: 0; }
    #chat-widget-container .chat-header-avatar {
        width: 36px; height: 36px; border-radius: 12px;
        display: flex; align-items: center; justify-content: center;
        background: rgba(255,255,255,0.18);
        border: 1px solid rgba(255,255,255,0.28);
        flex-shrink: 0;
        position: relative;
        overflow: hidden;
    }
    #chat-widget-container .chat-header-avatar img {
        width: 100%;
        height: 100%;
        object-fit: cover;
        display: block;
    }
    #chat-widget-container .chat-status-dot {
        position: absolute;
        right: -1px;
        bottom: -1px;
        width: 11px;
        height: 11px;
        border-radius: 999px;
        background: #22c55e;
        border: 2px solid #0f9eb6;
    }
    #chat-widget-container .chat-status-dot.offline {
        background: #94a3b8;
    }
    #chat-widget-container .chat-header-copy { min-width: 0; display: flex; flex-direction: column; gap: 2px; }
    #chat-widget-container #chat-title {
        font-size: 14px; font-weight: 800; line-height: 1.2;
        overflow: hidden; text-overflow: ellipsis; white-space: nowrap;
        color: #fff;
        text-decoration: none;
        cursor: default;
        display: block;
        width: max-content;
        max-width: 240px;
        border-radius: 6px;
    }
    #chat-widget-container #chat-title.is-link { cursor: pointer; }
    #chat-widget-container #chat-title.is-link:hover { text-decoration: underline; text-underline-offset: 3px; }
    #chat-widget-container .chat-header-subtitle {
        font-size: 11px; font-weight: 600; line-height: 1.2;
        color: rgba(255,255,255,0.78);
    }
    #chat-widget-container .chat-close {
        width: 34px; height: 34px; cursor: pointer; opacity: 0.86; padding: 0;
        border-radius: 10px; display: flex; align-items: center; justify-content: center;
        transition: background 0.2s, opacity 0.2s;
        flex-shrink: 0;
    }
    #chat-widget-container .chat-close:hover { opacity: 1; background: rgba(255,255,255,0.14); }

    /* Inbox */
    #chat-widget-container .chat-inbox { flex: 1; overflow-y: auto; display: none; background: white; }
    #chat-widget-container .chat-inbox.active { display: block; }
    
    #chat-widget-container .conv-item { padding: 14px 16px; display: flex; gap: 12px; border-bottom: 1px solid #f8fafc; cursor: pointer; transition: bg 0.2s; }
    #chat-widget-container .conv-item:hover { background: #f1f5f9; }
    #chat-widget-container .conv-item.is-unread { background: #ecfeff; }
    #chat-widget-container .conv-avatar { width: 44px; height: 44px; border-radius: 50%; object-fit: cover; border: 1px solid #e2e8f0; }
    #chat-widget-container .conv-info { flex: 1; overflow: hidden; display: flex; flex-direction: column; justify-content: center; }
    #chat-widget-container .conv-name { font-weight: 600; font-size: 14px; margin: 0; color: var(--chat-text); }
    #chat-widget-container .conv-name-row { display: flex; align-items: center; gap: 7px; min-width: 0; }
    #chat-widget-container .conv-name-row .conv-name { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    #chat-widget-container .conv-role-pill {
        flex-shrink: 0;
        padding: 2px 7px;
        border-radius: 999px;
        background: #eff6ff;
        color: #2563eb;
        font-size: 10px;
        font-weight: 800;
    }
    #chat-widget-container .conv-message { font-size: 13px; color: var(--chat-gray); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    #chat-widget-container .conv-status-line { display: flex; align-items: center; gap: 5px; min-width: 0; }
    #chat-widget-container .conv-status-mini { width: 7px; height: 7px; border-radius: 999px; background: #94a3b8; flex-shrink: 0; }
    #chat-widget-container .conv-status-mini.online { background: #22c55e; }
    #chat-widget-container .conv-time { font-size: 11px; color: #94a3b8; }
    #chat-widget-container .chat-inbox-empty {
        min-height: 100%;
        padding: 42px 28px;
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        gap: 8px;
        text-align: center;
        color: #64748b;
        font-size: 13px;
        line-height: 1.5;
    }
    #chat-widget-container .chat-inbox-empty-icon {
        width: 46px;
        height: 46px;
        display: flex;
        align-items: center;
        justify-content: center;
        border-radius: 16px;
        background: #ecfeff;
        color: #0891b2;
        border: 1px solid #bae6fd;
        margin-bottom: 4px;
    }
    #chat-widget-container .chat-inbox-empty strong {
        color: #0f172a;
        font-size: 15px;
    }

    /* Detail View */
    #chat-widget-container .chat-detail { 
        flex: 1; display: none; flex-direction: column; overflow: hidden; background: var(--chat-bg);
    }
    #chat-widget-container .back-bar { 
        padding: 10px 16px; background: white; border-bottom: 1px solid var(--chat-border); 
        font-size: 13px; font-weight: 500; color: var(--chat-gray); cursor: pointer; 
        display: flex; align-items: center; gap: 6px; flex-shrink: 0;
    }
    #chat-widget-container .back-bar:hover { color: var(--chat-primary); }

    #chat-widget-container .chat-product-context {
        display: none;
        gap: 12px;
        align-items: center;
        padding: 12px 14px;
        background: #ffffff;
        border-bottom: 1px solid rgba(226, 232, 240, 0.9);
        box-shadow: 0 10px 24px rgba(15, 23, 42, 0.05);
        flex-shrink: 0;
    }
    #chat-widget-container .chat-product-context.show { display: flex; }
    #chat-widget-container .chat-product-context img {
        width: 48px;
        height: 48px;
        border-radius: 12px;
        object-fit: cover;
        border: 1px solid #e2e8f0;
        background: #fff;
    }
    #chat-widget-container .chat-product-info {
        min-width: 0;
        flex: 1;
    }
    #chat-widget-container .chat-product-eyebrow {
        font-size: 10px;
        font-weight: 800;
        letter-spacing: 0;
        text-transform: uppercase;
        color: #64748b;
        margin-bottom: 2px;
    }
    #chat-widget-container .chat-product-name {
        font-size: 13px;
        font-weight: 800;
        color: #0f172a;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }
    #chat-widget-container .chat-product-price {
        margin-top: 2px;
        font-size: 12px;
        color: #c2410c;
        font-weight: 800;
    }
    #chat-widget-container .chat-product-send {
        border: 0;
        border-radius: 999px;
        padding: 9px 12px;
        background: var(--chat-accent);
        color: #fff;
        font-size: 12px;
        font-weight: 800;
        cursor: pointer;
        white-space: nowrap;
        box-shadow: 0 8px 18px rgba(249, 115, 22, 0.22);
        transition: transform 0.2s, box-shadow 0.2s;
    }
    #chat-widget-container .chat-product-send:hover { transform: translateY(-1px); box-shadow: 0 10px 22px rgba(249, 115, 22, 0.28); }
    #chat-widget-container .chat-empty-state {
        margin: auto;
        max-width: 260px;
        text-align: center;
        color: #64748b;
        font-size: 13px;
        line-height: 1.5;
        padding: 28px 12px;
    }
    #chat-widget-container .chat-empty-state strong {
        display: block;
        color: #0f172a;
        font-size: 15px;
        margin-bottom: 5px;
    }

    /* Messages Area */
    #chat-widget-container .chat-messages { 
        flex: 1; 
        overflow-y: auto; 
        overflow-x: hidden; 
        padding: 16px; 
        display: flex; 
        flex-direction: column; 
        gap: 12px; 
    }
    
    #chat-widget-container .msg-container { display: flex; flex-direction: column; width: 100%; max-width: 100%; }
    #chat-widget-container .msg-container.me { align-items: flex-end; }
    #chat-widget-container .msg-container.them { align-items: flex-start; }
    
    /* Message Bubble Row (Bubble + 3 Dot) */
    #chat-widget-container .msg-bubble-row {
        display: flex;
        align-items: flex-end;
        gap: 7px;
        max-width: 100%;
        min-width: 0;
    }
    #chat-widget-container .msg-avatar {
        width: 30px;
        height: 30px;
        border-radius: 10px;
        object-fit: cover;
        border: 1px solid #dbe4ee;
        background: #fff;
        flex-shrink: 0;
        margin-top: 2px;
    }
    
    /* SỬA LỖI 1: Đổi vị trí 3 chấm sang trái cho 'me' bằng row-reverse */
    #chat-widget-container .msg-container.me .msg-bubble-row { flex-direction: row-reverse; }
    #chat-widget-container .msg-container.them .msg-bubble-row { flex-direction: row; }

    #chat-widget-container .chat-msg-bubble { 
        padding: 10px 13px;
        border-radius: 16px;
        font-size: 14px; 
        line-height: 1.5; 
        max-width: min(84%, 312px);
        position: relative;
        box-shadow: 0 1px 2px rgba(15,23,42,0.05);
        white-space: normal;
        overflow-wrap: anywhere;
        word-break: break-word;
        min-width: 0;
        width: auto;
    }

    #chat-widget-container .chat-text-content {
        white-space: pre-wrap;
        overflow-wrap: anywhere;
        word-break: break-word;
    }
    #chat-widget-container .chat-inline-link {
        color: inherit;
        text-decoration: underline;
        text-decoration-thickness: 1px;
        text-underline-offset: 2px;
        overflow-wrap: anywhere;
        word-break: break-word;
    }
    #chat-widget-container .chat-auto-reply-label {
        display: inline-flex;
        align-items: center;
        gap: 5px;
        width: fit-content;
        margin-bottom: 6px;
        padding: 3px 8px;
        border-radius: 999px;
        background: #fff7ed;
        color: #c2410c;
        border: 1px solid #fed7aa;
        font-size: 11px;
        font-weight: 900;
    }
    #chat-widget-container .chat-auto-reply-label svg {
        width: 12px;
        height: 12px;
    }
    
    #chat-widget-container .msg-container.me .chat-msg-bubble { 
        background: var(--chat-primary-grad); 
        color: white; 
        border-bottom-right-radius: 4px;
        text-align: left;
        align-self: flex-end;
    }
    
    #chat-widget-container .msg-container.them .chat-msg-bubble { 
        background: white; 
        color: var(--chat-text); 
        border: 1px solid #e2e8f0; 
        border-bottom-left-radius: 4px;
        align-self: flex-start;
    }

    #chat-widget-container .chat-msg-bubble.product-bubble {
        padding: 9px;
        width: 330px;
        max-width: min(92%, 330px);
        background: #f8fafc;
        color: #0f172a;
        border: 1px solid #cbd5e1;
        box-shadow: 0 10px 22px rgba(15, 23, 42, 0.08);
    }
    #chat-widget-container .msg-container.me .chat-msg-bubble.product-bubble {
        background: #f8fafc;
        color: #0f172a;
        border: 1px solid #cbd5e1;
    }
    #chat-widget-container .chat-product-message {
        display: flex;
        flex-direction: column;
        gap: 7px;
        min-width: 0;
    }
    #chat-widget-container .chat-product-caption {
        color: #334155;
        font-size: 12px;
        font-weight: 800;
        padding: 2px 2px 0;
    }
    #chat-widget-container .chat-product-card-msg {
        display: grid;
        grid-template-columns: 62px minmax(126px, 1fr) 54px;
        align-items: center;
        gap: 10px;
        min-width: 0;
        width: 100%;
        padding: 9px;
        border-radius: 12px;
        border: 1px solid #d6e3ee;
        background: #ffffff;
        color: #0f172a;
        text-decoration: none;
        transition: border-color 0.2s, transform 0.2s, box-shadow 0.2s;
    }
    #chat-widget-container .chat-product-card-msg:hover {
        border-color: #67e8f9;
        transform: translateY(-1px);
        box-shadow: 0 8px 18px rgba(8, 145, 178, 0.12);
    }
    #chat-widget-container .chat-product-card-msg img {
        width: 62px;
        height: 62px;
        border-radius: 11px;
        object-fit: cover;
        background: #fff;
        border: 1px solid #e2e8f0;
    }
    #chat-widget-container .chat-product-card-body {
        min-width: 0;
        display: flex;
        flex-direction: column;
        gap: 5px;
    }
    #chat-widget-container .chat-product-card-title {
        font-size: 13px;
        font-weight: 800;
        line-height: 1.25;
        color: #0f172a;
        display: block;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
        word-break: normal;
        overflow-wrap: normal;
    }
    #chat-widget-container .chat-product-card-meta {
        display: flex;
        align-items: center;
        gap: 6px;
        min-height: 16px;
        color: #c2410c;
        font-size: 12px;
        font-weight: 800;
    }
    #chat-widget-container .chat-product-card-meta span + span {
        color: #64748b;
        font-weight: 700;
    }
    #chat-widget-container .chat-product-card-submeta {
        display: flex;
        align-items: center;
        gap: 6px;
        min-width: 0;
        color: #64748b;
        font-size: 11px;
        font-weight: 700;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }
    #chat-widget-container .chat-stock-pill {
        display: inline-flex;
        align-items: center;
        min-height: 18px;
        padding: 2px 6px;
        border-radius: 999px;
        background: #dcfce7;
        color: #166534;
        font-size: 10px;
        font-weight: 900;
        flex-shrink: 0;
    }
    #chat-widget-container .chat-stock-pill.is-out {
        background: #fee2e2;
        color: #991b1b;
    }
    #chat-widget-container .chat-product-card-action {
        align-self: stretch;
        display: flex;
        align-items: center;
        justify-content: center;
        min-width: 52px;
        padding: 0 8px;
        border-radius: 10px;
        background: #e8f7f9;
        color: #075f73;
        font-size: 12px;
        font-weight: 900;
    }

    /* --- 3 DOTS OPTIONS MENU --- */
    #chat-widget-container .msg-options-wrapper {
        position: relative;
        width: 28px;
        height: 28px;
        flex: 0 0 28px;
        display: flex;
        align-items: center;
        justify-content: center;
        align-self: center;
    }

    #chat-widget-container .msg-options-btn {
        width: 28px; height: 28px;
        border: 0;
        border-radius: 50%;
        display: flex; align-items: center; justify-content: center;
        background: transparent;
        color: #94a3b8;
        cursor: pointer;
        transition: background 0.2s;
        opacity: .52;
        touch-action: manipulation;
    }
    
    #chat-widget-container .msg-container:hover .msg-options-btn,
    #chat-widget-container .msg-options-btn:hover,
    #chat-widget-container .msg-options-wrapper:focus-within .msg-options-btn,
    #chat-widget-container .msg-options-wrapper.menu-open .msg-options-btn {
        opacity: 1;
    }
    
    #chat-widget-container .msg-options-btn:hover {
        background: #e2e8f0;
        color: #64748b;
    }

    /* Dropdown Menu */
    #chat-widget-container .msg-options-menu {
        position: absolute;
        top: 100%;
        right: auto; 
        left: 0; /* Menu bung ra từ bên trái nút */
        
        background: white;
        border: 1px solid #e2e8f0;
        box-shadow: 0 4px 12px rgba(0,0,0,0.1);
        border-radius: 8px;
        padding: 4px;
        min-width: 110px;
        z-index: 10;
        display: none;
        flex-direction: column;
        animation: fadeIn 0.1s ease-out;
    }
    
    #chat-widget-container .msg-options-menu.show { display: flex; }
    
    #chat-widget-container .msg-option-item {
        padding: 6px 12px;
        font-size: 13px;
        color: #334155;
        cursor: pointer;
        display: flex; align-items: center; gap: 6px;
        border-radius: 4px;
        transition: background 0.1s;
    }
    #chat-widget-container .msg-option-item:hover { background: #f1f5f9; }
    #chat-widget-container .msg-option-item.recall { color: #ef4444; }
    #chat-widget-container .msg-option-item.recall:hover { background: #fef2f2; }

    /* Metadata */
    #chat-widget-container .msg-meta {
        display: flex;
        align-items: center;
        gap: 6px;
        margin-top: 2px;
        justify-content: flex-end; 
        padding-right: 4px;
        flex-wrap: nowrap;
        white-space: nowrap;
        min-width: max-content;
    }
    #chat-widget-container .them .msg-meta {
        justify-content: flex-start; 
        padding-left: 4px;
    }

    #chat-widget-container .msg-time-detail { font-size: 10px; color: #94a3b8; white-space: nowrap; }
    #chat-widget-container .msg-delivery {
        font-size: 10px;
        color: #94a3b8;
        font-weight: 700;
        white-space: nowrap;
        flex: 0 0 auto;
    }
    #chat-widget-container .msg-delivery.sending { color: #64748b; }
    #chat-widget-container .chat-typing-indicator {
        align-self: flex-start;
        display: inline-flex;
        align-items: center;
        gap: 7px;
        margin: 2px 0 4px 36px;
        padding: 8px 10px;
        border-radius: 999px;
        background: #fff;
        color: #64748b;
        border: 1px solid #e2e8f0;
        font-size: 12px;
        font-weight: 700;
        box-shadow: 0 6px 16px rgba(15,23,42,0.06);
    }
    #chat-widget-container .chat-typing-dots {
        display: inline-flex;
        gap: 3px;
    }
    #chat-widget-container .chat-typing-dots span {
        width: 5px;
        height: 5px;
        border-radius: 999px;
        background: #0891b2;
        animation: chatTypingPulse 1s infinite ease-in-out;
    }
    #chat-widget-container .chat-typing-dots span:nth-child(2) { animation-delay: .15s; }
    #chat-widget-container .chat-typing-dots span:nth-child(3) { animation-delay: .3s; }
    @keyframes chatTypingPulse {
        0%, 80%, 100% { opacity: .35; transform: translateY(0); }
        40% { opacity: 1; transform: translateY(-2px); }
    }
    
    /* Media Styles */
    #chat-widget-container .file-attachment-container {
        display: flex; flex-direction: column; gap: 6px; margin-bottom: 6px; width: 100%; 
    }
    #chat-widget-container .msg-image-item img {
        display: block; max-width: 100%; height: auto; border-radius: 12px; border: 1px solid rgba(0,0,0,0.1); cursor: pointer;
    }
    #chat-widget-container .msg-video-item video, 
    #chat-widget-container .msg-audio-item audio {
        width: 100%; max-width: 300px; outline: none; border-radius: 8px;
    }
    #chat-widget-container .msg-file-item {
        display: flex; align-items: center; gap: 10px;
        background: rgba(255,255,255,0.9); padding: 8px 12px; border-radius: 10px;
        border: 1px solid #e2e8f0; text-decoration: none; color: #334155;
        max-width: 100%; cursor: pointer; transition: background 0.2s;
    }
    #chat-widget-container .msg-file-item:hover { background: #f8fafc; }
    #chat-widget-container .msg-container.me .msg-file-item {
        background: rgba(255,255,255,0.2); border: 1px solid rgba(255,255,255,0.3); color: white;
    }

    /* Spinner */
    @keyframes spin { 0% { transform: rotate(0deg); } 100% { transform: rotate(360deg); } }
    #chat-widget-container .sending-spinner {
        display: inline-block; width: 12px; height: 12px; border: 2px solid rgba(255,255,255,0.3);
        border-radius: 50%; border-top-color: white; animation: spin 1s linear infinite; margin-right: 6px;
    }
    #chat-widget-container .chat-send-state {
        display: inline-flex;
        align-items: center;
        margin-bottom: 4px;
        font-size: 12px;
        opacity: .9;
        white-space: nowrap;
    }
    #chat-widget-container .msg-container.pending { opacity: 0.75; }
    #chat-widget-container .msg-container.pending .chat-msg-bubble { min-width: 96px; }

    /* Input */
    #chat-widget-container .chat-input-wrapper { flex-shrink: 0; background: white; padding: 12px 12px 14px; border-top: 1px solid var(--chat-border); display: flex; flex-direction: column; gap: 8px; }
    #chat-widget-container #attachments-preview { display: none; gap: 8px; padding-bottom: 4px; flex-wrap: wrap; max-height: 80px; overflow-y: auto; }
    #chat-widget-container .attachment-tag { background: #f1f5f9; font-size: 12px; padding: 4px 10px; border-radius: 12px; display: flex; align-items: center; gap: 6px; border: 1px solid #e2e8f0; }
    #chat-widget-container .remove-attachment { cursor: pointer; color: #ef4444; font-weight: bold; }
    #chat-widget-container .chat-quick-replies {
        display: flex;
        gap: 8px;
        overflow-x: auto;
        padding-bottom: 2px;
        scrollbar-width: none;
    }
    #chat-widget-container .chat-quick-replies::-webkit-scrollbar { display: none; }
    #chat-widget-container .chat-quick-replies button {
        border: 1px solid #dbeafe;
        background: #f8fbff;
        color: #075985;
        min-height: 36px;
        padding: 0 12px;
        border-radius: 999px;
        font-size: 12px;
        font-weight: 800;
        white-space: nowrap;
        cursor: pointer;
        transition: border-color 0.2s, background 0.2s, color 0.2s;
    }
    #chat-widget-container .chat-quick-replies button:hover {
        border-color: #67e8f9;
        background: #ecfeff;
        color: #0e7490;
    }
    #chat-widget-container .input-row { display: flex; align-items: center; gap: 8px; background: #f8fafc; border: 1px solid #dbe4ee; border-radius: 999px; padding: 5px 7px; transition: border-color 0.2s, box-shadow 0.2s, background 0.2s; }
    #chat-widget-container .input-row:focus-within { border-color: #67e8f9; background: white; box-shadow: 0 0 0 4px rgba(103, 232, 249, 0.16); }
    #chat-widget-container .chat-input { flex: 1; border: none; background: transparent; padding: 9px 4px; outline: none; font-size: 14px; color: var(--chat-text); min-width: 10px; }
    #chat-widget-container .btn-icon { background: none; border: none; cursor: pointer; width: 36px; height: 36px; padding: 0; border-radius: 50%; color: var(--chat-gray); display: flex; align-items: center; justify-content: center; flex-shrink: 0; }
    #chat-widget-container .btn-icon:hover { color: var(--chat-primary); background: #e2e8f0; }
    #chat-widget-container .btn-send { color: #ffffff; background: var(--chat-primary-grad); box-shadow: 0 8px 18px rgba(8, 145, 178, 0.18); }
    #chat-widget-container .btn-send:hover { color: #ffffff; background: var(--chat-primary-grad); transform: translateY(-1px); }

    /* --- TOAST NOTIFICATION CSS --- */
    #chat-toast-container {
        position: fixed; top: 24px; left: 50%; transform: translateX(-50%);
        z-index: 100000; display: flex; flex-direction: column; align-items: center; gap: 10px;
        pointer-events: none;
    }
    
    .chat-toast {
        background: white; color: #334155; padding: 10px 16px; border-radius: 8px;
        box-shadow: 0 4px 15px rgba(0,0,0,0.15); font-size: 13px; font-weight: 500;
        display: flex; align-items: center; gap: 8px; opacity: 0; transform: translateY(-20px);
        transition: all 0.3s cubic-bezier(0.16, 1, 0.3, 1); pointer-events: auto;
        min-width: 200px; border: 1px solid #e2e8f0;
    }
    
    .chat-toast.show { opacity: 1; transform: translateY(0); }
    .chat-toast.success { border-left: 4px solid #10b981; }
    .chat-toast.success svg { color: #10b981; }
    .chat-toast.error { border-left: 4px solid #ef4444; }
    .chat-toast.error svg { color: #ef4444; }
    .chat-toast.info { border-left: 4px solid #0891b2; }
    .chat-toast.info svg { color: #0891b2; }

    /* --- SỬA LỖI 3: CONFIRMATION MODAL CSS --- */
    #chat-widget-container .chat-modal-overlay {
        position: absolute; top: 0; left: 0; width: 100%; height: 100%;
        background: rgba(0,0,0,0.4); z-index: 50;
        display: none; align-items: center; justify-content: center;
        backdrop-filter: blur(1px);
    }
    #chat-widget-container .chat-modal-overlay.show { display: flex; animation: fadeIn 0.2s; }

    #chat-widget-container .chat-modal-box {
        background: white; width: 85%; max-width: 300px;
        border-radius: 12px; padding: 20px;
        box-shadow: 0 10px 25px rgba(0,0,0,0.2);
        text-align: center;
        animation: scaleIn 0.2s;
    }
    @keyframes scaleIn { from { transform: scale(0.9); opacity: 0; } to { transform: scale(1); opacity: 1; } }

    #chat-widget-container .chat-modal-title { font-weight: 700; font-size: 16px; color: #1e293b; margin-bottom: 8px; }
    #chat-widget-container .chat-modal-desc { font-size: 13px; color: #64748b; margin-bottom: 20px; line-height: 1.5; }
    
    #chat-widget-container .chat-modal-actions { display: flex; gap: 10px; justify-content: center; }
    #chat-widget-container .chat-btn {
        flex: 1; padding: 8px 12px; border-radius: 6px; font-size: 13px; font-weight: 600; cursor: pointer; border: none; transition: 0.2s;
    }
    #chat-widget-container .chat-btn.cancel { background: #f1f5f9; color: #475569; }
    #chat-widget-container .chat-btn.cancel:hover { background: #e2e8f0; }
    #chat-widget-container .chat-btn.danger { background: #ef4444; color: white; }
    #chat-widget-container .chat-btn.danger:hover { background: #dc2626; }

    @media (max-width: 480px) {
        #chat-widget-container .chat-window { width: 100vw; height: 100dvh; max-height: 100dvh; border-radius: 0; margin: 0; right: 0; bottom: 0; position: fixed; }
        #chat-widget-container { right: 0; bottom: 0; width: 100%; pointer-events: none; }
        #chat-widget-container .chat-window, #chat-widget-container .chat-toggle { pointer-events: auto; }
        #chat-widget-container .chat-toggle { margin: 0 0 20px 20px; }
        #chat-widget-container.is-shop-chat .chat-toggle {
            min-width: 0;
            max-width: calc(100vw - 32px);
            margin: 0 16px 18px 0;
            padding: 0 16px;
        }
        #chat-widget-container.is-shop-chat .chat-toggle-label {
            max-width: 168px;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        #chat-widget-container .chat-product-context { padding: 10px; gap: 9px; }
        #chat-widget-container .chat-product-send { padding: 9px 10px; font-size: 11px; }
        #chat-widget-container .chat-msg-bubble { max-width: 88%; }
        #chat-widget-container .msg-avatar { width: 28px; height: 28px; border-radius: 9px; }
        #chat-widget-container .chat-msg-bubble.product-bubble { max-width: 94%; }
        #chat-widget-container .chat-product-card-msg { grid-template-columns: 54px minmax(116px, 1fr) 52px; gap: 8px; }
        #chat-widget-container .chat-product-card-action { min-height: 42px; }
        #chat-widget-container .chat-product-card-msg img { width: 54px; height: 54px; }
        #chat-widget-container .chat-quick-replies { padding-left: 2px; }
    }
</style>

<div id="chat-widget-container"
     class="<?= $isShopChatWidget ? 'is-shop-chat' : 'is-customer-chat' ?>"
     data-chat-role="<?= htmlspecialchars($chatWidgetRole) ?>"
     data-chat-csrf="<?= htmlspecialchars($chatWidgetCsrf) ?>">
    <!-- Chat Window -->
    <div class="chat-window" id="chat-window">
        <!-- Header -->
        <div class="chat-header">
            <div class="chat-header-info">
                <div class="chat-header-avatar" aria-hidden="true">
                    <img id="chat-header-avatar-img" src="/HeThongChamSocCaKoi/assets/images/logo_koi6.png" alt="">
                    <span class="chat-status-dot"></span>
                </div>
                <div class="chat-header-copy">
                    <a id="chat-title" href="#" aria-label="Mở gian hàng"><?= htmlspecialchars($chatWidgetTitle) ?></a>
                    <span class="chat-header-subtitle" id="chat-subtitle"><?= htmlspecialchars($chatWidgetSubtitle) ?></span>
                </div>
            </div>
            <div class="chat-close" onclick="toggleGlobalChat()" title="Đóng">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg>
            </div>
        </div>

        <!-- Inbox -->
        <div class="chat-inbox active" id="chat-inbox">
            <div style="padding: 40px; text-align: center; color: #94a3b8; font-size: 13px;">Đang tải danh sách...</div>
        </div>

        <!-- Detail -->
        <div class="chat-detail" id="chat-detail">
            <div class="back-bar" onclick="navigateGlobalBackToInbox()">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="19" y1="12" x2="5" y2="12"></line><polyline points="12 19 5 12 12 5"></polyline></svg>
                <span>Quay lại</span>
            </div>

            <div class="chat-product-context" id="chat-product-context">
                <img id="chat-product-image" src="/HeThongChamSocCaKoi/assets/images/default_product.png" alt="Sản phẩm">
                <div class="chat-product-info">
                    <div class="chat-product-eyebrow">Đang xem sản phẩm</div>
                    <div class="chat-product-name" id="chat-product-name">Sản phẩm</div>
                    <div class="chat-product-price" id="chat-product-price"></div>
                </div>
                <button type="button" class="chat-product-send" onclick="sendProductContextMessage()">Gửi sản phẩm này</button>
            </div>
            
            <div class="chat-messages" id="chat-messages"></div>
            
            <div class="chat-input-wrapper">
                <div id="attachments-preview"></div>
                <div class="chat-quick-replies" id="chat-quick-replies" aria-label="Câu hỏi nhanh">
                    <?php if ($isShopChatWidget): ?>
                    <button type="button" onclick="sendQuickReply('Shop đã nhận được tin nhắn, mình kiểm tra và phản hồi bạn ngay nhé.')">Đã nhận tin</button>
                    <button type="button" onclick="sendQuickReply('Bạn gửi thêm ảnh hoặc mã đơn để shop kiểm tra chính xác hơn nhé.')">Cần thêm thông tin</button>
                    <button type="button" onclick="sendQuickReply('Sản phẩm hiện còn hàng, shop có thể hỗ trợ tư vấn thêm nếu bạn cần.')">Còn hàng</button>
                    <?php else: ?>
                    <button type="button" onclick="sendQuickReply('Sản phẩm này còn hàng không?')">Còn hàng?</button>
                    <button type="button" onclick="sendQuickReply('Shop tư vấn giúp mình loại phù hợp với hồ cá Koi nhé.')">Tư vấn chọn loại</button>
                    <button type="button" onclick="sendQuickReply('Sản phẩm này giao trong bao lâu?')">Thời gian giao?</button>
                    <?php endif; ?>
                </div>
                <div class="input-row">
                    <button class="btn-icon btn-attach" onclick="document.getElementById('chat-file-upload').click()" title="Gửi ảnh/file">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21.44 11.05l-9.19 9.19a6 6 0 0 1-8.49-8.49l9.19-9.19a4 4 0 0 1 5.66 5.66l-9.2 9.19a2 2 0 0 1-2.83-2.83l8.49-8.48"></path></svg>
                    </button>
                    <input type="file" id="chat-file-upload" multiple style="display:none" onchange="handleFileSelection(event)">
                    
                    <input type="text" id="chat-input" class="chat-input" placeholder="Nhập tin nhắn..." autocomplete="off" onkeypress="if(event.key==='Enter') sendMsg()">
                    
                    <button class="btn-icon btn-send" onclick="sendMsg()" title="Gửi">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="22" y1="2" x2="11" y2="13"></line><polygon points="22 2 15 22 11 13 2 9 22 2"></polygon></svg>
                    </button>
                </div>
            </div>
        </div>

        <!-- NEW: Custom Modal Markup -->
        <div class="chat-modal-overlay" id="chat-confirm-modal">
            <div class="chat-modal-box">
                <div class="chat-modal-title">Thu hồi tin nhắn</div>
                <div class="chat-modal-desc">Bạn có chắc chắn muốn thu hồi tin nhắn này không? Hành động này không thể hoàn tác.</div>
                <div class="chat-modal-actions">
                    <button class="chat-btn cancel" onclick="closeRecallModal()">Hủy</button>
                    <button class="chat-btn danger" onclick="executeRecall()">Thu hồi</button>
                </div>
            </div>
        </div>

    </div>

    <!-- Toggle Button -->
    <div class="chat-toggle" onclick="toggleGlobalChat()">
        <span id="unread-count-global" class="unread-badge-global">0</span>
        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"></path></svg>
        <span class="chat-toggle-label">Tin nhắn khách hàng</span>
    </div>
</div>

<script src="/HeThongChamSocCaKoi/assets/js/chat/chat_widget.js?v=<?= time() ?>"></script>
<script>
    document.addEventListener('DOMContentLoaded', () => {
        if (typeof loadConversations === 'function') loadConversations();
    });
</script>
