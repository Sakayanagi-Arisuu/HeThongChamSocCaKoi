<?php
declare(strict_types=1);

$communityCurrentUser = $currentUser ?? [];
$communityAllowedTypes = $allowedPostTypes ?? ['discussion', 'question'];
$communityTypeLabels = [
    'discussion' => 'Thảo luận',
    'question' => 'Hỏi đáp',
    'shop_update' => 'Tin shop / quảng bá',
    'announcement' => 'Thông báo hệ thống',
];
$communityAvatarHtml = !empty($communityCurrentUser['AvatarURL'])
    ? '<img class="kc-avatar" src="' . htmlspecialchars((string)$communityCurrentUser['AvatarURL'], ENT_QUOTES, 'UTF-8') . '" alt="Ảnh đại diện" loading="lazy" decoding="async">'
    : '<span class="kc-avatar-fallback" aria-hidden="true">' . htmlspecialchars(function_exists('kcs_community_initials') ? kcs_community_initials($communityCurrentUser) : 'K', ENT_QUOTES, 'UTF-8') . '</span>';
?>

<div id="community-post-modal" class="kc-modal" hidden role="dialog" aria-modal="true" aria-labelledby="community-post-title">
    <div class="kc-modal-panel">
        <div class="kc-modal-header">
            <h2 id="community-post-title">Tạo bài viết cộng đồng</h2>
            <button class="kc-icon-btn" type="button" data-close-modal aria-label="Đóng"><i class="fa-solid fa-xmark"></i></button>
        </div>
        <form id="community-post-form" enctype="multipart/form-data">
            <div class="kc-modal-body">
                <div class="kc-composer-trigger" style="margin-bottom: 14px;">
                    <?= $communityAvatarHtml ?>
                    <div>
                        <strong><?= htmlspecialchars((string)($communityCurrentUser['FullName'] ?? $communityCurrentUser['Username'] ?? 'KoiCareS'), ENT_QUOTES, 'UTF-8') ?></strong>
                        <div class="kc-post-meta"><?= htmlspecialchars((string)($communityCurrentUser['Role'] ?? 'Customer'), ENT_QUOTES, 'UTF-8') ?> · Đăng vào cộng đồng</div>
                    </div>
                </div>

                <div class="kc-form-grid">
                    <div class="kc-field">
                        <label for="community-post-type">Loại bài viết</label>
                        <select id="community-post-type" name="post_type">
                            <?php foreach ($communityAllowedTypes as $type): ?>
                                <option value="<?= htmlspecialchars((string)$type, ENT_QUOTES, 'UTF-8') ?>">
                                    <?= htmlspecialchars($communityTypeLabels[$type] ?? (string)$type, ENT_QUOTES, 'UTF-8') ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="kc-field">
                        <label for="community-post-privacy">Phạm vi hiển thị</label>
                        <select id="community-post-privacy" name="privacy">
                            <option value="public">Công khai</option>
                            <option value="followers">Người theo dõi</option>
                            <option value="private">Chỉ mình tôi</option>
                        </select>
                    </div>

                    <div class="kc-field">
                        <label for="community-post-title-input">Tiêu đề ngắn</label>
                        <input id="community-post-title-input" name="title" maxlength="180" placeholder="Ví dụ: Combo lọc nước cho hồ 10m3">
                    </div>

                    <div class="kc-field">
                        <label for="community-post-content">Nội dung</label>
                        <textarea id="community-post-content" name="content" maxlength="5000" placeholder="Chia sẻ kinh nghiệm, câu hỏi, cập nhật shop hoặc thông tin sản phẩm..."></textarea>
                        <small>Nội dung nên rõ ngữ cảnh: hồ/cá/sản phẩm/vấn đề cần trao đổi.</small>
                    </div>

                    <div class="kc-field">
                        <label for="community-post-link">Link liên quan</label>
                        <input id="community-post-link" name="link_url" type="url" placeholder="https://...">
                    </div>

                    <div class="kc-field">
                        <label for="community-media-input">Ảnh / video đính kèm</label>
                        <input id="community-media-input" name="media[]" type="file" accept="image/*,video/mp4,video/webm,video/quicktime" multiple>
                        <small>Tối đa 6 tệp. Ảnh tối đa 15MB, video tối đa 150MB.</small>
                        <div id="community-media-preview" class="kc-media-preview" aria-live="polite"></div>
                    </div>
                </div>
            </div>
            <div class="kc-modal-actions">
                <button class="kc-btn kc-btn-soft" type="button" data-close-modal>Hủy</button>
                <button class="kc-btn kc-btn-primary" type="submit"><i class="fa-solid fa-paper-plane"></i> Đăng bài</button>
            </div>
        </form>
    </div>
