<?php
if (session_status() === PHP_SESSION_NONE) session_start();
require_once __DIR__ . '/db.php';

$role     = $_SESSION['role']     ?? 'guest';
$username = $_SESSION['username'] ?? null;

// ✅ Lấy số mặt hàng khác nhau trong giỏ (distinct ProductID)
$cart_count = 0;
if ($username && isset($conn)) {
    $stmt = $conn->prepare("
        SELECT COUNT(DISTINCT ProductID) AS distinct_items
        FROM Cart
        WHERE UserID = (SELECT UserID FROM Users WHERE Username = ?)
    ");
    $stmt->bind_param("s", $username);
    $stmt->execute();
    $res = $stmt->get_result()->fetch_assoc();
    $cart_count = (int)($res['distinct_items'] ?? 0);
}
?>
<style>
    :root {
        --kc-primary: #0ea5e9;        /* xanh nước tươi */
        --kc-primary-light: #38bdf8;  /* xanh sáng hơn */
        --kc-accent: #f97316;         /* cam Koi */
        --kc-bg: #f3f7fc;             /* nền sáng */
        --kc-text: #0f172a;
        --kc-muted: #64748b;
    }

    body {
        margin: 0;
        font-family: system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
        background: var(--kc-bg);
        color: var(--kc-text);
    }

    /* ===== SHOP HEADER – BRIGHT KOI THEME ===== */
    .header {
        background: linear-gradient(90deg, var(--kc-primary), var(--kc-primary-light));
        color: #fff;
        display: flex;
        align-items: center;
        justify-content: space-between;
        padding: 10px 32px;
        box-shadow: 0 8px 20px rgba(15, 23, 42, 0.20);
        position: sticky;
        top: 0;
        z-index: 900;
        gap: 18px;
    }

    .header-left {
        display: flex;
        align-items: center;
        gap: 18px;
        min-width: 0;
    }

    .logo-link {
        display: inline-flex;
        align-items: center;
        gap: 10px;
        text-decoration: none;
    }

    .logo-link img {
        height: 40px;
        width: auto;
        border-radius: 999px;
        background: #f9fafb;
        padding: 2px;
        box-shadow: 0 0 0 2px rgba(191, 219, 254, 0.9);
    }

    .logo-link span {
        font-size: 21px;
        font-weight: 800;
        color: #eff6ff;
        letter-spacing: 0.04em;
        text-shadow: 0 1px 2px rgba(15, 23, 42, 0.4);
        white-space: nowrap;
    }

    .header-search {
        display: flex;
        align-items: center;
        background: #f9fafb;
        border-radius: 999px;
        padding: 4px 4px 4px 14px;
        min-width: 220px;
        max-width: 420px;
        flex: 1;
        border: 1px solid rgba(148, 163, 184, 0.45);
        box-shadow: 0 4px 12px rgba(15, 23, 42, 0.15);
    }

    .header-search input {
        border: none;
        outline: none;
        flex: 1;
        font-size: 14px;
        color: #0f172a;
        background: transparent;
    }

    .header-search input::placeholder {
        color: #94a3b8;
    }

    .header-search button {
        border: none;
        background: linear-gradient(135deg, var(--kc-accent), #fb923c);
        color: #fff;
        border-radius: 999px;
        padding: 6px 14px;
        font-size: 13px;
        cursor: pointer;
        display: inline-flex;
        align-items: center;
        gap: 4px;
        box-shadow: 0 4px 10px rgba(248, 113, 113, 0.5);
        transition: transform .15s ease, box-shadow .15s ease, filter .15s ease;
        white-space: nowrap;
    }

    .header-search button:hover {
        transform: translateY(-1px);
        box-shadow: 0 6px 14px rgba(248, 113, 113, 0.7);
        filter: brightness(1.03);
    }

    .header-nav {
        display: flex;
        align-items: center;
        gap: 18px;
    }

    .header-nav a {
        color: #e0f2fe;
        text-decoration: none;
        font-size: 14px;
        font-weight: 500;
        position: relative;
        padding-bottom: 2px;
    }

    .header-nav a::after {
        content: "";
        position: absolute;
        left: 0;
        bottom: -3px;
        width: 0;
        height: 2px;
        background: var(--kc-accent);
        border-radius: 999px;
        transition: width 0.18s ease;
    }

    .header-nav a:hover::after {
        width: 100%;
    }

    .header-right {
        display: flex;
        align-items: center;
        gap: 20px;
    }

    .icon-btn {
        position: relative;
        background: transparent;
        border: none;
        cursor: pointer;
        display: inline-flex;
        align-items: center;
        padding: 0;
    }

    .icon-btn img {
        width: 26px;
        height: 26px;
        filter: brightness(0) invert(1);
        transition: transform 0.18s ease, filter 0.18s ease;
    }

    .icon-btn:hover img {
        transform: scale(1.12);
        filter: drop-shadow(0 0 6px rgba(15, 23, 42, 0.5));
    }

    .cart-badge {
        position: absolute;
        top: -6px;
        right: -8px;
        background: #ef4444;
        color: white;
        font-size: 11px;
        font-weight: 700;
        border-radius: 999px;
        padding: 1px 6px;
        min-width: 18px;
        text-align: center;
        box-shadow: 0 0 0 2px rgba(15, 23, 42, .35);
    }

    .noti-badge {
        position: absolute;
        top: -2px;
        right: -2px;
        width: 10px;
        height: 10px;
        background: #ef4444;
        border-radius: 50%;
        border: 2px solid white;
        display: none; /* Mặc định ẩn, hiện bằng JS */
    }

    .hotline-box {
        background: linear-gradient(120deg, var(--kc-accent), #fb923c);
        color: #fff;
        padding: 8px 16px;
        border-radius: 999px;
        font-weight: 600;
        display: flex;
        align-items: center;
        gap: 10px;
        font-size: 15px;
        text-decoration: none;
        box-shadow: 0 8px 18px rgba(148, 27, 3, 0.5);
        transition: transform 0.18s ease, box-shadow 0.18s ease;
        white-space: nowrap;
    }

    .hotline-box small {
        font-size: 11px;
        display: block;
        opacity: 0.95;
        line-height: 1.1;
    }

    .hotline-box span {
        font-size: 15px;
    }

    .hotline-box:hover {
        transform: translateY(-1px);
        box-shadow: 0 12px 24px rgba(148, 27, 3, 0.7);
    }

    /* === Modal Cài đặt Nhạc === */
    .modal {
        display: none;
        position: fixed;
        z-index: 9999;
        left: 0;
        top: 0;
        width: 100%;
        height: 100%;
        background-color: rgba(15, 23, 42, 0.55);
    }

    .modal-content {
        background-color: #fff;
        margin: 12% auto;
        padding: 20px 30px;
        border-radius: 14px;
        width: 320px;
        text-align: center;
        box-shadow: 0 18px 45px rgba(15, 23, 42, 0.4);
        animation: fadeIn 0.25s ease-out;
    }

    @keyframes fadeIn {
        from {opacity: 0; transform: translateY(-10px);}
        to   {opacity: 1; transform: translateY(0);}
    }

    .close-btn {
        float: right;
        font-size: 22px;
        cursor: pointer;
        color: #9ca3af;
        border: none;
        background: none;
    }

    .close-btn:hover {
        color: #111827;
    }

    .setting-title {
        margin-bottom: 20px;
        font-size: 18px;
        font-weight: 700;
        color: var(--kc-primary);
    }

    /* 🔘 Toggle Switch */
    .switch {
        position: relative;
        display: inline-block;
        width: 52px;
        height: 28px;
    }

    .switch input { opacity: 0; width: 0; height: 0; }

    .slider {
        position: absolute;
        cursor: pointer;
        inset: 0;
        background-color: #cbd5e1;
        transition: .3s;
        border-radius: 999px;
    }

    .slider:before {
        position: absolute;
        content: "";
        height: 20px;
        width: 20px;
        left: 4px;
        bottom: 4px;
        background-color: white;
        transition: .3s;
        border-radius: 999px;
        box-shadow: 0 2px 4px rgba(148,163,184,0.8);
    }

    input:checked + .slider {
        background-color: #22c55e;
    }

    input:checked + .slider:before {
        transform: translateX(22px);
    }

    .toggle-label {
        margin-left: 10px;
        vertical-align: middle;
        font-weight: 600;
        color: #0f172a;
    }

    @media (max-width: 960px) {
        .header {
            flex-wrap: wrap;
            padding: 10px 16px;
        }
        .header-left {
            width: 100%;
        }
        .header-search {
            max-width: 100%;
        }
        .header-nav {
            order: 3;
            width: 100%;
            justify-content: flex-start;
            padding-bottom: 4px;
            margin-top: 4px;
        }
        .header-right {
            gap: 16px;
        }
    }

    @media (max-width: 640px) {
        .header {
            gap: 10px;
        }
        .hotline-box {
            display: none;
        }
        .header-nav {
            font-size: 13px;
            gap: 12px;
        }
        .logo-link span {
            font-size: 18px;
        }
    }
</style>

<!-- 🎵 IFRAME NHẠC NỀN (không bị reload khi chuyển trang) -->
<iframe src="/HeThongChamSocCaKoi/includes/music_player.php" id="music-frame"
        style="display:none" allow="autoplay"></iframe>
    <title>KoiCareS</title>
<header class="header">
    <div class="header-left">
        <a href="/HeThongChamSocCaKoi/frontend/shop/products.php" class="logo-link">
            <img src="/HeThongChamSocCaKoi/assets/images/logo_koi.png" alt="KoiCare"
                 onerror="this.style.display='none'">
            <span>KoiCareS</span>
        </a>
    </div>

    <nav class="header-nav">
        <a href="/HeThongChamSocCaKoi/frontend/customer/shopping/products.php">Cửa hàng</a>
        <a href="/HeThongChamSocCaKoi/frontend/customer/shopping/wishlist.php">Yêu thích</a>
        <a href="/HeThongChamSocCaKoi/frontend/customer/shopping/orders.php">Đơn hàng</a>
        <a href="/HeThongChamSocCaKoi/frontend/account/profile.php">Tài khoản</a>
    </nav>

    <div class="header-right">
        <?php if (in_array($role, ['Customer', 'Shop', 'Admin'])): ?>
            <!-- 🔔 Notification Bell -->
            <button class="icon-btn" id="noti-btn" title="Thông báo" style="margin-right: -5px;">
                <!-- [FIX] Đã xóa markdown link thừa và thay bằng URL trực tiếp -->
                <img src="https://img.icons8.com/ios-glyphs/30/ffffff/appointment-reminders.png" alt="notify">
                <span class="noti-badge" id="noti-badge"></span>
            </button>

            <a href="/HeThongChamSocCaKoi/frontend/customer/shopping//cart.php" class="icon-btn" title="Giỏ hàng" id="cart-icon">
                <img src="https://img.icons8.com/ios-glyphs/30/ffffff/shopping-cart.png" alt="cart">
                <?php if ($cart_count > 0): ?>
                    <span class="cart-badge" id="cart-badge"><?= (int)$cart_count ?></span>
                <?php else: ?>
                    <span class="cart-badge" id="cart-badge" style="display:none;">0</span>
                <?php endif; ?>
            </a>
        <?php endif; ?>

        <a href="/HeThongChamSocCaKoi/frontend/account/profile.php" class="icon-btn" title="Tài khoản">
            <img src="https://img.icons8.com/ios-glyphs/30/ffffff/user.png" alt="user">
        </a>

        <!-- ⚙️ Nút cài đặt -->
        <button class="icon-btn" id="settings-btn" title="Cài đặt">
            <img src="https://img.icons8.com/ios-glyphs/30/ffffff/settings.png" alt="settings">
        </button>

        <a href="tel:0937598098" class="hotline-box">
            <div>
                <small>Hotline</small>
                <span>0937 598 098</span>
            </div>
        </a>
    </div>
</header>

<!-- ⚙️ Modal Cài đặt -->
<div id="settings-modal" class="modal">
    <div class="modal-content">
        <button class="close-btn" id="close-modal">&times;</button>
        <div class="setting-title">Cài đặt âm thanh</div>
        <label class="switch">
            <input type="checkbox" id="music-toggle">
            <span class="slider"></span>
        </label>
        <span class="toggle-label">Nhạc nền</span>
    </div>
</div>

<script>
const modal   = document.getElementById('settings-modal');
const openBtn = document.getElementById('settings-btn');
const closeBtn= document.getElementById('close-modal');
const toggle  = document.getElementById('music-toggle');
const iframe  = document.getElementById('music-frame');

// 🔘 Mở & đóng modal
if (openBtn) openBtn.onclick = () => modal.style.display = "block";
if (closeBtn) closeBtn.onclick = () => modal.style.display = "none";
window.onclick = (e) => { if (e.target === modal) modal.style.display = "none"; };

// 🔊 Lưu trạng thái bật/tắt nhạc
if (toggle) {
    toggle.addEventListener('change', function() {
        const enabled = this.checked;
        localStorage.setItem('musicEnabled', enabled ? 'true' : 'false');
        if (enabled) {
            iframe.contentWindow?.postMessage('playMusic', '*');
        } else {
            iframe.contentWindow?.postMessage('pauseMusic', '*');
        }
    });
}

// Khôi phục trạng thái khi load lại
window.addEventListener('DOMContentLoaded', () => {
    const enabled = localStorage.getItem('musicEnabled') === 'true';
    if (toggle) toggle.checked = enabled;
    if (enabled) {
        iframe.contentWindow?.postMessage('playMusic', '*');
    }
});

// 🔔 Notification Logic (Placeholder)
// Trong tương lai sẽ gọi API để check noti
document.getElementById('noti-btn')?.addEventListener('click', () => {
    // Demo: Chuyển hướng hoặc mở modal thông báo
    // alert("Tính năng thông báo đang được phát triển!");
    // Hoặc mở modal nếu có
});
</script>

<!-- Chatbot Gemini -->
<link rel="stylesheet" href="/HeThongChamSocCaKoi/assets/css/ai/chatbot.css">
<script src="/HeThongChamSocCaKoi/assets/js/ai/chatbot.js"></script>