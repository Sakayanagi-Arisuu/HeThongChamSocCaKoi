<?php
// D:\Xampp\htdocs\HeThongChamSocCaKoi\frontend\shop\products.php
require_once '../../includes/check_login.php';
$page_title = "KoiCare Shop - Sản phẩm cho hồ Koi";
include "../../includes/header.php";
include "../../includes/navbar.php";
?>
<link rel="stylesheet" href="/HeThongChamSocCaKoi/assets/css/shop/products.css">

<div class="shop-page">

  <!-- Hero shop (hiện đang tắt, có thể bật lại nếu cần) -->
  <!--
  <section class="shop-hero">
    <div class="shop-hero-left">
      <div class="shop-hero-title">KoiCare Shop – Tất cả cho hồ cá Koi của bạn 🐟</div>
      <div class="shop-hero-sub">
        Thức ăn, thiết bị lọc – oxy, thuốc & phụ kiện. Mọi thứ được chọn lọc
        phù hợp cho hệ sinh thái KoiCareS và hồ cá Koi tại Việt Nam.
      </div>
      <div class="shop-hero-badges">
        <div class="hero-badge">
          <span class="icon">💧</span> Tư vấn thông số nước & hệ lọc
        </div>
        <div class="hero-badge">
          <span class="icon">🐠</span> Ưu tiên sức khỏe cá Koi
        </div>
        <div class="hero-badge">
          <span class="icon">🚚</span> Hỗ trợ giao hàng & lắp đặt
        </div>
      </div>
    </div>
    <div class="shop-hero-right">
      <img src="/HeThongChamSocCaKoi/assets/images/hero_koi.jpg"
          alt="Hồ cá Koi KoiCare" loading="lazy">
    </div>
  </section>
  -->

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
          <?php if (in_array($_SESSION['role'] ?? 'Customer', ['Admin','Shop'])): ?>
            <a href="javascript:void(0)" class="btn primary" onclick="openProductForm('add')">+ Thêm sản phẩm</a>
          <?php endif; ?>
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

<!-- Modal thêm / sửa sản phẩm (UI mới) -->
<div id="product-form-modal">
  <div class="modal-content product-modal">
    <button class="close-btn" onclick="closeProductForm()">&times;</button>
    <h3 id="product-form-title"></h3>

    <form id="product-form" enctype="multipart/form-data">
      <input type="hidden" name="ProductID">
      <input type="hidden" name="CurrentImageURL">

      <div class="product-form-body">
        <!-- Cột trái: thông tin cơ bản -->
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
            <textarea name="Description" rows="4" placeholder="Mô tả chi tiết, cách sử dụng, lưu ý cho hồ cá Koi..."></textarea>
          </label>
        </div>

        <!-- Cột phải: hình ảnh & media -->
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
              Hỗ trợ nhiều định dạng ảnh (JPG, PNG, WEBP, HEIC, ...) và video (MP4, MOV, WEBM,...), &lt; 50MB/tệp.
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

<!-- Modal Mua Ngay -->
<div id="buy-modal" class="buy-modal" style="display:none;">
  <div class="modal-content">
    <button class="close-btn" onclick="closeBuyModal()">&times;</button>
    <h3>Xác nhận mua hàng</h3>
    <div class="buy-body">
      <img id="buy-img" src="/HeThongChamSocCaKoi/assets/images/default_product.png" alt="Sản phẩm">
      <div class="buy-info">
        <div id="buy-name" class="buy-name"></div>
        <div id="buy-price" class="buy-price"></div>
        <label for="buy-quantity">Số lượng:</label>
        <input type="number" id="buy-quantity" min="1" value="1">
        <div id="buy-total" class="buy-total"></div>

        <!-- Chọn cổng thanh toán -->
        <div class="buy-method" style="margin-top:10px;">
          <label for="pay-method"><b>Chọn cổng thanh toán:</b></label><br>
          <select id="pay-method" style="padding:5px;width:100%;max-width:260px;">
            <option value="vietqr">💰 VietQR (Chuyển khoản thật qua PayOS)</option>
            <option value="vnpay">💳 VNPay (Môi trường test)</option>
          </select>
        </div>

        <div style="margin-top:20px; display:flex; gap:10px; flex-wrap:wrap;">
          <button class="btn primary" onclick="confirmBuyNow()">Thanh toán</button>
          <button class="btn ghost" onclick="closeBuyModal()">Hủy</button>
        </div>
      </div>
    </div>
  </div>
</div>

<!-- Popup xác nhận thông tin giao hàng -->
<div id="confirm-info-modal" style="display:none;">
  <div class="modal-content">
    <button class="close-btn" onclick="closeConfirmModal()">&times;</button>
    <h3>📦 Xác nhận thông tin giao hàng</h3>

    <label>Họ tên</label>
    <input type="text" id="userFullName" readonly>

    <label>Số điện thoại</label>
    <input type="text" id="userPhone" placeholder="Nhập SĐT...">

    <label>Địa chỉ nhận hàng</label>
    <input type="text" id="userAddress" placeholder="Nhập địa chỉ...">

    <div style="text-align:right;margin-top:15px;">
      <button class="btn primary" onclick="saveUserInfo()">Xác nhận</button>
    </div>
  </div>
