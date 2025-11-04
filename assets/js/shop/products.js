let state = {
  page: 1,
  per_page: 12,
  q: '',
  category: '',
  order_by: 'ProductID',
  order_dir: 'DESC'
};

/* ===== Toast stack ===== */
function toast(message, type = 'success') {
  const stack = document.getElementById('toast-stack');
  const item = document.createElement('div');
  item.className = `toast ${type}`;
  item.innerHTML = `<i>${type === 'success' ? '✅' : type === 'error' ? '❌' : '⚠️'}</i><span>${message}</span>`;
  stack.appendChild(item);
  setTimeout(() => item.classList.add('hide'), 2600);
  setTimeout(() => item.remove(), 3200);
}

document.addEventListener('DOMContentLoaded', () => {
  bindToolbar();
  loadCategories();
  loadProducts();
});

/* ==== Bộ lọc & sắp xếp ==== */
function bindToolbar() {
  document.getElementById('search-input').addEventListener('input', debounce(e => {
    state.q = e.target.value.trim(); state.page = 1; loadProducts();
  }, 400));

  document.getElementById('category-filter').addEventListener('change', e => {
    state.category = e.target.value; state.page = 1; loadProducts();
  });

  document.getElementById('sort-select').addEventListener('change', e => {
    const [by, dir] = e.target.value.split('|');
    state.order_by = by; state.order_dir = dir; state.page = 1; loadProducts();
  });

  document.getElementById('prev-page').onclick = () => { if (state.page > 1) { state.page--; loadProducts(); } };
  document.getElementById('next-page').onclick = () => { state.page++; loadProducts(); };
}

/* ==== Load danh mục ==== */
function loadCategories() {
  fetch('/HeThongChamSocCaKoi/backend/api/shop/products/get_categories.php')
    .then(r => r.json())
    .then(cats => {
      const sel = document.getElementById('category-filter');
      const sel2 = document.getElementById('product-category');
      sel.innerHTML = '<option value="">Tất cả loại</option>' + cats.map(c => `<option value="${c.CategoryID}">${c.CategoryName}</option>`).join('');
      sel2.innerHTML = cats.map(c => `<option value="${c.CategoryID}">${c.CategoryName}</option>`).join('');
    });
}

/* ==== Load danh sách sản phẩm ==== */
function loadProducts() {
  const params = new URLSearchParams({
    page: state.page, per_page: state.per_page, q: state.q,
    category: state.category, order_by: state.order_by, order_dir: state.order_dir
  });
  fetch('/HeThongChamSocCaKoi/backend/api/shop/products/list.php?' + params.toString())
    .then(r => r.json())
    .then(res => {
      const grid = document.getElementById('products-grid');
      const items = res.items || [];
      if (!items.length && state.page > 1) { state.page--; return loadProducts(); }

      grid.innerHTML = items.map(p => cardHTML(p)).join('');
      document.getElementById('page-info').textContent =
        `Trang ${res.page} / ${Math.max(1, Math.ceil(res.total / res.per_page))}`;
    })
    .catch(() => toast('Không tải được sản phẩm', 'error'));
}

/* ==== Hiển thị thẻ sản phẩm ==== */
function cardHTML(p) {
  const img = p.ImageURL ? `<img src="${p.ImageURL}" alt="">` : `<div class="noimg">No image</div>`;
  let actionHTML = '';

  if (window.role === 'Admin' || window.role === 'Shop') {
    actionHTML = `
      <div class="card-actions">
        <button class="btn small" onclick='openProductForm("edit", ${JSON.stringify(p)})'>Sửa</button>
        <a class="btn small danger" href="/HeThongChamSocCaKoi/backend/api/shop/products/delete.php?id=${p.ProductID}" onclick="return confirm('Xóa sản phẩm này?')">Xóa</a>
      </div>`;
  } else {
    actionHTML = `
      <div class="buy-actions">
        <button class="btn add-cart" onclick="addToCart(${p.ProductID})">🛒 Thêm vào giỏ</button>
        <button class="btn buy-now" onclick="checkUserInfoBeforeBuy(${p.ProductID})">⚡ Mua ngay</button>
      </div>`;
  }

  return `
    <div class="product-card">
      <div class="thumb">${img}</div>
      <div class="info">
        <div class="name" title="${escapeHtml(p.Name)}">${escapeHtml(p.Name)}</div>
        <div class="meta">
          <span class="price">${formatPrice(p.Price)} đ</span>
          <span class="stock">Kho: ${p.Stock}</span>
        </div>
        <div class="cate">${escapeHtml(p.CategoryName || '')}</div>
        ${actionHTML}
      </div>
    </div>`;
}

