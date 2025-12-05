<?php
// Đảm bảo session
if (session_status() === PHP_SESSION_NONE) session_start();

// Kết nối DB để (tuỳ chọn) lấy số sản phẩm trong giỏ
require_once __DIR__ . '/db.php';

// Thông tin user
$avatar = !empty($_SESSION['avatar'])
    ? $_SESSION['avatar']
    : 'https://ui-avatars.com/api/?name=' . urlencode($_SESSION['full_name'] ?? $_SESSION['username'] ?? 'User');

$user_fullname = $_SESSION['full_name'] ?? $_SESSION['username'] ?? 'Khách Koi Lover';
$role          = $_SESSION['role'] ?? 'Customer';
$username      = $_SESSION['username'] ?? null;

// Menu đang active (trang có thể set trước khi include)
$active_menu = $active_menu ?? '';

// Xác định trạng thái active cho mục "Công cụ"
$tools_active = in_array($active_menu, ['tools', 'water', 'salt', 'feeding']) ? 'is-active' : '';

// Đếm số mặt hàng khác nhau trong giỏ
$cart_count = 0;
if (!empty($username) && isset($conn)) {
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
/* ====== NAVBAR KOICARE - BRIGHT THEME ====== */

:root {
    --kc-primary: #0ea5e9;          /* xanh nước tươi */
    --kc-primary-soft: #e0f2fe;     /* nền xanh nhạt */
    --kc-accent: #f97316;           /* cam Koi */
    --kc-accent-soft: #ffedd5;      /* cam nhạt */
    --kc-bg-nav: #ffffff;
    --kc-text: #0f172a;
    --kc-muted: #6b7280;
}

/* Khung navbar */
.kc-main-nav {
    position: relative;
    z-index: 900;
    background: var(--kc-bg-nav);
    color: var(--kc-text);
    border-bottom: 1px solid #e5e7eb;
    box-shadow: 0 8px 20px rgba(15,23,42,0.06);
}

/* Hiệu ứng ánh sáng nhẹ */
.kc-main-nav::before {
    content: "";
    position: absolute;
    inset: 0;
    pointer-events: none;
    background:
      radial-gradient(circle at 0% 0%, rgba(56,189,248,0.18), transparent 55%),
      radial-gradient(circle at 100% 0%, rgba(249,115,22,0.12), transparent 55%);
    opacity: 0.8;
}
.kc-main-nav::after {
    content: "";
    position: absolute;
    inset: 0;
    pointer-events: none;
    background: linear-gradient(to bottom, rgba(248,250,252,0.1), transparent 40%);
}

/* Lớp nội dung */
.kc-nav-shell {
    position: relative;
    max-width: 1280px;
    margin: 0 auto;
    padding: 8px 18px;
    display: flex;
    align-items: center;
    gap: 14px;
}

/* ==== Brand / logo ==== */
.kc-nav-left {
    display: flex;
    align-items: center;
    gap: 10px;
}

.kc-nav-brand {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    text-decoration: none;
    color: var(--kc-text);
}

.kc-nav-logo-circle {
    width: 38px;
    height: 38px;
    border-radius: 999px;
    background: radial-gradient(circle at 30% 10%, #f97316, #fb923c 55%, #f59e0b 90%);
    display:flex;
    align-items:center;
    justify-content:center;
    color:#fff;
    font-size:20px;
    box-shadow: 0 0 0 3px #e0f2fe;
}

.kc-nav-brand-text {
    display:flex;
    flex-direction:column;
}
.kc-nav-brand-text strong {
    font-size:18px;
    letter-spacing: .03em;
}
.kc-nav-brand-text span {
    font-size:18px;
    color:#0284c7;
    font-weight:700;
    margin-left:2px;
}
.kc-nav-brand-text small {
    font-size:11px;
    color: var(--kc-muted);
    margin-top: -2px;
}

/* ==== MENU chính ==== */
.kc-nav-center {
    flex:1;
    display:flex;
    justify-content:center;
}

.kc-nav-menu {
    list-style:none;
    margin:0;
    padding:0;
    display:flex;
    align-items:center;
    gap: 12px;
    font-size:14px;
    font-weight:500;
}

.kc-nav-link {
    position:relative;
    text-decoration:none;
    color: var(--kc-text);
    padding:7px 11px;
    border-radius:999px;
    display:inline-flex;
    align-items:center;
    gap:5px;
    transition: background .18s ease, color .18s ease, transform .1s ease, box-shadow .12s ease;
    background: transparent;
}

.kc-nav-link-icon {
    font-size:15px;
}

.kc-nav-link span {
    white-space:nowrap;
}

.kc-nav-link:hover {
    background: var(--kc-primary-soft);
    color:#0f172a;
    transform: translateY(-1px);
    box-shadow:0 4px 10px rgba(148,163,184,0.3);
}

.kc-nav-link.is-active {
    background: var(--kc-primary);
    color: #f9fafb;
    box-shadow: 0 8px 16px rgba(56,189,248,0.45);
}

/* ==== Item có dropdown (Công cụ) ==== */
.kc-nav-item-tools {
    position: relative;
}
.kc-nav-link-tools {
    padding-right: 20px;
}
.kc-nav-link-tools::after {
    content: "▾";
    font-size: 11px;
    margin-left: 3px;
    opacity: 0.8;
}

/* Submenu */
.kc-nav-submenu {
    position:absolute;
    top:110%;
    left:0;
    min-width:210px;
    background:#ffffff;
    border-radius: 12px;
    box-shadow: 0 16px 40px rgba(15,23,42,0.16);
    padding: 6px 0;
    border: 1px solid #e5e7eb;
    display:none;
    z-index: 9999;
}
.kc-nav-submenu::before {
    content:"";
    position:absolute;
    top:-7px;
    left:24px;
    border-width:0 7px 7px 7px;
    border-style:solid;
    border-color:transparent transparent #ffffff transparent;
}
.kc-nav-submenu a {
    display:block;
    padding:8px 14px;
    font-size:13px;
    color:#0f172a;
    text-decoration:none;
}
.kc-nav-submenu a span {
    margin-right:6px;
}
.kc-nav-submenu a:hover {
    background:#f3f4f6;
}
.kc-nav-submenu a.is-sub-active {
    background: var(--kc-primary-soft);
    font-weight:600;
}

/* Hover hiển thị submenu trên desktop */
@media (min-width: 1025px) {
    .kc-nav-item-tools:hover .kc-nav-submenu {
        display:block;
    }
}

/* ==== Khu vực user + cart ==== */
.kc-nav-right {
    display:flex;
    align-items:center;
    gap:10px;
}

/* Giỏ hàng */
.kc-nav-cart {
    position:relative;
    text-decoration:none;
    border-radius:999px;
    padding:5px 10px;
    border:1px solid #e5e7eb;
    display:flex;
    align-items:center;
    gap:6px;
    font-size:13px;
    color:#0f172a;
    background:#ffffff;
}
.kc-nav-cart:hover {
    background:#f1f5f9;
    box-shadow:0 4px 10px rgba(148,163,184,0.25);
}
.kc-nav-cart-icon {
    font-size:18px;
}
.kc-nav-cart-badge {
    position:absolute;
    top:-4px;
    right:-4px;
    background:#ef4444;
    color:#fff;
    border-radius:999px;
    font-size:10px;
    padding:1px 6px;
    min-width:18px;
    text-align:center;
    box-shadow:0 0 0 2px #ffffff;
}

/* User */
.kc-nav-user {
    position:relative;
    display:flex;
    align-items:center;
    gap:8px;
    cursor:pointer;
}

.kc-nav-user-avatar {
    width:32px;
    height:32px;
    border-radius:999px;
    overflow:hidden;
    border:2px solid #e0f2fe;
    box-shadow:0 0 0 2px rgba(148,163,184,0.25);
    background:#fff;
}
.kc-nav-user-avatar img {
    width:100%; height:100%; object-fit:cover;
}

.kc-nav-user-name {
    font-size:13px;
    font-weight:600;
    max-width:140px;
    white-space:nowrap;
    text-overflow:ellipsis;
    overflow:hidden;
}
.kc-nav-user-chevron {
    font-size:12px;
    opacity:.8;
}

/* Dropdown user */
.kc-nav-user-menu {
    position:absolute;
    right:0;
    top:110%;
    min-width:210px;
    background:#ffffff;
    border-radius:12px;
    box-shadow:0 18px 40px rgba(15,23,42,0.18);
    padding:6px 0;
    display:none;
    z-index:9999;
    border:1px solid #e5e7eb;
}

.kc-nav-user-menu::before {
    content:"";
    position:absolute;
    top:-6px;
    right:20px;
    border-width:0 6px 6px 6px;
    border-style:solid;
    border-color:transparent transparent #ffffff transparent;
}

.kc-nav-user-menu a {
    display:flex;
    align-items:center;
    gap:6px;
    color:#0f172a;
    text-decoration:none;
    padding:8px 14px;
    font-size:13px;
}
.kc-nav-user-menu a:hover {
    background:#f3f4f6;
}
.kc-nav-user-menu a.is-danger {
    color:#b91c1c;
}

/* Toggle mobile */
.kc-nav-toggle {
    display:none;
    margin-left:auto;
    border:none;
    background:#e0f2fe;
    border-radius:999px;
    padding:6px 9px;
    color:#0f172a;
    cursor:pointer;
    box-shadow:0 1px 4px rgba(148,163,184,0.6);
}
.kc-nav-toggle span {
    font-size:18px;
}

/* ===== RESPONSIVE ===== */
@media (max-width: 1024px) {
    .kc-nav-shell {
        padding:8px 12px;
    }
    .kc-nav-center {
        order:3;
        width:100%;
        justify-content:flex-start;
    }
    .kc-nav-menu {
        display:none;
        flex-wrap:wrap;
        justify-content:flex-start;
        margin-top:6px;
        padding-bottom:6px;
    }
    .kc-nav-menu.is-open {
        display:flex;
    }
    .kc-nav-right {
        margin-left:auto;
    }
    .kc-nav-toggle {
        display:flex;
    }

    /* Submenu trên mobile: dạng dropdown mở/đóng bằng JS */
    .kc-nav-item-tools {
        position:relative;
    }
    .kc-nav-submenu {
        position:relative;
        top:auto;
        left:auto;
        box-shadow:none;
        border-radius:10px;
        border:1px solid #e5e7eb;
        margin-top:4px;
    }
    .kc-nav-submenu::before {
        display:none;
    }
}

@media (max-width: 640px) {
    .kc-nav-brand-text small {
        display:none;
    }
    .kc-nav-brand-text strong {
        font-size:16px;
    }
    .kc-nav-brand-text span {
        font-size:16px;
    }
    .kc-nav-cart span:not(.kc-nav-cart-badge) {
        display:none;
    }
}
</style>

<nav class="kc-main-nav">
  <div class="kc-nav-shell">
    <!-- Brand -->
    <div class="kc-nav-left">
      <a href="/HeThongChamSocCaKoi/frontend/dashboards/dashboard.php" class="kc-nav-brand">
        <div class="kc-nav-logo-circle">🐟</div>
        <div class="kc-nav-brand-text">
          <div>
            <strong>KoiCare</strong><span>S</span>
          </div>
          <small>Chăm sóc & mua sắm cho hồ cá Koi</small>
        </div>
      </a>
    </div>

    <!-- Nút mobile -->
    <button class="kc-nav-toggle" type="button" id="kcNavToggle">
      <span>☰</span>
    </button>

    <!-- Menu chính -->
    <div class="kc-nav-center">
      <ul class="kc-nav-menu" id="kcNavMenu">
        <li>
          <a href="/HeThongChamSocCaKoi/frontend/dashboards/dashboard.php"
             class="kc-nav-link <?= $active_menu==='home' ? 'is-active' : '' ?>">
            <span class="kc-nav-link-icon">🏠</span><span>Trang chủ</span>
          </a>
        </li>
        <li>
          <a href="/HeThongChamSocCaKoi/frontend/customer/ponds.php"
             class="kc-nav-link <?= $active_menu==='ponds' ? 'is-active' : '' ?>">
            <span class="kc-nav-link-icon">🏞️</span><span>Hồ cá</span>
          </a>
        </li>
        <li>
          <a href="/HeThongChamSocCaKoi/frontend/customer/kois.php"
             class="kc-nav-link <?= $active_menu==='kois' ? 'is-active' : '' ?>">
            <span class="kc-nav-link-icon">🐠</span><span>Cá Koi</span>
          </a>
        </li>

        <!-- 🧰 CÔNG CỤ: gộp Thông số nước + Tính muối + Tính thức ăn -->
        <li class="kc-nav-item-tools">
          <button type="button"
                  class="kc-nav-link kc-nav-link-tools <?= $tools_active ?>">
            <span class="kc-nav-link-icon">🧰</span><span>Công cụ</span>
          </button>
          <div class="kc-nav-submenu" id="kcToolsMenu">
            <a href="/HeThongChamSocCaKoi/frontend/customer/water_para.php"
               class="<?= $active_menu==='water' ? 'is-sub-active' : '' ?>">
              <span>💧</span><span>Thông số nước</span>
            </a>
            <a href="/HeThongChamSocCaKoi/frontend/customer/salt.php"
               class="<?= $active_menu==='salt' ? 'is-sub-active' : '' ?>">
              <span>🧂</span><span>Tính muối</span>
            </a>
            <a href="/HeThongChamSocCaKoi/frontend/customer/feeding.php"
               class="<?= $active_menu==='feeding' ? 'is-sub-active' : '' ?>">
              <span>🍚</span><span>Tính lượng thức ăn</span>
            </a>
            <a href="/HeThongChamSocCaKoi/frontend/ai-detect/health-check.php"
              class="<?= $active_menu==='ai-detect' ? 'is-sub-active' : '' ?>">
              <span>🤖</span><span>AI Kiểm tra sức khỏe</span>
            </a>
          </div>
        </li>

        <li>
          <a href="/HeThongChamSocCaKoi/frontend/shop/products.php"
             class="kc-nav-link <?= $active_menu==='products' ? 'is-active' : '' ?>">
            <span class="kc-nav-link-icon">🛍️</span><span>Sản phẩm</span>
          </a>
        </li>
        <li>
          <a href="/HeThongChamSocCaKoi/frontend/community/index.php"
             class="kc-nav-link <?= $active_menu==='news' ? 'is-active' : '' ?>">
            <span class="kc-nav-link-icon">👥</span><span>Cộng đồng Koi</span>
          </a>
        </li>
        <?php if (in_array($role, ['Admin', 'Shop'])): ?>
        <li>
          <a href="/HeThongChamSocCaKoi/frontend/admin/dashboard.php"
             class="kc-nav-link <?= $active_menu==='admin' ? 'is-active' : '' ?>">
            <span class="kc-nav-link-icon">⚙️</span><span>Quản trị</span>
          </a>
        </li>
        <?php endif; ?>
      </ul>
    </div>

    <!-- User + cart -->
    <div class="kc-nav-right">
      <!-- Giỏ hàng -->
      <a href="/HeThongChamSocCaKoi/frontend/shop/cart.php" class="kc-nav-cart" title="Giỏ hàng">
        <span class="kc-nav-cart-icon">🛒</span>
        <span>Giỏ hàng</span>
        <?php if ($cart_count > 0): ?>
          <span class="kc-nav-cart-badge" id="kcCartBadge"><?= $cart_count ?></span>
        <?php endif; ?>
      </a>

      <!-- User -->
      <div class="kc-nav-user" id="kcNavUser">
        <div class="kc-nav-user-avatar">
          <img src="<?= htmlspecialchars($avatar) ?>" alt="avatar">
        </div>
        <div class="kc-nav-user-name">
          <?= htmlspecialchars($user_fullname) ?>
        </div>
        <div class="kc-nav-user-chevron">▾</div>

        <div class="kc-nav-user-menu" id="kcNavUserMenu">
          <a href="/HeThongChamSocCaKoi/frontend/users/profile.php">
            <span>👤</span><span>Thông tin cá nhân</span>
          </a>
          <a href="/HeThongChamSocCaKoi/frontend/shop/orders.php">
            <span>📦</span><span>Đơn hàng của tôi</span>
          </a>
          <a href="/HeThongChamSocCaKoi/frontend/users/wallet.php">
            <span>🛒</span><span>Ví của tôi</span>
          </a>
          <?php if (!empty($_SESSION['username'])): ?>
            <a href="/HeThongChamSocCaKoi/backend/api/auth/logout.php" class="is-danger">
              <span>🚪</span><span>Đăng xuất</span>
            </a>
          <?php else: ?>
            <a href="/HeThongChamSocCaKoi/frontend/auth/login.php" class="is-danger">
              <span>🔐</span><span>Đăng nhập</span>
            </a>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </div>
</nav>

<script>
(function() {
  const user     = document.getElementById('kcNavUser');
  const userMenu = document.getElementById('kcNavUserMenu');
  const toggle   = document.getElementById('kcNavToggle');
  const navMenu  = document.getElementById('kcNavMenu');
  const toolsBtn = document.querySelector('.kc-nav-link-tools');
  const toolsMenu= document.getElementById('kcToolsMenu');

  // Dropdown user
  if (user && userMenu) {
    user.addEventListener('click', function(e) {
      e.stopPropagation();
      const isOpen = userMenu.style.display === 'block';
      userMenu.style.display = isOpen ? 'none' : 'block';
      if (toolsMenu) toolsMenu.style.display = ''; // đóng tools khi mở user
    });

    window.addEventListener('click', function() {
      userMenu.style.display = 'none';
    });
  }

  // Toggle menu mobile
  if (toggle && navMenu) {
    toggle.addEventListener('click', function(e) {
      e.stopPropagation();
      navMenu.classList.toggle('is-open');
    });

    window.addEventListener('click', function() {
      navMenu.classList.remove('is-open');
    });
  }

  // Dropdown "Công cụ" (đặc biệt trên mobile)
  if (toolsBtn && toolsMenu) {
    toolsBtn.addEventListener('click', function(e) {
      // Trên desktop: để mặc định hover; dưới 1024px: dùng click
      if (window.innerWidth <= 1024) {
        e.preventDefault();
        e.stopPropagation();
        const isOpen = toolsMenu.style.display === 'block';
        toolsMenu.style.display = isOpen ? 'none' : 'block';
      }
    });

    window.addEventListener('click', function() {
      if (window.innerWidth <= 1024) {
        toolsMenu.style.display = 'none';
      }
    });
  }
})();
</script>
