// D:\Xampp\htdocs\HeThongChamSocCaKoi\assets\js\shop\products.js

let state = {
  page: 1,
  per_page: 12,
  q: '',
  category: '',
  order_by: 'ProductID',
  order_dir: 'DESC'
};

// state riêng cho modal sản phẩm
let productFormState = {
  mode: 'add',
  productId: null,
  newMediaFiles: [],      // {id, file, type}
  mediaToDelete: []       // ID media cũ cần xóa
};

/* ===== Toast stack ===== */
function toast(message, type = 'success') {
  let stack = document.getElementById('toast-stack');
  // Nếu chưa có toast-stack thì tự tạo (để dùng được ở mọi trang)
  if (!stack) {
    stack = document.createElement('div');
    stack.id = 'toast-stack';
    stack.className = 'toast-stack';
    document.body.appendChild(stack);
  }

  const item = document.createElement('div');
  item.className = `toast ${type}`;
  item.innerHTML = `<i>${type === 'success' ? '✅' : type === 'error' ? '❌' : '⚠️'}</i><span>${message}</span>`;
  stack.appendChild(item);
  setTimeout(() => item.classList.add('hide'), 2600);
  setTimeout(() => item.remove(), 3200);
}

document.addEventListener('DOMContentLoaded', () => {
  // list sản phẩm
  if (document.getElementById('products-grid')) {
    bindToolbar();
    loadCategories();
    loadProducts();
  }
  // khởi tạo handler cho modal sản phẩm
  initProductFormUI();
});

/* ==== Bộ lọc & sắp xếp ==== */
function bindToolbar() {
  const searchInput = document.getElementById('search-input');
  const categoryFilter = document.getElementById('category-filter');
  const sortSelect = document.getElementById('sort-select');
  const prevBtn = document.getElementById('prev-page');
  const nextBtn = document.getElementById('next-page');

  if (searchInput) {
    searchInput.addEventListener('input', debounce(e => {
      state.q = e.target.value.trim();
      state.page = 1;
      loadProducts();
    }, 400));
  }

  if (categoryFilter) {
    categoryFilter.addEventListener('change', e => {
      state.category = e.target.value;
      state.page = 1;
      loadProducts();
    });
  }

  if (sortSelect) {
    sortSelect.addEventListener('change', e => {
      const [by, dir] = e.target.value.split('|');
      state.order_by = by;
      state.order_dir = dir;
      state.page = 1;
      loadProducts();
    });
  }

  if (prevBtn) {
    prevBtn.onclick = () => {
      if (state.page > 1) {
        state.page--;
        loadProducts();
      }
    };
  }

  if (nextBtn) {
    nextBtn.onclick = () => {
      state.page++;
      loadProducts();
    };
  }
}

/* ==== Load danh mục ==== */
function loadCategories() {
  fetch('/HeThongChamSocCaKoi/backend/api/shop/products/get_categories.php')
    .then(r => r.json())
    .then(cats => {
      const sel = document.getElementById('category-filter');
      const sel2 = document.getElementById('product-category');

      if (sel) {
        sel.innerHTML = '<option value="">Tất cả loại</option>' + cats.map(c =>
          `<option value="${c.CategoryID}">${c.CategoryName}</option>`
        ).join('');
      }

      if (sel2) {
        // thêm mục "Khác"
        sel2.innerHTML = cats.map(c =>
          `<option value="${c.CategoryID}">${c.CategoryName}</option>`
        ).join('') + '<option value="-1">Khác</option>';
      }
    }).catch(() => {
      // im lặng cũng được
    });
}

/* ==== Load danh sách sản phẩm ==== */
function loadProducts() {
  const grid = document.getElementById('products-grid');
  if (!grid) return;

  const params = new URLSearchParams({
    page: state.page,
    per_page: state.per_page,
    q: state.q,
    category: state.category,
    order_by: state.order_by,
    order_dir: state.order_dir
  });

  grid.classList.add('loading');

  fetch('/HeThongChamSocCaKoi/backend/api/shop/products/list.php?' + params.toString())
    .then(r => r.json())
    .then(res => {
      const items = res.items || [];
      if (!items.length && state.page > 1) {
        state.page--;
        return loadProducts();
      }

      grid.innerHTML = items.map(p => cardHTML(p)).join('');
      grid.classList.remove('loading');

      const pageInfo = document.getElementById('page-info');
      if (pageInfo) {
        const totalPage = Math.max(1, Math.ceil(res.total / res.per_page));
        pageInfo.textContent = `Trang ${res.page} / ${totalPage}`;
      }
    })
    .catch(() => {
      grid.classList.remove('loading');
      toast('Không tải được sản phẩm', 'error');
    });
}

