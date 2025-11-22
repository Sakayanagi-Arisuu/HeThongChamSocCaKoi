<?php
require_once '../../includes/check_login.php';
$page_title = "KoiCare Shop - Sản phẩm";
include "../../includes/header.php";
include "../../includes/navbar.php";
?>
<link rel="stylesheet" href="/HeThongChamSocCaKoi/assets/css/shop/products.css">

<div class="main-content shop-page">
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
        <input type="number" id="min-price" placeholder="Giá từ" class="price-filter">
        <input type="number" id="max-price" placeholder="Đến" class="price-filter">
        <label class="inline-filter">
          <input type="checkbox" id="in-stock-only">
          <span>Còn hàng</span>
        </label>
      </div>
      <div class="right">
        <?php if (in_array($_SESSION['role'] ?? 'Customer', ['Admin','Shop'])): ?>
          <a href="javascript:void(0)" class="btn primary" onclick="openProductForm('add')">+ Thêm sản phẩm</a>
        <?php endif; ?>
      </div>
    </div>

    <div id="products-grid"></div>

    <div class="pagination">
      <button id="prev-page" class="btn small">&laquo;</button>
      <span id="page-info"></span>
      <button id="next-page" class="btn small">&raquo;</button>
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
        <label class="file-label">Chọn ảnh mới
          <input type="file" name="ImageFile" accept="image/*">
        </label>
      </div>

      <button type="submit" id="product-form-submit" class="btn primary">Lưu</button>
    </form>
  </div>
</div>

<!-- Toast -->
<div id="toast-stack" class="toast-stack"></div>

<!-- ✅ Modal Mua Ngay -->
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

        <!-- ⚙️ Chọn cổng thanh toán -->
        <div class="buy-method" style="margin-top:10px;">
          <label for="pay-method"><b>Chọn cổng thanh toán:</b></label><br>
          <select id="pay-method" style="padding:5px;width:100%;max-width:260px;">
            <option value="vietqr">💰 VietQR (Chuyển khoản thật qua PayOS)</option>
            <option value="vnpay">💳 VNPay (Môi trường test)</option>
          </select>
        </div>

        <div style="margin-top:20px;">
          <button class="btn primary" onclick="confirmBuyNow()">Thanh toán</button>
          <button class="btn" onclick="closeBuyModal()">Hủy</button>
        </div>
      </div>
    </div>
  </div>
</div>

<!-- ✅ Popup xác nhận thông tin giao hàng -->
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

<!-- ✅ Loading overlay -->
<div id="global-loading">
  <div class="spinner-container">
    <div class="spinner"></div>
    <div class="logo-text">Koi<span>Lover</span></div>
  </div>
</div>

<script>
  window.role = "<?= $_SESSION['role'] ?? 'Customer' ?>";

  function closeConfirmModal() {
    document.getElementById('confirm-info-modal').style.display = 'none';
  }

  function saveUserInfo() {
    const phone = document.getElementById('userPhone').value.trim();
    const address = document.getElementById('userAddress').value.trim();
    if (!phone || !address) {
      alert('Vui lòng nhập đầy đủ SĐT và địa chỉ!');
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
        alert('❌ ' + (res.error || 'Lỗi cập nhật thông tin.'));
      }
    })
    .catch(() => {
      loader.classList.remove("show");
      alert('Lỗi kết nối máy chủ.');
    });
  }
</script>

<script src="/HeThongChamSocCaKoi/assets/js/shop/products.js"></script>

<style>
/* Loading overlay & modal styling (giữ từ code cũ, chỉnh nhẹ) */
.buy-modal {
  position: fixed; top:0; left:0; width:100%; height:100%;
  background:rgba(0,0,0,0.4);
  display:flex; align-items:center; justify-content:center;
  z-index:9999;
}
.buy-modal .modal-content {
  background:#fff; padding:20px; border-radius:10px;
  width:90%; max-width:500px; position:relative;
  box-shadow:0 0 15px rgba(0,0,0,0.3);
}
.buy-modal h3 { text-align:center; }
.buy-body { display:flex; gap:20px; align-items:flex-start; margin-top:10px; }
.buy-body img { width:120px; height:120px; border-radius:6px; border:1px solid #ccc; object-fit:cover; }
.buy-info { flex:1; }
.btn.primary { background:#007bff; color:#fff; border:none; border-radius:5px; padding:8px 14px; cursor:pointer; }
.btn.primary:hover { background:#0056b3; }

#confirm-info-modal {
  position: fixed; top:0; left:0; width:100%; height:100%;
  background: rgba(0, 0, 0, 0.55);
  display: none; align-items: center; justify-content: center;
  z-index: 10000;
}
#confirm-info-modal .modal-content {
  background: #fff;
  border-radius: 10px;
  padding: 25px 30px;
  width: 90%;
  max-width: 420px;
  position: relative;
  box-shadow: 0 0 20px rgba(0,0,0,0.4);
}
#confirm-info-modal h3 { text-align: center; margin-bottom: 15px; }
#confirm-info-modal input {
  width: 100%; padding: 8px 10px;
  border: 1px solid #ccc; border-radius: 5px;
  margin-top: 5px; margin-bottom: 10px; font-size: 14px;
}
#confirm-info-modal .close-btn {
  position: absolute; top: 10px; right: 15px;
  background: none; border: none; font-size: 22px; cursor: pointer; color: #666;
}

/* ✅ Loading overlay */
#global-loading {
  position: fixed;
  inset: 0;
  background: rgba(255,255,255,0.7);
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
  border: 6px solid #ddd;
  border-top-color: #ff6600;
  border-radius: 50%;
  animation: spin 0.9s linear infinite;
}
.logo-text {
  position: absolute; top: 50%; left: 50%;
  transform: translate(-50%, -50%);
  font-weight: 700; font-size: 18px;
  color: #ff6600;
}
.logo-text span { color: #003580; }
@keyframes spin { to { transform: rotate(360deg); } }
</style>

<?php include "../../includes/footer.php"; ?>
