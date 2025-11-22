<?php
if (session_status() === PHP_SESSION_NONE) session_start();
require_once '../../includes/db.php';

if (!isset($_SESSION['username'])) {
  header('Location: /HeThongChamSocCaKoi/frontend/account/login.php');
  exit;
}

$page_title = "Sản phẩm yêu thích - KoiLover";
include '../../includes/header.php';
?>
<link rel="stylesheet" href="/HeThongChamSocCaKoi/assets/css/shop/wishlist.css">

<div class="wishlist-page">
  <h1>Sản phẩm yêu thích</h1>
  <p>Lưu lại những sản phẩm bạn quan tâm để dễ dàng mua sau này.</p>

  <div id="wishlist-grid" class="wishlist-grid">
    <!-- render bằng JS -->
  </div>

  <div id="wishlist-empty" class="wishlist-empty" style="display:none;">
    <img src="https://img.icons8.com/clouds/300/hearts.png" alt="Empty wishlist">
    <p>Bạn chưa thêm sản phẩm nào vào danh sách yêu thích.</p>
    <a href="/HeThongChamSocCaKoi/frontend/shop/products.php" class="btn primary">Tiếp tục mua sắm</a>
  </div>
</div>

<div id="toast-stack" class="toast-stack"></div>

<?php include '../../includes/footer.php'; ?>

<script src="/HeThongChamSocCaKoi/assets/js/shop/products.js"></script>
<script src="/HeThongChamSocCaKoi/assets/js/shop/wishlist.js"></script>
</body>
</html>