/* ==== Hiển thị thẻ sản phẩm ==== */
function cardHTML(p) {
  const imageUrl = p.ImageURL
    ? (String(p.ImageURL).startsWith('/') ? p.ImageURL : '/' + String(p.ImageURL).replace(/^\/+/, ''))
    : '/HeThongChamSocCaKoi/assets/images/default_product.png';

  const img = `<img src="${imageUrl}" alt="${escapeHtml(p.Name)}">`;

  let actionHTML = '';

  if (window.role === 'Admin' || window.role === 'Shop') {
    // NOTE: JSON.stringify có thể lỗi nếu dữ liệu có dấu nháy kép quá dị, nhưng tạm chấp nhận
    actionHTML = `
      <div class="card-actions">
        <button class="btn secondary small" onclick='openProductForm("edit", ${JSON.stringify(p)})'>Sửa</button>
        <a class="btn danger-outline small" href="/HeThongChamSocCaKoi/backend/api/shop/products/delete.php?id=${p.ProductID}" onclick="return confirm('Xóa sản phẩm này?')">Xóa</a>
      </div>`;
  } else {
    actionHTML = `
      <div class="buy-actions">
        <button class="btn ghost add-cart" onclick="addToCart(${p.ProductID})">🛒 Thêm vào giỏ</button>
        <button class="btn primary buy-now" onclick="checkUserInfoBeforeBuy(${p.ProductID})">⚡ Mua ngay</button>
      </div>`;
  }

  const sold = Number(p.SoldCount || 0);
  const ratingAvg = parseFloat(p.RatingAverage || 0);
  const ratingCount = Number(p.RatingCount || 0);

  let ratingHtml = '';
  if (ratingCount > 0 && ratingAvg > 0) {
    const starText = ratingAvg.toFixed(1);
    ratingHtml = `<span class="rating"><span class="star">★</span> ${starText} (${ratingCount})</span>`;
  } else {
    ratingHtml = `<span class="rating muted">Chưa có đánh giá</span>`;
  }

  const shopAddressHtml = p.ShopAddress
    ? `<div class="shop-address">📍 ${escapeHtml(p.ShopAddress)}</div>`
    : '';

  return `
    <div class="product-card">
      <a href="/HeThongChamSocCaKoi/frontend/shop/product_detail.php?id=${p.ProductID}" class="thumb">
        ${img}
      </a>
      <div class="info">
        <a class="name" href="/HeThongChamSocCaKoi/frontend/shop/product_detail.php?id=${p.ProductID}" title="${escapeHtml(p.Name)}">
          ${escapeHtml(p.Name)}
        </a>
        <div class="meta">
          <span class="price">${formatPrice(p.Price)} đ</span>
          <span class="sold">Đã bán ${sold}</span>
        </div>
        <div class="meta meta-sub">
          ${ratingHtml}
          <span class="stock">Kho: ${p.Stock}</span>
        </div>
        <div class="cate">${escapeHtml(p.CategoryName || '')}</div>
        ${shopAddressHtml}
        ${actionHTML}
      </div>
    </div>`;
}

/* ==== Khởi tạo UI cho modal thêm / sửa ==== */
function initProductFormUI() {
  const form = document.getElementById('product-form');
  if (!form) return;

  const imgInput = form.querySelector('input[name="ImageFile"]');
  const imgPreview = document.getElementById('primary-image-preview');
  const mediaInput = form.querySelector('input[name="MediaFiles[]"]');

  // preview ảnh đại diện + loading
  if (imgInput && imgPreview) {
    imgInput.addEventListener('change', () => {
      const file = imgInput.files && imgInput.files[0];
      const box = imgPreview.closest('.primary-preview');
      if (!file) return;
      if (box) box.classList.add('loading');

      const reader = new FileReader();
      reader.onload = e => {
        imgPreview.src = e.target.result;
        if (box) box.classList.remove('loading');
      };
      reader.readAsDataURL(file);
    });
  }

  // preview nhiều ảnh / video
  if (mediaInput) {
    mediaInput.addEventListener('change', handleMediaFilesChange);
  }
}

