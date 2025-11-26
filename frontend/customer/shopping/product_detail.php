<?php
// D:\Xampp\htdocs\HeThongChamSocCaKoi\frontend\shop\product_detail.php

if (session_status() === PHP_SESSION_NONE) session_start();
require_once '../../../includes/db.php';

$productID = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($productID <= 0) {
    echo "Liên kết sản phẩm không hợp lệ.";
    exit;
}

$stmt = $conn->prepare("
    SELECT p.*, c.CategoryName
    FROM Product p
    LEFT JOIN Category c ON p.CategoryID = c.CategoryID
    WHERE p.ProductID = ?
    LIMIT 1
");
$stmt->bind_param("i", $productID);
$stmt->execute();
$product = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$product) {
    echo "Không tìm thấy sản phẩm.";
    exit;
}

// Lấy gallery ảnh
$imgStmt = $conn->prepare("
    SELECT ProductImageID, ImageURL, IsPrimary
    FROM ProductImage
    WHERE ProductID = ?
    ORDER BY IsPrimary DESC, SortOrder ASC, ProductImageID ASC
");
$imgStmt->bind_param("i", $productID);
$imgStmt->execute();
$imgRes = $imgStmt->get_result();
$images = [];
while ($row = $imgRes->fetch_assoc()) {
    $images[] = $row;
}
$imgStmt->close();

function normalize_image_url($url) {
    if (!$url) return '/HeThongChamSocCaKoi/assets/images/default_product.png';
    $url = trim($url);
    if (strpos($url, 'http://') === 0 || strpos($url, 'https://') === 0) return $url;
    return '/' . ltrim($url, '/');
}

$primaryImage = null;
if (!empty($images)) {
    $primaryImage = normalize_image_url($images[0]['ImageURL']);
} else {
    $primaryImage = normalize_image_url($product['ImageURL'] ?? '');
}

$page_title = ($product['Name'] ?? 'Sản phẩm') . ' - KoiCare Shop';

$priceFormatted = number_format($product['Price'], 0, ',', '.');
$soldCount = (int)($product['SoldCount'] ?? 0);
$ratingAvg = (float)($product['RatingAverage'] ?? 0);
$ratingCount = (int)($product['RatingCount'] ?? 0);
$stock = (int)($product['Stock'] ?? 0);
?>
<!DOCTYPE html>
<html lang="vi">
<head>
  <meta charset="UTF-8">
  <title><?= htmlspecialchars($page_title) ?></title>
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <link rel="stylesheet" href="/HeThongChamSocCaKoi/assets/css/shop/product_detail.css">
</head>
<body>

<?php include '../../../includes/header.php'; ?>

<div class="product-detail-page">
  <div class="product-detail-main">
    <div class="gallery-column">
      <div class="main-image-box">
        <img src="<?= htmlspecialchars($primaryImage) ?>" alt="<?= htmlspecialchars($product['Name']) ?>" id="pd-main-image">
      </div>

      <?php if (!empty($images)): ?>
        <div class="thumb-list">
          <?php foreach ($images as $index => $img): ?>
            <?php $src = normalize_image_url($img['ImageURL']); ?>
            <div class="pd-thumb <?= $index === 0 ? 'active' : '' ?>" data-src="<?= htmlspecialchars($src) ?>">
              <img src="<?= htmlspecialchars($src) ?>" alt="thumb">
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>

    <div class="info-column">
      <h1 class="pd-name"><?= htmlspecialchars($product['Name']) ?></h1>

      <div class="pd-meta-top">
        <div class="pd-rating-block">
          <?php if ($ratingCount > 0 && $ratingAvg > 0): ?>
            <span class="pd-rating-score"><?= number_format($ratingAvg, 1) ?></span>
            <span class="pd-stars">
              <?php
              $fullStars = (int)round($ratingAvg);
              for ($i = 1; $i <= 5; $i++) {
                echo $i <= $fullStars ? '★' : '☆';
              }
              ?>
            </span>
            <span class="pd-rating-count">(<?= $ratingCount ?> đánh giá)</span>
          <?php else: ?>
            <span class="pd-rating-empty">Chưa có đánh giá</span>
          <?php endif; ?>
        </div>

        <div class="pd-sold-block">
          Đã bán <strong><?= $soldCount ?></strong>
        </div>
      </div>

      <div class="pd-price-block">
        <span class="pd-price"><?= $priceFormatted ?> đ</span>
      </div>

      <div class="pd-extra-info">
        <div class="pd-row">
          <span class="label">Danh mục:</span>
          <span class="value"><?= htmlspecialchars($product['CategoryName'] ?? 'Khác') ?></span>
        </div>
        <div class="pd-row">
          <span class="label">Tình trạng:</span>
          <span class="value">
            <?php if ($stock > 0): ?>
              Còn hàng (Kho: <?= $stock ?>)
            <?php else: ?>
              <span class="pd-out-stock">Hết hàng</span>
            <?php endif; ?>
          </span>
        </div>
      </div>

      <div class="pd-buy-row">
        <div class="pd-qty-group">
          <span class="label">Số lượng</span>
          <div class="pd-qty-control">
            <button type="button" id="pd-qty-minus">−</button>
            <input type="number" id="pd-qty" min="1" max="<?= max(1, $stock) ?>" value="1">
            <button type="button" id="pd-qty-plus">+</button>
          </div>
        </div>

        <div class="pd-cta-group">
          <button type="button" class="btn pd-btn-add" id="btn-add-cart">
            🛒 Thêm vào giỏ
          </button>
          <button type="button" class="btn pd-btn-buy" onclick="checkUserInfoBeforeBuy(<?= $productID ?>)">
            ⚡ Mua ngay
          </button>
        </div>
      </div>

      <div class="pd-trust-row">
        <div>✔ Thanh toán an toàn qua VietQR / VNPay</div>
        <div>✔ Tư vấn thiết bị & thức ăn theo hồ Koi thực tế</div>
        <div>✔ Sản phẩm tối ưu cho hệ sinh thái KoiCareS</div>
      </div>
    </div>
  </div>

  <!-- Tabs mô tả / đánh giá -->
  <div class="product-detail-extra">
    <div class="pd-tabs">
      <button class="pd-tab-btn active" data-tab="description">Mô tả</button>
      <button class="pd-tab-btn" data-tab="reviews">Đánh giá</button>
    </div>

    <!-- Tab Mô tả -->
    <div class="pd-tab-panel active" id="tab-description">
      <div class="pd-description-card">
        <h2>Mô tả sản phẩm</h2>
        <div class="pd-description">
          <?= nl2br(htmlspecialchars($product['Description'] ?: 'Chưa có mô tả chi tiết.')) ?>
        </div>
      </div>
    </div>

    <!-- Tab Đánh giá -->
    <div class="pd-tab-panel" id="tab-reviews">
      <div class="reviews-wrap" data-product-id="<?= $productID ?>">
        <div class="reviews-header">
          <div class="reviews-summary-box">
            <div>
              <div class="rv-score" id="rv-avg">–</div>
              <div class="rv-stars" id="rv-stars">☆☆☆☆☆</div>
            </div>
            <div>
              <div class="rv-count-text" id="rv-count-text">Chưa có đánh giá</div>
            </div>
          </div>
          <div class="reviews-breakdown" id="rv-breakdown">
            <!-- sẽ render bằng JS -->
          </div>
        </div>

        <div class="review-form-card" id="rv-form-block">
          <div class="rv-form-header">
            <div><strong>Đánh giá của bạn</strong></div>
            <div class="rv-stars-input" id="rv-stars-input">
              <span data-v="1">★</span>
              <span data-v="2">★</span>
              <span data-v="3">★</span>
              <span data-v="4">★</span>
              <span data-v="5">★</span>
            </div>
          </div>
          <textarea id="rv-comment" placeholder="Chia sẻ trải nghiệm sử dụng sản phẩm cho hồ Koi của bạn..."></textarea>
          <div class="rv-form-actions">
            <button class="btn pd-btn-add" id="rv-submit-btn">Gửi đánh giá</button>
          </div>
          <div class="rv-notice" id="rv-notice">
            Chỉ khách đã mua sản phẩm mới có thể đánh giá. Hệ thống sẽ tự kiểm tra đơn hàng của bạn.
          </div>
        </div>

        <div class="reviews-list" id="reviews-list">
          <!-- danh sách review -->
        </div>
      </div>
    </div>
  </div>

  <div id="toast-stack" class="toast-stack"></div>
</div>

<!-- Modal xác nhận thông tin giao hàng (dùng chung flow Mua ngay) -->
<div id="confirm-info-modal" class="pd-modal" style="display:none;">
  <div class="pd-modal-content">
    <button class="pd-close-btn" onclick="closeConfirmModal()">&times;</button>
    <h3>📦 Xác nhận thông tin giao hàng</h3>

    <label>Họ tên</label>
    <input type="text" id="userFullName" readonly>

    <label>Số điện thoại</label>
    <input type="text" id="userPhone" placeholder="Nhập SĐT...">

    <label>Địa chỉ nhận hàng</label>
    <input type="text" id="userAddress" placeholder="Nhập địa chỉ...">

    <div class="pd-modal-actions">
      <button class="btn pd-btn-buy" onclick="saveUserInfo()">Xác nhận</button>
    </div>
  </div>
</div>

<!-- Modal Mua Ngay (giống products.php) -->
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

        <div class="buy-method" style="margin-top:10px;">
          <label for="pay-method"><b>Chọn cổng thanh toán:</b></label><br>
          <select id="pay-method" style="padding:5px;width:100%;max-width:260px;">
            <option value="vietqr">💰 VietQR (Chuyển khoản thật qua PayOS)</option>
            <option value="vnpay">💳 VNPay (Môi trường test)</option>
          </select>
        </div>

        <div style="margin-top:20px;">
          <button class="btn pd-btn-buy" onclick="confirmBuyNow()">Thanh toán</button>
          <button class="btn pd-btn-add" onclick="closeBuyModal()">Hủy</button>
        </div>
      </div>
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

<?php include '../../../includes/footer.php'; ?>

<script>
  // role cho JS
  window.role = "<?= $_SESSION['role'] ?? 'Customer' ?>";
</script>
<script src="/HeThongChamSocCaKoi/assets/js/shop/products.js"></script>

<script>
// Thay đổi ảnh chính khi click thumbnail + số lượng
document.addEventListener('DOMContentLoaded', function () {
  const thumbs = document.querySelectorAll('.pd-thumb');
  const mainImg = document.getElementById('pd-main-image');

  thumbs.forEach(t => {
    t.addEventListener('click', () => {
      const src = t.getAttribute('data-src');
      if (src && mainImg) {
        mainImg.src = src;
      }
      thumbs.forEach(x => x.classList.remove('active'));
      t.classList.add('active');
    });
  });

  const qtyInput = document.getElementById('pd-qty');
  const minusBtn = document.getElementById('pd-qty-minus');
  const plusBtn = document.getElementById('pd-qty-plus');
  const maxStock = parseInt(qtyInput ? qtyInput.max : '1');

  if (minusBtn && qtyInput) {
    minusBtn.addEventListener('click', () => {
      let v = parseInt(qtyInput.value) || 1;
      v = Math.max(1, v - 1);
      qtyInput.value = v;
    });
  }
  if (plusBtn && qtyInput) {
    plusBtn.addEventListener('click', () => {
      let v = parseInt(qtyInput.value) || 1;
      v = Math.min(maxStock || 9999, v + 1);
      qtyInput.value = v;
    });
  }

  const addBtn = document.getElementById('btn-add-cart');
  if (addBtn && qtyInput) {
    addBtn.addEventListener('click', () => {
      let v = parseInt(qtyInput.value) || 1;
      v = Math.min(Math.max(v, 1), maxStock || 9999);
      qtyInput.value = v;
      addToCart(<?= $productID ?>, v, document.getElementById('pd-main-image'));
    });
  }

  initTabs();
  loadReviews();
});

// Tabs
function initTabs() {
  const buttons = document.querySelectorAll('.pd-tab-btn');
  const panels = document.querySelectorAll('.pd-tab-panel');
  buttons.forEach(btn => {
    btn.addEventListener('click', () => {
      const tab = btn.dataset.tab;
      buttons.forEach(b => b.classList.remove('active'));
      panels.forEach(p => p.classList.remove('active'));
      btn.classList.add('active');
      document.getElementById('tab-' + tab).classList.add('active');
    });
  });
}

// Review JS
let rvCurrentRating = 0;
let rvUserCanReview = false;
let rvUserHasReview = false;

function renderStarText(score) {
  let full = Math.round(score);
  let s = '';
  for (let i = 1; i <= 5; i++) {
    s += i <= full ? '★' : '☆';
  }
  return s;
}

async function loadReviews() {
  const wrap = document.querySelector('.reviews-wrap');
  if (!wrap) return;
  const pid = wrap.dataset.productId;

  try {
    const res = await fetch(`/HeThongChamSocCaKoi/backend/api/shop/reviews/list.php?product_id=${pid}&per_page=10&page=1`);
    const data = await res.json();
    if (!data.success) return;

    const summary = data.summary || {};
    const avg = summary.average || 0;
    const count = summary.count || 0;
    const breakdown = summary.breakdown || {};
    rvUserCanReview = !!summary.user_can_review;
    rvUserHasReview = !!summary.user_review;

    // summary
    const avgEl = document.getElementById('rv-avg');
    const starsEl = document.getElementById('rv-stars');
    const countEl = document.getElementById('rv-count-text');
    if (avgEl) avgEl.textContent = count > 0 ? avg.toFixed(1) : '–';
    if (starsEl) starsEl.textContent = count > 0 ? renderStarText(avg) : '☆☆☆☆☆';
    if (countEl) {
      countEl.textContent = count > 0
        ? `Dựa trên ${count} đánh giá từ người mua`
        : 'Chưa có đánh giá nào cho sản phẩm này.';
    }

    // breakdown
    const brEl = document.getElementById('rv-breakdown');
    if (brEl) {
      const total = count || 1;
      let html = '';
      for (let s = 5; s >= 1; s--) {
        const c = breakdown[s] || 0;
        const percent = Math.round((c / total) * 100);
        html += `
          <div class="rv-bar-row">
            <span class="rv-bar-label">${s}★</span>
            <div class="rv-bar">
              <div class="rv-bar-inner" style="width:${percent}%;"></div>
            </div>
            <span>${c}</span>
          </div>
        `;
      }
      brEl.innerHTML = html;
    }

    // form
    const formBlock = document.getElementById('rv-form-block');
    const noticeEl = document.getElementById('rv-notice');
    if (!rvUserCanReview) {
      // user chưa mua, không review được
      if (formBlock) formBlock.style.opacity = 0.6;
      if (noticeEl) noticeEl.textContent = 'Bạn chỉ có thể đánh giá sau khi đã mua sản phẩm này trên hệ thống.';
    } else {
      if (noticeEl) {
        noticeEl.textContent = rvUserHasReview
          ? 'Bạn có thể cập nhật lại đánh giá nếu muốn.'
          : 'Cảm ơn bạn đã mua hàng, hãy chia sẻ trải nghiệm sản phẩm cho cộng đồng KoiCareS.';
      }
      if (summary.user_review) {
        rvCurrentRating = summary.user_review.Rating || 0;
        document.getElementById('rv-comment').value = summary.user_review.Comment || '';
        updateStarInputView();
      }
    }

    // danh sách review
    const listEl = document.getElementById('reviews-list');
    if (listEl) {
      const reviews = data.reviews || [];
      if (!reviews.length) {
        listEl.innerHTML = `<p style="font-size:14px;color:#64748b;margin:6px 0;">Chưa có đánh giá nào. Hãy là người đầu tiên chia sẻ trải nghiệm của bạn.</p>`;
      } else {
        listEl.innerHTML = reviews.map(r => {
          const dateStr = r.UpdatedAt || r.CreatedAt || '';
          const d = dateStr ? new Date(dateStr) : null;
          const dateView = d ? d.toLocaleString('vi-VN') : '';
          const stars = renderStarText(r.Rating || 0);
          const avatar = r.AvatarURL || '/HeThongChamSocCaKoi/assets/images/default_avatar.png';

          return `
            <div class="review-item">
              <div class="review-avatar">
                <img src="${avatar}" alt="avatar">
              </div>
              <div class="review-body">
                <div class="review-name">${r.FullName || 'Người dùng'}</div>
                <div class="review-stars">${stars}</div>
                <div class="review-date">${dateView}</div>
                <div class="review-comment">${(r.Comment || '').replace(/\n/g,'<br>')}</div>
              </div>
            </div>
          `;
        }).join('');
      }
    }

    initReviewForm(pid);
  } catch (e) {
    // im lặng
  }
}

function updateStarInputView() {
  const stars = document.querySelectorAll('#rv-stars-input span');
  stars.forEach(el => {
    const v = parseInt(el.dataset.v || '0');
    if (v <= rvCurrentRating) el.classList.add('active');
    else el.classList.remove('active');
  });
}

function initReviewForm(productId) {
  const starEls = document.querySelectorAll('#rv-stars-input span');
  starEls.forEach(el => {
    el.addEventListener('click', () => {
      rvCurrentRating = parseInt(el.dataset.v || '0');
      updateStarInputView();
    });
  });

  const btn = document.getElementById('rv-submit-btn');
  if (btn) {
    btn.addEventListener('click', async () => {
      if (!rvUserCanReview) {
        toast('Bạn cần mua sản phẩm trước khi đánh giá.', 'warn');
        return;
      }
      if (rvCurrentRating < 1 || rvCurrentRating > 5) {
        toast('Vui lòng chọn số sao (1–5).', 'warn');
        return;
      }
      const comment = (document.getElementById('rv-comment')?.value || '').trim();
      try {
        const res = await fetch('/HeThongChamSocCaKoi/backend/api/shop/reviews/add_or_update.php', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({
            ProductID: productId,
            Rating: rvCurrentRating,
            Comment: comment
          })
        });
        const data = await res.json();
        if (!data.success) {
          toast(data.error || 'Không thể lưu đánh giá', 'error');
          return;
        }
        toast('Đã ghi nhận đánh giá của bạn. Cảm ơn!', 'success');
        loadReviews();
      } catch {
        toast('Lỗi kết nối máy chủ khi gửi đánh giá.', 'error');
      }
    });
  }
}

