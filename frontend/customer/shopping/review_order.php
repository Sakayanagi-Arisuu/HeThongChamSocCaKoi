<?php
session_start();
require_once '../../../includes/db.php';
require_once '../../../includes/check_login.php';
require_once '../../../includes/review_reward_helpers.php';

$orderId = isset($_GET['order_id']) ? (int)$_GET['order_id'] : 0;
$userId = (int)($_SESSION['userid'] ?? 0);

review_reward_ensure_table($conn);

function review_asset_url(?string $path): string
{
    $path = trim((string)$path);
    if ($path === '') {
        return '/HeThongChamSocCaKoi/assets/images/default_product.png';
    }
    if (preg_match('#^https?://#i', $path)) {
        return $path;
    }
    return '/' . ltrim($path, '/');
}

function review_media_for(mysqli $conn, int $reviewId): array
{
    if ($reviewId <= 0) {
        return [];
    }
    $stmt = $conn->prepare("
        SELECT ImageURL, MediaType, OriginalName, FileSize
        FROM ProductReviewImage
        WHERE ReviewID = ?
        ORDER BY SortOrder ASC, ReviewImageID ASC
    ");
    if (!$stmt) {
        return [];
    }
    $stmt->bind_param("i", $reviewId);
    $stmt->execute();
    $res = $stmt->get_result();
    $media = [];
    while ($row = $res->fetch_assoc()) {
        $media[] = [
            'url' => $row['ImageURL'],
            'type' => $row['MediaType'] ?: 'image',
            'name' => $row['OriginalName'] ?: basename((string)$row['ImageURL']),
            'size' => isset($row['FileSize']) ? (int)$row['FileSize'] : 0,
        ];
    }
    $stmt->close();
    return $media;
}

if ($orderId <= 0) {
    exit('Thiếu mã đơn hàng.');
}

$orderStmt = $conn->prepare("
    SELECT OrderID, UserID, OrderDate, CompletedAt, TotalAmount, Status, DisputeReason
    FROM Orders
    WHERE OrderID = ? AND UserID = ?
    LIMIT 1
");
$orderStmt->bind_param("ii", $orderId, $userId);
$orderStmt->execute();
$order = $orderStmt->get_result()->fetch_assoc();
$orderStmt->close();

if (!$order) {
    exit('Không tìm thấy đơn hàng.');
}

$itemStmt = $conn->prepare("
    SELECT
        od.OrderDetailID,
        od.ProductID,
        od.Quantity,
        od.UnitPrice,
        od.VariantNameSnapshot,
        p.Name,
        p.ImageURL,
        p.ShopID,
        u.FullName AS ShopName
    FROM OrderDetail od
    JOIN Product p ON p.ProductID = od.ProductID
    LEFT JOIN Users u ON u.UserID = p.ShopID
    WHERE od.OrderID = ?
    ORDER BY od.OrderDetailID ASC
");
$itemStmt->bind_param("i", $orderId);
$itemStmt->execute();
$itemRes = $itemStmt->get_result();
$items = [];
while ($row = $itemRes->fetch_assoc()) {
    $reviewStmt = $conn->prepare("
        SELECT ReviewID, Rating, Comment, CreatedAt, UpdatedAt
        FROM ProductReview
        WHERE UserID = ? AND ProductID = ? AND Status = 'approved'
        LIMIT 1
    ");
    $productId = (int)$row['ProductID'];
    $reviewStmt->bind_param("ii", $userId, $productId);
    $reviewStmt->execute();
    $review = $reviewStmt->get_result()->fetch_assoc();
    $reviewStmt->close();

    $row['Review'] = $review ?: null;
    $row['ReviewMedia'] = $review ? review_media_for($conn, (int)$review['ReviewID']) : [];
    $items[] = $row;
}
$itemStmt->close();

$shopId = !empty($items) ? (int)$items[0]['ShopID'] : 0;
$shopName = !empty($items) ? ($items[0]['ShopName'] ?: 'Shop KoiCareS') : 'Shop KoiCareS';
$shopReview = null;
if ($shopId > 0) {
    $shopStmt = $conn->prepare("
        SELECT ShopReviewID, ServiceRating, ShippingRating, PackingRating, Comment, CreatedAt, UpdatedAt
        FROM ShopReview
        WHERE ShopID = ? AND UserID = ? AND OrderID = ? AND Status = 'approved'
        LIMIT 1
    ");
    $shopStmt->bind_param("iii", $shopId, $userId, $orderId);
    $shopStmt->execute();
    $shopReview = $shopStmt->get_result()->fetch_assoc();
    $shopStmt->close();
}

$rewardInfo = review_reward_for_order($conn, $userId, $orderId);
$rewardKeys = [];
foreach ($rewardInfo['items'] as $rewardRow) {
    $rewardKeys[$rewardRow['RewardKey']] = (int)$rewardRow['Coins'];
}

$productReward = 200;
$shopReward = 100;
$maxReward = (count($items) * $productReward) + ($shopId > 0 ? $shopReward : 0);
$awardedCoins = (int)$rewardInfo['coins'];
$rewardPercent = $maxReward > 0 ? min(100, max(0, (int)round(($awardedCoins / $maxReward) * 100))) : 0;
$isCompleted = $order['Status'] === 'Completed';
$hasDispute = !empty($order['DisputeReason']);

$page_title = 'Đánh giá đơn #' . $orderId;
include '../../../includes/header.php';
?>

<style>
    .review-order-page { max-width: 1040px; margin: 28px auto; padding: 0 16px 50px; color: #0f172a; }
    .review-back { display: inline-flex; align-items: center; gap: 8px; color: #64748b; text-decoration: none; font-weight: 700; margin-bottom: 14px; }
    .review-hero { display: grid; grid-template-columns: 1fr auto; gap: 18px; align-items: center; background: #fff; border: 1px solid #e2e8f0; border-radius: 14px; padding: 22px; box-shadow: 0 10px 25px rgba(15,23,42,.06); }
    .review-hero h1 { margin: 0 0 8px; font-size: 28px; }
    .review-hero p { margin: 0; color: #64748b; line-height: 1.55; }
    .review-order-meta { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 14px; }
    .review-pill { display: inline-flex; align-items: center; gap: 7px; padding: 7px 10px; border-radius: 999px; background: #f1f5f9; color: #475569; font-weight: 700; font-size: 13px; }
    .review-reward-card { min-width: 245px; border-radius: 12px; padding: 16px; background: linear-gradient(135deg, #fff7ed, #ffedd5); border: 1px solid #fed7aa; }
    .review-reward-card strong { display: block; font-size: 26px; color: #c2410c; margin-bottom: 2px; }
    .review-reward-card span { color: #9a3412; font-weight: 700; }
    .review-warning { margin-top: 16px; padding: 14px 16px; border-radius: 12px; background: #fff7ed; border: 1px solid #fed7aa; color: #9a3412; font-weight: 700; }
    .review-layout { display: grid; gap: 16px; margin-top: 18px; }
    .review-card { background: #fff; border: 1px solid #e2e8f0; border-radius: 14px; overflow: hidden; box-shadow: 0 8px 22px rgba(15,23,42,.045); }
    .review-card.is-reviewed { border-color: #bbf7d0; }
    .review-card-head { display: grid; grid-template-columns: 84px 1fr auto; gap: 14px; align-items: center; padding: 16px; border-bottom: 1px solid #f1f5f9; }
    .review-product-img { width: 84px; height: 84px; object-fit: cover; border-radius: 10px; border: 1px solid #e2e8f0; background: #f8fafc; }
    .review-product-name { font-size: 17px; font-weight: 800; margin-bottom: 5px; }
    .review-product-sub { color: #64748b; font-size: 13px; line-height: 1.45; }
    .review-status-badge { justify-self: end; border-radius: 999px; padding: 7px 10px; background: #f1f5f9; color: #475569; font-weight: 800; font-size: 12px; white-space: nowrap; }
    .review-status-badge.done { background: #dcfce7; color: #15803d; }
    .review-card-body { padding: 16px; display: grid; gap: 14px; }
    .review-section-title { font-weight: 800; display: flex; align-items: center; justify-content: space-between; gap: 10px; }
    .rating-stars { display: inline-flex; gap: 5px; }
    .rating-stars button { border: 0; background: transparent; color: #cbd5e1; font-size: 28px; line-height: 1; cursor: pointer; padding: 0 1px; transition: transform .12s ease, color .12s ease; }
    .rating-stars button.active { color: #f59e0b; }
    .rating-stars button:hover { transform: translateY(-1px); }
    .review-textarea { width: 100%; min-height: 92px; resize: vertical; border: 1px solid #cbd5e1; border-radius: 10px; padding: 12px; font: inherit; line-height: 1.5; outline: none; }
    .review-textarea:focus { border-color: #0ea5e9; box-shadow: 0 0 0 3px rgba(14,165,233,.14); }
    .review-chips { display: flex; flex-wrap: wrap; gap: 8px; }
    .review-chip { border: 1px solid #cbd5e1; background: #f8fafc; color: #334155; border-radius: 999px; padding: 7px 10px; cursor: pointer; font-weight: 700; font-size: 13px; }
    .review-media-box { border: 1px dashed #cbd5e1; background: #f8fafc; border-radius: 12px; padding: 13px; }
    .review-media-head { display: flex; justify-content: space-between; gap: 12px; align-items: center; color: #64748b; font-size: 13px; margin-bottom: 10px; }
    .review-upload-label { display: inline-flex; align-items: center; gap: 8px; border: 1px solid #0f766e; background: #ecfdf5; color: #0f766e; padding: 9px 12px; border-radius: 9px; font-weight: 800; cursor: pointer; }
    .review-media-preview { display: flex; flex-wrap: wrap; gap: 10px; margin-top: 12px; }
    .review-media-thumb { position: relative; width: 92px; height: 92px; border-radius: 10px; overflow: hidden; border: 1px solid #e2e8f0; background: #e2e8f0; }
    .review-media-thumb img, .review-media-thumb video { width: 100%; height: 100%; object-fit: cover; display: block; }
    .review-media-thumb a { display: block; width: 100%; height: 100%; }
    .review-media-thumb button { position: absolute; top: 5px; right: 5px; border: 0; width: 24px; height: 24px; border-radius: 999px; background: rgba(15,23,42,.78); color: #fff; cursor: pointer; }
    .review-progress { display: none; margin-top: 11px; }
    .review-progress-track { height: 8px; border-radius: 999px; overflow: hidden; background: #e2e8f0; }
    .review-progress-bar { height: 100%; width: 0%; background: #0f766e; transition: width .15s ease; }
    .review-progress-text { margin-top: 6px; color: #64748b; font-size: 12px; }
    .review-actions { display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap; }
    .review-reward-note { color: #c2410c; font-weight: 800; font-size: 13px; }
    .review-submit { border: 0; border-radius: 10px; padding: 11px 16px; background: #ee4d2d; color: #fff; font-weight: 900; cursor: pointer; min-width: 150px; box-shadow: 0 8px 18px rgba(238,77,45,.18); }
    .review-submit:disabled { opacity: .65; cursor: wait; }
    .shop-review-card .review-card-head { grid-template-columns: 1fr auto; }
    .shop-rating-grid { display: grid; gap: 12px; }
    .shop-rating-row { display: grid; grid-template-columns: 170px 1fr; gap: 12px; align-items: center; }
    .shop-rating-row span { font-weight: 800; color: #334155; }
    .toast-stack { position: fixed; right: 18px; top: 92px; z-index: 3000; display: grid; gap: 10px; }
    .review-toast { width: min(360px, calc(100vw - 32px)); background: #fff; border: 1px solid #bbf7d0; border-left: 5px solid #22c55e; color: #0f172a; border-radius: 12px; padding: 12px 14px; box-shadow: 0 14px 30px rgba(15,23,42,.16); font-weight: 700; }
    .review-toast.error { border-color: #fecaca; border-left-color: #ef4444; }
    .review-toast.warn { border-color: #fed7aa; border-left-color: #f97316; }
    .reward-sheet { position: fixed; inset: 0; z-index: 2900; display: none; align-items: center; justify-content: center; background: rgba(15,23,42,.42); padding: 16px; }
    .reward-sheet.show { display: flex; }
    .reward-box { width: min(430px, 100%); background: #fff; border-radius: 16px; padding: 22px; box-shadow: 0 22px 55px rgba(15,23,42,.22); text-align: center; }
    .reward-icon { width: 68px; height: 68px; border-radius: 999px; margin: 0 auto 12px; display: grid; place-items: center; background: #fff7ed; color: #ea580c; font-size: 30px; }
    .reward-box h3 { margin: 0 0 8px; font-size: 22px; }
    .reward-box p { margin: 0 0 16px; color: #64748b; line-height: 1.5; }
    .reward-box-actions { display: flex; gap: 10px; justify-content: center; flex-wrap: wrap; }
    .reward-box-actions a, .reward-box-actions button { border: 0; border-radius: 10px; padding: 10px 14px; font-weight: 800; cursor: pointer; text-decoration: none; }
    .reward-box-actions a { background: #0f172a; color: #fff; }
    .reward-box-actions button { background: #f1f5f9; color: #334155; }
    @media (max-width: 720px) {
        .review-hero { grid-template-columns: 1fr; }
        .review-card-head { grid-template-columns: 68px 1fr; }
        .review-status-badge { grid-column: 1 / -1; justify-self: start; }
        .review-product-img { width: 68px; height: 68px; }
        .shop-rating-row { grid-template-columns: 1fr; gap: 6px; }
        .toast-stack { left: 16px; right: 16px; top: 84px; }
    }
</style>
<link rel="stylesheet" href="/HeThongChamSocCaKoi/assets/css/shop/customer-commerce.css?v=<?= filemtime(__DIR__ . '/../../../assets/css/shop/customer-commerce.css') ?>">
<link rel="stylesheet" href="/HeThongChamSocCaKoi/assets/css/shop/customer-flow.css?v=<?= filemtime(__DIR__ . '/../../../assets/css/shop/customer-flow.css') ?>">
<link rel="stylesheet" href="/HeThongChamSocCaKoi/assets/css/shop/review_order.css?v=<?= filemtime(__DIR__ . '/../../../assets/css/shop/review_order.css') ?>">

<div class="review-order-page" data-order-id="<?= $orderId ?>" data-awarded-coins="<?= $awardedCoins ?>" data-max-reward="<?= $maxReward ?>">
    <a class="review-back" href="/HeThongChamSocCaKoi/frontend/customer/shopping/order_detail.php?id=<?= $orderId ?>">
        <i class="fas fa-arrow-left" aria-hidden="true"></i>
        Quay lại đơn hàng
    </a>

    <section class="review-hero">
        <div class="review-hero-main">
            <h1>Đánh giá đơn hàng #<?= $orderId ?></h1>
            <p>Chia sẻ trải nghiệm thật về sản phẩm và shop để người mua sau có thêm thông tin tin cậy.</p>
            <div class="review-order-meta">
                <span class="review-pill"><i class="far fa-calendar" aria-hidden="true"></i> Ngày đặt: <?= date('d/m/Y H:i', strtotime($order['OrderDate'])) ?></span>
                <span class="review-pill"><i class="fas fa-clipboard-check" aria-hidden="true"></i> Trạng thái: <?= htmlspecialchars($order['Status']) ?></span>
                <span class="review-pill"><i class="fas fa-receipt" aria-hidden="true"></i> Tổng đơn: <?= number_format((float)$order['TotalAmount'], 0, ',', '.') ?> đ</span>
            </div>
        </div>
        <div class="review-reward-card">
            <span class="review-reward-label">Koi xu đã nhận</span>
            <strong><span id="awardedCoins"><?= number_format($awardedCoins, 0, ',', '.') ?></span> / <?= number_format($maxReward, 0, ',', '.') ?></strong>
            <div class="review-reward-track" aria-hidden="true"><span id="rewardMeter" style="width: <?= $rewardPercent ?>%"></span></div>
            <small>Mỗi đánh giá hợp lệ được cộng trực tiếp vào ví KoiPay.</small>
        </div>
    </section>

    <?php if (!$isCompleted || $hasDispute): ?>
        <div class="review-warning">
            Chỉ có thể đánh giá khi đơn đã hoàn thành và không còn tranh chấp. Vui lòng quay lại sau khi đơn đủ điều kiện.
        </div>
    <?php endif; ?>

    <div class="review-layout">
        <?php foreach ($items as $item): ?>
            <?php
                $detailId = (int)$item['OrderDetailID'];
                $productId = (int)$item['ProductID'];
                $review = $item['Review'];
                $rating = $review ? (int)$review['Rating'] : 0;
                $rewardKey = 'product_review:' . $detailId;
                $rewarded = isset($rewardKeys[$rewardKey]);
                $canSubmit = $isCompleted && !$hasDispute;
            ?>
            <article class="review-card product-review-card <?= $review ? 'is-reviewed' : '' ?>"
                     data-detail-id="<?= $detailId ?>"
                     data-product-id="<?= $productId ?>">
                <div class="review-card-head">
                    <img class="review-product-img" src="<?= htmlspecialchars(review_asset_url($item['ImageURL'])) ?>" alt="<?= htmlspecialchars($item['Name']) ?>" loading="lazy" decoding="async">
                    <div class="review-product-copy">
                        <div class="review-product-kicker">Sản phẩm</div>
                        <div class="review-product-name"><?= htmlspecialchars($item['Name']) ?></div>
                        <div class="review-product-sub">
                            <span>Số lượng: <?= (int)$item['Quantity'] ?></span>
                            <span>Đơn giá: <?= number_format((float)$item['UnitPrice'], 0, ',', '.') ?> đ</span>
                            <?php if (!empty($item['VariantNameSnapshot'])): ?>
                                <span>Phân loại: <?= htmlspecialchars($item['VariantNameSnapshot']) ?></span>
                            <?php endif; ?>
                        </div>
                    </div>
                    <div class="review-status-badge <?= $review ? 'done' : '' ?>">
                        <i class="fas <?= $review ? 'fa-check' : 'fa-pen' ?>" aria-hidden="true"></i>
                        <?= $review ? 'Đã đánh giá' : 'Chưa đánh giá' ?>
                    </div>
                </div>
                <div class="review-card-body">
                    <div class="review-form-grid">
                        <div class="review-rating-panel">
                            <div class="review-section-title">
                                <span>Chất lượng sản phẩm</span>
                                <small>Chọn 1-5 sao</small>
                            </div>
                            <div class="rating-stars" data-rating="<?= $rating ?>" aria-label="Chọn số sao cho sản phẩm">
                                <?php for ($i = 1; $i <= 5; $i++): ?>
                                    <button type="button" data-star="<?= $i ?>" class="<?= $i <= $rating ? 'active' : '' ?>" aria-label="<?= $i ?> sao">
                                        <i class="fas fa-star" aria-hidden="true"></i>
                                    </button>
                                <?php endfor; ?>
                            </div>
                            <p class="review-rating-hint">Điểm sao sẽ hiển thị công khai trên sản phẩm sau khi lưu.</p>
                        </div>

                        <div class="review-writing-panel">
                            <label class="review-input-label" for="productComment<?= $detailId ?>">Nhận xét của bạn</label>
                            <textarea id="productComment<?= $detailId ?>" class="review-textarea" placeholder="Sản phẩm có đúng mô tả không? Đóng gói, chất lượng, tình trạng khi nhận hàng thế nào?"><?= htmlspecialchars($review['Comment'] ?? '') ?></textarea>
                            <div class="review-chips" aria-label="Gợi ý nhận xét nhanh">
                                <button type="button" class="review-chip" data-chip="Sản phẩm đúng mô tả">Đúng mô tả</button>
                                <button type="button" class="review-chip" data-chip="Đóng gói chắc chắn">Đóng gói chắc</button>
                                <button type="button" class="review-chip" data-chip="Giao hàng nhanh">Giao nhanh</button>
                                <button type="button" class="review-chip" data-chip="Sẽ tiếp tục ủng hộ shop">Sẽ mua lại</button>
                            </div>
                        </div>
                    </div>
                    <div class="review-media-box">
                        <div class="review-media-head">
                            <div>
                                <strong>Ảnh/video thực tế</strong>
                                <span>Tối đa 6 file, ảnh 15MB, video 150MB/file</span>
                            </div>
                            <label class="review-upload-label" for="productMedia<?= $detailId ?>">
                                <i class="fas fa-camera" aria-hidden="true"></i>
                                Thêm ảnh/video
                            </label>
                        </div>
                        <input type="file" id="productMedia<?= $detailId ?>" class="product-media-input" accept="image/*,video/mp4,video/webm,video/quicktime,video/x-m4v" multiple hidden>
                        <div class="review-media-preview">
                            <?php foreach ($item['ReviewMedia'] as $media): ?>
                                <div class="review-media-thumb">
                                    <?php $mediaUrl = review_asset_url($media['url']); ?>
                                    <?php if (($media['type'] ?? 'image') === 'video'): ?>
                                        <video src="<?= htmlspecialchars($mediaUrl) ?>" controls preload="metadata"></video>
                                    <?php else: ?>
                                        <a href="<?= htmlspecialchars($mediaUrl) ?>" target="_blank" rel="noopener">
                                            <img src="<?= htmlspecialchars($mediaUrl) ?>" alt="<?= htmlspecialchars($media['name']) ?>" loading="lazy" decoding="async">
                                        </a>
                                    <?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                        </div>
                        <div class="review-progress">
                            <div class="review-progress-track"><div class="review-progress-bar"></div></div>
                            <div class="review-progress-text">Đang chuẩn bị tải lên...</div>
                        </div>
                    </div>
                    <div class="review-actions">
                        <span class="review-reward-note"><?= $rewarded ? 'Đã nhận +' . $productReward . ' Koi xu' : 'Gửi đánh giá để nhận +' . $productReward . ' Koi xu' ?></span>
                        <button type="button" class="review-submit product-submit" <?= $canSubmit ? '' : 'disabled' ?>>
                            <i class="fas fa-paper-plane" aria-hidden="true"></i>
                            <?= $review ? 'Cập nhật đánh giá' : 'Gửi đánh giá' ?>
                        </button>
                    </div>
                </div>
            </article>
        <?php endforeach; ?>

        <?php if ($shopId > 0): ?>
            <?php
                $shopRewardKey = 'shop_review:' . $orderId . ':' . $shopId;
                $shopRewarded = isset($rewardKeys[$shopRewardKey]);
                $serviceRating = $shopReview ? (int)$shopReview['ServiceRating'] : 0;
                $shippingRating = $shopReview ? (int)$shopReview['ShippingRating'] : 0;
                $packingRating = $shopReview ? (int)$shopReview['PackingRating'] : 0;
            ?>
            <article class="review-card shop-review-card <?= $shopReview ? 'is-reviewed' : '' ?>" data-shop-id="<?= $shopId ?>">
                <div class="review-card-head">
                    <div class="review-shop-headline">
                        <div class="review-shop-mark" aria-hidden="true"><i class="fas fa-store"></i></div>
                        <div>
                            <div class="review-product-kicker">Shop liên quan</div>
                            <div class="review-product-name">Đánh giá shop <?= htmlspecialchars($shopName) ?></div>
                            <div class="review-product-sub">Điểm này giúp người mua sau biết shop tư vấn, đóng gói và giao hàng có ổn không.</div>
                        </div>
                    </div>
                    <div class="review-status-badge <?= $shopReview ? 'done' : '' ?>">
                        <i class="fas <?= $shopReview ? 'fa-check' : 'fa-pen' ?>" aria-hidden="true"></i>
                        <?= $shopReview ? 'Đã đánh giá shop' : 'Chưa đánh giá shop' ?>
                    </div>
                </div>
                <div class="review-card-body">
                    <div class="shop-rating-grid">
                        <div class="shop-rating-row">
                            <div>
                                <span>Dịch vụ shop</span>
                                <small>Tư vấn và phản hồi sau mua</small>
                            </div>
                            <div class="rating-stars shop-stars" data-field="service_rating" data-rating="<?= $serviceRating ?>" aria-label="Chọn điểm dịch vụ shop">
                                <?php for ($i = 1; $i <= 5; $i++): ?><button type="button" data-star="<?= $i ?>" class="<?= $i <= $serviceRating ? 'active' : '' ?>" aria-label="<?= $i ?> sao"><i class="fas fa-star" aria-hidden="true"></i></button><?php endfor; ?>
                            </div>
                        </div>
                        <div class="shop-rating-row">
                            <div>
                                <span>Vận chuyển</span>
                                <small>Thời gian giao và cập nhật trạng thái</small>
                            </div>
                            <div class="rating-stars shop-stars" data-field="shipping_rating" data-rating="<?= $shippingRating ?>" aria-label="Chọn điểm vận chuyển">
                                <?php for ($i = 1; $i <= 5; $i++): ?><button type="button" data-star="<?= $i ?>" class="<?= $i <= $shippingRating ? 'active' : '' ?>" aria-label="<?= $i ?> sao"><i class="fas fa-star" aria-hidden="true"></i></button><?php endfor; ?>
                            </div>
                        </div>
                        <div class="shop-rating-row">
                            <div>
                                <span>Đóng gói</span>
                                <small>Độ chắc chắn và an toàn khi nhận hàng</small>
                            </div>
                            <div class="rating-stars shop-stars" data-field="packing_rating" data-rating="<?= $packingRating ?>" aria-label="Chọn điểm đóng gói">
                                <?php for ($i = 1; $i <= 5; $i++): ?><button type="button" data-star="<?= $i ?>" class="<?= $i <= $packingRating ? 'active' : '' ?>" aria-label="<?= $i ?> sao"><i class="fas fa-star" aria-hidden="true"></i></button><?php endfor; ?>
                            </div>
                        </div>
                    </div>
                    <div class="review-writing-panel">
                        <label class="review-input-label" for="shopComment">Nhận xét về shop</label>
                        <textarea id="shopComment" class="review-textarea shop-comment" placeholder="Shop tư vấn, đóng gói, giao hàng và hỗ trợ sau mua như thế nào?"><?= htmlspecialchars($shopReview['Comment'] ?? '') ?></textarea>
                        <div class="review-chips" aria-label="Gợi ý nhận xét shop">
                            <button type="button" class="review-chip" data-chip="Shop tư vấn nhiệt tình">Tư vấn tốt</button>
                            <button type="button" class="review-chip" data-chip="Đóng gói cẩn thận">Đóng gói tốt</button>
                            <button type="button" class="review-chip" data-chip="Giao hàng đúng hẹn">Đúng hẹn</button>
                        </div>
                    </div>
                    <div class="review-actions">
                        <span class="review-reward-note"><?= $shopRewarded ? 'Đã nhận +' . $shopReward . ' Koi xu' : 'Gửi đánh giá shop để nhận +' . $shopReward . ' Koi xu' ?></span>
                        <button type="button" class="review-submit shop-submit" <?= ($isCompleted && !$hasDispute) ? '' : 'disabled' ?>>
                            <i class="fas fa-paper-plane" aria-hidden="true"></i>
                            <?= $shopReview ? 'Cập nhật đánh giá shop' : 'Gửi đánh giá shop' ?>
                        </button>
                    </div>
                </div>
            </article>
        <?php endif; ?>
    </div>

    <div class="toast-stack" id="reviewToastStack"></div>
</div>

<div class="reward-sheet" id="rewardSheet">
    <div class="reward-box">
        <div class="reward-icon">✓</div>
        <h3 id="rewardSheetTitle">Đã ghi nhận đánh giá</h3>
        <p id="rewardSheetText">Cảm ơn bạn đã chia sẻ trải nghiệm.</p>
        <div class="reward-box-actions">
            <a href="/HeThongChamSocCaKoi/frontend/users/wallet.php">Xem ví KoiPay</a>
            <button type="button" id="rewardSheetClose">Tiếp tục đánh giá</button>
        </div>
    </div>
</div>

<script>
const REVIEW_ORDER_ID = <?= (int)$orderId ?>;
const REVIEW_SHOP_ID = <?= (int)$shopId ?>;
const REVIEW_MAX_REWARD = Number(document.querySelector('.review-order-page')?.dataset.maxReward || 0);
let awardedCoins = <?= (int)$awardedCoins ?>;
const selectedFilesByDetail = new Map();

function reviewToast(message, type = 'success') {
    const stack = document.getElementById('reviewToastStack');
    if (!stack) return;
    const el = document.createElement('div');
    el.className = `review-toast ${type}`;
    el.textContent = message;
    stack.appendChild(el);
    setTimeout(() => el.remove(), 3600);
}

function updateAwardedCoins(delta) {
    if (!delta) return;
    awardedCoins += Number(delta || 0);
    const el = document.getElementById('awardedCoins');
    if (el) el.textContent = new Intl.NumberFormat('vi-VN').format(awardedCoins);
    const meter = document.getElementById('rewardMeter');
    if (meter && REVIEW_MAX_REWARD > 0) {
        meter.style.width = `${Math.min(100, Math.max(0, (awardedCoins / REVIEW_MAX_REWARD) * 100))}%`;
    }
}

function showRewardSheet(reward, fallbackMessage) {
    const sheet = document.getElementById('rewardSheet');
    const title = document.getElementById('rewardSheetTitle');
    const text = document.getElementById('rewardSheetText');
    if (!sheet || !title || !text) return;

    if (reward && reward.awarded && Number(reward.coins || 0) > 0) {
        title.textContent = `Đã cộng +${new Intl.NumberFormat('vi-VN').format(reward.coins)} Koi xu`;
        text.textContent = 'Phần thưởng đã được cộng trực tiếp vào ví KoiPay của bạn.';
    } else {
        title.textContent = 'Đã cập nhật đánh giá';
        text.textContent = fallbackMessage || 'Bạn đã nhận thưởng cho mục này trước đó, hệ thống không cộng trùng.';
    }
    sheet.classList.add('show');
}

document.getElementById('rewardSheetClose')?.addEventListener('click', () => {
    document.getElementById('rewardSheet')?.classList.remove('show');
});

function setStars(group, value) {
    group.dataset.rating = String(value);
    group.querySelectorAll('button').forEach(btn => {
        btn.classList.toggle('active', Number(btn.dataset.star || 0) <= value);
    });
}

document.querySelectorAll('.rating-stars').forEach(group => {
    setStars(group, Number(group.dataset.rating || 0));
    group.querySelectorAll('button').forEach(btn => {
        btn.addEventListener('click', () => setStars(group, Number(btn.dataset.star || 0)));
    });
});

document.querySelectorAll('.review-chip').forEach(chip => {
    chip.addEventListener('click', () => {
        const card = chip.closest('.review-card');
        const textarea = card?.querySelector('.review-textarea');
        const text = chip.dataset.chip || '';
        if (!textarea || !text) return;
        const current = textarea.value.trim();
        if (current.includes(text)) return;
        textarea.value = current ? `${current}\n${text}.` : `${text}.`;
        textarea.focus();
    });
});

function mediaUrlFromFile(file) {
    return URL.createObjectURL(file);
}

function renderSelectedMedia(card, files) {
    const preview = card.querySelector('.review-media-preview');
    if (!preview) return;
    preview.innerHTML = files.map((file, index) => {
        const src = mediaUrlFromFile(file);
        const isVideo = file.type.startsWith('video/');
        return `
            <div class="review-media-thumb">
                ${isVideo ? `<video src="${src}" muted playsinline preload="metadata"></video>` : `<img src="${src}" alt="Media đánh giá" loading="lazy" decoding="async">`}
                <button type="button" data-remove-file="${index}">×</button>
            </div>
        `;
    }).join('');

    preview.querySelectorAll('[data-remove-file]').forEach(btn => {
        btn.addEventListener('click', () => {
            const detailId = Number(card.dataset.detailId || 0);
            const current = selectedFilesByDetail.get(detailId) || [];
            current.splice(Number(btn.dataset.removeFile), 1);
            selectedFilesByDetail.set(detailId, current);
            renderSelectedMedia(card, current);
        });
    });
}

function renderSavedMedia(card, media) {
    if (!Array.isArray(media) || media.length === 0) return;
    const preview = card.querySelector('.review-media-preview');
    if (!preview) return;
    preview.innerHTML = media.map(item => {
        const raw = item.url || '';
        const src = /^https?:\/\//i.test(raw) ? raw : '/' + String(raw).replace(/^\/+/, '');
        const type = item.type || 'image';
        return `
            <div class="review-media-thumb">
                ${type === 'video'
                    ? `<video src="${src}" controls preload="metadata"></video>`
                    : `<a href="${src}" target="_blank" rel="noopener"><img src="${src}" alt="Ảnh đánh giá" loading="lazy" decoding="async"></a>`}
            </div>
        `;
    }).join('');
}

document.querySelectorAll('.product-media-input').forEach(input => {
    input.addEventListener('change', () => {
        const card = input.closest('.product-review-card');
        if (!card) return;
        const detailId = Number(card.dataset.detailId || 0);
        const files = [];
        let rejected = 0;
        Array.from(input.files || []).forEach(file => {
            const isImage = file.type.startsWith('image/');
            const isVideo = file.type.startsWith('video/');
            const limit = isVideo ? 150 * 1024 * 1024 : 15 * 1024 * 1024;
            if ((!isImage && !isVideo) || file.size <= 0 || file.size > limit || files.length >= 6) {
                rejected++;
                return;
            }
            files.push(file);
        });
        if (rejected > 0) {
            reviewToast('Một số file bị bỏ qua do sai định dạng hoặc vượt dung lượng.', 'warn');
        }
        selectedFilesByDetail.set(detailId, files);
        renderSelectedMedia(card, files);
        input.value = '';
    });
});

function setCardProgress(card, percent, text) {
    const wrap = card.querySelector('.review-progress');
    const bar = card.querySelector('.review-progress-bar');
    const label = card.querySelector('.review-progress-text');
    if (!wrap || !bar || !label) return;
    wrap.style.display = 'block';
    bar.style.width = `${percent}%`;
    label.textContent = text;
}

function postFormWithProgress(url, formData, card) {
    return new Promise((resolve, reject) => {
        const xhr = new XMLHttpRequest();
        xhr.open('POST', url);
        if (window.KoiCareSGetCommerceCsrf) {
            const csrfToken = window.KoiCareSGetCommerceCsrf();
            if (csrfToken) {
                formData.append('_csrf', csrfToken);
                xhr.setRequestHeader('X-CSRF-Token', csrfToken);
            }
        }
        xhr.responseType = 'json';
        xhr.timeout = 90000;

        xhr.upload.onprogress = (event) => {
            if (!event.lengthComputable) {
                setCardProgress(card, 30, 'Đang tải ảnh/video lên...');
                return;
            }
            const percent = Math.max(2, Math.min(98, Math.round((event.loaded / event.total) * 100)));
            setCardProgress(card, percent, percent >= 98 ? 'Đã tải file, đang lưu đánh giá...' : `Đang tải lên ${percent}%`);
        };

        xhr.onload = () => {
            const data = xhr.response;
            if (xhr.status >= 200 && xhr.status < 300 && data && data.success) {
                resolve(data);
                return;
            }
            reject(new Error((data && data.error) || 'Không lưu được đánh giá.'));
        };
        xhr.onerror = () => reject(new Error('Kết nối máy chủ bị gián đoạn.'));
        xhr.ontimeout = () => reject(new Error('Tải file quá lâu, vui lòng thử lại.'));
        xhr.send(formData);
    });
}

document.querySelectorAll('.product-submit').forEach(button => {
    button.addEventListener('click', async () => {
        const card = button.closest('.product-review-card');
        if (!card) return;
        const detailId = Number(card.dataset.detailId || 0);
        const productId = Number(card.dataset.productId || 0);
        const rating = Number(card.querySelector('.rating-stars')?.dataset.rating || 0);
        const comment = (card.querySelector('.review-textarea')?.value || '').trim();
        const files = selectedFilesByDetail.get(detailId) || [];

        if (rating < 1 || rating > 5) {
            reviewToast('Vui lòng chọn số sao cho sản phẩm.', 'warn');
            return;
        }

        const formData = new FormData();
        formData.append('product_id', productId);
        formData.append('order_id', REVIEW_ORDER_ID);
        formData.append('order_detail_id', detailId);
        formData.append('rating', rating);
        formData.append('comment', comment);
        files.forEach(file => formData.append('ReviewMedia[]', file));

        button.disabled = true;
        const oldText = button.textContent;
        button.textContent = 'Đang gửi...';
        setCardProgress(card, files.length ? 1 : 100, files.length ? 'Đang chuẩn bị tải file...' : 'Đang lưu đánh giá...');

        try {
            const data = await postFormWithProgress('/HeThongChamSocCaKoi/backend/api/customer/reviews/add_or_update.php', formData, card);
            setCardProgress(card, 100, 'Đã lưu đánh giá.');
            selectedFilesByDetail.set(detailId, []);
            if (data.media && data.media.length) renderSavedMedia(card, data.media);
            card.classList.add('is-reviewed');
            const badge = card.querySelector('.review-status-badge');
            if (badge) {
                badge.classList.add('done');
                badge.innerHTML = '<i class="fas fa-check" aria-hidden="true"></i> Đã đánh giá';
            }
            const note = card.querySelector('.review-reward-note');
            if (note && data.reward?.awarded) note.textContent = `Đã nhận +${data.reward.coins} Koi xu`;
            button.textContent = 'Cập nhật đánh giá';
            updateAwardedCoins(data.reward?.coins || 0);
            reviewToast('Đánh giá sản phẩm đã được ghi nhận.', 'success');
            showRewardSheet(data.reward, 'Đánh giá sản phẩm đã được cập nhật.');
        } catch (error) {
            reviewToast(error.message || 'Không gửi được đánh giá.', 'error');
            setCardProgress(card, 0, 'Gửi thất bại, vui lòng thử lại.');
            button.textContent = oldText;
        } finally {
            button.disabled = false;
        }
    });
});

document.querySelector('.shop-submit')?.addEventListener('click', async (event) => {
    const button = event.currentTarget;
    const card = button.closest('.shop-review-card');
    if (!card) return;

    const payload = {
        order_id: REVIEW_ORDER_ID,
        shop_id: REVIEW_SHOP_ID,
        service_rating: Number(card.querySelector('[data-field="service_rating"]')?.dataset.rating || 0),
        shipping_rating: Number(card.querySelector('[data-field="shipping_rating"]')?.dataset.rating || 0),
        packing_rating: Number(card.querySelector('[data-field="packing_rating"]')?.dataset.rating || 0),
        comment: (card.querySelector('.shop-comment')?.value || '').trim()
    };

    if (!payload.service_rating || !payload.shipping_rating || !payload.packing_rating) {
        reviewToast('Vui lòng chấm đủ dịch vụ, vận chuyển và đóng gói.', 'warn');
        return;
    }

    button.disabled = true;
    const oldText = button.textContent;
    button.textContent = 'Đang gửi...';
    try {
        const res = await fetch('/HeThongChamSocCaKoi/backend/api/customer/reviews/shop_add_or_update.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(payload)
        });
        const data = await res.json();
        if (!data.success) throw new Error(data.error || 'Không lưu được đánh giá shop.');

        card.classList.add('is-reviewed');
        const badge = card.querySelector('.review-status-badge');
        if (badge) {
            badge.classList.add('done');
            badge.innerHTML = '<i class="fas fa-check" aria-hidden="true"></i> Đã đánh giá shop';
        }
        const note = card.querySelector('.review-reward-note');
        if (note && data.reward?.awarded) note.textContent = `Đã nhận +${data.reward.coins} Koi xu`;
        button.textContent = 'Cập nhật đánh giá shop';
        updateAwardedCoins(data.reward?.coins || 0);
        reviewToast('Đã ghi nhận đánh giá shop.', 'success');
        showRewardSheet(data.reward, 'Đánh giá shop đã được cập nhật.');
    } catch (error) {
        reviewToast(error.message || 'Không gửi được đánh giá shop.', 'error');
        button.textContent = oldText;
    } finally {
        button.disabled = false;
    }
});
</script>

<?php include '../../../includes/footer.php'; ?>