/* ==== Modal add/edit ==== */
function openProductForm(mode, product = {}) {
  const modal = document.getElementById('product-form-modal');
  const titleEl = document.getElementById('product-form-title');
  const submitBtn = document.getElementById('product-form-submit');
  const form = document.getElementById('product-form');

  if (!modal || !titleEl || !submitBtn || !form) return;

  modal.style.display = 'flex';
  titleEl.innerText = (mode === 'add') ? 'Thêm sản phẩm' : 'Sửa sản phẩm';
  submitBtn.innerText = (mode === 'add') ? 'Thêm' : 'Cập nhật';

  // reset state
  form.reset();
  form.mode = mode;
  productFormState.mode = mode;
  productFormState.productId = product.ProductID || null;
  productFormState.newMediaFiles = [];
  productFormState.mediaToDelete = [];

  // gán dữ liệu
  form.elements['ProductID'].value = product.ProductID || '';
  if (form.elements['CategoryID']) form.elements['CategoryID'].value = product.CategoryID || '';
  form.elements['Name'].value = product.Name || '';
  form.elements['Price'].value = product.Price ?? '';
  form.elements['Stock'].value = product.Stock ?? '';
  form.elements['Description'].value = product.Description || '';
  form.elements['CurrentImageURL'].value = product.ImageURL || '';

  // ảnh đại diện
  const imgPreview = document.getElementById('primary-image-preview');
  if (imgPreview) {
    const src = product.ImageURL
      ? (String(product.ImageURL).startsWith('/') ? product.ImageURL : '/' + String(product.ImageURL).replace(/^\/+/, ''))
      : '/HeThongChamSocCaKoi/assets/images/default_product.png';
    imgPreview.src = src;
  }

  // reset input file
  const imgInput = form.querySelector('input[name="ImageFile"]');
  const mediaInput = form.querySelector('input[name="MediaFiles[]"]');
  if (imgInput) imgInput.value = '';
  if (mediaInput) mediaInput.value = '';

  // reset danh sách media
  const listEl = document.getElementById('product-media-list');
  if (listEl) {
    listEl.innerHTML = '<div class="media-empty">Chưa có media cho sản phẩm này.</div>';
  }

  // nếu sửa thì load media từ server
  if (mode === 'edit' && product.ProductID) {
    loadProductMedia(product.ProductID);
  }

  form.onsubmit = submitProductForm;
}

function closeProductForm() {
  const modal = document.getElementById('product-form-modal');
  if (modal) modal.style.display = 'none';
}

/* ==== Load media từ server khi sửa ==== */
function loadProductMedia(productId) {
  const listEl = document.getElementById('product-media-list');
  if (!listEl) return;

  listEl.innerHTML = '<div class="media-empty">Đang tải thư viện...</div>';

  fetch(`/HeThongChamSocCaKoi/backend/api/shop/products/get_media.php?product_id=${productId}`)
    .then(r => r.json())
    .then(res => {
      const items = res.items || [];
      listEl.innerHTML = '';

      if (!items.length) {
        const div = document.createElement('div');
        div.className = 'media-empty';
        div.textContent = 'Chưa có media cho sản phẩm này.';
        listEl.appendChild(div);
        return;
      }

      items.forEach(item => {
        listEl.appendChild(renderMediaItemFromServer(item));
      });
    })
    .catch(() => {
      listEl.innerHTML = '<div class="media-empty">Không tải được thư viện media.</div>';
    });
}

function renderMediaItemFromServer(item) {
  const wrap = document.createElement('div');
  wrap.className = 'media-item';
  wrap.dataset.mediaId = item.ProductImageID;

  const isVideo = item.MediaType === 'video';
  const mediaEl = isVideo ? document.createElement('video') : document.createElement('img');
  if (isVideo) mediaEl.muted = true;

  const url = item.ImageURL
    ? (String(item.ImageURL).startsWith('/') ? item.ImageURL : '/' + String(item.ImageURL).replace(/^\/+/, ''))
    : '/HeThongChamSocCaKoi/assets/images/default_product.png';

  mediaEl.src = url;

  const tag = document.createElement('span');
  tag.className = 'media-tag';
  tag.textContent = isVideo ? 'Video' : 'Ảnh';

  const removeBtn = document.createElement('button');
  removeBtn.type = 'button';
  removeBtn.className = 'media-remove';
  removeBtn.innerHTML = '&times;'; // hoặc '×'
  removeBtn.addEventListener('click', () => {
    removeExistingMedia(item.ProductImageID, wrap);
  });

  wrap.appendChild(mediaEl);
  wrap.appendChild(tag);
  wrap.appendChild(removeBtn);

  return wrap;
}

