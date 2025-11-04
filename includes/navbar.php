<?php
// Đảm bảo session
if (session_status() === PHP_SESSION_NONE) session_start();
$avatar = !empty($_SESSION['avatar'])
    ? $_SESSION['avatar']
    : 'https://ui-avatars.com/api/?name=' . urlencode($_SESSION['full_name'] ?? $_SESSION['username'] ?? 'User');
$user_fullname = $_SESSION['full_name'] ?? $_SESSION['username'] ?? 'Khách hàng';
$active_menu = $active_menu ?? ''; // trang có thể set trước khi include
?>
<style>
.navbar-customer {
    background:#0099cc; padding:0; min-height:48px;
    display:flex; align-items:center; justify-content:center; position:relative;
}
.navbar-customer-menu {display:flex; align-items:center; flex:1; justify-content:center;}
.navbar-customer-menu a {
    color:#fff; text-decoration:none; margin:0 14px; font-weight:bold; font-size:16px;
    padding:14px 0 13px 0; border-bottom:3px solid transparent; transition:border-color .2s;
}
.navbar-customer-menu a.active, .navbar-customer-menu a:hover {border-bottom:3px solid #fff;}

.navbar-customer-user {display:flex; align-items:center; position:absolute; right:28px; top:4px;}
.navbar-customer-user img {
    width:36px; height:36px; border-radius:50%; border:2px solid #fff; object-fit:cover; margin-right:8px; background:#fff;
}
.navbar-customer-user span {color:#fff; font-weight:bold; font-size:16px; cursor:pointer;}

.navbar-user-dropdown {
    display:none; position:absolute; right:0; top:45px; background:#fff; box-shadow:0 8px 24px #0002;
    border-radius:8px; min-width:180px; z-index:9999; text-align:left;
}
.navbar-user-dropdown a {
    display:block; color:#0099cc; padding:12px 18px; font-weight:normal; border-bottom:1px solid #eee; text-decoration:none;
}
.navbar-user-dropdown a:last-child {border-bottom:none; color:#e74c3c;}
.navbar-user-dropdown a:hover {background:#f7f7f7;}
</style>

<div class="navbar-customer">
  <div class="navbar-customer-menu">
    <a href="/HeThongChamSocCaKoi/frontend/dashboards/dashboard.php"                      class="<?= $active_menu==='home' ? 'active' : '' ?>">Trang chủ</a>
    <a href="/HeThongChamSocCaKoi/frontend/customer/ponds.php"            class="<?= $active_menu==='ponds' ? 'active' : '' ?>">Hồ cá của tôi</a>
    <a href="/HeThongChamSocCaKoi/frontend/customer/kois.php"             class="<?= $active_menu==='kois' ? 'active' : '' ?>">Cá Koi của tôi</a>
    <a href="/HeThongChamSocCaKoi/frontend/customer/water_params.php"     class="<?= $active_menu==='water' ? 'active' : '' ?>">Thông số nước</a>
    <a href="/HeThongChamSocCaKoi/frontend/customer/salt_calculations.php"      class="<?= $active_menu==='salt' ? 'active' : '' ?>">Tính muối</a>
    <a href="/HeThongChamSocCaKoi/frontend/customer/feeding_schedules.php" class="<?= $active_menu==='feeding' ? 'active' : '' ?>">Đặt lịch cho ăn</a>
    <a href="/HeThongChamSocCaKoi/frontend/shop/products.php"              class="<?= $active_menu==='products' ? 'active' : '' ?>">Sản phẩm</a>
    <a href="/HeThongChamSocCaKoi/frontend/customer/news.php"        class="<?= $active_menu==='feeding' ? 'active' : '' ?>">Đặt lịch cho ăn</a>
    <a href="/HeThongChamSocCaKoi/frontend/admin/users_management.php"      class="<?= $active_menu==='admin' ? 'active' : '' ?>">Quản trị</a>
  </div>

  <div class="navbar-customer-user" onclick="toggleUserDropdown(event)">
    <img src="<?= htmlspecialchars($avatar) ?>?v=<?= time() ?>" alt="avatar">
    <span><?= htmlspecialchars($user_fullname) ?></span>
    <div id="navbarUserDropdown" class="navbar-user-dropdown">
        <a href="/HeThongChamSocCaKoi/frontend/users/profile.php">Thông tin cá nhân</a>
        <?php if (!empty($_SESSION['username'])): ?>
          <a href="/HeThongChamSocCaKoi/backend/api/auth/logout.php">Đăng xuất</a>
        <?php else: ?>
          <a href="/HeThongChamSocCaKoi/frontend/auth/login.php">Đăng nhập</a>
        <?php endif; ?>
    </div>
  </div>
</div>

<script>
function toggleUserDropdown(event) {
  event.stopPropagation();
  var dropdown = document.getElementById('navbarUserDropdown');
  dropdown.style.display = dropdown.style.display === 'block' ? 'none' : 'block';
}
window.addEventListener('click', function() {
  var dropdown = document.getElementById('navbarUserDropdown');
  if (dropdown) dropdown.style.display = 'none';
});
</script>
