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

$postId = max(0, (int)($_GET['id'] ?? 0));
if ($postId <= 0) {
    header('Location: /HeThongChamSocCaKoi/frontend/community/index.php');
    exit;
}

$page_title = 'Chi tiết bài viết - Cộng đồng KoiCareS';
$active_menu = 'news';
$communityCsrf = kcs_csrf_token('community');
$allowedPostTypes = kcs_community_allowed_post_types((string)$currentUser['Role']);

include __DIR__ . '/../../includes/header.php';
?>
<link rel="stylesheet" href="/HeThongChamSocCaKoi/assets/css/community/community-v2.css?v=<?= (int)@filemtime(__DIR__ . '/../../assets/css/community/community-v2.css') ?>">

<main class="kcs-community-shell">
    <div class="kcs-community-container">
        <section class="kc-community-hero" aria-labelledby="community-detail-title">
            <span class="kc-community-kicker"><i class="fa-regular fa-eye" aria-hidden="true"></i> Community permalink</span>
            <h1 id="community-detail-title">Chi tiết bài viết cộng đồng</h1>
            <p>Xem toàn bộ nội dung, bình luận và các trao đổi liên quan đến bài viết này.</p>
            <div class="kc-community-hero-actions">
                <a class="kc-btn kc-btn-soft" href="/HeThongChamSocCaKoi/frontend/community/index.php">
                    <i class="fa-solid fa-arrow-left" aria-hidden="true"></i> Về bảng tin
                </a>
                <button class="kc-btn kc-btn-orange" type="button" id="community-open-composer">
                    <i class="fa-solid fa-pen-to-square" aria-hidden="true"></i> Đăng bài mới
                </button>
            </div>
        </section>

        <div class="kc-community-layout" style="grid-template-columns: minmax(0, 1fr) minmax(230px, 300px);">
            <section class="kc-community-main" aria-label="Chi tiết bài viết">
                <div id="community-feed" class="kc-feed-list" aria-live="polite"></div>
            </section>
            <aside class="kc-community-rail" aria-label="Gợi ý">
                <section class="kc-community-panel kc-rail-card">
                    <h3>Tham gia trao đổi</h3>
                    <p>Bạn có thể thích, bình luận hoặc báo cáo nếu nội dung không phù hợp. Các hành động đều dùng giao diện xác nhận riêng, không dùng alert trình duyệt.</p>
                </section>
                <section class="kc-community-panel kc-rail-card">
                    <h3>Điều hướng nhanh</h3>
                    <a class="kc-btn kc-btn-soft" href="/HeThongChamSocCaKoi/frontend/community/index.php"><i class="fa-solid fa-comments"></i> Cộng đồng</a>
                </section>
            </aside>
        </div>
    </div>
</main>

<?php include __DIR__ . '/partials/community_modals.php'; ?>

<script>
window.KCSCommunity = {
    mode: 'detail',
    detailPostId: <?= (int)$postId ?>,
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
<?php include __DIR__ . '/../../includes/footer.php'; ?>
