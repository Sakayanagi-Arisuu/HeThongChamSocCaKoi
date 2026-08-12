<?php
$commerceQuery = trim((string)($_GET['q'] ?? ''));
$commercePath = strtok($_SERVER['REQUEST_URI'] ?? '', '?');
$commerceLinks = [
    ['label' => 'Tất cả sản phẩm', 'icon' => 'fa-border-all', 'href' => '/HeThongChamSocCaKoi/frontend/customer/shopping/products.php'],
    ['label' => 'Cá Koi', 'icon' => 'fa-fish', 'href' => '/HeThongChamSocCaKoi/frontend/customer/shopping/products.php?category=7'],
    ['label' => 'Thức ăn', 'icon' => 'fa-bowl-food', 'href' => '/HeThongChamSocCaKoi/frontend/customer/shopping/products.php?category=1'],
    ['label' => 'Thiết bị lọc', 'icon' => 'fa-filter-circle-dollar', 'href' => '/HeThongChamSocCaKoi/frontend/customer/shopping/products.php?category=3'],
    ['label' => 'Hóa chất xử lý', 'icon' => 'fa-flask', 'href' => '/HeThongChamSocCaKoi/frontend/customer/shopping/products.php?category=2'],
    ['label' => 'Phụ kiện', 'icon' => 'fa-screwdriver-wrench', 'href' => '/HeThongChamSocCaKoi/frontend/customer/shopping/products.php?category=4'],
    ['label' => 'Đơn hàng', 'icon' => 'fa-box', 'href' => '/HeThongChamSocCaKoi/frontend/customer/shopping/orders.php'],
];
?>
<section class="commerce-shell" aria-label="Điều hướng mua sắm">
    <div class="commerce-shell-main">
        <a class="commerce-shell-brand" href="/HeThongChamSocCaKoi/frontend/customer/shopping/products.php">
            <span>KoiCareS</span>
            <small>Marketplace</small>
        </a>

        <form class="commerce-shell-search" action="/HeThongChamSocCaKoi/frontend/customer/shopping/products.php" method="get" data-commerce-search-form>
            <i class="fas fa-search" aria-hidden="true"></i>
            <input type="search" name="q" value="<?= htmlspecialchars($commerceQuery) ?>" autocomplete="off" data-commerce-search-input
                placeholder="Tìm cá Koi, thức ăn, thiết bị, phụ kiện..." aria-label="Tìm kiếm sản phẩm">
            <button type="submit">Tìm kiếm</button>
            <div class="commerce-search-suggest" data-commerce-search-suggest hidden></div>
        </form>

        <div class="commerce-shell-shortcuts">
            <a href="/HeThongChamSocCaKoi/frontend/customer/shopping/wishlist.php">
                <i class="far fa-heart"></i><span>Yêu thích</span>
            </a>
            <a href="/HeThongChamSocCaKoi/frontend/customer/shopping/orders.php">
                <i class="fas fa-box-open"></i><span>Đơn mua</span>
            </a>
        </div>
    </div>

    <nav class="commerce-shell-categories" aria-label="Danh mục mua sắm">
        <?php foreach ($commerceLinks as $index => $link): ?>
            <a href="<?= htmlspecialchars($link['href']) ?>"
               class="<?= $index === 0 && str_contains($commercePath, '/shopping/products.php') ? 'active' : '' ?>">
                <i class="fas <?= htmlspecialchars($link['icon']) ?>"></i>
                <span><?= htmlspecialchars($link['label']) ?></span>
            </a>
        <?php endforeach; ?>
        <a class="commerce-shell-promo <?= str_contains($commercePath, '/shopping/promotions.php') ? 'active' : '' ?>" href="/HeThongChamSocCaKoi/frontend/customer/shopping/promotions.php">
            <i class="fas fa-gift"></i><span>Ưu đãi</span>
        </a>
    </nav>
</section>

