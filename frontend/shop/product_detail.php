<?php
if (session_status() === PHP_SESSION_NONE) session_start();
require_once '../../includes/db.php';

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
$categoryID = (int)($product['CategoryID'] ?? 0);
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

<?php include '../../includes/header.php'; ?>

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
        <div>✔ Hỗ trợ tư vấn thiết bị & thức ăn cho hồ Koi</div>
        <div>✔ Sản phẩm phù hợp hệ sinh thái KoiCareS</div>
      </div>
    </div>
  </div>

  <div class="product-detail-extra">
    <div class="pd-description-card">
      <h2>Mô tả sản phẩm</h2>
      <div class="pd-description">
        <?= nl2br(htmlspecialchars($product['Description'] ?: 'Chưa có mô tả chi tiết.')) ?>
      </div>
    </div>

    <!-- ✅ Đánh giá & nhận xét -->
    <div class="pd-description-card" id="pd-reviews">
      <h2>Đánh giá & nhận xét</h2>
      <div class="pd-review-layout">
        <div class="pd-review-summary">
          <div class="pd-review-score">
            <span id="rv-average">0.0</span> / 5
          </div>
          <div class="pd-review-count">
            <span id="rv-count">0</span> lượt đánh giá
          </div>
          <div class="pd-review-bars" id="rv-breakdown">
            <!-- render bằng JS -->
          </div>
        </div>

        <div class="pd-review-form" id="rv-form-wrapper">
          <h4>Viết đánh giá của bạn</h4>
          <div class="pd-rating-stars" id="rv-stars">
            <?php for ($i=1;$i<=5;$i++): ?>
              <span data-value="<?= $i ?>">☆</span>
            <?php endfor; ?>
          </div>
          <textarea id="rv-comment" rows="3" placeholder="Chia sẻ trải nghiệm của bạn với sản phẩm này..."></textarea>
          <button type="button" class="btn pd-btn-primary" id="rv-submit-btn">Gửi đánh giá</button>
          <p class="pd-review-note" id="rv-note"></p>
        </div>
      </div>

      <div class="pd-review-list" id="rv-list">
        <!-- danh sách review -->
      </div>
    </div>

    <!-- ✅ Sản phẩm liên quan -->
    <div class="pd-description-card">
      <h2>Sản phẩm liên quan</h2>
      <div class="pd-related-grid" id="pd-related-grid">
        <!-- render bằng JS -->
      </div>
    </div>
  </div>

  <div id="toast-stack" class="toast-stack"></div>
</div>

<!-- Modal xác nhận thông tin giao hàng -->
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
      <button class="btn pd-btn-primary" onclick="saveUserInfo()">Xác nhận</button>
    </div>
  </div>
</div>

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

<!-- Loading overlay -->
<div id="global-loading">
  <div class="spinner-container">
    <div class="spinner"></div>
    <div class="logo-text">Koi<span>Lover</span></div>
  </div>
</div>

<?php include '../../includes/footer.php'; ?>