</div>

<!-- Loading overlay -->
<div id="global-loading">
  <div class="spinner-container">
    <div class="spinner"></div>
    <div class="logo-text">Koi<span>Lover</span></div>
  </div>
</div>

<script>
  window.role = "<?= $_SESSION['role'] ?? 'Customer' ?>";
</script>
<script src="/HeThongChamSocCaKoi/assets/js/shop/products.js"></script>

<style>
/* Modal mua ngay + loading */
.buy-modal {
  position: fixed; top:0; left:0; width:100%; height:100%;
  background:rgba(15,23,42,0.45);
  display:flex; align-items:center; justify-content:center;
  z-index:9999;
}
.buy-modal .modal-content {
  background:#fff; padding:20px; border-radius:16px;
  width:90%; max-width:520px; position:relative;
  box-shadow:0 20px 55px rgba(15,23,42,0.5);
}
.buy-modal h3 { text-align:center; margin-top:0; }
.buy-body { display:flex; gap:18px; align-items:flex-start; margin-top:10px; }
.buy-body img {
  width:120px; height:120px; border-radius:10px;
  border:1px solid #e5e7eb; object-fit:cover;
}
.buy-info { flex:1; font-size:14px; }
.buy-name { font-weight:700; margin-bottom:4px; }
.buy-price { font-weight:600; color:#b91c1c; margin-bottom:6px; }
.buy-total { margin-top:8px; font-weight:600; }
.buy-modal .close-btn {
  position:absolute; top:10px; right:12px;
  background:none; border:none; font-size:22px; cursor:pointer; color:#9ca3af;
}
.buy-modal .close-btn:hover { color:#111827; }

/* Popup confirm info */
#confirm-info-modal {
  position: fixed; top:0; left:0; width:100%; height:100%;
  background: rgba(15, 23, 42, 0.55);
  display: none; align-items: center; justify-content: center;
  z-index: 10000;
}
#confirm-info-modal .modal-content {
  background: #fff;
  border-radius: 16px;
  padding: 22px 24px;
  width: 90%;
  max-width: 420px;
  position: relative;
  box-shadow: 0 20px 55px rgba(15,23,42,0.5);
}
#confirm-info-modal h3 { text-align: center; margin: 0 0 15px; }
#confirm-info-modal input {
  width: 100%; padding: 8px 10px;
  border: 1px solid #d1d5db; border-radius: 8px;
  margin-top: 5px; margin-bottom: 10px; font-size: 14px;
}
#confirm-info-modal .close-btn {
  position: absolute; top: 10px; right: 12px;
  background: none; border: none; font-size: 22px; cursor: pointer; color: #9ca3af;
}
#confirm-info-modal .close-btn:hover { color:#111827; }

/* Loading overlay */
#global-loading {
  position: fixed;
  inset: 0;
  background: rgba(255,255,255,0.75);
  display: none;
  align-items: center;
  justify-content: center;
  z-index: 11000;
  backdrop-filter: blur(2px);
  opacity: 0;
  transition: opacity 0.3s ease;
}
#global-loading.show { display: flex; opacity: 1; }
.spinner-container { position: relative; width: 100px; height: 100px; }
.spinner {
  width: 100px; height: 100px;
  border: 6px solid #e5e7eb;
  border-top-color: #f97316;
  border-radius: 50%;
  animation: spin 0.9s linear infinite;
}
.logo-text {
  position: absolute; top: 50%; left: 50%;
  transform: translate(-50%, -50%);
  font-weight: 700; font-size: 18px;
  color: #f97316;
}
.logo-text span { color: #0ea5e9; }
@keyframes spin { to { transform: rotate(360deg); } }
</style>

<script>
// Flow lưu info nhận hàng cho "Mua ngay"
function closeConfirmModal() {
  document.getElementById('confirm-info-modal').style.display = 'none';
}

function saveUserInfo() {
  const phone = document.getElementById('userPhone').value.trim();
  const address = document.getElementById('userAddress').value.trim();
  if (!phone || !address) {
    toast('⚠️ Vui lòng nhập đầy đủ SĐT và địa chỉ!', 'warn');
    return;
  }

  const loader = document.getElementById("global-loading");
  loader.classList.add("show");

  fetch('/HeThongChamSocCaKoi/backend/api/users/profile/update_info.php', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ Phone: phone, Address: address })
  })
  .then(r => r.json())
  .then(res => {
    if (res.success) {
      closeConfirmModal();
      setTimeout(() => {
        loader.classList.remove("show");
        if (window._pendingBuyProductId) {
          buyNow(window._pendingBuyProductId);
          window._pendingBuyProductId = null;
        }
      }, 1000);
    } else {
      loader.classList.remove("show");
      toast('❌ ' + (res.error || 'Lỗi cập nhật thông tin.'), 'error');
    }
  })
  .catch(() => {
    loader.classList.remove("show");
    toast('Lỗi kết nối máy chủ.', 'error');
  });
}
</script>

<?php include "../../includes/footer.php"; ?>
