<?php
// D:\Xampp\htdocs\HeThongChamSocCaKoi\frontend\shop\wishlist.php
if (session_status() === PHP_SESSION_NONE) session_start();
require_once '../../../includes/db.php';
require_once '../../../includes/check_login.php';
$username = $_SESSION['username'] ?? null;
if (!$username) {
  header('Location: /HeThongChamSocCaKoi/frontend/account/login.php');
  exit;
}

// Lấy thông tin user để chào + dùng sau nếu muốn
$uStmt = $conn->prepare("SELECT UserID, FullName FROM Users WHERE Username=? LIMIT 1");
$uStmt->bind_param("s", $username);
$uStmt->execute();
$user = $uStmt->get_result()->fetch_assoc();
$uStmt->close();

$fullName   = $user['FullName'] ?? '';
$page_title = "Sản phẩm yêu thích - KoiCare Shop";
?>
<!DOCTYPE html>
<html lang="vi">
<head>
  <meta charset="UTF-8">
  <title><?= htmlspecialchars($page_title) ?></title>
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
<link rel="stylesheet" href="/HeThongChamSocCaKoi/assets/css/shop/wishlist.css">
<link rel="stylesheet" href="/HeThongChamSocCaKoi/assets/css/shop/customer-commerce.css?v=<?= filemtime(__DIR__ . '/../../../assets/css/shop/customer-commerce.css') ?>">
<link rel="stylesheet" href="/HeThongChamSocCaKoi/assets/css/shop/customer-flow.css?v=<?= filemtime(__DIR__ . '/../../../assets/css/shop/customer-flow.css') ?>">
</head>
<body>

<?php include '../../../includes/header.php'; ?>

<nav class="flow-quick-nav" aria-label="Điều hướng mua sắm cá nhân">
  <a class="flow-home-link" href="/HeThongChamSocCaKoi/frontend/customer/shopping/products.php"><i class="fas fa-arrow-left"></i> Tiếp tục mua sắm</a>
  <div class="flow-nav-group">
    <a class="active" href="/HeThongChamSocCaKoi/frontend/customer/shopping/wishlist.php"><i class="far fa-heart"></i> Yêu thích</a>
    <a href="/HeThongChamSocCaKoi/frontend/customer/shopping/cart.php"><i class="fas fa-cart-shopping"></i> Giỏ hàng</a>
    <a href="/HeThongChamSocCaKoi/frontend/customer/shopping/orders.php"><i class="fas fa-box"></i> Đơn mua</a>
  </div>
</nav>

<div class="wishlist-page">
  <div class="wishlist-header">
    <h1>Sản phẩm yêu thích</h1>
    <p>
      Xin chào, <?= htmlspecialchars($fullName) ?>.
      Đây là những sản phẩm bạn đã “thả tim” cho hồ Koi của mình.
    </p>
  </div>

  <div class="flow-stat-grid wishlist-stat-grid" aria-label="Tổng quan yêu thích">
    <div class="flow-stat-card">
      <span>Đang lưu</span>
      <strong id="wishlist-stat-total">0</strong>
      <small>Sản phẩm trong danh sách</small>
    </div>
    <div class="flow-stat-card">
      <span>Còn hàng</span>
      <strong id="wishlist-stat-stock">0</strong>
      <small>Có thể thêm vào giỏ ngay</small>
    </div>
    <div class="flow-stat-card">
      <span>Độ quan tâm</span>
      <strong id="wishlist-stat-fav">0</strong>
      <small>Lượt yêu thích từ cộng đồng</small>
    </div>
  </div>

  <div class="wishlist-toolbar">
    <span id="wishlist-count" class="wishlist-count">Đang tải danh sách yêu thích...</span>
    <select id="wishlist-sort" class="wishlist-sort">
      <option value="created_desc">Mới thêm gần đây</option>
      <option value="price_asc">Giá tăng dần</option>
      <option value="price_desc">Giá giảm dần</option>
      <option value="sold_desc">Đã bán nhiều</option>
    </select>
  </div>

  <!-- Khi không có sản phẩm, JS sẽ hiển thị block này -->
  <div id="wishlist-empty" class="wishlist-empty" style="display:none; text-align: center;">
    <img src="https://img.icons8.com/clouds/300/hearts.png" alt="Wishlist trống" style="display: block; margin: 0 auto;">
    <h3>Danh sách yêu thích của bạn đang trống</h3>
    <p>Hãy bấm ❤ ở sản phẩm để lưu lại và so sánh sau.</p>
    <a href="/HeThongChamSocCaKoi/frontend/customer/shopping/products.php" class="btn primary">
      Khám phá sản phẩm
    </a>
</div>

  <!-- Grid sản phẩm yêu thích – sẽ được fill bằng JS -->
  <div id="wishlist-grid" class="wishlist-grid" style="display:none;"></div>
</div>


<!-- Toast stack dùng chung -->
<div id="toast-stack" class="toast-stack"></div>

<?php include '../../../includes/footer.php'; ?>

<script src="/HeThongChamSocCaKoi/assets/js/shop/wishlist.js?v=<?= filemtime(__DIR__ . '/../../../assets/js/shop/wishlist.js') ?>"></script>

</body>
</html>