<script>
  window.role = "<?= $_SESSION['role'] ?? 'Customer' ?>";
  const PRODUCT_ID = <?= (int)$productID ?>;
  const PRODUCT_CATEGORY_ID = <?= (int)$categoryID ?>;

  document.addEventListener('DOMContentLoaded', function () {
    // gallery thumb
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

    // qty control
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

    // add to cart với qty
    const addBtn = document.getElementById('btn-add-cart');
    if (addBtn && qtyInput) {
      addBtn.addEventListener('click', () => {
        let v = parseInt(qtyInput.value) || 1;
        v = Math.min(Math.max(v, 1), maxStock || 9999);
        qtyInput.value = v;
        addToCart(PRODUCT_ID, v);
      });
    }

    // review
    initReviewBlock();

    // related
    loadRelatedProducts();
  });

  function initReviewBlock() {
    loadReviews();

    const starElems = document.querySelectorAll('#rv-stars span');
    const starsWrap = document.getElementById('rv-stars');
    starElems.forEach(star => {
      star.addEventListener('click', () => {
        const val = parseInt(star.dataset.value);
        starsWrap.dataset.value = val;
        starElems.forEach(s => {
          s.classList.toggle('active', parseInt(s.dataset.value) <= val);
        });
      });
    });

    const btn = document.getElementById('rv-submit-btn');
    if (btn) btn.addEventListener('click', submitReview);
  }

  function loadReviews(page = 1) {
    fetch(`/HeThongChamSocCaKoi/backend/api/shop/reviews/list.php?product_id=${PRODUCT_ID}&page=${page}`)
      .then(r => r.json())
      .then(res => {
        if (!res.success) return;

        const summary = res.summary || {};
        const avg = summary.average || 0;
        const count = summary.count || 0;
        const breakdown = summary.breakdown || {};
        const userCan = summary.user_can_review;
        const userReview = summary.user_review;

        document.getElementById('rv-average').textContent = avg.toFixed(1);
        document.getElementById('rv-count').textContent = count;

        const bdWrap = document.getElementById('rv-breakdown');
        bdWrap.innerHTML = '';
        for (let i = 5; i >= 1; i--) {
          const c = breakdown[i] || 0;
          const percent = count ? Math.round(c * 100 / count) : 0;
          bdWrap.innerHTML += `
            <div class="rv-bar-row">
              <span>${i}★</span>
              <div class="rv-bar"><div class="rv-bar-inner" style="width:${percent}%;"></div></div>
              <span>${c}</span>
            </div>
          `;
        }

        const noteEl = document.getElementById('rv-note');
        const formWrapper = document.getElementById('rv-form-wrapper');
        if (!userCan) {
          formWrapper.style.opacity = 0.6;
          noteEl.textContent = 'Chỉ khách đã mua sản phẩm mới có thể đánh giá.';
        } else {
          formWrapper.style.opacity = 1;
          if (userReview) {
            noteEl.textContent = 'Bạn đã từng đánh giá, bạn có thể chỉnh sửa và gửi lại.';
            const starsWrap = document.getElementById('rv-stars');
            starsWrap.dataset.value = userReview.Rating;
            const starElems = starsWrap.querySelectorAll('span');
            starElems.forEach(s => {
              s.classList.toggle('active', parseInt(s.dataset.value) <= userReview.Rating);
            });
            document.getElementById('rv-comment').value = userReview.Comment || '';
          } else {
            noteEl.textContent = 'Hãy chia sẻ trải nghiệm để giúp cộng đồng Koi Lover.';
          }
        }

        const listEl = document.getElementById('rv-list');
        listEl.innerHTML = '';
        (res.reviews || []).forEach(rv => {
          const created = rv.CreatedAt || '';
          listEl.innerHTML += `
            <div class="rv-item">
              <div class="rv-avatar">
                <img src="${rv.AvatarURL}" alt="${rv.FullName}">
              </div>
              <div class="rv-body">
                <div class="rv-name">${rv.FullName}</div>
                <div class="rv-stars">${'★'.repeat(rv.Rating)}${'☆'.repeat(5 - rv.Rating)}</div>
                <div class="rv-date">${created}</div>
                <div class="rv-comment-text">${rv.Comment ? escapeHtml(rv.Comment) : ''}</div>
              </div>
            </div>
          `;
        });
      })
      .catch(() => {
        toast('Không tải được đánh giá sản phẩm', 'error');
      });
  }

  function submitReview() {
    const wrap = document.getElementById('rv-stars');
    const rating = parseInt(wrap.dataset.value || '0');
    const comment = (document.getElementById('rv-comment')?.value || '').trim();

    if (!rating) {
      toast('Vui lòng chọn số sao đánh giá', 'warn');
      return;
    }

    fetch('/HeThongChamSocCaKoi/backend/api/shop/reviews/add_or_update.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ ProductID: PRODUCT_ID, Rating: rating, Comment: comment })
    })
      .then(r => r.json())
      .then(res => {
        if (!res.success) return toast(res.error || 'Không thể lưu đánh giá', 'error');
        toast('Đã ghi nhận đánh giá của bạn', 'success');
        loadReviews();
      })
      .catch(() => {
        toast('Lỗi kết nối máy chủ', 'error');
      });
  }

  function loadRelatedProducts() {
    if (!PRODUCT_CATEGORY_ID) return;
    const grid = document.getElementById('pd-related-grid');
    if (!grid) return;

    fetch(`/HeThongChamSocCaKoi/backend/api/shop/products/list.php?category=${PRODUCT_CATEGORY_ID}&per_page=6&page=1&order_by=ProductID&order_dir=DESC`)
      .then(r => r.json())
      .then(res => {
        const items = (res.items || []).filter(p => parseInt(p.ProductID) !== PRODUCT_ID);
        if (!items.length) {
          grid.innerHTML = '<p>Chưa có gợi ý sản phẩm liên quan.</p>';
          return;
        }
        grid.innerHTML = items.map(p => {
          const img = p.ImageURL
            ? (String(p.ImageURL).startsWith('/') ? p.ImageURL : '/' + String(p.ImageURL).replace(/^\/+/, ''))
            : '/HeThongChamSocCaKoi/assets/images/default_product.png';
          return `
            <a href="/HeThongChamSocCaKoi/frontend/shop/product_detail.php?id=${p.ProductID}" class="pd-related-item">
              <img src="${img}" alt="${escapeHtml(p.Name)}">
              <div class="pd-related-name">${escapeHtml(p.Name)}</div>
              <div class="pd-related-price">${formatPrice(p.Price)} đ</div>
            </a>
          `;
        }).join('');
      });
  }

  // Flow xác nhận thông tin giao hàng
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

<script src="/HeThongChamSocCaKoi/assets/js/shop/products.js"></script>
</body>
</html>
