<?php
// D:\Xampp\htdocs\HeThongChamSocCaKoi\frontend\customer\shopping\shop.php

if (session_status() === PHP_SESSION_NONE) session_start();
require_once '../../../includes/db.php';
require_once '../../../includes/seo_meta.php';

$shopParam = trim((string)($_GET['shop_id'] ?? ''));
$isSystemShop = in_array(strtolower($shopParam), ['system', 'koicares', '0'], true);
$shopId = $isSystemShop ? 0 : (int)$shopParam;
if ($shopId <= 0 && !$isSystemShop) {
    echo "Liên kết gian hàng không hợp lệ.";
    exit;
}

function shop_public_media_url($url, $fallback = '/HeThongChamSocCaKoi/assets/images/default_product.png') {
    if (!$url) return $fallback;
    $url = trim((string)$url);
    if (strpos($url, 'http://') === 0 || strpos($url, 'https://') === 0) return $url;
    return '/' . ltrim($url, '/');
}

function shop_public_price($price) {
    return number_format((float)$price, 0, ',', '.') . ' đ';
}

function shop_public_voucher_note($note, $fallback) {
    $lines = preg_split('/\R+/', (string)$note) ?: [];
    $clean = [];
    foreach ($lines as $line) {
        $line = trim(preg_replace('/\[[^\]]{1,32}\]\s*/', '', $line));
        if ($line !== '' && !in_array($line, $clean, true)) {
            $clean[] = $line;
        }
    }
    foreach ($clean as $line) {
        if (strlen($line) > 8 && !preg_match('/^[A-Z0-9_-]+$/', $line)) {
            return $line;
        }
    }
    return $clean[0] ?? $fallback;
}

function shop_public_product_card(array $item) {
    $url = '/HeThongChamSocCaKoi/frontend/customer/shopping/product_detail.php?id=' . (int)$item['ProductID'];
    $image = shop_public_media_url($item['ImageURL'] ?? '');
    $name = htmlspecialchars($item['Name'] ?? 'Sản phẩm');
    $category = htmlspecialchars($item['CategoryName'] ?? 'Sản phẩm');
    $price = htmlspecialchars(shop_public_price($item['Price'] ?? 0));
    $ratingCount = (int)($item['RatingCount'] ?? 0);
    $rating = number_format((float)($item['RatingAverage'] ?? 0), 1);
    $sold = (int)($item['SoldCount'] ?? 0);
    $reason = trim((string)($item['RecommendationReason'] ?? ''));
    $meta = $ratingCount > 0
        ? '★ ' . htmlspecialchars($rating) . ' · Đã bán ' . $sold
        : 'Chưa có đánh giá · Đã bán ' . $sold;

    return '
        <a class="shop-public-product" href="' . htmlspecialchars($url) . '">
            <div class="shop-public-product-img">
                <img src="' . htmlspecialchars($image) . '" alt="' . $name . '" loading="lazy" decoding="async">
                ' . ($reason !== '' ? '<span>' . htmlspecialchars($reason) . '</span>' : '') . '
            </div>
            <div class="shop-public-product-body">
                <div class="shop-public-category">' . $category . '</div>
                <h3>' . $name . '</h3>
                <strong>' . $price . '</strong>
                <small>' . $meta . '</small>
            </div>
        </a>
    ';
}

$shop = null;
$shopChatId = $shopId;

