<?php
if (session_status() === PHP_SESSION_NONE) session_start();
require_once __DIR__ . '/db.php';

$role = $_SESSION['role'] ?? 'guest';
$username = $_SESSION['username'] ?? null;

// ✅ Lấy số mặt hàng khác nhau trong giỏ (distinct ProductID)
$cart_count = 0;
if ($username) {
    $stmt = $conn->prepare("
        SELECT COUNT(DISTINCT ProductID) AS distinct_items
        FROM Cart
        WHERE UserID = (SELECT UserID FROM Users WHERE Username = ?)
    ");
    $stmt->bind_param("s", $username);
    $stmt->execute();
    $res = $stmt->get_result()->fetch_assoc();
    $cart_count = $res['distinct_items'] ?? 0;
}
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <title><?= $page_title ?? 'KoiCare'; ?></title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <style>
        body {
            margin: 0;
            font-family: Arial, sans-serif;
            background: #f9f9f9;
        }

        .header {
            background: #003580;
            color: white;
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 10px 40px;
            box-shadow: 0 2px 6px rgba(0,0,0,0.1);
        }

        .header-left {
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .header-left img {
            height: 45px;
            width: auto;
        }

        .header-left span {
            font-size: 26px;
            font-weight: bold;
            color: white;
            letter-spacing: 1px;
        }

        .header-right {
            display: flex;
            align-items: center;
            gap: 25px;
        }

        .icon-btn {
            position: relative;
            background: transparent;
            border: none;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
        }

        .icon-btn img {
            width: 28px;
            height: 28px;
            filter: brightness(0) invert(1);
            transition: transform 0.2s;
        }

        .icon-btn:hover img {
            transform: scale(1.15);
        }

        .cart-badge {
            position: absolute;
            top: -6px;
            right: -8px;
            background: red;
            color: white;
            font-size: 12px;
            font-weight: bold;
            border-radius: 50%;
            padding: 2px 6px;
            min-width: 18px;
            text-align: center;
        }

        .hotline-box {
            background: linear-gradient(90deg, #ff6600, #ff3300);
            color: #fff;
            padding: 8px 16px;
            border-radius: 8px;
            font-weight: bold;
            display: flex;
            align-items: center;
            gap: 8px;
            font-size: 17px;
            text-decoration: none;
            box-shadow: 0 2px 4px rgba(0,0,0,0.2);
            transition: transform 0.2s, box-shadow 0.2s;
        }

        .hotline-box small {
            font-size: 12px;
            display: block;
            opacity: 0.8;
            line-height: 1;
        }

        .hotline-box:hover {
            transform: scale(1.05);
            box-shadow: 0 3px 8px rgba(0,0,0,0.3);
        }

        /* === Modal Cài đặt === */
        .modal {
            display: none;
            position: fixed;
            z-index: 999;
            left: 0;
            top: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(0,0,0,0.5);
        }

        .modal-content {
            background-color: #fff;
            margin: 12% auto;
            padding: 20px 30px;
            border-radius: 10px;
            width: 300px;
            text-align: center;
            box-shadow: 0 3px 8px rgba(0,0,0,0.3);
            animation: fadeIn 0.3s ease;
        }

        @keyframes fadeIn {
            from {opacity: 0; transform: translateY(-10px);}
            to {opacity: 1; transform: translateY(0);}
        }

        .close-btn {
            float: right;
            font-size: 22px;
            cursor: pointer;
            color: #888;
        }

        .close-btn:hover {
            color: #000;
        }

        .setting-title {
            margin-bottom: 20px;
            font-size: 20px;
            font-weight: bold;
            color: #003580;
        }

        /* 🔘 Toggle Switch */
        .switch {
            position: relative;
            display: inline-block;
            width: 50px;
            height: 26px;
        }

        .switch input {
            opacity: 0;
            width: 0;
            height: 0;
        }

        .slider {
            position: absolute;
            cursor: pointer;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background-color: #ccc;
            transition: .3s;
            border-radius: 26px;
        }

        .slider:before {
            position: absolute;
            content: "";
            height: 20px;
            width: 20px;
            left: 3px;
            bottom: 3px;
            background-color: white;
            transition: .3s;
            border-radius: 50%;
        }

        input:checked + .slider {
            background-color: #2196F3;
        }

        input:checked + .slider:before {
            transform: translateX(24px);
        }

        .toggle-label {
            margin-left: 10px;
            vertical-align: middle;
            font-weight: bold;
        }

        @media (max-width: 768px) {
            .header {
                flex-direction: column;
                align-items: flex-start;
                padding: 10px 20px;
                gap: 10px;
            }

            .header-right {
                width: 100%;
                justify-content: flex-end;
                gap: 20px;
            }
        }
    </style>
</head>
<body>

<!-- 🎵 IFRAME NHẠC NỀN (không bị reload khi chuyển trang) -->
<iframe src="/HeThongChamSocCaKoi/includes/music_player.php" id="music-frame" 
        style="display:none" allow="autoplay"></iframe>

<header class="header">
    <div class="header-left">
        <img src="/HeThongChamSocCaKoi/assets/images/logo_koi.png" alt="logo" onerror="this.style.display='none'">
        <span>KoiCare</span>
    </div>

    <div class="header-right">
        <?php if (in_array($role, ['Customer', 'Shop', 'Admin'])): ?>
        <a href="/HeThongChamSocCaKoi/frontend/shop/cart.php" class="icon-btn" title="Giỏ hàng" id="cart-icon">
            <img src="https://img.icons8.com/ios-glyphs/30/ffffff/shopping-cart.png" alt="cart">
            <?php if ($cart_count > 0): ?>
                <span class="cart-badge"><?= $cart_count ?></span>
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
        <span class="close-btn" id="close-modal">&times;</span>
        <div class="setting-title">Cài đặt âm thanh</div>
        <label class="switch">
            <input type="checkbox" id="music-toggle">
            <span class="slider"></span>
        </label>
        <span class="toggle-label">Nhạc nền</span>
    </div>
</div>

<script>
const modal = document.getElementById('settings-modal');
const openBtn = document.getElementById('settings-btn');
const closeBtn = document.getElementById('close-modal');
const toggle = document.getElementById('music-toggle');
const iframe = document.getElementById('music-frame');

// 🔘 Mở & đóng modal
openBtn.onclick = () => modal.style.display = "block";
closeBtn.onclick = () => modal.style.display = "none";
window.onclick = (e) => { if (e.target === modal) modal.style.display = "none"; };

// 🔊 Lưu trạng thái bật/tắt nhạc
toggle.addEventListener('change', function() {
    if (this.checked) {
        iframe.contentWindow.postMessage('playMusic', '*');
    } else {
        iframe.contentWindow.postMessage('pauseMusic', '*');
    }
});

// Khôi phục trạng thái khi load lại
window.addEventListener('DOMContentLoaded', () => {
    const enabled = localStorage.getItem('musicEnabled') === 'true';
    toggle.checked = enabled;
});
</script>

<!-- Chatbot Gemini -->
<link rel="stylesheet" href="/HeThongChamSocCaKoi/assets/css/ai/chatbot.css">
<script src="/HeThongChamSocCaKoi/assets/js/ai/chatbot.js"></script>

</body>
</html>
