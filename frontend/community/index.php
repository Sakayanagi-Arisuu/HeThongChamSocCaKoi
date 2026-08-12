<?php
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
header('Content-Type: text/html; charset=utf-8');

require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/security/csrf.php';
require_once __DIR__ . '/../../includes/community_v2.php';

$conn->set_charset('utf8mb4');
$currentUser = kcs_community_current_user($conn, false);
if (!$currentUser) {
    header('Location: /HeThongChamSocCaKoi/frontend/auth/login_normal.php');
    exit;
}

$page_title = 'Cộng đồng KoiCareS';
$active_menu = 'news';
$communityCsrf = kcs_csrf_token('community');
$allowedPostTypes = kcs_community_allowed_post_types((string)$currentUser['Role']);

include __DIR__ . '/../../includes/header.php';

$avatarHtml = $currentUser['AvatarURL']
    ? '<img class="kc-avatar" src="' . htmlspecialchars($currentUser['AvatarURL'], ENT_QUOTES, 'UTF-8') . '" alt="Ảnh đại diện" loading="lazy" decoding="async">'
    : '<span class="kc-avatar-fallback" aria-hidden="true">' . htmlspecialchars(kcs_community_initials($currentUser), ENT_QUOTES, 'UTF-8') . '</span>';
?>
<link rel="stylesheet" href="/HeThongChamSocCaKoi/assets/css/community/community-v2.css?v=<?= (int)@filemtime(__DIR__ . '/../../assets/css/community/community-v2.css') ?>">

