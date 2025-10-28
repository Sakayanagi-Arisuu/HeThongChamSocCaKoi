<?php
if (session_status() === PHP_SESSION_NONE) session_start();
$role = $_SESSION['role'] ?? 'guest';
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <title><?= $page_title ?? 'Koi Care System'; ?></title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <style>
        body {font-family: Arial, sans-serif; background: #f9f9f9; margin:0;}
        .header {
            background: #fff;
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 10px 30px;
            border-bottom: 2px solid #0077a3;
        }
        .header .logo {display: flex; align-items: center;}
        .header .logo img {height: 45px; margin-right: 12px;}
        .header .logo span {
            font-weight: bold; color: #0077a3;
            font-size: 28px; line-height: 32px;
        }
        .header .top-info {
            font-size: 14px; color: #333; text-align: right;
            display: flex; align-items: center; gap: 24px;
        }
        .header .top-info span {display: flex; align-items: center; gap: 7px;}
        .header .top-info .worktext {display:flex; flex-direction:column; line-height:1.3;}
        .header .hotline {color: #e74c3c; font-weight: bold; font-size: 18px;}
        .header .btn {
            background: #0099cc; color: #fff; padding: 8px 16px; border-radius: 22px;
            text-decoration: none; font-weight: bold; display: inline-flex; align-items: center; gap: 5px;
        }
        .header .btn.alt { background:#33b7ff; }

        /* KHÔNG còn .navbar ở đây để tránh trùng với includes/navbar.php */

        /* layout gợi ý */
        .main-content {display: flex; margin: 40px 7% 20px 7%; min-height: 500px;}
        .left-content {flex: 2; margin-right: 45px;}
        .right-content {flex: 1; background: #eaf6ff; border-radius: 10px; padding: 15px 20px; min-width: 250px;}

        @media (max-width: 900px) {
            .main-content { flex-direction: column; margin: 30px 3%; }
            .left-content { margin-right: 0; }
            .right-content { margin-top: 25px; }
            .header { flex-direction: column; align-items: flex-start; }
            .header .top-info { flex-direction: column; gap: 10px; margin-top: 10px; }
        }
    </style>
</head>
<body>
    <div class="header">
        <div class="logo">
            <img src="/HeThongChamSocCaKoi/assets/images/logo_koi.png" alt="logo" onerror="this.style.display='none'">
            <span>KOI CARE SYSTEM</span>
        </div>
        <div class="top-info">
            <span class="worktime" style="align-items:center;">
                <img src="https://img.icons8.com/material-sharp/20/0099cc/phone.png" alt="phone" style="margin-right:5px; margin-left:-7px;">
                <span class="hotline">099998888</span>
                <span class="worktext">
                    Làm việc từ T2 - CN
                    <span style="font-weight:bold; font-size:15px;">7:00 AM - 7:00 PM</span>
                </span>
            </span>

            <?php if ($role === 'customer' || $role === 'guest'): ?>
            <span>
                <img src="https://img.icons8.com/ios-filled/22/0099cc/calendar--v1.png" style="vertical-align: middle;">
                <a href="/HeThongChamSocCaKoi/frontend/tools/salt_calc.php" class="btn">TÍNH LƯỢNG MUỐI</a>
            </span>
            <?php endif; ?>

            <?php if ($role === 'customer' || $role === 'shop' || $role === 'admin'): ?>
            <span>
                <a href="/HeThongChamSocCaKoi/frontend/shop/cart.php" class="btn alt">
                    GIỎ HÀNG
                    <img src="https://img.icons8.com/ios-glyphs/18/ffffff/shopping-cart.png" style="vertical-align: middle;">
                </a>
            </span>
            <?php endif; ?>
        </div>
    </div>

    <script>
    // nếu có dropdown user ở navbar, click ngoài sẽ đóng (an toàn, không lỗi khi không có menu)
    document.addEventListener('click', function(e) {
        var menu = document.getElementById('navbarUserDropdown');
        if (menu && !menu.contains(e.target)) menu.style.display = 'none';
    });
    </script>
