document.addEventListener('DOMContentLoaded', () => {
  loadWishlist();
});

function loadWishlist() {
  fetch('/HeThongChamSocCaKoi/backend/api/shop/wishlist/list.php')
    .then(r => r.json())
    .then(res => {
      if (!res.success) return toast(res.error || 'Không tải được danh sách yêu thích', 'error');
      const items = res.items || [];
      const grid = document.getElementById('wishlist-grid');
      const empty = document.getElementById('wishlist-empty');

      if (!items.length) {
        if (empty) empty.style.display = 'block';
        if (grid) grid.style.display = 'none';
        return;
      }
      if (empty) empty.style.display = 'none';
      if (grid) {
        grid.style.display = 'grid';
        grid.innerHTML = items.map(p => wishlistCardHTML(p)).join('');
      }
    })
    .catch(() => toast('Lỗi kết nối máy chủ', 'error'));
}

function wishlistCardHTML(p) {
  const imageUrl = p.ImageURL
    ? (String(p.ImageURL).startsWith('/') ? p.ImageURL : '/' + String(p.ImageURL).replace(/^\/+/, ''))
    : '/HeThongChamSocCaKoi/assets/images/default_product.png';

  return `
    <div class="wishlist-card">
      <a href="/HeThongChamSocCaKoi/frontend/shop/product_detail.php?id=${p.ProductID}" class="thumb">
        <img src="${imageUrl}" alt="${escapeHtml(p.Name)}">
      </a>
      <div class="body">
        <a class="name" href="/HeThongChamSocCaKoi/frontend/shop/product_detail.php?id=${p.ProductID}">
          ${escapeHtml(p.Name)}
        </a>
        <div class="price">${formatPrice(p.Price)} đ</div>
        <div class="actions">
          <button class="btn primary" onclick="addToCart(${p.ProductID})">Thêm vào giỏ</button>
          <button class="btn" onclick="removeFromWishlist(${p.ProductID}, this)">Bỏ thích</button>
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
      if (!res.success) return toast(res.error || 'Không thể cập nhật yêu thích', 'error');
      toast('Đã bỏ khỏi danh sách yêu thích');
      // reload list
      loadWishlist();
    })
    .catch(() => toast('Lỗi kết nối máy chủ', 'error'));
}