<script>
(() => {
    if (window.KoiCareCommerceSearchReady) return;
    window.KoiCareCommerceSearchReady = true;

    const endpoint = '/HeThongChamSocCaKoi/backend/api/shop/products/list.php';
    const detailUrl = id => `/HeThongChamSocCaKoi/frontend/customer/shopping/product_detail.php?id=${Number(id)}`;
    const cache = new Map();

    const escapeHtml = value => String(value || '').replace(/[&<>"']/g, char => ({
        '&': '&amp;',
        '<': '&lt;',
        '>': '&gt;',
        '"': '&quot;',
        "'": '&#039;'
    }[char]));

    const normalizeImage = url => {
        if (!url) return '/HeThongChamSocCaKoi/assets/images/default_product.png';
        return /^https?:\/\//i.test(url) ? url : '/' + String(url).replace(/^\/+/, '');
    };

    const formatPrice = value => Number(value || 0).toLocaleString('vi-VN') + ' đ';

    const debounce = (fn, delay = 220) => {
        let timer = null;
        return (...args) => {
            clearTimeout(timer);
            timer = setTimeout(() => fn(...args), delay);
        };
    };

    function hideBox(box) {
        if (!box) return;
        box.hidden = true;
        box.innerHTML = '';
    }

    function renderBox(form, box, items, query) {
        if (!box) return;
        const trimmed = String(query || '').trim();
        if (!trimmed) {
            hideBox(box);
            return;
        }

        if (!items.length) {
            box.innerHTML = `
                <div class="commerce-search-empty">Không có gợi ý phù hợp.</div>
                <a class="commerce-search-all" href="/HeThongChamSocCaKoi/frontend/customer/shopping/products.php?q=${encodeURIComponent(trimmed)}">
                    Xem tất cả kết quả cho "${escapeHtml(trimmed)}"
                </a>
            `;
            box.hidden = false;
            return;
        }

        box.innerHTML = `
            <div class="commerce-search-suggest-head">Gợi ý sản phẩm</div>
            ${items.map(item => `
                <a class="commerce-search-item" href="${detailUrl(item.ProductID)}">
                    <img src="${escapeHtml(normalizeImage(item.ImageURL))}" alt="${escapeHtml(item.Name)}">
                    <span>
                        <strong>${escapeHtml(item.Name)}</strong>
                        <small>${escapeHtml(item.CategoryName || 'Sản phẩm')} · ${escapeHtml(item.ShopName || 'KoiCareS Shop')}</small>
                    </span>
                    <b>${escapeHtml(formatPrice(item.Price))}</b>
                </a>
            `).join('')}
            <a class="commerce-search-all" href="/HeThongChamSocCaKoi/frontend/customer/shopping/products.php?q=${encodeURIComponent(trimmed)}">
                Xem tất cả kết quả
            </a>
        `;
        box.hidden = false;
    }

    async function fetchSuggestions(query) {
        const key = query.toLowerCase();
        if (cache.has(key)) return cache.get(key);

        const params = new URLSearchParams({
            scope: 'public',
            page: '1',
            per_page: '6',
            q: query,
            order_by: 'SoldCount',
            order_dir: 'DESC'
        });
        const response = await fetch(`${endpoint}?${params.toString()}`);
        const data = await response.json();
        const items = Array.isArray(data.items) ? data.items : [];
        cache.set(key, items);
        return items;
    }

    function initForm(form) {
        const input = form.querySelector('[data-commerce-search-input]');
        const box = form.querySelector('[data-commerce-search-suggest]');
        if (!input || !box) return;

        const run = debounce(async () => {
            const query = input.value.trim();
            if (query.length < 2) {
                hideBox(box);
                return;
            }

            box.hidden = false;
            box.innerHTML = '<div class="commerce-search-empty">Đang tìm gợi ý...</div>';
            try {
                const items = await fetchSuggestions(query);
                if (input.value.trim() !== query) return;
                renderBox(form, box, items, query);
            } catch (error) {
                hideBox(box);
            }
        }, 220);

        input.addEventListener('input', run);
        input.addEventListener('focus', run);
        input.addEventListener('keydown', event => {
            if (event.key === 'Escape') {
                hideBox(box);
                input.blur();
            }
        });
    }

    document.querySelectorAll('[data-commerce-search-form]').forEach(initForm);

    document.addEventListener('click', event => {
        document.querySelectorAll('[data-commerce-search-form]').forEach(form => {
            if (!form.contains(event.target)) {
                hideBox(form.querySelector('[data-commerce-search-suggest]'));
            }
        });
    });
})();
</script>
