<?php
$page_title = 'KoiCareS Shop - Sản phẩm chăm sóc cá Koi';
$seo_meta = [
    'title' => 'KoiCareS Marketplace - Sản phẩm chăm sóc hồ cá Koi',
    'description' => 'Mua cá Koi, thức ăn, thiết bị lọc, hóa chất xử lý nước và phụ kiện chăm sóc hồ cá Koi từ các shop chuyên ngành trên KoiCareS.',
    'canonical' => 'https://koicares.xyz/HeThongChamSocCaKoi/frontend/customer/shopping/products.php',
    'image' => '/HeThongChamSocCaKoi/assets/images/marketplace/market_hero_koi_school.jpg',
    'type' => 'website',
];
include '../../../includes/header.php';
?>

<script src="https://unpkg.com/lucide@latest"></script>
<link rel="stylesheet" href="/HeThongChamSocCaKoi/assets/css/shop/products.css?v=<?= filemtime(__DIR__ . '/../../../assets/css/shop/products.css') ?>">
<link rel="stylesheet" href="/HeThongChamSocCaKoi/assets/css/shop/customer-commerce.css?v=<?= filemtime(__DIR__ . '/../../../assets/css/shop/customer-commerce.css') ?>">
<?php include '../../../includes/shopping_commerce_header.php'; ?>

<div class="shop-market-page">
    <main class="commerce-container">
        <nav class="commerce-breadcrumb" aria-label="Điều hướng">
            <a href="/HeThongChamSocCaKoi/frontend/customer/dashboard.php">Trang chủ</a>
            <span>/</span>
            <strong>Mua sắm</strong>
        </nav>

        <div class="market-mobile-filter">
            <label class="market-search">
                <i data-lucide="search"></i>
                <input type="search" id="search-input-mobile" placeholder="Tìm sản phẩm, thiết bị, thức ăn...">
            </label>
            <div class="market-mobile-filter-row">
                <select id="category-filter-mobile" aria-label="Danh mục">
                    <option value="">Tất cả danh mục</option>
                </select>
                <select id="sort-select-mobile" aria-label="Sắp xếp">
                    <option value="recommend|DESC">Gợi ý phù hợp</option>
                    <option value="ProductID|DESC">Mới nhất</option>
                    <option value="Price|ASC">Giá thấp đến cao</option>
                    <option value="Price|DESC">Giá cao đến thấp</option>
                </select>
            </div>
        </div>

        <div class="market-layout">
            <aside class="market-sidebar">
                <div class="market-filter-card">
                    <div class="market-filter-title">
                        <span><i data-lucide="sliders-horizontal"></i> Bộ lọc sản phẩm</span>
                        <button type="button" id="reset-market-filters">Đặt lại</button>
                    </div>

                    <label class="market-field">
                        <span>Tìm kiếm</span>
                        <div class="market-search">
                            <i data-lucide="search"></i>
                            <input type="search" id="search-input" placeholder="Tên hoặc mã sản phẩm">
                        </div>
                    </label>

                    <label class="market-field">
                        <span>Danh mục</span>
                        <select id="category-filter">
                            <option value="">Tất cả danh mục</option>
                        </select>
                    </label>

                    <label class="market-field">
                        <span>Vị trí shop</span>
                        <select id="location-filter">
                            <option value="">Toàn quốc</option>
                        </select>
                    </label>

                    <fieldset class="market-field">
                        <legend>Khoảng giá</legend>
                        <div class="market-price-range">
                            <input type="number" id="price-min" min="0" placeholder="Từ">
                            <span>–</span>
                            <input type="number" id="price-max" min="0" placeholder="Đến">
                        </div>
                        <button id="apply-price-btn" class="market-filter-apply" type="button">Áp dụng mức giá</button>
                    </fieldset>

                    <label class="market-field">
                        <span>Sắp xếp</span>
                        <select id="sort-select">
                            <option value="recommend|DESC">Gợi ý phù hợp</option>
                            <option value="ProductID|DESC">Sản phẩm mới nhất</option>
                            <option value="Price|ASC">Giá thấp đến cao</option>
                            <option value="Price|DESC">Giá cao đến thấp</option>
                            <option value="Name|ASC">Tên A–Z</option>
                        </select>
                    </label>
                </div>
            </aside>

            <section class="market-results">
                <header class="market-results-header">
                    <div>
                        <p class="commerce-eyebrow">KoiCareS Marketplace</p>
                        <h1>Sản phẩm dành cho hồ cá Koi</h1>
                        <p id="toolbar-result">Đang tải sản phẩm...</p>
                    </div>
                    <a class="market-wishlist-link" href="/HeThongChamSocCaKoi/frontend/customer/shopping/wishlist.php">
                        <i data-lucide="heart"></i>
                        Yêu thích
                    </a>
                </header>

                <section id="banner-carousel" class="market-hero" aria-label="Khuyến mãi nổi bật">
                    <div id="banner-slides-container" class="market-hero-slides"></div>
                    <button id="banner-prev" class="market-hero-control prev" type="button" aria-label="Banner trước">
                        <i data-lucide="chevron-left"></i>
                    </button>
                    <button id="banner-next" class="market-hero-control next" type="button" aria-label="Banner sau">
                        <i data-lucide="chevron-right"></i>
                    </button>
                    <div id="banner-indicators" class="market-hero-indicators"></div>
                </section>

                <section class="market-benefits" aria-label="Cam kết mua sắm">
                    <div class="market-benefit">
                        <span class="market-benefit-icon orange"><i data-lucide="badge-percent"></i></span>
                        <span><strong>Ưu đãi mỗi ngày</strong><small>Voucher từ shop và hệ thống</small></span>
                    </div>
                    <div class="market-benefit">
                        <span class="market-benefit-icon green"><i data-lucide="shield-check"></i></span>
                        <span><strong>Vận chuyển an toàn</strong><small>Quy trình riêng cho cá Koi</small></span>
                    </div>
                    <div class="market-benefit">
                        <span class="market-benefit-icon blue"><i data-lucide="message-circle"></i></span>
                        <span><strong>Trao đổi trực tiếp</strong><small>Chat với shop trước khi mua</small></span>
                    </div>
                    <div class="market-benefit">
                        <span class="market-benefit-icon violet"><i data-lucide="rotate-ccw"></i></span>
                        <span><strong>Bảo vệ đơn hàng</strong><small>Theo dõi và khiếu nại rõ ràng</small></span>
                    </div>
                </section>

                <div id="products-grid" class="market-product-grid" aria-live="polite"></div>

                <nav class="market-pagination" aria-label="Phân trang">
                    <button id="prev-page" type="button" aria-label="Trang trước">
                        <i data-lucide="chevron-left"></i>
                    </button>
                    <span id="page-info">Trang 1 / 1</span>
                    <button id="next-page" type="button" aria-label="Trang sau">
                        <i data-lucide="chevron-right"></i>
                    </button>
                </nav>
            </section>
        </div>
    </main>
</div>

<div id="toast-stack" class="toast-stack" aria-live="polite"></div>
<div id="global-loading" class="commerce-loading" hidden>
    <span class="commerce-loading-spinner"></span>
    <span>Đang tải sản phẩm...</span>
</div>

<script>window.role = 'Customer';</script>
<script src="/HeThongChamSocCaKoi/assets/js/shop/products.js?v=<?= filemtime(__DIR__ . '/../../../assets/js/shop/products.js') ?>"></script>

<?php include '../../../includes/footer.php'; ?>