/* ==== xử lý khi chọn nhiều file media (preview client-side) ==== */
function handleMediaFilesChange(e) {
  const files = Array.from(e.target.files || []);
  if (!files.length) return;

  const listEl = document.getElementById('product-media-list');
  if (!listEl) return;

  const empty = listEl.querySelector('.media-empty');
  if (empty) empty.remove();

  files.forEach(file => {
    const tempId = 'tmp_' + Date.now() + '_' + Math.random().toString(16).slice(2);
    const type = file.type && file.type.startsWith('video') ? 'video' : 'image';

    productFormState.newMediaFiles.push({ id: tempId, file, type });

    const itemEl = document.createElement('div');
    itemEl.className = 'media-item loading';
    itemEl.dataset.tempId = tempId;

    const mediaEl = type === 'video' ? document.createElement('video') : document.createElement('img');
    if (type === 'video') mediaEl.muted = true;

    const objectUrl = URL.createObjectURL(file);
    mediaEl.src = objectUrl;

    const tag = document.createElement('span');
    tag.className = 'media-tag';
    tag.textContent = type === 'video' ? 'Video' : 'Ảnh';

    const spinner = document.createElement('div');
    spinner.className = 'media-loading-spinner';

    const removeBtn = document.createElement('button');
    removeBtn.type = 'button';
    removeBtn.className = 'media-remove';
    removeBtn.innerHTML = '🗑';
    removeBtn.addEventListener('click', () => {
      removeTempMedia(tempId, itemEl);
      URL.revokeObjectURL(objectUrl);
    });

    const finishLoad = () => {
      itemEl.classList.remove('loading');
      if (spinner.parentNode) spinner.parentNode.removeChild(spinner);
    };
    mediaEl.onload = finishLoad;
    mediaEl.onloadeddata = finishLoad;

    itemEl.appendChild(mediaEl);
    itemEl.appendChild(spinner);
    itemEl.appendChild(tag);
    itemEl.appendChild(removeBtn);

    listEl.appendChild(itemEl);
  });

  // reset input để lần sau chọn lại vẫn bắt được event
  e.target.value = '';
}

function removeTempMedia(tempId, itemEl) {
  productFormState.newMediaFiles = productFormState.newMediaFiles.filter(m => m.id !== tempId);
  if (itemEl && itemEl.parentNode) itemEl.parentNode.removeChild(itemEl);
  ensureMediaListNotEmpty();
}

function removeExistingMedia(mediaId, itemEl) {
  if (!productFormState.mediaToDelete.includes(mediaId)) {
    productFormState.mediaToDelete.push(mediaId);
  }
  if (itemEl && itemEl.parentNode) itemEl.parentNode.removeChild(itemEl);
  ensureMediaListNotEmpty();
}

function ensureMediaListNotEmpty() {
  const listEl = document.getElementById('product-media-list');
  if (!listEl) return;
  if (!listEl.querySelector('.media-item')) {
    const div = document.createElement('div');
    div.className = 'media-empty';
    div.textContent = 'Chưa có media cho sản phẩm này.';
    listEl.appendChild(div);
  }
}

