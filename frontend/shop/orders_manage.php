<?php
session_start();
require_once '../../includes/db.php';
require_once '../../includes/check_login.php';

if (!in_array($_SESSION['role'] ?? '', ['Shop', 'Admin'], true)) {
    header("Location: /HeThongChamSocCaKoi/index.php");
    exit;
}

$currentTab = isset($_GET['tab']) ? (string)$_GET['tab'] : 'Pending';
$page_title = 'Quản lý đơn hàng';
include '../../includes/header.php';

$orderManageJsVersion = @filemtime(__DIR__ . '/../../assets/js/shop/order_manage.js') ?: time();
?>

<script src="https://unpkg.com/lucide@latest"></script>

<style>
    .seller-orders-page {
        width: min(100% - 32px, 1440px);
        margin: 26px auto 58px;
        color: #102033;
    }

    .seller-orders-hero {
        display: grid;
        grid-template-columns: minmax(0, 1.3fr) minmax(280px, .7fr);
        gap: 18px;
        align-items: stretch;
        margin-bottom: 18px;
    }

    .seller-orders-hero-main,
    .seller-orders-policy {
        border: 1px solid #d8e6ec;
        border-radius: 22px;
        background: #fff;
        box-shadow: 0 18px 50px rgba(10, 34, 52, .08);
        overflow: hidden;
    }

    .seller-orders-hero-main {
        min-height: 238px;
        padding: 28px;
        background:
            linear-gradient(135deg, rgba(6, 78, 89, .92), rgba(10, 53, 79, .9)),
            radial-gradient(circle at 82% 22%, rgba(249, 115, 22, .24), transparent 34%),
            url('/HeThongChamSocCaKoi/assets/images/marketplace/market_hero_tracking_commerce.jpg') center/cover;
        color: #fff;
    }

    .seller-orders-kicker {
        display: inline-flex;
        min-height: 32px;
        align-items: center;
        gap: 8px;
        padding: 0 12px;
        border-radius: 999px;
        background: rgba(255, 255, 255, .12);
        border: 1px solid rgba(255, 255, 255, .26);
        color: #f8fafc;
        font-size: 12px;
        font-weight: 900;
        text-transform: uppercase;
    }

    .seller-orders-hero h1 {
        max-width: 760px;
        margin: 16px 0 10px;
        font-size: clamp(34px, 5vw, 60px);
        line-height: .96;
        font-weight: 950;
        letter-spacing: 0;
    }

    .seller-orders-hero p {
        max-width: 760px;
        margin: 0;
        color: rgba(255, 255, 255, .82);
        line-height: 1.65;
        font-size: 15px;
    }

    .seller-orders-hero-actions {
        display: flex;
        flex-wrap: wrap;
        gap: 10px;
        margin-top: 22px;
    }

    .seller-order-action {
        display: inline-flex;
        min-height: 44px;
        align-items: center;
        justify-content: center;
        gap: 8px;
        border-radius: 999px;
        padding: 0 16px;
        font-weight: 900;
        text-decoration: none;
        transition: transform .18s ease, box-shadow .18s ease, background .18s ease;
    }

    .seller-order-action.primary {
        background: #f97316;
        color: #fff;
        box-shadow: 0 12px 24px rgba(249, 115, 22, .25);
    }

    .seller-order-action.secondary {
        border: 1px solid rgba(255, 255, 255, .34);
        background: rgba(255, 255, 255, .12);
        color: #fff;
    }

    .seller-order-action:hover {
        transform: translateY(-1px);
    }

    .seller-orders-policy {
        display: grid;
        align-content: space-between;
        padding: 22px;
        background:
            radial-gradient(circle at 100% 0%, rgba(249, 115, 22, .12), transparent 32%),
            #ffffff;
    }

    .seller-orders-policy h2 {
        margin: 0 0 10px;
        color: #0d2233;
        font-size: 22px;
        font-weight: 950;
    }

    .seller-orders-policy ul {
        display: grid;
        gap: 10px;
        margin: 0;
        padding: 0;
        list-style: none;
        color: #536b7d;
        line-height: 1.45;
        font-size: 14px;
    }

    .seller-orders-policy li {
        display: flex;
        gap: 9px;
    }

    .seller-orders-policy li i {
        margin-top: 3px;
        color: #087782;
    }

    .seller-order-stats {
        display: grid;
        grid-template-columns: repeat(4, minmax(0, 1fr));
        gap: 14px;
        margin-bottom: 18px;
    }

    .seller-order-stat {
        min-height: 126px;
        padding: 18px;
        border: 1px solid #d8e6ec;
        border-radius: 18px;
        background: #fff;
        box-shadow: 0 14px 38px rgba(10, 34, 52, .06);
    }

    .seller-order-stat span {
        color: #66798a;
        font-size: 13px;
        font-weight: 900;
    }

    .seller-order-stat strong {
        display: block;
        margin: 9px 0 4px;
        color: #0d2233;
        font-size: 34px;
        font-weight: 950;
        font-variant-numeric: tabular-nums;
    }

    .seller-order-stat small {
        color: #66798a;
        font-weight: 750;
    }

    .seller-order-stat.warning {
        border-color: #fed7aa;
        background: #fff8f1;
    }

    .seller-order-stat.danger {
        border-color: #fecaca;
        background: #fff7f7;
    }

    #status-tabs.seller-status-tabs {
        position: sticky;
        top: var(--kc-header-offset, 96px);
        z-index: 80;
        display: flex;
        gap: 8px;
        overflow-x: auto;
        margin-bottom: 16px;
        padding: 12px;
        border: 1px solid #d8e6ec;
        border-radius: 18px;
        background: rgba(255, 255, 255, .92);
        backdrop-filter: blur(12px);
        box-shadow: 0 12px 34px rgba(10, 34, 52, .07);
    }

    #bulk-actions {
        margin-bottom: 14px;
    }

    #order-list {
        display: grid;
        gap: 14px;
    }

    .seller-tab-btn {
        display: inline-flex;
        min-height: 44px;
        align-items: center;
        justify-content: center;
        flex: 0 0 auto;
        padding: 0 15px;
        border: 0;
        border-radius: 999px;
        background: transparent;
        color: #536b7d;
        font-weight: 900;
        cursor: pointer;
        transition: background .18s ease, color .18s ease, box-shadow .18s ease;
    }

    .seller-tab-btn:hover,
    .seller-tab-btn.active {
        background: #075b64;
        color: #fff;
        box-shadow: 0 10px 22px rgba(7, 91, 100, .18);
    }

    .order-loading-state {
        display: grid;
        justify-items: center;
        gap: 10px;
        padding: 48px 18px;
        border: 1px dashed #bdd1dc;
        border-radius: 20px;
        background: #fff;
        color: #087782;
    }

    .seller-order-card {
        display: grid;
        grid-template-columns: minmax(0, 1fr) 196px;
        gap: 16px;
        padding: 18px;
        border: 1px solid #d8e6ec;
        border-left: 5px solid #0f766e;
        border-radius: 20px;
        background: #fff;
        box-shadow: 0 16px 42px rgba(10, 34, 52, .07);
    }

    .seller-order-card.warning {
        border-left-color: #f59e0b;
    }

    .seller-order-card.danger {
        border-left-color: #e11d48;
    }

    .seller-order-main {
        display: grid;
        grid-template-columns: 160px 1fr 1.25fr 230px;
        gap: 16px;
        min-width: 0;
    }

    .seller-order-idblock,
    .seller-order-customer,
    .seller-order-items,
    .seller-order-money {
        min-width: 0;
        padding-right: 14px;
        border-right: 1px solid #edf3f6;
    }

    .seller-order-money {
        border-right: 0;
        padding-right: 0;
    }

    .seller-order-card span,
    .seller-order-card small,
    .seller-order-card p {
        line-height: 1.45;
    }

    .seller-order-idblock > span,
    .seller-order-customer > span,
    .seller-order-items > span,
    .seller-order-money > span {
        display: block;
        color: #6b7f90;
        font-size: 12px;
        font-weight: 950;
        text-transform: uppercase;
    }

    .seller-order-idblock strong,
    .seller-order-customer strong,
    .seller-order-items strong,
    .seller-order-money strong {
        display: block;
        margin-top: 5px;
        color: #0d2233;
        font-size: 20px;
        font-weight: 950;
        line-height: 1.18;
    }

    .seller-order-items strong {
        display: -webkit-box;
        overflow: hidden;
        -webkit-line-clamp: 2;
        -webkit-box-orient: vertical;
        overflow-wrap: anywhere;
    }

    .seller-order-money strong {
        color: #be123c;
        font-size: 26px;
        font-variant-numeric: tabular-nums;
    }

    .seller-order-idblock small,
    .seller-order-customer small,
    .seller-order-items small {
        display: block;
        margin-top: 4px;
        color: #7890a1;
        font-weight: 700;
    }

    .seller-order-customer p {
        display: -webkit-box;
        overflow: hidden;
        margin: 8px 0 0;
        color: #536b7d;
        -webkit-line-clamp: 2;
        -webkit-box-orient: vertical;
    }

    .seller-order-chat {
        display: inline-flex;
        min-height: 30px;
        align-items: center;
        gap: 5px;
        margin-top: 8px;
        border: 1px solid #bde5ec;
        border-radius: 999px;
        background: #effbfc;
        color: #075b64;
        padding: 0 10px;
        font-size: 12px;
        font-weight: 900;
        cursor: pointer;
    }

    .seller-status-badge,
    .seller-payment-badge {
        display: inline-flex;
        min-height: 26px;
        align-items: center;
        gap: 6px;
        margin-top: 10px;
        padding: 0 9px;
        border-radius: 999px;
        font-size: 12px;
        font-weight: 950;
        white-space: nowrap;
    }

    .seller-status-badge.blue { background: #e0f2fe; color: #0369a1; }
    .seller-status-badge.indigo { background: #e0e7ff; color: #4338ca; }
    .seller-status-badge.cyan { background: #cffafe; color: #0e7490; }
    .seller-status-badge.emerald { background: #dcfce7; color: #15803d; }
    .seller-status-badge.rose { background: #ffe4e6; color: #be123c; }
    .seller-status-badge.amber { background: #fef3c7; color: #b45309; }
    .seller-status-badge.slate { background: #e2e8f0; color: #475569; }

    .seller-order-badges {
        display: flex;
        flex-wrap: wrap;
        gap: 8px;
        align-items: center;
        margin-top: 8px;
    }

    .seller-payment-badge {
        margin-top: 0;
        border-radius: 8px;
    }

    .seller-payment-badge.paid {
        background: #dcfce7;
        color: #15803d;
    }

    .seller-payment-badge.unpaid {
        background: #ffedd5;
        color: #c2410c;
    }

    .seller-order-badges em {
        color: #7890a1;
        font-style: normal;
        font-size: 12px;
        font-weight: 800;
    }

    .seller-order-shipping,
    .seller-sla {
        display: flex;
        gap: 8px;
        align-items: flex-start;
        margin-top: 12px;
        color: #536b7d;
        font-size: 13px;
        font-weight: 750;
    }

    .seller-sla {
        padding: 10px;
        border-radius: 12px;
        background: #f6fafb;
    }

    .seller-sla b {
        display: block;
        color: #0d2233;
    }

    .seller-sla.warning {
        background: #fff8ec;
        color: #8a520b;
    }

    .seller-sla.danger {
        background: #fff1f2;
        color: #9f1239;
    }

    .seller-sla.good {
        background: #ecfdf5;
        color: #166534;
    }

    .seller-order-actions {
        display: grid;
        align-content: center;
        gap: 10px;
    }

    .seller-action-btn {
        display: inline-flex;
        min-height: 46px;
        align-items: center;
        justify-content: center;
        gap: 8px;
        border: 0;
        border-radius: 14px;
        padding: 0 14px;
        font-weight: 950;
        text-decoration: none;
        cursor: pointer;
        transition: transform .16s ease, filter .16s ease, opacity .16s ease;
    }

    .seller-action-btn:hover:not(:disabled) {
        transform: translateY(-1px);
        filter: brightness(.98);
    }

    .seller-action-btn.dark {
        background: #172033;
        color: #fff;
    }

    .seller-action-btn.primary {
        background: #087782;
        color: #fff;
    }

    .seller-action-btn.danger {
        background: #e11d48;
        color: #fff;
    }

    .seller-action-btn.danger-soft {
        background: #fff1f2;
        color: #be123c;
    }

    .seller-action-btn.disabled,
    .seller-action-btn:disabled {
        background: #edf3f6;
        color: #7b8fa1;
        cursor: not-allowed;
        opacity: .88;
    }

    .seller-bulk-check {
        display: inline-flex;
        min-height: 30px;
        align-items: center;
        gap: 6px;
        margin-bottom: 10px;
        color: #087782;
        font-size: 12px;
        font-weight: 900;
        cursor: pointer;
    }

    .seller-bulk-panel {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 18px;
        padding: 16px;
        border: 1px solid #bde5ec;
        border-radius: 18px;
        background: #f1fcfd;
        box-shadow: 0 12px 28px rgba(10, 34, 52, .05);
    }

    .seller-bulk-panel strong {
        color: #0d2233;
        font-size: 17px;
        font-weight: 950;
    }

    .seller-bulk-panel p {
        margin: 4px 0 0;
        color: #536b7d;
    }

    .seller-bulk-actions {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 10px;
    }

    .seller-bulk-actions label {
        display: inline-flex;
        min-height: 44px;
        align-items: center;
        gap: 8px;
        color: #334155;
        font-weight: 900;
    }

    .seller-empty-orders {
        display: none;
        padding: 42px 22px;
        border: 1px dashed #bdd1dc;
        border-radius: 20px;
        background: #fff;
        text-align: center;
        color: #66798a;
    }

    .seller-empty-orders strong {
        display: block;
        margin-top: 8px;
        color: #0d2233;
        font-size: 20px;
    }

    .order-modal-overlay {
        display: none;
        position: fixed;
        inset: 0;
        z-index: 2600;
        align-items: center;
        justify-content: center;
        padding: 18px;
        background: rgba(8, 18, 30, .62);
        backdrop-filter: blur(8px);
    }

    .order-modal-card {
        width: min(620px, calc(100vw - 24px));
        max-height: 90dvh;
        overflow: auto;
        border: 1px solid #d8e6ec;
        border-radius: 22px;
        background: #fff;
        box-shadow: 0 28px 80px rgba(8, 18, 30, .28);
    }

    .order-modal-head,
    .order-modal-body,
    .order-modal-foot {
        padding: 22px;
    }

    .order-modal-head {
        display: flex;
        justify-content: space-between;
        gap: 16px;
        border-bottom: 1px solid #e7eff3;
    }

    .order-modal-title {
        margin: 0;
        color: #0d2233;
        font-size: 24px;
        font-weight: 950;
    }

    .order-modal-subtitle {
        margin: 4px 0 0;
        color: #66798a;
        line-height: 1.45;
    }

    .order-modal-close {
        display: inline-flex;
        width: 42px;
        height: 42px;
        flex: 0 0 42px;
        align-items: center;
        justify-content: center;
        border: 0;
        border-radius: 999px;
        background: #f4f8fa;
        color: #506679;
        cursor: pointer;
    }

    .order-modal-warning {
        display: flex;
        gap: 10px;
        margin-bottom: 14px;
        padding: 14px;
        border-radius: 14px;
        border: 1px solid #d8e6ec;
        background: #f7fbfc;
        color: #355064;
        line-height: 1.45;
    }

    .order-modal-warning.refund {
        border-color: #fecaca;
        background: #fff7f7;
        color: #9f1239;
    }

    .order-modal-warning.no-refund {
        border-color: #fed7aa;
        background: #fff8f1;
        color: #8a520b;
    }

    .order-modal-body label {
        display: block;
        margin-bottom: 8px;
        color: #334155;
        font-weight: 900;
    }

    .order-modal-body textarea,
    .order-modal-body input {
        width: 100%;
        min-height: 48px;
        border: 1px solid #cbdce4;
        border-radius: 13px;
        color: #102033;
        padding: 12px 14px;
    }

    .order-modal-body textarea {
        min-height: 104px;
        resize: vertical;
    }

    .order-modal-foot {
        display: grid;
        gap: 10px;
        border-top: 1px solid #e7eff3;
    }

    .order-modal-primary,
    .order-modal-secondary {
        display: inline-flex;
        min-height: 48px;
        align-items: center;
        justify-content: center;
        gap: 9px;
        border-radius: 14px;
        border: 0;
        font-weight: 950;
        cursor: pointer;
    }

    .order-modal-primary.danger {
        background: #e11d48;
        color: #fff;
    }

    .order-modal-primary.safe {
        background: #0f766e;
        color: #fff;
    }

    .order-modal-secondary {
        background: #f4f8fa;
        color: #52697a;
    }

    #toast-container {
        position: fixed;
        top: 96px;
        right: 18px;
        z-index: 2700;
        display: grid;
        gap: 10px;
        max-width: min(380px, calc(100vw - 24px));
    }

    @media (max-width: 1020px) {
        .seller-orders-hero,
        .seller-order-stats {
            grid-template-columns: 1fr 1fr;
        }

        .seller-order-card {
            grid-template-columns: 1fr;
        }

        .seller-order-main {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }

        .seller-order-actions {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }
    }

    @media (max-width: 720px) {
        .seller-orders-page {
            width: min(100% - 18px, 1440px);
            margin-top: 14px;
        }

        .seller-orders-hero,
        .seller-order-stats {
            grid-template-columns: 1fr;
        }

        .seller-orders-hero-main {
            min-height: 0;
            padding: 22px;
        }

        .seller-orders-policy {
            padding: 18px;
        }

        #status-tabs.seller-status-tabs {
            top: var(--kc-header-offset, 64px);
            margin-left: -4px;
            margin-right: -4px;
            border-radius: 14px;
        }

        #toast-container {
            top: auto;
            right: 12px;
            bottom: 82px;
        }

        .seller-order-main,
        .seller-order-actions,
        .seller-bulk-panel {
            grid-template-columns: 1fr;
        }

        .seller-bulk-panel {
            display: grid;
        }

        .seller-order-idblock,
        .seller-order-customer,
        .seller-order-items,
        .seller-order-money {
            border-right: 0;
            border-bottom: 1px solid #edf3f6;
            padding: 0 0 14px;
        }

        .seller-order-money {
            border-bottom: 0;
            padding-bottom: 0;
        }

        #shipModal .order-modal-body > div[style*="grid-template-columns"] {
            grid-template-columns: 1fr !important;
        }
    }
</style>

<main class="seller-orders-page" data-initial-tab="<?= htmlspecialchars($currentTab, ENT_QUOTES, 'UTF-8') ?>">
    <section class="seller-orders-hero" aria-label="Tổng quan quản lý đơn hàng">
        <div class="seller-orders-hero-main">
            <span class="seller-orders-kicker"><i data-lucide="shield-check"></i> Seller operations</span>
            <h1>Quản lý đơn hàng theo chuẩn vận hành</h1>
            <p>
                Mỗi đơn được phân loại theo thanh toán, SLA xử lý, vận chuyển và khiếu nại.
                Đơn chưa thanh toán được hủy không hoàn tiền; đơn đã thanh toán phải đi qua refund rõ ràng.
            </p>
            <div class="seller-orders-hero-actions">
                <a class="seller-order-action primary" href="orders_manage.php?tab=Pending"><i data-lucide="clock-3"></i> Xử lý đơn chờ</a>
                <a class="seller-order-action secondary" href="orders_manage.php?tab=Dispute"><i data-lucide="scale"></i> Ưu tiên khiếu nại</a>
            </div>
        </div>
        <aside class="seller-orders-policy">
            <div>
                <h2>Quy tắc cốt lõi</h2>
                <ul>
                    <li><i data-lucide="check-circle-2"></i><span>Đơn chưa thanh toán quá 24 giờ được hủy như đơn treo, không phát sinh hoàn tiền.</span></li>
                    <li><i data-lucide="badge-alert"></i><span>Đơn đã thanh toán chờ shop xác nhận quá 12 giờ sẽ được đánh dấu cần ưu tiên.</span></li>
                    <li><i data-lucide="truck"></i><span>Đơn cá Koi cần nhật ký đóng gói, oxy/nước và mốc bàn giao rõ ràng.</span></li>
                    <li><i data-lucide="shield"></i><span>Khi có khiếu nại, thao tác vận chuyển bị khóa để bảo toàn chứng cứ.</span></li>
                </ul>
            </div>
        </aside>
    </section>

    <section class="seller-order-stats" aria-label="Chỉ số đơn hàng">
        <article class="seller-order-stat">
            <span>Chờ xác nhận</span>
            <strong id="stat-pending">--</strong>
            <small>Đơn cần quyết định nhận hoặc hủy</small>
        </article>
        <article class="seller-order-stat warning">
            <span>Đơn đã trả tiền quá SLA</span>
            <strong id="stat-paid-overdue">--</strong>
            <small>Ưu tiên xác nhận để tránh khiếu nại</small>
        </article>
        <article class="seller-order-stat">
            <span>Đang giao</span>
            <strong id="stat-shipped">--</strong>
            <small>Chờ nhà xe báo đã giao tới khách</small>
        </article>
        <article class="seller-order-stat danger">
            <span>Khiếu nại</span>
            <strong id="stat-dispute">--</strong>
            <small>Cần phản hồi rõ ràng và đủ bằng chứng</small>
        </article>
    </section>

    <nav id="status-tabs" class="seller-status-tabs" aria-label="Bộ lọc trạng thái đơn"></nav>
    <section id="bulk-actions" class="hidden" aria-label="Thao tác hàng loạt"></section>

    <section id="order-list" aria-label="Danh sách đơn hàng"></section>

    <section id="no-orders" class="seller-empty-orders">
        <i data-lucide="clipboard-list" style="width:44px;height:44px;color:#8aa1b2"></i>
        <strong>Không có đơn trong nhóm này</strong>
        <p>Nhóm <span id="current-tab-name"></span> hiện chưa có đơn cần xử lý.</p>
    </section>
</main>

<div id="toast-container" aria-live="polite"></div>

<section id="cancelModal" class="order-modal-overlay" role="dialog" aria-modal="true" aria-labelledby="cancelModalTitle">
    <div class="order-modal-card">
        <div class="order-modal-head">
            <div>
                <h2 id="cancelModalTitle" class="order-modal-title">Xác nhận hủy đơn</h2>
                <p id="cancelModalSubtitle" class="order-modal-subtitle">Kiểm tra trạng thái thanh toán trước khi hủy.</p>
            </div>
            <button class="order-modal-close" type="button" onclick="closeModal('cancelModal')" aria-label="Đóng">
                <i data-lucide="x"></i>
            </button>
        </div>
        <div class="order-modal-body">
            <div id="cancelWarning" class="order-modal-warning">
                <i data-lucide="info"></i>
                <span>Hệ thống sẽ xử lý theo trạng thái thanh toán của đơn.</span>
            </div>
            <label for="cancelReason">Lý do hủy</label>
            <textarea id="cancelReason" placeholder="Ghi rõ lý do để khách hàng hiểu tình trạng đơn."></textarea>
        </div>
        <div class="order-modal-foot">
            <button id="cancelSubmitBtn" type="button" class="order-modal-primary danger" onclick="submitShopCancel()">
                <i data-lucide="x-circle"></i>
                <span>Hủy đơn</span>
            </button>
            <button type="button" class="order-modal-secondary" onclick="closeModal('cancelModal')">Giữ lại đơn</button>
        </div>
    </div>
</section>

<section id="shipModal" class="order-modal-overlay" role="dialog" aria-modal="true" aria-labelledby="shipModalTitle">
    <div class="order-modal-card">
        <div class="order-modal-head">
            <div>
                <h2 id="shipModalTitle" class="order-modal-title">Bàn giao vận chuyển</h2>
                <p class="order-modal-subtitle">Nhập thông tin nhà xe hoặc đơn vị giao hàng để khách theo dõi.</p>
            </div>
            <button class="order-modal-close" type="button" onclick="closeModal('shipModal')" aria-label="Đóng"><i data-lucide="x"></i></button>
        </div>
        <form id="shippingForm" onsubmit="submitShipping(event)">
            <div class="order-modal-body">
                <input type="hidden" id="shipOrderId" name="order_id">
                <div style="display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px">
                    <div>
                        <label>Đơn vị vận chuyển</label>
                        <input type="text" name="carrier" placeholder="VD: Nhà xe Phương Trang" required>
                    </div>
                    <div>
                        <label>Mã vận đơn / biển số</label>
                        <input type="text" name="code" placeholder="VD: 51B-1234" required>
                    </div>
                    <div>
                        <label>SĐT liên hệ</label>
                        <input type="tel" name="carrier_contact" placeholder="VD: 0901 888 484">
                    </div>
                    <div>
                        <label>Dự kiến đến</label>
                        <input type="datetime-local" name="estimated_date" required>
                    </div>
                </div>
                <div style="margin-top:14px">
                    <label>Ghi chú giao nhận</label>
                    <textarea name="shipping_note" placeholder="Ghi chú cách nhận cá Koi, kiểm tra túi oxy, liên hệ khi đến nơi..."></textarea>
                </div>
                <div style="margin-top:14px">
                    <label>Ảnh bill / chứng từ</label>
                    <input type="file" name="image" accept="image/*">
                </div>
            </div>
            <div class="order-modal-foot">
                <button id="shipSubmitBtn" type="submit" class="order-modal-primary safe">
                    <i data-lucide="send"></i>
                    <span>Bàn giao vận chuyển</span>
                </button>
            </div>
        </form>
    </div>
</section>

<section id="resolveModal" class="order-modal-overlay" role="dialog" aria-modal="true" aria-labelledby="resolveModalTitle">
    <div class="order-modal-card">
        <div class="order-modal-head">
            <div>
                <h2 id="resolveModalTitle" class="order-modal-title">Giải quyết khiếu nại</h2>
                <p class="order-modal-subtitle">Phản hồi rõ lý do, chứng cứ và lựa chọn hướng xử lý.</p>
            </div>
            <button class="order-modal-close" type="button" onclick="closeModal('resolveModal')" aria-label="Đóng"><i data-lucide="x"></i></button>
        </div>
        <div class="order-modal-body">
            <div class="order-modal-warning refund">
                <i data-lucide="badge-alert"></i>
                <span id="disputeReasonText">Đang tải lý do khiếu nại...</span>
            </div>
            <a id="disputeEvidenceLink" href="#" target="_blank" class="hidden">Xem bằng chứng</a>
            <div id="disputeEvidenceList" style="display:grid;gap:8px;margin:12px 0"></div>
            <label for="disputeReply">Phản hồi của shop</label>
            <textarea id="disputeReply" placeholder="Nếu hoàn tiền, ghi rõ shop xác nhận lỗi gì. Nếu chuyển Admin, ghi rõ căn cứ và bằng chứng."></textarea>
        </div>
        <div class="order-modal-foot" style="grid-template-columns:1fr 1fr">
            <button id="resolveRefundBtn" type="button" class="order-modal-primary danger" onclick="submitResolve('refund')">
                <i data-lucide="wallet"></i>
                <span>Hoàn tiền</span>
            </button>
            <button id="resolveRejectBtn" type="button" class="order-modal-primary safe" onclick="submitResolve('reject')">
                <i data-lucide="scale"></i>
                <span>Chuyển Admin</span>
            </button>
        </div>
    </div>
</section>

<script>
    window.KCS_ORDER_INITIAL_TAB = <?= json_encode($currentTab, JSON_UNESCAPED_UNICODE) ?>;
</script>
<script src="/HeThongChamSocCaKoi/assets/js/shop/order_manage.js?v=<?= $orderManageJsVersion ?>"></script>

<?php include '../../includes/footer.php'; ?>
