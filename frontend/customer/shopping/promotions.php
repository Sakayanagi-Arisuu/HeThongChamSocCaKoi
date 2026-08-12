<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
$page_title = 'Ưu đãi & voucher - KoiCareS';
include '../../../includes/header.php';
?>

<link rel="stylesheet" href="/HeThongChamSocCaKoi/assets/css/shop/customer-commerce.css?v=<?= filemtime(__DIR__ . '/../../../assets/css/shop/customer-commerce.css') ?>">
<link rel="stylesheet" href="/HeThongChamSocCaKoi/assets/css/shop/customer-vouchers.css?v=<?= filemtime(__DIR__ . '/../../../assets/css/shop/customer-vouchers.css') ?>">
<?php include '../../../includes/shopping_commerce_header.php'; ?>

<main class="voucher-market-page">
    <section class="voucher-market-hero">
        <div>
            <span class="voucher-market-eyebrow"><i class="fas fa-ticket"></i> Kho ưu đãi KoiCareS</span>
            <h1>Lưu voucher hôm nay,<br>mua sắm nhẹ ví hơn</h1>
            <p>Chọn mã toàn sàn hoặc mã riêng của từng shop. Voucher đã lưu sẽ xuất hiện ngay tại bước thanh toán.</p>
        </div>
        <div class="voucher-market-hero-art" aria-hidden="true">
            <span>-10%</span>
            <span>-50K</span>
            <i class="fas fa-gift"></i>
        </div>
    </section>

    <section class="voucher-market-panel">
        <header class="voucher-market-toolbar">
            <div>
                <h2>Voucher đang có</h2>
                <p id="voucher-market-count">Đang tải ưu đãi phù hợp...</p>
            </div>
            <div class="voucher-market-tabs" role="tablist">
                <button type="button" class="active" data-voucher-filter="all">Tất cả</button>
                <button type="button" data-voucher-filter="saved">Đã lưu</button>
            </div>
        </header>

        <div id="customer-voucher-grid" class="customer-voucher-grid"></div>
        <div id="customer-voucher-empty" class="customer-voucher-empty" hidden>
            <i class="fas fa-ticket-alt"></i>
            <strong>Chưa có voucher phù hợp</strong>
            <span>Hãy quay lại sau hoặc xem thêm ưu đãi từ các gian hàng.</span>
        </div>
    </section>
</main>

<div id="toast-stack" class="toast-stack"></div>
<script>
window.CUSTOMER_VOUCHER_PAGE = {
    loggedIn: <?= !empty($_SESSION['userid']) ? 'true' : 'false' ?>,
    loginUrl: '/HeThongChamSocCaKoi/frontend/auth/login_normal.php'
};
</script>
<script src="/HeThongChamSocCaKoi/assets/js/shop/customer-vouchers.js?v=<?= filemtime(__DIR__ . '/../../../assets/js/shop/customer-vouchers.js') ?>"></script>

<?php include '../../../includes/footer.php'; ?>
