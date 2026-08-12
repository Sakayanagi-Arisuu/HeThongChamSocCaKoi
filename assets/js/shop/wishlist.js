document.addEventListener('DOMContentLoaded', () => {
  const sortSel = document.getElementById('wishlist-sort');
  if (sortSel) {
    sortSel.addEventListener('change', loadWishlist);
  }
  loadWishlist();
});

function wishlistEscapeHtml(value) {
  return String(value || '').replace(/[&<>"']/g, char => ({
    '&': '&amp;',
    '<': '&lt;',
    '>': '&gt;',
    '"': '&quot;',
    "'": '&#039;'
  })[char]);
}

function wishlistFormatPrice(value) {
  return Number(value || 0).toLocaleString('vi-VN');
}

function wishlistToast(message, type = 'success') {
  if (typeof window.toast === 'function') {
    window.toast(message, type);
    return;
  }

  let stack = document.getElementById('toast-stack');
  if (!stack) {
    stack = document.createElement('div');
    stack.id = 'toast-stack';
    stack.className = 'toast-stack';
    document.body.appendChild(stack);
  }
  const item = document.createElement('div');
  item.className = `toast ${type}`;
  item.textContent = message;
  stack.appendChild(item);
  window.setTimeout(() => item.remove(), 3200);
}

function addWishlistItemToCart(productId) {
  fetch('/HeThongChamSocCaKoi/backend/api/shop/add_to_cart.php', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ ProductID: productId, Quantity: 1 })
  })
    .then(r => r.json())
    .then(res => {
      if (!res.success) {
        wishlistToast(res.error || 'Không thể thêm vào giỏ hàng', 'error');
        return;
      }
      wishlistToast('Đã thêm sản phẩm vào giỏ hàng');
      const badge = document.getElementById('cart-badge');
      if (badge && res.distinct_count !== undefined) {
        badge.textContent = res.distinct_count;
        badge.style.display = Number(res.distinct_count) > 0 ? 'flex' : 'none';
      }
    })
    .catch(() => wishlistToast('Không thể kết nối giỏ hàng', 'error'));
}

function loadWishlist() {
  fetch('/HeThongChamSocCaKoi/backend/api/shop/wishlist/list.php')
    .then(async r => {
      const res = await r.json();
      if (!r.ok) {
        throw new Error(res.error || 'Không tải được danh sách yêu thích');
      }
      return res;
    })
    .then(res => {
      if (!res.success) return wishlistToast(res.error || 'Không tải được danh sách yêu thích', 'error');
      let items = res.items || [];

      const grid = document.getElementById('wishlist-grid');
      const empty = document.getElementById('wishlist-empty');
      const countEl = document.getElementById('wishlist-count');
      const sortSel = document.getElementById('wishlist-sort');

      if (!items.length) {
        if (empty) empty.style.display = 'block';
        if (grid) grid.style.display = 'none';
        if (countEl) countEl.textContent = 'Danh sách yêu thích trống';
        updateWishlistStats([]);
        return;
      }

      // Sắp xếp client-side
      const sortVal = sortSel ? sortSel.value : 'created_desc';
      items = [...items]; // clone

      if (sortVal === 'price_asc') {
        items.sort((a, b) => Number(a.Price || 0) - Number(b.Price || 0));
      } else if (sortVal === 'price_desc') {
        items.sort((a, b) => Number(b.Price || 0) - Number(a.Price || 0));
      } else if (sortVal === 'sold_desc') {
        items.sort((a, b) => Number(b.SoldCount || 0) - Number(a.SoldCount || 0));
      } else {
        // created_desc: backend đã ORDER BY CreatedAt DESC
      }

      if (empty) empty.style.display = 'none';
      if (grid) {
        grid.style.display = 'grid';
        grid.innerHTML = items.map(p => wishlistCardHTML(p)).join('');
      }
      if (countEl) {
        countEl.textContent = `${items.length} sản phẩm yêu thích`;
      }
      updateWishlistStats(items);
    })
    .catch(error => {
      console.error('Wishlist load error:', error);
      wishlistToast(error.message || 'Không tải được danh sách yêu thích', 'error');
    });
}

function updateWishlistStats(items) {
  const totalEl = document.getElementById('wishlist-stat-total');
  const stockEl = document.getElementById('wishlist-stat-stock');
  const favEl = document.getElementById('wishlist-stat-fav');
  const list = Array.isArray(items) ? items : [];
  const inStock = list.filter(item => Number(item.Stock || 0) > 0).length;
  const favoriteTotal = list.reduce((sum, item) => sum + Number(item.FavoriteCount || 0), 0);

  if (totalEl) totalEl.textContent = list.length.toLocaleString('vi-VN');
  if (stockEl) stockEl.textContent = inStock.toLocaleString('vi-VN');
  if (favEl) favEl.textContent = favoriteTotal.toLocaleString('vi-VN');
}


function wishlistCardHTML(p) {
  const imageUrl = p.ImageURL
    ? (String(p.ImageURL).startsWith('/') ? p.ImageURL : '/' + String(p.ImageURL).replace(/^\/+/, ''))
    : '/HeThongChamSocCaKoi/assets/images/default_product.png';

  const sold = Number(p.SoldCount || 0);
  const stock = Number(p.Stock ?? 0);
  const favCount = Number(p.FavoriteCount || 0);

  return `
    <div class="wishlist-card">
      <a href="/HeThongChamSocCaKoi/frontend/customer/shopping/product_detail.php?id=${p.ProductID}" class="thumb">
        <img src="${imageUrl}" alt="${wishlistEscapeHtml(p.Name || 'Sản phẩm')}" loading="lazy" decoding="async">
      </a>
      <div class="body">
        <a class="name" href="/HeThongChamSocCaKoi/frontend/customer/shopping/product_detail.php?id=${p.ProductID}">
          ${wishlistEscapeHtml(p.Name || 'Sản phẩm')}
        </a>
        <div class="price">${wishlistFormatPrice(p.Price)} đ</div>
        <div class="sub-meta">
          <span class="sold">Đã bán ${sold}</span>
          <span class="stock ${stock <= 0 ? 'out' : ''}">
            ${stock > 0 ? 'Kho: ' + stock : 'Hết hàng'}
          </span>
        </div>
        <div class="favorite-row">
          <i class="far fa-heart"></i> ${favCount.toLocaleString('vi-VN')} lượt yêu thích
        </div>
        <div class="actions">
          <button type="button" class="btn primary" onclick="addWishlistItemToCart(${p.ProductID})">Thêm vào giỏ</button>
          <button type="button" class="btn" onclick="removeFromWishlist(${p.ProductID}, this)">Bỏ thích</button>
        </div>
      </div>
    </div>
  `;
}


function removeFromWishlist(pid, btn) {
  fetch('/HeThongChamSocCaKoi/backend/api/shop/wishlist/toggle.php', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ ProductID: pid })
  })
    .then(r => r.json())
    .then(res => {
      if (!res.success) return wishlistToast(res.error || 'Không thể cập nhật yêu thích', 'error');
      wishlistToast('Đã bỏ khỏi danh sách yêu thích');
      // reload list
      loadWishlist();
    })
    .catch(() => wishlistToast('Không thể cập nhật danh sách yêu thích', 'error'));
}
