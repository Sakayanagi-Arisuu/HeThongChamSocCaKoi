<?php
// D:\Xampp\htdocs\HeThongChamSocCaKoi\frontend\customer\shopping\products.php
require_once '../../../includes/check_login.php';
$page_title = "KoiCare Shop - Sản phẩm cho hồ Koi";
include "../../../includes/header.php";
include "../../../includes/navbar.php";
?>
<link rel="stylesheet" href="/HeThongChamSocCaKoi/assets/css/customer/shopping.css">

<div class="shop-page">
  <div class="main-content">
    <div id="products-panel">
      <div class="products-toolbar">
        <div class="left">
          <input type="text" id="search-input" placeholder="Tìm theo tên / mô tả sản phẩm...">
          <select id="category-filter">
            <option value="">Tất cả loại</option>
          </select>
          <select id="sort-select">
            <option value="ProductID|DESC">Mới nhất</option>
            <option value="Price|ASC">Giá tăng dần</option>
            <option value="Price|DESC">Giá giảm dần</option>
            <option value="Name|ASC">Tên A-Z</option>
            <option value="Stock|DESC">Tồn kho nhiều</option>
          </select>
        </div>
        <div class="right">
          <!-- Chỉ hiển thị thông tin kết quả lọc cho khách -->
          <span id="toolbar-result" class="toolbar-result"></span>
        </div>
      </div>

      <div id="products-grid"></div>

      <div class="pagination">
        <button id="prev-page" class="btn ghost small">«</button>
        <span id="page-info">Trang 1 / 1</span>
        <button id="next-page" class="btn ghost small">»</button>
      </div>
    </div>
  </div>
</div>

<!-- Toast (dùng chung toàn site) -->
<div id="toast-stack" class="toast-stack"></div>

<script>
  // Trang này luôn hoạt động như KHÁCH, kể cả tài khoản Admin/Shop
  window.role = "Customer";
</script>
<script src="/HeThongChamSocCaKoi/assets/js/shop/products.js"></script>

<?php include "../../../includes/footer.php"; ?>
