<?php
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
header('Content-Type: text/html; charset=utf-8');

require_once __DIR__ . '/../../../includes/db.php';
require_once __DIR__ . '/../../../includes/security/csrf.php';
require_once __DIR__ . '/../../../includes/community_v2.php';

$conn->set_charset('utf8mb4');
$currentUser = kcs_community_current_user($conn, false);
if (!$currentUser) {
    header('Location: /HeThongChamSocCaKoi/frontend/auth/login_normal.php');
    exit;
}
if (($currentUser['Role'] ?? '') !== 'Admin') {
    header('Location: /HeThongChamSocCaKoi/frontend/community/index.php');
    exit;
}

$page_title = 'Moderation Center - Cộng đồng KoiCareS';
$active_menu = 'news';
$communityCsrf = kcs_csrf_token('community');

include __DIR__ . '/../../../includes/header.php';
?>
<link rel="stylesheet" href="/HeThongChamSocCaKoi/assets/css/community/community-v2.css?v=<?= (int)@filemtime(__DIR__ . '/../../../assets/css/community/community-v2.css') ?>">

<main class="kcs-community-shell">
    <div class="kcs-community-container">
        <section class="kc-community-hero kc-admin-hero" aria-labelledby="community-admin-title">
            <span class="kc-community-kicker"><i class="fa-solid fa-shield-halved" aria-hidden="true"></i> Admin Moderation</span>
            <h1 id="community-admin-title">Trung tâm kiểm duyệt cộng đồng</h1>
            <p>Quản lý báo cáo, bài viết, khóa bình luận, ghim nội dung quan trọng và hạn chế tài khoản vi phạm mà không cần quay lại code cũ.</p>
            <div class="kc-community-hero-actions">
                <a class="kc-btn kc-btn-soft" href="/HeThongChamSocCaKoi/frontend/community/index.php">
                    <i class="fa-solid fa-arrow-left" aria-hidden="true"></i> Về cộng đồng
                </a>
                <button class="kc-btn kc-btn-orange" id="community-admin-refresh" type="button">
                    <i class="fa-solid fa-rotate" aria-hidden="true"></i> Tải lại dữ liệu
                </button>
            </div>
        </section>

        <section id="community-admin-summary" class="kc-admin-summary" aria-label="Tổng quan kiểm duyệt"></section>

        <section class="kc-admin-workspace" aria-label="Không gian kiểm duyệt">
            <nav class="kc-admin-tabs" aria-label="Nhóm kiểm duyệt">
                <button class="kc-feed-tab is-active" type="button" data-admin-tab="reports"><i class="fa-regular fa-flag"></i> Báo cáo</button>
                <button class="kc-feed-tab" type="button" data-admin-tab="posts"><i class="fa-regular fa-newspaper"></i> Bài viết</button>
                <button class="kc-feed-tab" type="button" data-admin-tab="bans"><i class="fa-solid fa-user-lock"></i> Hạn chế</button>
            </nav>

            <section class="kc-admin-grid" data-admin-panel="reports">
                <div class="kc-community-panel">
                    <div class="kc-admin-section-head">
                        <div>
                            <h2>Báo cáo bài viết</h2>
                            <p>Ưu tiên xử lý các báo cáo đang chờ để giữ bảng tin sạch.</p>
                        </div>
                    </div>
                    <div id="community-post-reports" class="kc-admin-list" aria-live="polite"></div>
                </div>
                <div class="kc-community-panel">
                    <div class="kc-admin-section-head">
                        <div>
                            <h2>Báo cáo bình luận</h2>
                            <p>Ẩn hoặc gỡ bình luận vi phạm, hạn chế người dùng nếu cần.</p>
                        </div>
                    </div>
                    <div id="community-comment-reports" class="kc-admin-list" aria-live="polite"></div>
                </div>
            </section>

            <section class="kc-admin-grid" data-admin-panel="posts" hidden>
                <div class="kc-community-panel kc-admin-wide">
                    <div class="kc-admin-section-head">
                        <div>
                            <h2>Quản lý bài viết</h2>
                            <p>Ẩn, khóa bình luận, ghim, xóa mềm hoặc khôi phục bài viết.</p>
                        </div>
                    </div>
                    <div id="community-admin-posts" class="kc-admin-list kc-admin-post-list" aria-live="polite"></div>
                </div>
            </section>

            <section class="kc-admin-grid" data-admin-panel="bans" hidden>
                <div class="kc-community-panel kc-admin-wide">
                    <div class="kc-admin-section-head">
                        <div>
                            <h2>Tài khoản đang bị hạn chế</h2>
                            <p>Theo dõi ban cộng đồng/full ban đang còn hiệu lực và mở hạn chế khi đã xử lý xong.</p>
                        </div>
                    </div>
                    <div id="community-admin-bans" class="kc-admin-list" aria-live="polite"></div>
                </div>
            </section>
        </section>
    </div>