<main class="kcs-community-shell">
    <div class="kcs-community-container">
        <section class="kc-community-hero" aria-labelledby="community-title">
            <span class="kc-community-kicker"><i class="fa-solid fa-comments" aria-hidden="true"></i> KoiCareS Community</span>
            <h1 id="community-title">Nơi người nuôi Koi, shop và hệ thống cùng trao đổi rõ ràng hơn.</h1>
            <p>Đăng kinh nghiệm chăm hồ, hỏi đáp nhanh, chia sẻ sản phẩm phù hợp và theo dõi các cập nhật từ gian hàng trong hệ sinh thái KoiCareS.</p>
            <div class="kc-community-hero-actions">
                <button class="kc-btn kc-btn-orange" type="button" id="community-open-composer">
                    <i class="fa-solid fa-pen-to-square" aria-hidden="true"></i> Đăng bài mới
                </button>
                <a class="kc-btn kc-btn-soft" href="/HeThongChamSocCaKoi/frontend/customer/shopping/products.php">
                    <i class="fa-solid fa-store" aria-hidden="true"></i> Về marketplace
                </a>
            </div>
        </section>

        <div class="kc-community-layout">
            <aside class="kc-community-sidebar" aria-label="Bộ lọc cộng đồng">
                <section class="kc-community-panel">
                    <h2 class="kc-panel-title">Kênh nội dung</h2>
                    <nav class="kc-community-nav">
                        <button type="button" class="kc-feed-tab is-active" data-scope="all"><i class="fa-solid fa-layer-group"></i> Tất cả</button>
                        <button type="button" class="kc-feed-tab" data-scope="following"><i class="fa-solid fa-user-check"></i> Đang theo dõi</button>
                        <button type="button" class="kc-feed-tab" data-scope="shops"><i class="fa-solid fa-bullhorn"></i> Tin shop</button>
                        <button type="button" class="kc-feed-tab" data-scope="mine"><i class="fa-solid fa-user-pen"></i> Bài của tôi</button>
                        <a href="/HeThongChamSocCaKoi/frontend/users/public_profile.php?id=<?= (int)$currentUser['UserID'] ?>"><i class="fa-solid fa-id-card"></i> Trang cá nhân</a>
                    </nav>
                </section>
            </aside>

            <section class="kc-community-main" aria-label="Bảng tin cộng đồng">
                <section class="kc-composer-card" aria-label="Tạo bài viết nhanh">
                    <div class="kc-composer-trigger">
                        <?= $avatarHtml ?>
                        <button type="button" class="kc-composer-input" id="community-quick-composer">
                            <?= htmlspecialchars($currentUser['FullName'] ?: $currentUser['Username'], ENT_QUOTES, 'UTF-8') ?>, bạn muốn chia sẻ gì?
                        </button>
                        <button class="kc-btn kc-btn-primary" type="button" id="community-open-composer-secondary">
                            <i class="fa-solid fa-plus" aria-hidden="true"></i> Tạo bài
                        </button>
                    </div>
                </section>

                <section class="kc-feed-toolbar" aria-label="Tìm kiếm cộng đồng">
                    <label class="kc-feed-search">
                        <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
                        <input id="community-search" type="search" placeholder="Tìm bài viết, shop, kinh nghiệm chăm Koi..." autocomplete="off">
                    </label>
                    <div class="kc-feed-tabs" aria-label="Bộ lọc nhanh">
                        <button type="button" class="kc-feed-tab is-active" data-scope="all">Mới nhất</button>
                        <button type="button" class="kc-feed-tab" data-scope="shops">Shop quảng bá</button>
                        <button type="button" class="kc-feed-tab" data-scope="following">Theo dõi</button>
                    </div>
                </section>

                <div id="community-feed" class="kc-feed-list" aria-live="polite"></div>
                <button id="community-load-more" class="kc-btn kc-btn-soft" type="button" hidden>
                    <i class="fa-solid fa-arrow-down" aria-hidden="true"></i> Tải thêm bài viết
                </button>
            </section>

            <aside class="kc-community-rail" aria-label="Gợi ý sử dụng cộng đồng">
                <section class="kc-community-panel kc-rail-card">
                    <?php if ($currentUser['Role'] === 'Admin'): ?>
                        <h3>Kiểm duyệt cộng đồng</h3>
                        <p>Admin có thể xử lý báo cáo, ẩn/khóa/ghim bài và hạn chế tài khoản vi phạm từ moderation center.</p>
                        <a class="kc-btn kc-btn-primary" href="/HeThongChamSocCaKoi/frontend/community/admin/moderation.php">
                            <i class="fa-solid fa-shield-halved" aria-hidden="true"></i> Mở moderation
                        </a>
                    <?php elseif ($currentUser['Role'] === 'Shop'): ?>
                        <h3>Dành cho shop</h3>
                        <p>Shop có thể đăng cập nhật tồn kho, giới thiệu combo chăm hồ, trả lời câu hỏi và kéo khách về gian hàng.</p>
                        <button class="kc-btn kc-btn-primary" type="button" id="community-open-shop-post">
                            <i class="fa-solid fa-bullhorn" aria-hidden="true"></i> Đăng tin shop
                        </button>
                    <?php else: ?>
                        <h3>Dành cho người nuôi Koi</h3>
                        <p>Theo dõi kinh nghiệm chăm hồ, hỏi đáp với cộng đồng và xem cập nhật từ các shop chuyên ngành.</p>
                        <a class="kc-btn kc-btn-soft" href="/HeThongChamSocCaKoi/frontend/customer/shopping/products.php">
                            <i class="fa-solid fa-bag-shopping" aria-hidden="true"></i> Xem sản phẩm
                        </a>
                    <?php endif; ?>
                </section>
            </aside>
        </div>
    </div>
</main>

<?php include __DIR__ . '/partials/community_modals.php'; ?>

<script>
window.KCSCommunity = {
    mode: 'feed',
    csrf: <?= json_encode($communityCsrf, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>,
    allowedPostTypes: <?= json_encode($allowedPostTypes, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>,
    currentUser: <?= json_encode([
        'id' => (int)$currentUser['UserID'],
        'username' => (string)$currentUser['Username'],
        'name' => (string)($currentUser['FullName'] ?: $currentUser['Username']),
        'role' => (string)$currentUser['Role'],
        'avatar' => (string)$currentUser['AvatarURL'],
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>
};
</script>
<script src="/HeThongChamSocCaKoi/assets/js/community/community-v2.js?v=<?= (int)@filemtime(__DIR__ . '/../../assets/js/community/community-v2.js') ?>"></script>
<script>
document.getElementById('community-open-composer-secondary')?.addEventListener('click', () => {
    document.getElementById('community-open-composer')?.click();
});
document.getElementById('community-open-shop-post')?.addEventListener('click', () => {
    document.getElementById('community-open-composer')?.click();
    const type = document.querySelector('#community-post-form select[name="post_type"]');
    if (type) type.value = 'shop_update';
});
</script>
<?php include __DIR__ . '/../../includes/footer.php'; ?>
