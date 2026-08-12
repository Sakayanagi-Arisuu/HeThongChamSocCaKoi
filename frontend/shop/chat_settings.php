<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once '../../includes/check_login.php';
require_once '../../includes/security/csrf.php';

$role = $_SESSION['role'] ?? 'Customer';
if (!in_array($role, ['Shop', 'Admin'], true)) {
    header('Location: /HeThongChamSocCaKoi/frontend/customer/shopping/products.php');
    exit;
}

$page_title = 'Cài đặt chat - KoiCareS Seller Center';
include '../../includes/header.php';
$chatSettingsCsrf = kcs_csrf_token('chat');
?>

<link rel="stylesheet" href="/HeThongChamSocCaKoi/assets/css/shop/chat-settings.css?v=<?= filemtime(__DIR__ . '/../../assets/css/shop/chat-settings.css') ?>">

<main class="chat-settings-page">
    <section class="chat-settings-hero">
        <div>
            <p class="chat-settings-kicker">Seller Center</p>
            <h1>Cài đặt chat khách hàng</h1>
            <p>Thiết lập lời chào, trả lời tự động và câu trả lời nhanh để shop phản hồi giống một gian hàng thương mại điện tử chuyên nghiệp hơn.</p>
        </div>
        <a class="chat-settings-inbox" href="#messages" data-open-chat-inbox>
            <i class="fas fa-comments"></i>
            Mở hộp thư
        </a>
    </section>

    <section class="chat-settings-layout">
        <form id="chat-settings-form" class="chat-settings-card">
            <div class="chat-settings-card-head">
                <div>
                    <h2>Tự động hóa phản hồi</h2>
                    <p>Shop vẫn có thể trả lời thủ công; auto-reply chỉ giúp khách nhận phản hồi đầu tiên ngay lập tức.</p>
                </div>
                <label class="chat-settings-toggle">
                    <input type="checkbox" id="auto_reply_enabled" checked>
                    <span></span>
                    Bật auto-reply
                </label>
            </div>

            <div class="chat-settings-statusbar">
                <span id="auto-reply-state-pill" class="chat-settings-state-pill is-on">Auto-reply đang bật</span>
                <span id="chat-settings-save-state" class="chat-settings-save-state">Đang tải cấu hình...</span>
            </div>

            <label class="chat-settings-field">
                <span>Lời chào mặc định</span>
                <textarea id="greeting_message" rows="3" maxlength="500" placeholder="Ví dụ: Shop đã nhận tin nhắn của bạn..."></textarea>
            </label>

            <div class="chat-settings-field">
                <span>Câu trả lời nhanh</span>
                <div id="quick-replies-list" class="quick-replies-list"></div>
                <div class="chat-settings-presets" aria-label="Mẫu câu nhanh">
                    <button type="button" data-preset="Shop kiểm tra tồn kho và báo bạn ngay nhé.">Tồn kho</button>
                    <button type="button" data-preset="Bạn gửi giúp shop địa chỉ nhận hàng để mình ước tính thời gian giao nhé.">Vận chuyển</button>
                    <button type="button" data-preset="Shop đã nhận yêu cầu, mình kiểm tra đơn và phản hồi lại trong ít phút.">Kiểm tra đơn</button>
                </div>
                <button type="button" id="add-quick-reply" class="chat-settings-secondary">
                    <i class="fas fa-plus"></i> Thêm câu nhanh
                </button>
            </div>

            <div class="chat-settings-template-grid">
                <label class="chat-settings-field">
                    <span>Mẫu hỏi tồn kho</span>
                    <textarea id="stock_template" rows="4" maxlength="700"></textarea>
                </label>
                <label class="chat-settings-field">
                    <span>Mẫu hỏi vận chuyển</span>
                    <textarea id="shipping_template" rows="4" maxlength="700"></textarea>
                </label>
                <label class="chat-settings-field">
                    <span>Mẫu hỏi ưu đãi</span>
                    <textarea id="promo_template" rows="4" maxlength="700"></textarea>
                </label>
            </div>

            <div class="chat-settings-actions">
                <button type="button" id="reload-chat-settings" class="chat-settings-secondary">Tải lại</button>
                <button type="submit" id="save-chat-settings" class="chat-settings-primary">
                    <i class="fas fa-floppy-disk"></i>
                    Lưu cài đặt
                </button>
            </div>
        </form>

        <aside class="chat-settings-preview">
            <div class="preview-card">
                <span class="preview-badge">Preview</span>
                <h2>Khách sẽ thấy gì?</h2>
                <div class="preview-thread">
                    <div class="preview-bubble customer">Sản phẩm này còn hàng không shop?</div>
                    <div class="preview-bubble shop" id="auto-reply-preview">Shop đã nhận câu hỏi về tồn kho. Mình kiểm tra số lượng thực tế và phản hồi ngay.</div>
                </div>
                <ul>
                    <li>Quick replies hiện trong khung chat của shop.</li>
                    <li>Auto-reply chỉ gửi khi khách hỏi các mẫu phổ biến như tồn kho, vận chuyển, ưu đãi.</li>
                    <li>Shop nên viết câu ngắn, rõ hành động tiếp theo, tránh hứa thời gian không chắc chắn.</li>
                </ul>
            </div>
        </aside>
    </section>
</main>

<div id="chat-settings-toast" class="chat-settings-toast" aria-live="polite"></div>

<script>
window.KCS_CHAT_SETTINGS_CSRF = <?= json_encode($chatSettingsCsrf, JSON_UNESCAPED_UNICODE) ?>;
</script>
<script src="/HeThongChamSocCaKoi/assets/js/chat/chat_settings.js?v=<?= filemtime(__DIR__ . '/../../assets/js/chat/chat_settings.js') ?>"></script>

<?php include '../../includes/footer.php'; ?>