// Flow xác nhận thông tin giao hàng (giống files khác)
function closeConfirmModal() {
  const modal = document.getElementById('confirm-info-modal');
  if (modal) modal.style.display = 'none';
}

function saveUserInfo() {
  const phone = (document.getElementById('userPhone')?.value || '').trim();
  const address = (document.getElementById('userAddress')?.value || '').trim();

  if (!phone || !address) {
    toast('⚠️ Vui lòng nhập đầy đủ SĐT và địa chỉ!', 'warn');
    return;
  }

  const loader = document.getElementById("global-loading");
  if (loader) loader.classList.add("show");

  fetch('/HeThongChamSocCaKoi/backend/api/users/profile/update_info.php', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ Phone: phone, Address: address })
  })
    .then(r => r.json())
    .then(res => {
      if (loader) loader.classList.remove("show");
      if (res.success) {
        closeConfirmModal();
        toast("✅ Thông tin đã cập nhật, đang chuẩn bị đơn hàng...", "success");
        setTimeout(() => {
          if (window._pendingBuyProductId) {
            buyNow(window._pendingBuyProductId);
            window._pendingBuyProductId = null;
          }
        }, 800);
      } else {
        toast('❌ ' + (res.error || 'Lỗi cập nhật thông tin.'), 'error');
      }
    })
    .catch(() => {
      if (loader) loader.classList.remove("show");
      toast('❌ Lỗi kết nối máy chủ.', 'error');
    });
}
</script>

</body>
</html>
