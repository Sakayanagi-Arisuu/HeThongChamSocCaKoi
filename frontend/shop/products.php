<?php
require_once '../../includes/check_login.php';
$page_title = "Quản lý sản phẩm";
include "../../includes/header.php";
include "../../includes/navbar.php";
?>
<link rel="stylesheet" href="/HeThongChamSocCaKoi/assets/css/shop/products.css">

<div class="main-content">
  <div id="products-panel">
    <div class="products-toolbar">
      <div class="left">
        <input type="text" id="search-input" placeholder="Tìm theo tên/mô tả...">
        <select id="category-filter"><option value="">Tất cả loại</option></select>
        <select id="sort-select">
          <option value="ProductID|DESC">Mới nhất</option>
          <option value="Price|ASC">Giá tăng dần</option>
          <option value="Price|DESC">Giá giảm dần</option>
          <option value="Name|ASC">Tên A-Z</option>
          <option value="Stock|DESC">Tồn kho nhiều</option>
        </select>
      </div>
      <div class="right">
        <?php if (in_array($_SESSION['role'] ?? 'Customer', ['Admin','Shop'])): ?>
          <a href="javascript:void(0)" class="btn primary" onclick="openProductForm('add')">+ Thêm sản phẩm</a>
        <?php endif; ?>
      </div>
    </div>

    <div id="products-grid"></div>

    <div class="pagination">
      <button id="prev-page" class="btn small">«</button>
      <span id="page-info"></span>
      <button id="next-page" class="btn small">»</button>
    </div>
  </div>
</div>

<!-- Modal add/edit -->
<div id="product-form-modal">
  <div class="modal-content">
    <button class="close-btn" onclick="closeProductForm()">&times;</button>
    <h3 id="product-form-title"></h3>
    <form id="product-form" enctype="multipart/form-data">
      <input type="hidden" name="ProductID">
      <input type="hidden" name="CurrentImageURL">

      <label>Loại sản phẩm
        <select name="CategoryID" id="product-category" required></select>
      </label>

      <label>Tên sản phẩm
        <input type="text" name="Name" required>
      </label>

      <label>Giá
        <input type="number" step="0.01" name="Price" required>
      </label>

      <label>Tồn kho
        <input type="number" name="Stock" min="0" required>
      </label>

      <label>Mô tả
        <textarea name="Description" rows="4"></textarea>
      </label>

      <div class="image-field">
        Ảnh hiện tại: <span id="product-current-image">—</span>
        <label>Chọn ảnh mới <input type="file" name="ImageFile" accept="image/*"></label>
      </div>

      <button type="submit" id="product-form-submit" class="btn primary">Lưu</button>
    </form>
  </div>
</div>

<!-- Toast -->
<div id="toast-stack" class="toast-stack"></div>
<!-- Modal mua ngay -->
<div id="buy-modal" class="buy-modal">
  <div class="modal-content">
    <button class="close-btn" onclick="closeBuyModal()">&times;</button>
    <h3>Xác nhận mua hàng</h3>
    <div class="buy-body">
      <img id="buy-img" src="" alt="">
      <div class="buy-info">
        <div id="buy-name" class="buy-name"></div>
        <div id="buy-price" class="buy-price"></div>
        <label for="buy-quantity">Số lượng:</label>
        <input type="number" id="buy-quantity" min="1" value="1">
        <div id="buy-total" class="buy-total"></div>
      </div>
    </div>
    <button class="btn primary" onclick="confirmBuyNow()">Xác nhận mua</button>
  </div>
</div>

<script>
  window.role = "<?= $_SESSION['role'] ?? 'Customer' ?>";
</script>
<script src="/HeThongChamSocCaKoi/assets/js/shop/products.js"></script>
<?php include "../../includes/footer.php"; ?>