/* ==== Submit form (tự build FormData để chắc chắn gửi đủ file) ==== */
function submitProductForm(e) {
  e.preventDefault();
  const form = e.target;
  const url = (form.mode === 'add')
    ? '/HeThongChamSocCaKoi/backend/api/shop/products/add.php'
    : '/HeThongChamSocCaKoi/backend/api/shop/products/edit.php';

  const fd = new FormData();

  // các field text
  ['ProductID', 'CategoryID', 'Name', 'Price', 'Stock', 'Description', 'CurrentImageURL'].forEach(name => {
    const field = form.elements[name];
    if (field != null) fd.append(name, field.value);
  });

  // ảnh đại diện
  const imgInput = form.querySelector('input[name="ImageFile"]');
  if (imgInput && imgInput.files && imgInput.files[0]) {
    fd.append('ImageFile', imgInput.files[0]);
  }

  // media mới chọn (nhiều file) -> MediaFiles[]
  if (Array.isArray(productFormState.newMediaFiles)) {
    productFormState.newMediaFiles.forEach(item => {
      if (item && item.file) {
        fd.append('MediaFiles[]', item.file);
      }
    });
  }

  // danh sách ID media cũ cần xóa (cho file edit.php xử lý)
  if (Array.isArray(productFormState.mediaToDelete) && productFormState.mediaToDelete.length) {
    fd.append('DeletedMediaIds', productFormState.mediaToDelete.join(','));
  }

  fetch(url, { method: 'POST', body: fd })
    .then(r => r.json())
    .then(res => {
      if (res.success) {
        toast('Lưu sản phẩm thành công', 'success');
        closeProductForm();
        loadProducts();
      } else {
        toast(res.error || 'Lỗi lưu sản phẩm', 'error');
      }
    })
    .catch(() => toast('Không thể kết nối máy chủ', 'error'));
}

/* ==== Helpers ==== */
function debounce(fn, wait) { let t; return (...a) => { clearTimeout(t); t = setTimeout(() => fn(...a), wait); }; }
function formatPrice(v) { return Number(v || 0).toLocaleString('vi-VN'); }
function escapeHtml(s) {
  return (s || '').replace(/[&<>"']/g, m => ({
    '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;'
  }[m]));
}

/* ==== 💫 Hiệu ứng bay vào giỏ hàng ==== */
function flyToCart(imgElement) {
  const cart = document.getElementById('cart-icon');
  if (!cart || !imgElement) return;

  const imgClone = imgElement.cloneNode(true);
  const rect = imgElement.getBoundingClientRect();
  const cartRect = cart.getBoundingClientRect();

  imgClone.style.position = 'fixed';
  imgClone.style.left = rect.left + 'px';
  imgClone.style.top = rect.top + 'px';
  imgClone.style.width = rect.width + 'px';
  imgClone.style.height = rect.height + 'px';
  imgClone.style.borderRadius = '8px';
  imgClone.style.transition = 'all 0.9s cubic-bezier(0.5,-0.2,0.2,1.2)';
  imgClone.style.zIndex = 9999;
  imgClone.style.opacity = '1';
  imgClone.style.pointerEvents = 'none';
  document.body.appendChild(imgClone);

  setTimeout(() => {
    imgClone.style.left = cartRect.left + cartRect.width / 2 + 'px';
    imgClone.style.top = cartRect.top + cartRect.height / 2 + 'px';
    imgClone.style.width = '25px';
    imgClone.style.height = '25px';
    imgClone.style.opacity = '0.3';
  }, 50);

  setTimeout(() => imgClone.remove(), 900);
}

/* ==== 💥 Hiệu ứng rung icon giỏ ==== */
function animateCartIcon() {
  const cartImg = document.querySelector('#cart-icon img');
  if (!cartImg) return;
  cartImg.classList.add('cart-bounce');
  setTimeout(() => cartImg.classList.remove('cart-bounce'), 500);
}

/* ==== 🛒 Giỏ hàng với hiệu ứng bay & cập nhật realtime ==== */
// thêm tham số imgOverride để dùng được từ trang chi tiết sản phẩm
function addToCart(pid, qty = 1, imgOverride = null) {
  const imgElement =
    imgOverride ||
    document.querySelector(`.product-card button[onclick="addToCart(${pid})"]`)
      ?.closest('.product-card')
      ?.querySelector('.thumb img');

  fetch("/HeThongChamSocCaKoi/backend/api/shop/add_to_cart.php", {
    method: "POST",
    headers: { "Content-Type": "application/json" },
    body: JSON.stringify({ ProductID: pid, Quantity: qty })
  })
    .then(r => r.json())
    .then(res => {
      if (res.success) {
        toast("🛒 Đã thêm vào giỏ hàng!", "success");
        if (imgElement) flyToCart(imgElement);

        const badge = document.querySelector("#cart-badge");
        if (badge) {
          badge.style.display = "inline-block";
          badge.textContent = res.distinct_count ?? badge.textContent;
        }
        animateCartIcon();
      } else {
        toast(res.error || "Không thể thêm vào giỏ hàng", "error");
      }
    })
    .catch(() => toast("Lỗi kết nối máy chủ", "error"));
}