if ($isSystemShop) {
    $systemStats = [
        'ProductCount' => 0,
        'TotalSold' => 0,
        'CompletedOrders' => 0,
    ];

    $systemProductStats = $conn->query("
        SELECT COUNT(p.ProductID) AS ProductCount, COALESCE(SUM(s.SoldCount), 0) AS TotalSold
        FROM Product p
        LEFT JOIN (
            SELECT od.ProductID, SUM(od.Quantity) AS SoldCount
            FROM OrderDetail od
            JOIN Orders o ON o.OrderID = od.OrderID
            WHERE o.Status IN ('Delivered', 'Completed')
            GROUP BY od.ProductID
        ) s ON s.ProductID = p.ProductID
        WHERE p.ShopID IS NULL OR p.ShopID = 0
    ");
    if ($systemProductStats) {
        $systemStats = array_merge($systemStats, $systemProductStats->fetch_assoc() ?: []);
        $systemProductStats->free();
    }

    $systemOrderStats = $conn->query("
        SELECT COUNT(DISTINCT o.OrderID) AS CompletedOrders
        FROM Orders o
        JOIN OrderDetail od ON od.OrderID = o.OrderID
        JOIN Product op ON op.ProductID = od.ProductID
        WHERE (op.ShopID IS NULL OR op.ShopID = 0) AND o.Status = 'Completed'
    ");
    if ($systemOrderStats) {
        $systemStats = array_merge($systemStats, $systemOrderStats->fetch_assoc() ?: []);
        $systemOrderStats->free();
    }

    $supportUser = null;
    $supportStmt = $conn->query("
        SELECT UserID, AvatarURL, CoverURL, CreatedAt
        FROM Users
        WHERE Role = 'Admin' AND IsDeleted = 0
        ORDER BY UserID ASC
        LIMIT 1
    ");
    if ($supportStmt) {
        $supportUser = $supportStmt->fetch_assoc();
        $supportStmt->free();
    }

    $shopChatId = (int)($supportUser['UserID'] ?? 0);
    $shop = [
        'UserID' => 0,
        'FullName' => 'KoiCareS Shop',
        'Username' => 'koicares',
        'AvatarURL' => $supportUser['AvatarURL'] ?? '/HeThongChamSocCaKoi/assets/images/logo_koi6.png',
        'CoverURL' => $supportUser['CoverURL'] ?? '',
        'Address' => 'Gian hàng hệ thống KoiCareS',
        'Bio' => 'Sản phẩm do đội KoiCareS đăng, chọn lọc và quản lý trực tiếp cho khách hàng.',
        'Title' => 'Gian hàng hệ thống',
        'CreatedAt' => $supportUser['CreatedAt'] ?? null,
        'ProductCount' => (int)($systemStats['ProductCount'] ?? 0),
        'TotalSold' => (int)($systemStats['TotalSold'] ?? 0),
        'CompletedOrders' => (int)($systemStats['CompletedOrders'] ?? 0),
        'ShopReviewCount' => 0,
        'ShopRatingAverage' => 0,
    ];
} else {
    $shopStmt = $conn->prepare("
        SELECT
            u.UserID,
            u.FullName,
            u.Username,
            u.AvatarURL,
            u.CoverURL,
            u.Address,
            u.Bio,
            u.Title,
            u.CreatedAt,
            (SELECT COUNT(*) FROM Product p WHERE p.ShopID = u.UserID) AS ProductCount,
            (
                SELECT COALESCE(SUM(s2.SoldCount), 0)
                FROM Product p2
                LEFT JOIN (
                    SELECT od.ProductID, SUM(od.Quantity) AS SoldCount
                    FROM OrderDetail od
                    JOIN Orders o ON o.OrderID = od.OrderID
                    WHERE o.Status IN ('Delivered', 'Completed')
                    GROUP BY od.ProductID
                ) s2 ON s2.ProductID = p2.ProductID
                WHERE p2.ShopID = u.UserID
            ) AS TotalSold,
            (
                SELECT COUNT(DISTINCT o.OrderID)
                FROM Orders o
                JOIN OrderDetail od ON od.OrderID = o.OrderID
                JOIN Product op ON op.ProductID = od.ProductID
                WHERE op.ShopID = u.UserID AND o.Status = 'Completed'
            ) AS CompletedOrders,
            (
                SELECT COUNT(*)
                FROM ShopReview sr
                WHERE sr.ShopID = u.UserID AND sr.Status = 'approved'
            ) AS ShopReviewCount,
            (
                SELECT AVG((sr2.ServiceRating + sr2.ShippingRating + sr2.PackingRating) / 3)
                FROM ShopReview sr2
                WHERE sr2.ShopID = u.UserID AND sr2.Status = 'approved'
            ) AS ShopRatingAverage
        FROM Users u
        WHERE u.UserID = ? AND u.Role = 'Shop' AND u.IsDeleted = 0
        LIMIT 1
    ");
    $shopStmt->bind_param("i", $shopId);
    $shopStmt->execute();
    $shop = $shopStmt->get_result()->fetch_assoc();
    $shopStmt->close();
}

if (!$shop) {
    echo "Không tìm thấy gian hàng.";
    exit;
}

$currentUserId = isset($_SESSION['userid']) ? (int)$_SESSION['userid'] : 0;
$voucherStmt = $conn->prepare("
    SELECT v.*, u.FullName AS ShopName,
           " . ($currentUserId > 0
               ? "CASE WHEN sv.SavedVoucherID IS NULL THEN 0 ELSE 1 END"
               : "0") . " AS IsSaved
    FROM Voucher v
    LEFT JOIN Users u ON u.UserID = v.ShopID
    " . ($currentUserId > 0
        ? "LEFT JOIN SavedVoucher sv ON sv.VoucherID = v.VoucherID AND sv.UserID = ?"
        : "") . "
    WHERE v.Scope = 'shop'
      AND v.ShopID = ?
      AND v.Status = 'active'
      AND v.StartDate <= NOW()
      AND v.EndDate >= NOW()
    ORDER BY v.EndDate ASC
    LIMIT 6
");
if ($currentUserId > 0) {
    $voucherStmt->bind_param('ii', $currentUserId, $shopId);
} else {
    $voucherStmt->bind_param('i', $shopId);
}
$voucherStmt->execute();
$shopVouchers = $voucherStmt->get_result()->fetch_all(MYSQLI_ASSOC);
$voucherStmt->close();

$favoriteCategories = [];
if ($currentUserId > 0) {
    $prefStmt = $conn->prepare("
        SELECT p.CategoryID, COUNT(*) AS Score
        FROM Wishlist w
        JOIN Product p ON p.ProductID = w.ProductID
        WHERE w.UserID = ?
        GROUP BY p.CategoryID
    ");
    if ($prefStmt) {
        $prefStmt->bind_param("i", $currentUserId);
        $prefStmt->execute();
        $prefRes = $prefStmt->get_result();
        while ($pref = $prefRes->fetch_assoc()) {
            $favoriteCategories[(int)$pref['CategoryID']] = (int)$pref['Score'];
        }
        $prefStmt->close();
    }
}

$productShopWhere = $isSystemShop ? "(p.ShopID IS NULL OR p.ShopID = 0)" : "p.ShopID = ?";
$productStmt = $conn->prepare("
    SELECT
        p.*,
        c.CategoryName,
        COALESCE(s.SoldCount, 0) AS ActualSoldCount,
        COALESCE(r.RatingAverage, 0) AS VerifiedRatingAverage,
        COALESCE(r.RatingCount, 0) AS VerifiedRatingCount,
        (SELECT COUNT(*) FROM Wishlist w WHERE w.ProductID = p.ProductID) AS FavoriteCount,
        " . ($currentUserId > 0 ? "CASE WHEN W.ProductID IS NULL THEN 0 ELSE 1 END" : "0") . " AS IsFavorite
    FROM Product p
    LEFT JOIN Category c ON c.CategoryID = p.CategoryID
    LEFT JOIN (
        SELECT od.ProductID, SUM(od.Quantity) AS SoldCount
        FROM OrderDetail od
        JOIN Orders o ON o.OrderID = od.OrderID
        WHERE o.Status IN ('Delivered', 'Completed')
        GROUP BY od.ProductID
    ) s ON s.ProductID = p.ProductID
    LEFT JOIN (
        SELECT pr.ProductID, COUNT(*) AS RatingCount, AVG(pr.Rating) AS RatingAverage
        FROM ProductReview pr
        JOIN Orders ro ON ro.OrderID = pr.OrderID
        JOIN OrderDetail rod ON rod.OrderID = ro.OrderID AND rod.ProductID = pr.ProductID
        WHERE pr.Status = 'approved'
          AND pr.IsVerifiedPurchase = 1
          AND ro.Status IN ('Delivered', 'Completed')
        GROUP BY pr.ProductID
    ) r ON r.ProductID = p.ProductID
    " . ($currentUserId > 0 ? "LEFT JOIN Wishlist W ON W.ProductID = p.ProductID AND W.UserID = ?" : "") . "
    WHERE $productShopWhere
    ORDER BY p.ProductID DESC
    LIMIT 80
");
if ($currentUserId > 0 && !$isSystemShop) {
    $productStmt->bind_param("ii", $currentUserId, $shopId);
} elseif ($currentUserId > 0) {
    $productStmt->bind_param("i", $currentUserId);
} elseif (!$isSystemShop) {
    $productStmt->bind_param("i", $shopId);
}
$productStmt->execute();
$productRes = $productStmt->get_result();

$products = [];
$hasPersonalSignal = false;
while ($item = $productRes->fetch_assoc()) {
    $item['SoldCount'] = (int)($item['ActualSoldCount'] ?? 0);
    $item['RatingAverage'] = (float)($item['VerifiedRatingAverage'] ?? 0);
    $item['RatingCount'] = (int)($item['VerifiedRatingCount'] ?? 0);
    $categoryScore = $favoriteCategories[(int)($item['CategoryID'] ?? 0)] ?? 0;
    $score = ($categoryScore * 10)
        + min(5, (int)($item['FavoriteCount'] ?? 0))
        + min(5, (int)($item['SoldCount'] ?? 0) / 10)
        + (float)($item['RatingAverage'] ?? 0);

    if ($categoryScore > 0) {
        $hasPersonalSignal = true;
        $item['RecommendationReason'] = 'Hợp wishlist';
    } elseif ((int)($item['SoldCount'] ?? 0) > 0) {
        $item['RecommendationReason'] = 'Bán chạy';
    } else {
        $item['RecommendationReason'] = '';
    }
    $item['PersonalScore'] = $score;
    $products[] = $item;
}
$productStmt->close();

usort($products, function ($a, $b) {
    return ($b['PersonalScore'] <=> $a['PersonalScore']) ?: ((int)$b['ProductID'] <=> (int)$a['ProductID']);
});

$page_title = ($shop['FullName'] ?? 'Gian hàng') . ' - KoiCareS';
$shopAvatar = shop_public_media_url($shop['AvatarURL'] ?? '', '/HeThongChamSocCaKoi/assets/images/default_avatar.png');
$shopCover = shop_public_media_url($shop['CoverURL'] ?? '', '');
$shopRating = round((float)($shop['ShopRatingAverage'] ?? 0), 1);
$shopJoinedAt = !empty($shop['CreatedAt']) ? date('m/Y', strtotime($shop['CreatedAt'])) : '';
$seo_meta = [
    'title' => ($shop['FullName'] ?? 'Gian hàng') . ' - Gian hàng KoiCareS',
    'description' => kcs_seo_excerpt($shop['Bio'] ?? 'Gian hàng chuyên sản phẩm chăm sóc cá Koi trên KoiCareS Marketplace.'),
    'canonical' => kcs_public_url('/frontend/customer/shopping/shop.php?shop_id=' . ($isSystemShop ? 'system' : (int)$shopId)),
    'image' => $shopCover ?: $shopAvatar,
    'type' => 'profile',
];

include '../../../includes/header.php';
?>

<link rel="stylesheet" href="/HeThongChamSocCaKoi/assets/css/shop/product_detail.css?v=<?= filemtime(__DIR__ . '/../../../assets/css/shop/product_detail.css') ?>">
<style>
  .shop-public-page { max-width: 1200px; margin: 24px auto 44px; padding: 0 16px; }
  .shop-public-hero {
    overflow: hidden;
    border-radius: 18px;
    background: #0f172a;
    border: 1px solid rgba(148, 163, 184, .32);
    box-shadow: 0 14px 34px rgba(15, 23, 42, .16);
  }
  .shop-public-cover {
    min-height: 156px;
    padding: 22px;
    display: grid;
    grid-template-columns: minmax(0, 1fr) auto;
    gap: 18px;
    align-items: end;
    background:
      linear-gradient(120deg, rgba(15,23,42,.92), rgba(14,116,144,.82)),
      <?= $shopCover ? "url('" . htmlspecialchars($shopCover, ENT_QUOTES) . "')" : "linear-gradient(120deg, #0f172a, #0e7490)" ?>;
    background-size: cover;
    background-position: center;
    color: #fff;
  }
  .shop-public-profile { display: flex; gap: 14px; align-items: center; min-width: 0; }
  .shop-public-profile img { width: 78px; height: 78px; border-radius: 20px; object-fit: cover; border: 2px solid rgba(255,255,255,.8); background: #fff; }
  .shop-public-profile h1 { margin: 0; font-size: 26px; }
  .shop-public-profile p { margin: 5px 0 0; color: rgba(255,255,255,.78); max-width: 680px; line-height: 1.5; }
  .shop-public-actions { display: flex; gap: 10px; flex-wrap: wrap; justify-content: flex-end; }
  .shop-public-actions a, .shop-public-actions button {
    border: 0;
    border-radius: 999px;
    padding: 10px 15px;
    font-weight: 800;
    text-decoration: none;
    cursor: pointer;
  }
  .shop-public-actions a { background: #fff; color: #0f172a; }
  .shop-public-actions button { background: #06b6d4; color: #fff; }
  .shop-public-stats {
    display: grid;
    grid-template-columns: repeat(6, minmax(0, 1fr));
    gap: 1px;
    background: #e2e8f0;
  }
  .shop-public-stats div { background: #fff; padding: 14px; }
  .shop-public-stats strong { display: block; color: #0f172a; font-size: 18px; }
  .shop-public-stats span { color: #64748b; font-size: 13px; }
  .shop-public-trust {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 10px;
    margin-top: 14px;
  }
  .shop-public-trust a {
    min-height: 48px;
    display: flex;
    align-items: center;
    gap: 9px;
    padding: 11px 12px;
    border: 1px solid #dbe7ec;
    border-radius: 12px;
    background: #fff;
    color: #334155;
    font-size: 13px;
    font-weight: 800;
    line-height: 1.35;
    text-decoration: none;
    box-shadow: 0 8px 20px rgba(15,23,42,.05);
  }
  .shop-public-trust a:hover { border-color: #7dd3fc; background: #f0f9ff; }
  .shop-public-trust i { color: #087782; }
  .shop-public-section {
    margin-top: 20px;
    padding: 16px;
    border-radius: 18px;
    background: #fff;
    border: 1px solid rgba(148, 163, 184, .32);
    box-shadow: 0 10px 26px rgba(15,23,42,.08);
  }
  .shop-public-section-head { display: flex; justify-content: space-between; gap: 12px; margin-bottom: 14px; align-items: flex-start; }
  .shop-public-section-head h2 { margin: 0; font-size: 22px; }
  .shop-public-section-head p { margin: 4px 0 0; color: #64748b; font-size: 13px; }
  .shop-public-personal { padding: 7px 10px; border-radius: 999px; background: #fff1f2; color: #e11d48; border: 1px solid #ffe4e6; font-size: 12px; font-weight: 800; white-space: nowrap; }
  .shop-public-grid { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 12px; }
  .shop-public-product { overflow: hidden; border-radius: 14px; border: 1px solid #e2e8f0; background: #fff; color: inherit; text-decoration: none; transition: transform .18s ease, box-shadow .18s ease; }
  .shop-public-product:hover { transform: translateY(-2px); box-shadow: 0 12px 26px rgba(15,23,42,.10); }
  .shop-public-product-img { position: relative; aspect-ratio: 4 / 3; background: #f8fafc; overflow: hidden; }
  .shop-public-product-img img { width: 100%; height: 100%; object-fit: cover; display: block; }
  .shop-public-product-img span { position: absolute; left: 8px; top: 8px; padding: 4px 8px; border-radius: 999px; background: rgba(255,255,255,.93); color: #e11d48; font-size: 11px; font-weight: 800; }
  .shop-public-product-body { padding: 10px; display: grid; gap: 5px; }
  .shop-public-category { color: #0284c7; font-size: 11px; font-weight: 800; text-transform: uppercase; }
  .shop-public-product h3 { margin: 0; min-height: 38px; color: #0f172a; font-size: 14px; line-height: 1.35; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; }
  .shop-public-product strong { color: #e11d48; }
  .shop-public-product small { color: #64748b; }
  .shop-public-empty { padding: 28px; border: 1px dashed #cbd5e1; border-radius: 14px; color: #64748b; text-align: center; background: #f8fafc; }
  @media (max-width: 960px) {
    .shop-public-cover { grid-template-columns: 1fr; }
    .shop-public-actions { justify-content: flex-start; }
    .shop-public-stats { grid-template-columns: repeat(3, minmax(0, 1fr)); }
    .shop-public-trust { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    .shop-public-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
  }
  @media (max-width: 640px) {
    .shop-public-profile { align-items: flex-start; flex-direction: column; }
    .shop-public-stats, .shop-public-trust, .shop-public-grid { grid-template-columns: 1fr; }
    .shop-public-section-head { flex-direction: column; }
  }
</style>
<link rel="stylesheet" href="/HeThongChamSocCaKoi/assets/css/shop/customer-commerce.css?v=<?= filemtime(__DIR__ . '/../../../assets/css/shop/customer-commerce.css') ?>">
<link rel="stylesheet" href="/HeThongChamSocCaKoi/assets/css/shop/customer-vouchers.css?v=<?= filemtime(__DIR__ . '/../../../assets/css/shop/customer-vouchers.css') ?>">
<?php include '../../../includes/shopping_commerce_header.php'; ?>

<div class="shop-public-page">
  <section class="shop-public-hero">
    <div class="shop-public-cover">
      <div class="shop-public-profile">
        <img src="<?= htmlspecialchars($shopAvatar) ?>" alt="<?= htmlspecialchars($shop['FullName']) ?>" loading="lazy" decoding="async">
        <div>
          <p class="pd-section-eyebrow">Gian hàng chính thức</p>
          <h1><?= htmlspecialchars($shop['FullName']) ?></h1>
          <p><?= htmlspecialchars($shop['Bio'] ?: ($shop['Title'] ?: 'Shop đang hoàn thiện phần giới thiệu.')) ?></p>
          <?php if (!empty($shop['Address'])): ?>
            <p>Địa chỉ: <?= htmlspecialchars($shop['Address']) ?></p>
          <?php endif; ?>
        </div>
      </div>
      <div class="shop-public-actions">
        <a href="/HeThongChamSocCaKoi/frontend/customer/shopping/products.php">Tiếp tục mua sắm</a>
        <?php if ($shopChatId > 0): ?>
          <button type="button" onclick="openShopPublicChat()">Chat với shop</button>
        <?php endif; ?>
      </div>
    </div>
    <div class="shop-public-stats">
      <div><strong><?= (int)$shop['ProductCount'] ?></strong><span>Sản phẩm</span></div>
      <div><strong><?= (int)$shop['TotalSold'] ?></strong><span>Đã bán</span></div>
      <div><strong><?= $shopRating > 0 ? number_format($shopRating, 1) : '–' ?></strong><span>Điểm shop</span></div>
      <div><strong><?= (int)$shop['ShopReviewCount'] ?></strong><span>Đánh giá</span></div>
      <div><strong><?= (int)$shop['CompletedOrders'] ?></strong><span>Đơn hoàn tất</span></div>
      <div><strong><?= htmlspecialchars($shopJoinedAt ?: '–') ?></strong><span>Tham gia</span></div>
    </div>
  </section>

  <nav class="shop-public-trust" aria-label="Chính sách mua hàng tại gian hàng">
    <a href="/HeThongChamSocCaKoi/frontend/customer/shopping/policies.php#seller-responsibility"><i class="fas fa-store"></i> <?= $isSystemShop ? 'Gian hàng hệ thống KoiCareS' : 'Shop đã xác minh' ?></a>
    <a href="/HeThongChamSocCaKoi/frontend/customer/shopping/policies.php#buyer-protection"><i class="fas fa-shield-alt"></i> Bảo vệ đơn hàng</a>
    <a href="/HeThongChamSocCaKoi/frontend/customer/shopping/policies.php#shipping"><i class="fas fa-truck-fast"></i> Theo dõi vận chuyển</a>
    <a href="/HeThongChamSocCaKoi/frontend/customer/shopping/policies.php#returns"><i class="fas fa-scale-balanced"></i> Hỗ trợ khiếu nại</a>
  </nav>

  <?php if (!empty($shopVouchers)): ?>
  <section class="shop-public-section">
    <div class="shop-public-section-head">
      <div>
        <p class="pd-section-eyebrow">Ưu đãi từ shop</p>
        <h2>Lưu voucher trước khi mua</h2>
        <p>Mã đã lưu sẽ tự xuất hiện trong danh sách lựa chọn tại bước thanh toán.</p>
      </div>
      <a class="shop-public-personal" href="/HeThongChamSocCaKoi/frontend/customer/shopping/promotions.php">Xem kho ưu đãi</a>
    </div>
    <div class="customer-voucher-grid">
      <?php foreach ($shopVouchers as $voucher):
        $isSaved = (int)$voucher['IsSaved'] === 1;
        $valueLabel = $voucher['DiscountType'] === 'percent'
          ? '-' . number_format((float)$voucher['DiscountValue'], 0, ',', '.') . '%'
          : '-' . number_format((float)$voucher['DiscountValue'], 0, ',', '.') . 'đ';
        $voucherTitle = shop_public_voucher_note($voucher['Note'] ?? '', 'Ưu đãi mã ' . $voucher['Code']);
      ?>
        <article class="customer-voucher-card shop">
          <div class="customer-voucher-value">
            <strong><?= htmlspecialchars($valueLabel) ?></strong>
            <span>SHOP VOUCHER</span>
          </div>
          <div class="customer-voucher-info">
            <span class="customer-voucher-scope"><?= htmlspecialchars($shop['FullName']) ?></span>
            <h3><?= htmlspecialchars($voucherTitle) ?></h3>
            <div class="customer-voucher-meta">
              <?= (float)$voucher['MinOrderAmount'] > 0
                ? 'Đơn tối thiểu ' . number_format((float)$voucher['MinOrderAmount'], 0, ',', '.') . 'đ'
                : 'Không yêu cầu giá trị đơn' ?>
              · HSD <?= date('d/m/Y', strtotime($voucher['EndDate'])) ?>
            </div>
            <div class="customer-voucher-actions">
              <span class="customer-voucher-code"><?= htmlspecialchars($voucher['Code']) ?></span>
              <button type="button"
                class="customer-voucher-save <?= $isSaved ? 'saved' : '' ?>"
                data-save-voucher="<?= (int)$voucher['VoucherID'] ?>"
                data-saved="<?= $isSaved ? '1' : '0' ?>">
                <?= $isSaved ? 'Đã lưu' : 'Lưu mã' ?>
              </button>
            </div>
          </div>
        </article>
      <?php endforeach; ?>
    </div>
  </section>
  <?php endif; ?>

  <section class="shop-public-section">
    <div class="shop-public-section-head">
      <div>
        <p class="pd-section-eyebrow">Sản phẩm của shop</p>
        <h2>Gợi ý từ <?= htmlspecialchars($shop['FullName']) ?></h2>
        <p>Sản phẩm được sắp theo mức phù hợp với wishlist của bạn, sau đó tới đánh giá và lượt bán.</p>
      </div>
      <?php if ($hasPersonalSignal): ?>
        <span class="shop-public-personal">Đang ưu tiên theo wishlist</span>
      <?php endif; ?>
    </div>

    <?php if (empty($products)): ?>
      <div class="shop-public-empty">Shop chưa có sản phẩm đang hiển thị.</div>
    <?php else: ?>
      <div class="shop-public-grid">
        <?php foreach ($products as $item): ?>
          <?= shop_public_product_card($item) ?>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </section>
</div>

<script>
  window.role = "<?= $_SESSION['role'] ?? 'Customer' ?>";
  window.SHOP_PUBLIC_CONTEXT = <?= json_encode([
      'shopId' => $shopChatId,
      'sourceShopId' => $shopId,
      'shopName' => $shop['FullName'] ?? 'Shop KoiCareS',
      'shopAvatar' => $shopAvatar,
  ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
  window.SHOP_PUBLIC_IS_LOGGED_IN = <?= $currentUserId > 0 ? 'true' : 'false' ?>;
  window.CUSTOMER_VOUCHER_PAGE = {
    loggedIn: <?= $currentUserId > 0 ? 'true' : 'false' ?>,
    shopId: <?= (int)$shopId ?>,
    loginUrl: '/HeThongChamSocCaKoi/frontend/auth/login_normal.php'
  };

  function openShopPublicChat() {
    if (!window.SHOP_PUBLIC_IS_LOGGED_IN) {
      location.href = '/HeThongChamSocCaKoi/frontend/auth/login_normal.php';
      return;
    }
    const ctx = window.SHOP_PUBLIC_CONTEXT || {};
    if (!Number(ctx.shopId || 0)) {
      return;
    }
    if (typeof window.openGlobalChatWith === 'function') {
      window.openGlobalChatWith(Number(ctx.shopId || 0), ctx.shopName || 'Shop KoiCareS', ctx);
    }
  }
</script>
<div id="toast-stack" class="toast-stack"></div>
<script src="/HeThongChamSocCaKoi/assets/js/shop/customer-vouchers.js?v=<?= filemtime(__DIR__ . '/../../../assets/js/shop/customer-vouchers.js') ?>"></script>

<?php include '../../../includes/footer.php'; ?>
<?php include '../../../includes/chat_widget_include.php'; ?>