/* ==== Modal add/edit ==== */
function openProductForm(mode, product = {}) {
  document.getElementById('product-form-modal').style.display = 'flex';
  document.getElementById('product-form-title').innerText = (mode === 'add') ? 'Thêm sản phẩm' : 'Sửa sản phẩm';
  document.getElementById('product-form-submit').innerText = (mode === 'add') ? 'Thêm' : 'Cập nhật';

  const form = document.getElementById('product-form');
  form.reset();
  form.mode = mode;

  form.elements['ProductID'].value = product.ProductID || '';
  form.elements['CategoryID'].value = product.CategoryID || '';
  form.elements['Name'].value = product.Name || '';
  form.elements['Price'].value = product.Price ?? '';
  form.elements['Stock'].value = product.Stock ?? '';
  form.elements['Description'].value = product.Description || '';
  form.elements['CurrentImageURL'].value = product.ImageURL || '';

  document.getElementById('product-current-image').innerHTML =
    product.ImageURL ? `<a href="${product.ImageURL}" target="_blank">Xem ảnh</a>` : '—';

  const imgInput = form.querySelector('input[name="ImageFile"]');
  if (imgInput) imgInput.value = '';

  form.onsubmit = submitProductForm;
}
function closeProductForm() { document.getElementById('product-form-modal').style.display = 'none'; }

function submitProductForm(e) {
  e.preventDefault();
  const form = e.target;
  const formData = new FormData(form);
  const url = (form.mode === 'add')
    ? '/HeThongChamSocCaKoi/backend/api/shop/products/add.php'
    : '/HeThongChamSocCaKoi/backend/api/shop/products/edit.php';

  fetch(url, { method: 'POST', body: formData })
    .then(r => r.json())
    .then(res => {
      if (res.success) {
        toast('Lưu sản phẩm thành công', 'success');
        closeProductForm();
        loadProducts();
      } else toast(res.error || 'Lỗi lưu sản phẩm', 'error');
    })
    .catch(() => toast('Không thể kết nối máy chủ', 'error'));
}

/* ==== Helpers ==== */
function debounce(fn, wait) { let t; return (...a) => { clearTimeout(t); t = setTimeout(() => fn(...a), wait); }; }
function formatPrice(v) { return Number(v || 0).toLocaleString('vi-VN'); }
function escapeHtml(s) { return (s || '').replace(/[&<>"']/g, m => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' }[m])); }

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
function addToCart(pid) {
  const imgElement = document.querySelector(`.product-card button[onclick="addToCart(${pid})"]`)
    ?.closest('.product-card')
    ?.querySelector('.thumb img');

  fetch("/HeThongChamSocCaKoi/backend/api/shop/add_to_cart.php", {
    method: "POST",
    headers: { "Content-Type": "application/json" },
    body: JSON.stringify({ ProductID: pid, Quantity: 1 })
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
    document.getElementById('userFullName').value = data.FullName || '';
    document.getElementById('userPhone').value = data.Phone || '';
    document.getElementById('userAddress').value = data.Address || '';
    document.getElementById('confirm-info-modal').style.display = 'flex';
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
      document.getElementById("buy-img").src = p.ImageURL || "/HeThongChamSocCaKoi/assets/images/default_product.png";
      document.getElementById("buy-name").textContent = p.Name;
      document.getElementById("buy-price").textContent = formatPrice(p.Price) + " đ";
      document.getElementById("buy-quantity").max = p.Stock;
      document.getElementById("buy-quantity").value = 1;
      updateBuyTotal();
      document.getElementById("buy-modal").style.display = "flex";
      document.body.style.overflow = "hidden";
    })
    .catch(() => toast("Lỗi tải thông tin sản phẩm", "error"));
}

function updateBuyTotal() {
  const qty = parseInt(document.getElementById("buy-quantity").value) || 1;
  const total = (buyProduct?.Price || 0) * qty;
  document.getElementById("buy-total").textContent = "Tổng cộng: " + formatPrice(total) + " đ";
}

/* ==== Thanh toán ==== */
async function confirmBuyNow() {
  const qty = parseInt(document.getElementById("buy-quantity").value);
  if (!buyProduct || qty < 1) return toast("Số lượng không hợp lệ", "error");

  const total = buyProduct.Price * qty;
  const method = document.getElementById("pay-method").value;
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
      window.location.href = `/HeThongChamSocCaKoi/backend/api/payment/create_payment.php?amount=${total}&orderId=${orderId}&payment_method=${method}`;
    }, 1000);
  } catch (err) {
    toast("❌ Lỗi khi tạo đơn hàng", "error");
  }
}

function closeBuyModal() {
  document.getElementById("buy-modal").style.display = "none";
  document.body.style.overflow = "";
}

document.addEventListener("input", e => {
  if (e.target.id === "buy-quantity") updateBuyTotal();
});
