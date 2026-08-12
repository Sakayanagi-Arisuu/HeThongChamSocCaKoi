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

$targetUsername = trim((string)($_GET['u'] ?? ''));
if ($targetUsername === '') {
    $targetUsername = (string)$currentUser['Username'];
}

$stmt = $conn->prepare("
    SELECT UserID, Username, FullName, AvatarURL, CoverURL, Role, Bio, Title
    FROM Users
    WHERE Username = ? AND IsDeleted = 0
    LIMIT 1
");
$stmt->bind_param('s', $targetUsername);
$stmt->execute();
$profile = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$profile) {
    $page_title = 'Không tìm thấy hồ sơ cộng đồng';
    $active_menu = 'news';
    include __DIR__ . '/../../includes/header.php';
    ?>
    <link rel="stylesheet" href="/HeThongChamSocCaKoi/assets/css/community/community-v2.css?v=<?= (int)@filemtime(__DIR__ . '/../../assets/css/community/community-v2.css') ?>">
    <main class="kcs-community-shell">
        <div class="kcs-community-container">
            <div class="kc-empty">
                <strong>Không tìm thấy hồ sơ cộng đồng.</strong>
                <p>Tài khoản có thể đã bị xóa hoặc đường dẫn không đúng.</p>
                <a class="kc-btn kc-btn-primary" href="/HeThongChamSocCaKoi/frontend/community/index.php">Về cộng đồng</a>
            </div>
        </div>
    </main>
    <?php include __DIR__ . '/../../includes/footer.php'; ?>
    <?php exit; ?>
<?php
}

$profile['AvatarURL'] = kcs_community_asset_url($profile['AvatarURL'] ?? '');
$profile['CoverURL'] = kcs_community_asset_url($profile['CoverURL'] ?? '');
$isOwnProfile = (int)$profile['UserID'] === (int)$currentUser['UserID'];
$page_title = ($profile['FullName'] ?: $profile['Username']) . ' - Cộng đồng KoiCareS';
$active_menu = 'news';
$communityCsrf = kcs_csrf_token('community');
$allowedPostTypes = kcs_community_allowed_post_types((string)$currentUser['Role']);

include __DIR__ . '/../../includes/header.php';

$coverStyle = $profile['CoverURL'] ? ' style="--profile-cover: url(\'' . htmlspecialchars($profile['CoverURL'], ENT_QUOTES, 'UTF-8') . '\')"' : '';
$avatarSrc = $profile['AvatarURL'] ?: 'https://ui-avatars.com/api/?name=' . rawurlencode((string)($profile['FullName'] ?: $profile['Username'])) . '&background=087c85&color=fff';
?>
<link rel="stylesheet" href="/HeThongChamSocCaKoi/assets/css/community/community-v2.css?v=<?= (int)@filemtime(__DIR__ . '/../../assets/css/community/community-v2.css') ?>">

<main class="kcs-community-shell">
    <div class="kcs-community-container">
        <section class="kc-profile-card" aria-labelledby="community-profile-name">
            <div id="community-profile-cover" class="kc-profile-cover"<?= $coverStyle ?>></div>
            <div class="kc-profile-body">
                <img id="community-profile-avatar" class="kc-profile-avatar" src="<?= htmlspecialchars($avatarSrc, ENT_QUOTES, 'UTF-8') ?>" alt="Ảnh đại diện <?= htmlspecialchars((string)($profile['FullName'] ?: $profile['Username']), ENT_QUOTES, 'UTF-8') ?>" loading="lazy" decoding="async">
                <h1 id="community-profile-name"><?= htmlspecialchars((string)($profile['FullName'] ?: $profile['Username']), ENT_QUOTES, 'UTF-8') ?></h1>
                <p id="community-profile-meta"><?= htmlspecialchars((string)$profile['Role'], ENT_QUOTES, 'UTF-8') ?> · <?= htmlspecialchars((string)($profile['Title'] ?? 'Cộng đồng KoiCareS'), ENT_QUOTES, 'UTF-8') ?></p>
                <p id="community-profile-bio"><?= htmlspecialchars((string)($profile['Bio'] ?: 'Chưa có giới thiệu.'), ENT_QUOTES, 'UTF-8') ?></p>
                <div class="kc-community-hero-actions">
                    <a class="kc-btn kc-btn-soft" href="/HeThongChamSocCaKoi/frontend/community/index.php"><i class="fa-solid fa-arrow-left"></i> Về bảng tin</a>
                    <?php if ($isOwnProfile): ?>
                        <button id="community-open-composer" class="kc-btn kc-btn-primary" type="button"><i class="fa-solid fa-pen-to-square"></i> Đăng bài</button>
                    <?php else: ?>
                        <button class="kc-btn kc-btn-primary" type="button" data-action="follow" data-target-user-id="<?= (int)$profile['UserID'] ?>"><i class="fa-solid fa-user-plus"></i> Theo dõi</button>
                    <?php endif; ?>
                </div>
            </div>
        </section>

        <div class="kc-community-layout" style="grid-template-columns: minmax(0, 1fr) minmax(230px, 300px);">
            <section class="kc-community-main" aria-label="Bài viết của hồ sơ">
                <section class="kc-feed-toolbar" aria-label="Tìm trong hồ sơ">
                    <label class="kc-feed-search">
                        <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
                        <input id="community-search" type="search" placeholder="Tìm trong bài viết của <?= htmlspecialchars((string)($profile['FullName'] ?: $profile['Username']), ENT_QUOTES, 'UTF-8') ?>..." autocomplete="off">
                    </label>
                    <a class="kc-btn kc-btn-soft" href="/HeThongChamSocCaKoi/frontend/community/index.php">Bảng tin</a>
                </section>
                <div id="community-feed" class="kc-feed-list" aria-live="polite"></div>
                <button id="community-load-more" class="kc-btn kc-btn-soft" type="button" hidden>
                    <i class="fa-solid fa-arrow-down" aria-hidden="true"></i> Tải thêm
                </button>
            </section>

            <aside class="kc-community-rail" aria-label="Thông tin hồ sơ">
                <section class="kc-community-panel kc-rail-card">
                    <h3>Thông tin nhanh</h3>
                    <p><?= $profile['Role'] === 'Shop' ? 'Đây là gian hàng có thể đăng tin sản phẩm, ưu đãi và trao đổi với người mua.' : 'Trang cá nhân tập hợp các bài viết, câu hỏi và trao đổi trong cộng đồng.' ?></p>
                    <?php if ($profile['Role'] === 'Shop'): ?>
                        <a class="kc-btn kc-btn-soft" href="/HeThongChamSocCaKoi/frontend/customer/shopping/shop.php?shop_id=<?= (int)$profile['UserID'] ?>"><i class="fa-solid fa-store"></i> Xem gian hàng</a>
                    <?php endif; ?>
                </section>
            </aside>
        </div>
    </div>
</main>

<?php include __DIR__ . '/partials/community_modals.php'; ?>

<script>
window.KCSCommunity = {
    mode: 'profile',
    profileUsername: <?= json_encode((string)$profile['Username'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>,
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
