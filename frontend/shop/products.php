<?php
// D:\Xampp\htdocs\HeThongChamSocCaKoi\frontend\shop\products.php
require_once '../../includes/check_login.php';

// Chỉ cho phép Admin / Shop truy cập
$role = $_SESSION['role'] ?? 'Customer';
if (!in_array($role, ['Admin', 'Shop'], true)) {
    // Cách 1: chuyển hướng về trang mua sắm dành cho khách
    header('Location: /HeThongChamSocCaKoi/frontend/customer/shopping/products.php');
    exit;

    /*
    // Hoặc Cách 2: trả về 403 + thông báo (nếu anh thích)
    header('HTTP/1.1 403 Forbidden');
    echo 'Bạn không có quyền truy cập vào khu vực quản trị sản phẩm.';
    exit;
    */
}

$page_title = "Quản lý sản phẩm - KoiCare Shop";
include "../../includes/header.php";
include "../../includes/navbar.php";
?>
<link rel="stylesheet" href="/HeThongChamSocCaKoi/assets/css/shop/products.css">


<div class="shop-admin-page">
  <div class="shop-admin-inner">

    <!-- Header quản trị -->
    <header class="shop-admin-header">
      <div class="header-left">
        <h1 class="page-title">Quản lý sản phẩm</h1>
        <p class="page-subtitle">
          Theo dõi danh mục, tồn kho và tình trạng hiển thị sản phẩm trên KoiCare Shop.
        </p>
      </div>
      <div class="header-right">
        <div class="header-stat">
          <span class="stat-label">Tổng sản phẩm</span>
          <span class="stat-value" id="stat-total-products">—</span>
        </div>
        <div class="header-stat">
          <span class="stat-label">Đang hiển thị</span>
          <span class="stat-value muted" id="stat-active-products">—</span>
        </div>
        <?php if (in_array($_SESSION['role'] ?? 'Customer', ['Admin','Shop'])): ?>
          <button type="button" class="btn primary" onclick="openProductForm('add')">
            + Thêm sản phẩm
          </button>
        <?php endif; ?>
      </div>
    </header>

    <!-- Layout 2 cột: bộ lọc bên trái, danh sách bên phải -->
    <section class="shop-admin-body">
      <aside class="admin-filters">
        <h3>Bộ lọc nhanh</h3>
        <button type="button" class="filter-pill is-active">
          Tất cả sản phẩm
        </button>
        <button type="button" class="filter-pill">
          Sắp hết hàng
        </button>
        <button type="button" class="filter-pill">
          Hết hàng
        </button>
        <div class="filter-divider"></div>
        <p class="filter-hint">
          Dùng ô tìm kiếm và bộ lọc chi tiết để thu hẹp danh sách sản phẩm.
        </p>
      </aside>

      <main class="admin-main">
        <div id="products-panel" class="products-panel">
          <!-- Thanh công cụ lọc / sắp xếp -->
          <div class="products-toolbar">
            <div class="toolbar-search">
              <label class="toolbar-field">
                <span class="field-label">Tìm kiếm</span>
                <input type="text" id="search-input" placeholder="Tên, mô tả, mã sản phẩm...">
              </label>

              <label class="toolbar-field">
                <span class="field-label">Danh mục</span>
                <select id="category-filter">
                  <option value="">Tất cả loại</option>
                </select>
              </label>

              <label class="toolbar-field">
                <span class="field-label">Sắp xếp</span>
                <select id="sort-select">
                  <option value="ProductID|DESC">Mới nhất</option>
                  <option value="Price|ASC">Giá tăng dần</option>
                  <option value="Price|DESC">Giá giảm dần</option>
                  <option value="Name|ASC">Tên A-Z</option>
                  <option value="Stock|DESC">Tồn kho nhiều</option>
                </select>
              </label>
            </div>

            <div class="toolbar-extra">
              <span class="toolbar-result" id="toolbar-result">Đang tải dữ liệu...</span>
            </div>
          </div>

          <!-- Danh sách sản phẩm (dạng “card-row” quản trị) -->
          <div id="products-grid" class="products-grid"></div>

          <div class="pagination">
            <button id="prev-page" class="btn ghost small">«</button>
            <span id="page-info">Trang 1 / 1</span>
            <button id="next-page" class="btn ghost small">»</button>
          </div>
        </div>
      </main>
    </section>
  </div>
</div>

<!-- Modal thêm / sửa sản phẩm -->
<div id="product-form-modal">
  <div class="modal-content product-modal">
    <button class="close-btn" onclick="closeProductForm()">&times;</button>
    <h3 id="product-form-title"></h3>

    <form id="product-form" enctype="multipart/form-data">
      <input type="hidden" name="ProductID">
      <input type="hidden" name="CurrentImageURL">

      <div class="product-form-body">
        <!-- Cột trái -->
        <div class="product-form-left">
          <label>Loại sản phẩm
            <select name="CategoryID" id="product-category" required></select>
          </label>

          <label>Tên sản phẩm
            <input type="text" name="Name" required placeholder="VD: Thức ăn tăng trưởng cho cá Koi...">
          </label>

          <div class="form-row-2">
            <label>Giá
              <input type="number" step="0.01" name="Price" required>
            </label>
            <label>Tồn kho
              <input type="number" name="Stock" min="0" required>
            </label>
          </div>

          <label>Mô tả
            <textarea name="Description" rows="4"
                      placeholder="Mô tả chi tiết, cách sử dụng, lưu ý cho hồ cá Koi..."></textarea>
          </label>
        </div>

        <!-- Cột phải -->
        <div class="product-form-right">
          <div class="primary-image-block">
            <div class="label-top">Ảnh đại diện</div>
            <div class="primary-preview">
              <img id="primary-image-preview"
                   src="/HeThongChamSocCaKoi/assets/images/default_product.png"
                   alt="Ảnh sản phẩm">
            </div>
            <label class="upload-btn">
              <span>Chọn ảnh đại diện</span>
              <input type="file" name="ImageFile" accept="image/*">
            </label>
            <div class="hint">
              Ảnh rõ nét, tỉ lệ 1:1 hoặc 4:3, dung lượng &lt; 10MB.
            </div>
          </div>

          <div class="media-gallery-block">
            <div class="label-top">Thư viện ảnh / video</div>
            <div id="product-media-list" class="media-list">
              <div class="media-empty">Chưa có media cho sản phẩm này.</div>
            </div>
            <label class="upload-btn">
              <span>Thêm ảnh / video (có thể chọn nhiều)</span>
              <input type="file" name="MediaFiles[]" accept="image/*,video/*" multiple>
            </label>
            <div class="hint">
              Hỗ trợ JPG, PNG, WEBP, MP4, MOV,... (&lt; 50MB/tệp).
            </div>
          </div>
        </div>
      </div>

      <div class="product-form-footer">
        <button type="button" class="btn ghost" onclick="closeProductForm()">Hủy</button>
        <button type="submit" id="product-form-submit" class="btn primary">Lưu sản phẩm</button>
      </div>
    </form>
  </div>
</div>

<!-- Toast -->
<div id="toast-stack" class="toast-stack"></div>

<script>
  window.role = "<?= $_SESSION['role'] ?? 'Customer' ?>";
</script>
<script src="/HeThongChamSocCaKoi/assets/js/shop/products.js"></script>

<?php include "../../includes/footer.php"; ?>