</main>

<div id="community-admin-action-modal" class="kc-modal" hidden role="dialog" aria-modal="true" aria-labelledby="community-admin-action-title">
    <div class="kc-modal-panel">
        <div class="kc-modal-header">
            <h2 id="community-admin-action-title">Xử lý nội dung</h2>
            <button class="kc-icon-btn" type="button" data-close-admin-modal aria-label="Đóng"><i class="fa-solid fa-xmark"></i></button>
        </div>
        <form id="community-admin-action-form">
            <div class="kc-modal-body">
                <p id="community-admin-action-message" style="margin-top:0; line-height:1.6;"></p>
                <div class="kc-field">
                    <label for="community-admin-action-reason">Ghi chú / lý do</label>
                    <textarea id="community-admin-action-reason" name="reason" maxlength="1000" placeholder="Ghi rõ lý do để người dùng và admin khác hiểu quyết định này."></textarea>
                </div>
            </div>
            <div class="kc-modal-actions">
                <button class="kc-btn kc-btn-soft" type="button" data-close-admin-modal>Hủy</button>
                <button class="kc-btn kc-btn-primary" type="submit"><i class="fa-solid fa-check"></i> Xác nhận</button>
            </div>
        </form>
    </div>
</div>

<div id="community-admin-ban-modal" class="kc-modal" hidden role="dialog" aria-modal="true" aria-labelledby="community-admin-ban-title">
    <div class="kc-modal-panel">
        <div class="kc-modal-header">
            <h2 id="community-admin-ban-title">Hạn chế tài khoản</h2>
            <button class="kc-icon-btn" type="button" data-close-admin-modal aria-label="Đóng"><i class="fa-solid fa-xmark"></i></button>
        </div>
        <form id="community-admin-ban-form">
            <div class="kc-modal-body">
                <p id="community-admin-ban-target" style="margin-top:0; line-height:1.6;"></p>
                <div class="kc-form-grid">
                    <div class="kc-field">
                        <label for="community-admin-ban-type">Loại hạn chế</label>
                        <select id="community-admin-ban-type" name="ban_type">
                            <option value="comment_only">Chỉ cấm bình luận</option>
                            <option value="post_only">Chỉ cấm đăng bài</option>
                            <option value="full_ban">Cấm đăng bài và bình luận</option>
                        </select>
                    </div>
                    <div class="kc-field">
                        <label for="community-admin-ban-scope">Phạm vi</label>
                        <select id="community-admin-ban-scope" name="scope">
                            <option value="community">Chỉ cộng đồng</option>
                            <option value="all">Toàn hệ thống tương tác</option>
                        </select>
                    </div>
                    <div class="kc-field">
                        <label for="community-admin-ban-duration">Thời hạn ngày</label>
                        <input id="community-admin-ban-duration" name="duration_days" type="number" min="0" max="365" value="7">
                        <small>Nhập 0 nếu muốn hạn chế vô thời hạn.</small>
                    </div>
                    <div class="kc-field">
                        <label for="community-admin-ban-reason">Lý do</label>
                        <textarea id="community-admin-ban-reason" name="reason" required maxlength="1000" placeholder="Ví dụ: spam quảng cáo sai quy định, công kích người dùng khác..."></textarea>
                    </div>
                </div>
            </div>
            <div class="kc-modal-actions">
                <button class="kc-btn kc-btn-soft" type="button" data-close-admin-modal>Hủy</button>
                <button class="kc-btn kc-btn-danger" type="submit"><i class="fa-solid fa-user-lock"></i> Hạn chế</button>
            </div>
        </form>
    </div>
</div>

<script>
window.KCSCommunityAdmin = {
    csrf: <?= json_encode($communityCsrf, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>,
    currentUser: <?= json_encode([
        'id' => (int)$currentUser['UserID'],
        'username' => (string)$currentUser['Username'],
        'name' => (string)($currentUser['FullName'] ?: $currentUser['Username']),
        'role' => (string)$currentUser['Role'],
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>
};
</script>
<script src="/HeThongChamSocCaKoi/assets/js/community/community-admin-v2.js?v=<?= (int)@filemtime(__DIR__ . '/../../../assets/js/community/community-admin-v2.js') ?>"></script>
<?php include __DIR__ . '/../../../includes/footer.php'; ?>