</div>

<div id="community-reaction-modal" class="kc-modal" hidden role="dialog" aria-modal="true" aria-labelledby="community-reaction-title">
    <div class="kc-modal-panel kc-reaction-modal-panel">
        <div class="kc-modal-header">
            <h2 id="community-reaction-title">Chi tiết cảm xúc</h2>
            <button class="kc-icon-btn" type="button" data-close-modal aria-label="Đóng"><i class="fa-solid fa-xmark"></i></button>
        </div>
        <div id="community-reaction-tabs" class="kc-reaction-detail-tabs" role="tablist" aria-label="Lọc theo cảm xúc"></div>
        <div id="community-reaction-note" class="kc-reaction-detail-note" aria-live="polite"></div>
        <div id="community-reaction-list" class="kc-reaction-detail-list"></div>
    </div>
</div>

<div id="community-report-modal" class="kc-modal" hidden role="dialog" aria-modal="true" aria-labelledby="community-report-title">
    <div class="kc-modal-panel">
        <div class="kc-modal-header">
            <h2 id="community-report-title">Báo cáo nội dung</h2>
            <button class="kc-icon-btn" type="button" data-close-modal aria-label="Đóng"><i class="fa-solid fa-xmark"></i></button>
        </div>
        <form id="community-report-form">
            <div class="kc-modal-body">
                <div class="kc-form-grid">
                    <div class="kc-field">
                        <label for="community-report-type">Lý do</label>
                        <select id="community-report-type" name="type">
                            <option value="spam">Spam / quảng cáo sai chỗ</option>
                            <option value="abuse">Công kích / quấy rối</option>
                            <option value="inappropriate">Nội dung không phù hợp</option>
                            <option value="copyright">Vi phạm bản quyền</option>
                            <option value="other">Khác</option>
                        </select>
                    </div>
                    <div class="kc-field">
                        <label for="community-report-reason">Mô tả vấn đề</label>
                        <textarea id="community-report-reason" name="reason" maxlength="1000" required placeholder="Mô tả ngắn gọn để admin kiểm tra chính xác hơn."></textarea>
                    </div>
                </div>
            </div>
            <div class="kc-modal-actions">
                <button class="kc-btn kc-btn-soft" type="button" data-close-modal>Hủy</button>
                <button class="kc-btn kc-btn-danger" type="submit"><i class="fa-regular fa-flag"></i> Gửi báo cáo</button>
            </div>
        </form>
    </div>
</div>

<div id="community-confirm-modal" class="kc-modal" hidden role="dialog" aria-modal="true" aria-labelledby="community-confirm-title">
    <div class="kc-modal-panel">
        <div class="kc-modal-header">
            <h2 id="community-confirm-title">Xác nhận thao tác</h2>
            <button class="kc-icon-btn" type="button" data-close-modal aria-label="Đóng"><i class="fa-solid fa-xmark"></i></button>
        </div>
        <div class="kc-modal-body">
            <p id="community-confirm-message" style="margin:0; line-height:1.6;">Bạn chắc chắn muốn tiếp tục?</p>
        </div>
        <div class="kc-modal-actions">
            <button class="kc-btn kc-btn-soft" type="button" data-close-modal>Hủy</button>
            <button id="community-confirm-ok" class="kc-btn kc-btn-danger" type="button"><i class="fa-solid fa-check"></i> Xác nhận</button>
        </div>
    </div>
</div>
