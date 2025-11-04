<?php
if (session_status() === PHP_SESSION_NONE) session_start();
require_once __DIR__ . '/db.php'; // db.php nằm cùng thư mục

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
        /* === RESET === */
        body {
            margin: 0;
            font-family: Arial, sans-serif;
            background: #f9f9f9;
        }

        /* === HEADER === */
        .header {
            background: #003580;
            color: white;
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 10px 40px;
            box-shadow: 0 2px 6px rgba(0,0,0,0.1);
        }

        /* Logo */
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

        /* Right section */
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

        /* Badge đỏ */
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

        /* Hotline */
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

        /* ✨ Hiệu ứng rung icon giỏ (khi thêm sản phẩm) */
        @keyframes cart-bounce {
            0% { transform: scale(1); }
            40% { transform: scale(1.4); }
            100% { transform: scale(1); }
        }
        .cart-bounce {
            animation: cart-bounce 0.4s ease;
        }
    </style>
</head>
<body>
<header class="header">
    <!-- Logo -->
    <div class="header-left">
        <img src="/HeThongChamSocCaKoi/assets/images/logo_koi.png" alt="logo" onerror="this.style.display='none'">
        <span>KoiCare</span>
    </div>

    <!-- Right Section -->
    <div class="header-right">
        <!-- Giỏ hàng -->
        <?php if (in_array($role, ['Customer', 'Shop', 'Admin'])): ?>
        <a href="/HeThongChamSocCaKoi/frontend/shop/cart.php" class="icon-btn" title="Giỏ hàng" id="cart-icon">
            <img src="https://img.icons8.com/ios-glyphs/30/ffffff/shopping-cart.png" alt="cart">
            <?php if ($cart_count > 0): ?>
                <span class="cart-badge" id="cart-badge"><?= $cart_count ?></span>
            <?php else: ?>
                <span class="cart-badge" id="cart-badge" style="display:none;">0</span>
            <?php endif; ?>
        </a>
        <?php endif; ?>

        <!-- User -->
        <a href="/HeThongChamSocCaKoi/frontend/account/profile.php" class="icon-btn" title="Tài khoản">
            <img src="https://img.icons8.com/ios-glyphs/30/ffffff/user.png" alt="user">
        </a>

        <!-- Hotline -->
        <a href="tel:0937598098" class="hotline-box">
            <div>
                <small>Hotline</small>
                <span>0937 598 098</span>
            </div>
        </a>
    </div>
</header>
<!-- Chatbot Gemini -->
<link rel="stylesheet" href="/HeThongChamSocCaKoi/assets/css/ai/chatbot.css">
<script src="/HeThongChamSocCaKoi/assets/js/ai/chatbot.js"></script>

</body>
</html>