/* ==== ✅ Kiểm tra thông tin người dùng trước khi mua ==== */
async function checkUserInfoBeforeBuy(pid) {
  try {
    const res = await fetch('/HeThongChamSocCaKoi/backend/api/users/profile/get_info.php');
    const data = await res.json();
    const fullNameInput = document.getElementById('userFullName');
    const phoneInput = document.getElementById('userPhone');
    const addrInput = document.getElementById('userAddress');
    const modal = document.getElementById('confirm-info-modal');

    if (fullNameInput) fullNameInput.value = data.FullName || '';
    if (phoneInput) phoneInput.value = data.Phone || '';
    if (addrInput) addrInput.value = data.Address || '';
    if (modal) modal.style.display = 'flex';

    window._pendingBuyProductId = pid;
  } catch {
    toast('Lỗi tải thông tin người dùng', 'error');
  }
}

/* ==== ⚡ Mua ngay ==== */
let buyProduct = null;

function buyNow(pid) {
  fetch(`/HeThongChamSocCaKoi/backend/api/shop/products/get_one.php?id=${pid}`)
    .then(r => r.json())
    .then(p => {
      if (p.error) return toast(p.error, "error");
      buyProduct = p;
      const imgEl = document.getElementById("buy-img");
      const nameEl = document.getElementById("buy-name");
      const priceEl = document.getElementById("buy-price");
      const qtyInput = document.getElementById("buy-quantity");
      const modal = document.getElementById("buy-modal");

      if (imgEl) imgEl.src = p.ImageURL || "/HeThongChamSocCaKoi/assets/images/default_product.png";
      if (nameEl) nameEl.textContent = p.Name;
      if (priceEl) priceEl.textContent = formatPrice(p.Price) + " đ";
      if (qtyInput) {
        qtyInput.max = p.Stock;
        qtyInput.value = 1;
      }
      updateBuyTotal();
      if (modal) modal.style.display = "flex";
      document.body.style.overflow = "hidden";
    })
    .catch(() => toast("Lỗi tải thông tin sản phẩm", "error"));
}

function updateBuyTotal() {
  const qtyInput = document.getElementById("buy-quantity");
  const totalEl = document.getElementById("buy-total");
  if (!qtyInput || !totalEl) return;

  const qty = parseInt(qtyInput.value) || 1;
  const total = (buyProduct?.Price || 0) * qty;
  totalEl.textContent = "Tổng cộng: " + formatPrice(total) + " đ";
}

/* ==== Thanh toán ==== */
async function confirmBuyNow() {
  const qtyInput = document.getElementById("buy-quantity");
  const methodSelect = document.getElementById("pay-method");
  if (!qtyInput || !methodSelect) return;

  const qty = parseInt(qtyInput.value);
  if (!buyProduct || qty < 1) return toast("Số lượng không hợp lệ", "error");

  const total = buyProduct.Price * qty;
  const method = methodSelect.value;
  toast("🔁 Đang tạo đơn hàng...");

  try {
    const res = await fetch("/HeThongChamSocCaKoi/backend/api/shop/create_order.php", {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({
        ProductID: buyProduct.ProductID,
        Quantity: qty,
        TotalAmount: total,
        PaymentMethod: method
      })
    });
    const data = await res.json();

    if (!data.success) return toast(data.error || "Lỗi tạo đơn hàng", "error");

    const orderId = data.order_id;
    toast("✅ Đơn hàng đã tạo, chuyển đến thanh toán...");
    setTimeout(() => {
      window.location.href =
        `/HeThongChamSocCaKoi/backend/api/payment/create_payment.php?amount=${total}&orderId=${orderId}&payment_method=${method}`;
    }, 1000);
  } catch (err) {
    toast("❌ Lỗi khi tạo đơn hàng", "error");
  }
}

function closeBuyModal() {
  const modal = document.getElementById("buy-modal");
  if (modal) modal.style.display = "none";
  document.body.style.overflow = "";
}

document.addEventListener("input", e => {
  if (e.target.id === "buy-quantity") updateBuyTotal();
});
