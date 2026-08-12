<?php
// D:\Xampp\htdocs\HeThongChamSocCaKoi\frontend\customer\shopping\product_detail.php

if (session_status() === PHP_SESSION_NONE) session_start();
require_once '../../../includes/db.php';
require_once '../../../includes/seo_meta.php';
$productID = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($productID <= 0) {
    echo "Liên kết sản phẩm không hợp lệ.";
    exit;
}

$stmt = $conn->prepare("
    SELECT 
      p.*, 
      c.CategoryName,
      COALESCE(s.SoldCount, 0) AS ActualSoldCount,
      COALESCE(r.RatingAverage, 0) AS VerifiedRatingAverage,
      COALESCE(r.RatingCount, 0) AS VerifiedRatingCount,
      (SELECT COUNT(*) FROM Wishlist w WHERE w.ProductID = p.ProductID) AS FavoriteCount
    FROM Product p
    LEFT JOIN Category c ON p.CategoryID = c.CategoryID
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
    WHERE p.ProductID = ?
    LIMIT 1
");
$stmt->bind_param("i", $productID);
$stmt->execute();
$product = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$product) {
    echo "Không tìm thấy sản phẩm.";
    exit;
}
$product['SoldCount'] = (int)($product['ActualSoldCount'] ?? 0);
$product['RatingAverage'] = (float)($product['VerifiedRatingAverage'] ?? 0);
$product['RatingCount'] = (int)($product['VerifiedRatingCount'] ?? 0);
$favoriteCount = (int)($product['FavoriteCount'] ?? 0);
$shopId = (int)($product['ShopID'] ?? 0);
$shopInfo = null;
if ($shopId > 0) {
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
            (SELECT COUNT(*) FROM Product p2 WHERE p2.ShopID = u.UserID) AS ProductCount,
            (
                SELECT COALESCE(SUM(s3.SoldCount), 0)
                FROM Product p3
                LEFT JOIN (
                    SELECT od.ProductID, SUM(od.Quantity) AS SoldCount
                    FROM OrderDetail od
                    JOIN Orders o ON o.OrderID = od.OrderID
                    WHERE o.Status IN ('Delivered', 'Completed')
                    GROUP BY od.ProductID
                ) s3 ON s3.ProductID = p3.ProductID
                WHERE p3.ShopID = u.UserID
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
        WHERE u.UserID = ?
        LIMIT 1
    ");
    $shopStmt->bind_param("i", $shopId);
    $shopStmt->execute();
    $shopInfo = $shopStmt->get_result()->fetch_assoc();
    $shopStmt->close();
}

function normalize_media_url($url) {
    if (!$url) return '/HeThongChamSocCaKoi/assets/images/default_product.png';
    $url = trim($url);
    if (strpos($url, 'http://') === 0 || strpos($url, 'https://') === 0) return $url;
    return '/' . ltrim($url, '/');
}

$isSystemShop = false;
$shopChatId = $shopId;

if (!$shopInfo) {
    $isSystemShop = true;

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
        SELECT UserID, FullName, Username, AvatarURL, CoverURL, Address, Bio, Title, CreatedAt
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
    $shopInfo = [
        'UserID' => $shopChatId,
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
}

function pd_text_lower($text) {
    $text = (string)$text;
    return function_exists('mb_strtolower') ? mb_strtolower($text, 'UTF-8') : strtolower($text);
}

function pd_text_length($text) {
    $text = (string)$text;
    return function_exists('mb_strlen') ? mb_strlen($text, 'UTF-8') : strlen($text);
}

function pd_text_slice($text, $start, $length = null) {
    $text = (string)$text;
    if (function_exists('mb_substr')) {
        return $length === null
            ? mb_substr($text, $start, null, 'UTF-8')
            : mb_substr($text, $start, $length, 'UTF-8');
    }
    return $length === null ? substr($text, $start) : substr($text, $start, $length);
}

function pd_limit_text($text, $limit = 170) {
    $text = trim(preg_replace('/\s+/u', ' ', (string)$text));
    if ($text === '' || pd_text_length($text) <= $limit) {
        return $text;
    }
    return rtrim(pd_text_slice($text, 0, $limit - 1)) . '…';
}

function pd_description_paragraphs($text) {
    $text = trim((string)$text);
    if ($text === '') {
        return [];
    }

    $parts = preg_split('/\R{1,}/u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [];
    $paragraphs = [];
    foreach ($parts as $part) {
        $clean = trim(preg_replace('/\s+/u', ' ', $part));
        if ($clean !== '') {
            $paragraphs[] = $clean;
        }
    }
    return $paragraphs;
}

function pd_description_highlights(array $paragraphs, $limit = 4) {
    $source = count($paragraphs) > 1 ? array_slice($paragraphs, 1) : $paragraphs;
    $items = [];

    foreach ($source as $paragraph) {
        $sentences = preg_split('/(?<=[.!?。！？])\s+/u', $paragraph, -1, PREG_SPLIT_NO_EMPTY) ?: [$paragraph];
        foreach ($sentences as $sentence) {
            $clean = pd_limit_text($sentence, 150);
            if (pd_text_length($clean) < 18 || in_array($clean, $items, true)) {
                continue;
            }
            $items[] = $clean;
            if (count($items) >= $limit) {
                return $items;
            }
        }
    }

    return $items;
}

function pd_keyword_tokens($text, $limit = 8) {
    $text = pd_text_lower($text);
    $parts = preg_split('/[^\p{L}\p{N}]+/u', $text, -1, PREG_SPLIT_NO_EMPTY);
    $stopwords = [
        'san','sản','pham','phẩm','cho','cua','của','voi','với','cac','các','the','thể','mot','một',
        'bo','bộ','dung','dụng','cu','cụ','va','và','ho','hồ','be','bể','ca','cá','koi','chinh','chính',
        'hang','hàng','shop','loai','loại','moi','mới','tot','tốt'
    ];
    $tokens = [];
    foreach ($parts as $part) {
        $part = trim($part);
        $len = function_exists('mb_strlen') ? mb_strlen($part, 'UTF-8') : strlen($part);
        if ($len < 2 || in_array($part, $stopwords, true)) {
            continue;
        }
        $tokens[$part] = true;
        if (count($tokens) >= $limit) {
            break;
        }
    }
    return array_keys($tokens);
}

function pd_contains_token($haystack, $token) {
    $haystack = pd_text_lower($haystack);
    $token = pd_text_lower($token);
    return $token !== '' && strpos($haystack, $token) !== false;
}

function pd_format_product_price($price) {
    return number_format((float)$price, 0, ',', '.') . ' đ';
}

function pd_public_product_url($productId) {
    return '/HeThongChamSocCaKoi/frontend/customer/shopping/product_detail.php?id=' . (int)$productId;
}

function pd_product_card_html(array $item) {
    $image = normalize_media_url($item['ImageURL'] ?? '');
    $name = htmlspecialchars($item['Name'] ?? 'Sản phẩm');
    $category = htmlspecialchars($item['CategoryName'] ?? 'Sản phẩm');
    $url = pd_public_product_url($item['ProductID'] ?? 0);
    $price = pd_format_product_price($item['Price'] ?? 0);
    $ratingCount = (int)($item['RatingCount'] ?? 0);
    $rating = $ratingCount > 0 ? number_format((float)($item['RatingAverage'] ?? 0), 1) : 'Chưa có đánh giá';
    $sold = (int)($item['SoldCount'] ?? 0);
    $meta = $ratingCount > 0
        ? '★ ' . htmlspecialchars($rating) . ' · Đã bán ' . $sold
        : 'Chưa có đánh giá · Đã bán ' . $sold;
    $label = htmlspecialchars($item['RelatedLabel'] ?? 'Gợi ý');

    return '
        <a class="pd-related-card" href="' . htmlspecialchars($url) . '">
            <div class="pd-related-img">
                <img src="' . htmlspecialchars($image) . '" alt="' . $name . '" loading="lazy" decoding="async">
                <span>' . $label . '</span>
            </div>
            <div class="pd-related-body">
                <div class="pd-related-category">' . $category . '</div>
                <h3>' . $name . '</h3>
                <div class="pd-related-meta">
                    <strong>' . htmlspecialchars($price) . '</strong>
                    <span>★ ' . htmlspecialchars($rating) . ' · Đã bán ' . $sold . '</span>
                </div>
            </div>
        </a>
    ';
}

$variantStmt = $conn->prepare("
    SELECT VariantID, SKU, VariantName, AttributesJson, Price, Stock, ImageURL, IsDefault
    FROM ProductVariant
    WHERE ProductID = ? AND Status = 'active'
    ORDER BY IsDefault DESC, VariantID ASC
");
$variantStmt->bind_param("i", $productID);
$variantStmt->execute();
$variantRes = $variantStmt->get_result();
$variants = [];
$seenVariantKeys = [];
while ($variant = $variantRes->fetch_assoc()) {
    $variantKey = trim((string)($variant['SKU'] ?? ''));
    if ($variantKey === '') {
        $variantKey = mb_strtolower(trim((string)$variant['VariantName']), 'UTF-8');
    }
    if (isset($seenVariantKeys[$variantKey])) {
        continue;
    }
    $seenVariantKeys[$variantKey] = true;

    $variantName = trim((string)$variant['VariantName']);
    $variantNameAscii = strtolower(preg_replace('/\s+/', ' ', $variantName));
    if ($variantNameAscii === 'mac dinh' || str_contains($variantName, '?')) {
        $variantName = 'Mặc định';
    }

    $attrs = [];
    if (!empty($variant['AttributesJson'])) {
        $decodedAttrs = json_decode($variant['AttributesJson'], true);
        if (is_array($decodedAttrs)) {
            $attrs = $decodedAttrs;
        }
    }

    $variants[] = [
        'VariantID' => (int)$variant['VariantID'],
        'SKU' => (string)($variant['SKU'] ?? ''),
        'VariantName' => $variantName,
        'Attributes' => $attrs,
        'Price' => (float)$variant['Price'],
        'Stock' => (int)$variant['Stock'],
        'ImageURL' => normalize_media_url($variant['ImageURL'] ?? ($product['ImageURL'] ?? '')),
        'IsDefault' => (int)$variant['IsDefault'] === 1,
    ];
}
$variantStmt->close();

$selectedVariant = $variants[0] ?? null;
$showVariantPicker = count($variants) > 1;

/* ===== GHÉP MEDIA: ẢNH ĐẠI DIỆN + GALLERY (ảnh/video) ===== */

// Mảng media hiển thị trên trang detail (thứ tự: avatar trước, rồi đến gallery)
$mediaItems = [];

// 1. Ảnh đại diện từ bảng Product
$mainImageUrl = normalize_media_url($product['ImageURL'] ?? '');
if (!empty($product['ImageURL'])) {
    $mediaItems[] = [
        'ProductImageID' => null,
        'ImageURL'       => $mainImageUrl,
        'MediaType'      => 'image',
        'IsPrimary'      => 1,
        'SortOrder'      => 0,
        'Source'         => 'main'
    ];
}

// 2. Các media trong bảng ProductImage
$imgStmt = $conn->prepare("
    SELECT 
      ProductImageID,
      ImageURL,
      MediaType,
      IsPrimary,
      SortOrder
    FROM ProductImage
    WHERE ProductID = ?
    ORDER BY SortOrder ASC, ProductImageID ASC
");
$imgStmt->bind_param("i", $productID);
$imgStmt->execute();
$imgRes = $imgStmt->get_result();

while ($row = $imgRes->fetch_assoc()) {
    $row['ImageURL'] = normalize_media_url($row['ImageURL'] ?? '');

    if (empty($row['MediaType'])) {
        $ext = strtolower(pathinfo($row['ImageURL'], PATHINFO_EXTENSION));
        $videoExt = ['mp4','mov','avi','mkv','webm','flv','wmv','m4v','3gp'];
        $row['MediaType'] = in_array($ext, $videoExt, true) ? 'video' : 'image';
    }

    $row['Source'] = 'gallery';
    $mediaItems[] = $row;
}
$imgStmt->close();

// Nếu không có avatar & không có media → dùng default
if (empty($mediaItems)) {
    $mediaItems[] = [
        'ProductImageID' => null,
        'ImageURL'       => normalize_media_url(''),
        'MediaType'      => 'image',
        'IsPrimary'      => 1,
        'SortOrder'      => 0,
        'Source'         => 'fallback'
    ];
}

// Media chính là phần tử đầu tiên (ưu tiên ảnh đại diện)
$primaryMedia = $mediaItems[0];

// ===== Wishlist =====
$isFavorite = false;
if (!empty($_SESSION['username'])) {
    $stmtUser = $conn->prepare("SELECT UserID FROM Users WHERE Username = ? LIMIT 1");
    $stmtUser->bind_param("s", $_SESSION['username']);
    $stmtUser->execute();
    $u = $stmtUser->get_result()->fetch_assoc();
    $stmtUser->close();

    if ($u) {
        $uid = (int)$u['UserID'];
        $wStmt = $conn->prepare("SELECT 1 FROM Wishlist WHERE UserID = ? AND ProductID = ? LIMIT 1");
        $wStmt->bind_param("ii", $uid, $productID);
        $wStmt->execute();
        $isFavorite = $wStmt->get_result()->num_rows > 0;
        $wStmt->close();
    }
}

$page_title     = ($product['Name'] ?? 'Sản phẩm') . ' - KoiCare Shop';
$displayPrice   = $selectedVariant ? (float)$selectedVariant['Price'] : (float)$product['Price'];
$priceFormatted = number_format($displayPrice, 0, ',', '.');
$soldCount      = (int)($product['SoldCount'] ?? 0);
$ratingAvg      = (float)($product['RatingAverage'] ?? 0);
$ratingCount    = (int)($product['RatingCount'] ?? 0);
$stock          = $selectedVariant ? (int)$selectedVariant['Stock'] : (int)($product['Stock'] ?? 0);
$outOfStock     = $stock <= 0;
$descriptionText = trim((string)($product['Description'] ?? ''));
$descriptionParagraphs = pd_description_paragraphs($descriptionText);
$descriptionIntro = $descriptionParagraphs[0] ?? 'Sản phẩm đang được KoiCareS cập nhật mô tả chi tiết.';
$descriptionHighlights = pd_description_highlights($descriptionParagraphs);

$shopProductCount = (int)($shopInfo['ProductCount'] ?? 0);
$shopSoldCount = (int)($shopInfo['TotalSold'] ?? 0);
$shopRatingAverage = (float)($shopInfo['ShopRatingAverage'] ?? 0);
$shopReviewCount = (int)($shopInfo['ShopReviewCount'] ?? 0);
$shopCompletedOrders = (int)($shopInfo['CompletedOrders'] ?? 0);
$shopJoinedAt = !empty($shopInfo['CreatedAt'])
    ? date('m/Y', strtotime($shopInfo['CreatedAt']))
    : ($isSystemShop ? 'Hệ thống' : 'Đang cập nhật');
$shopPublicUrl = $isSystemShop
    ? '/HeThongChamSocCaKoi/frontend/customer/shopping/shop.php?shop_id=system'
    : '/HeThongChamSocCaKoi/frontend/customer/shopping/shop.php?shop_id=' . $shopId;
$canChatWithShop = $shopChatId > 0;

$relatedProducts = [];
$relatedTokens = pd_keyword_tokens(
    ($product['Name'] ?? '') . ' ' . ($product['Description'] ?? '') . ' ' . ($product['CategoryName'] ?? '')
);
$relatedStmt = $conn->prepare("
    SELECT p.ProductID, p.ShopID, p.Name, p.Description, p.Price, p.Stock, p.ImageURL,
           COALESCE(s.SoldCount, 0) AS SoldCount,
           COALESCE(r.RatingAverage, 0) AS RatingAverage,
           COALESCE(r.RatingCount, 0) AS RatingCount,
           p.CategoryID, c.CategoryName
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
    WHERE p.ProductID <> ?
    ORDER BY COALESCE(r.RatingAverage, 0) DESC, COALESCE(s.SoldCount, 0) DESC, p.ProductID DESC
    LIMIT 60
");
$relatedStmt->bind_param('i', $productID);
$relatedStmt->execute();
$relatedResult = $relatedStmt->get_result();
while ($candidate = $relatedResult->fetch_assoc()) {
    $score = 0;
    $labels = [];

    if (!empty($product['CategoryID']) && (int)$candidate['CategoryID'] === (int)$product['CategoryID']) {
        $score += 8;
        $labels[] = 'Cùng danh mục';
    }
    $candidateShopId = (int)($candidate['ShopID'] ?? 0);
    if (($shopId > 0 && $candidateShopId === $shopId) || ($isSystemShop && $candidateShopId <= 0)) {
        $score += 4;
        $labels[] = 'Cùng shop';
    }

    $candidateText = ($candidate['Name'] ?? '') . ' ' . ($candidate['Description'] ?? '') . ' ' . ($candidate['CategoryName'] ?? '');
    $tokenMatches = 0;
    foreach ($relatedTokens as $token) {
        if (pd_contains_token($candidateText, $token)) {
            $tokenMatches++;
        }
    }
    if ($tokenMatches > 0) {
        $score += min(6, $tokenMatches * 2);
        $labels[] = 'Có liên quan';
    }

    $score += min(2, ((float)($candidate['RatingAverage'] ?? 0)) / 2.5);
    $score += min(2, log10(max(1, (int)($candidate['SoldCount'] ?? 0) + 1)));

    if ($score <= 0) {
        continue;
    }

    $candidate['RelatedScore'] = $score;
    $candidate['RelatedLabel'] = $labels[0] ?? 'Gợi ý';
    $relatedProducts[] = $candidate;
}
$relatedStmt->close();

usort($relatedProducts, static function (array $a, array $b): int {
    $scoreCompare = ($b['RelatedScore'] ?? 0) <=> ($a['RelatedScore'] ?? 0);
    if ($scoreCompare !== 0) return $scoreCompare;
    $ratingCompare = ((float)($b['RatingAverage'] ?? 0)) <=> ((float)($a['RatingAverage'] ?? 0));
    if ($ratingCompare !== 0) return $ratingCompare;
    return ((int)($b['SoldCount'] ?? 0)) <=> ((int)($a['SoldCount'] ?? 0));
});
$relatedProducts = array_slice($relatedProducts, 0, 8);
$productCanonical = kcs_public_url('/frontend/customer/shopping/product_detail.php?id=' . (int)$productID);
$productDescription = pd_limit_text($product['Description'] ?? ($product['Name'] ?? ''), 165);
$seo_meta = [
    'title' => ($product['Name'] ?? 'Sản phẩm') . ' - KoiCareS Marketplace',
    'description' => $productDescription,
    'canonical' => $productCanonical,
    'image' => $mainImageUrl,
    'type' => 'product',
    'json_ld' => [
        '@context' => 'https://schema.org',
        '@type' => 'Product',
        'name' => (string)($product['Name'] ?? 'Sản phẩm KoiCareS'),
        'description' => $productDescription,
        'image' => [kcs_seo_image_url($mainImageUrl)],
        'sku' => (string)($selectedVariant['SKU'] ?? ('KCS-' . (int)$productID)),
        'brand' => ['@type' => 'Brand', 'name' => 'KoiCareS'],
        'offers' => [
            '@type' => 'Offer',
            'url' => $productCanonical,
            'priceCurrency' => 'VND',
            'price' => (float)($selectedVariant['Price'] ?? $product['Price'] ?? 0),
            'availability' => ((int)($selectedVariant['Stock'] ?? $product['Stock'] ?? 0) > 0)
                ? 'https://schema.org/InStock'
                : 'https://schema.org/OutOfStock',
        ],
    ],
];
?>
<!DOCTYPE html>
<html lang="vi">
<head>
  <meta charset="UTF-8">
  <title><?= htmlspecialchars($page_title) ?></title>
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <?php kcs_render_seo_meta($seo_meta); ?>
  <link rel="stylesheet" href="/HeThongChamSocCaKoi/assets/css/shop/customer-commerce.css?v=<?= filemtime(__DIR__ . '/../../../assets/css/shop/customer-commerce.css') ?>">
  <link rel="stylesheet" href="/HeThongChamSocCaKoi/assets/css/shop/product_detail.css?v=<?= filemtime(__DIR__ . '/../../../assets/css/shop/product_detail.css') ?>">
  <style>
    .main-image-box video {
      width: 100%;
      height: 100%;
      object-fit: cover;
      border-radius: 16px;
      display: block;
    }
    .thumb-list .pd-thumb {
      position: relative;
    }
    .thumb-list .pd-thumb img,
    .thumb-list .pd-thumb video {
      width: 100%;
      height: 100%;
      object-fit: cover;
      border-radius: 12px;
      display: block;
    }
    .pd-thumb-play {
      position: absolute;
      top: 50%;
      left: 50%;
      transform: translate(-50%, -50%);
      width: 32px;
      height: 32px;
      border-radius: 50%;
      background: rgba(0, 0, 0, 0.55);

      display: flex;
      align-items: center;
      justify-content: center;

      pointer-events: none;
    }

    .pd-thumb-play::before {
      content: "";
      width: 0;
      height: 0;
      border-top: 7px solid transparent;
      border-bottom: 7px solid transparent;
      border-left: 11px solid #fff;
      transform: translateX(1px);
    }



    .pd-variant-block {
      margin: 16px 0 12px;
      padding: 14px;
      border: 1px solid #e2e8f0;
      border-radius: 12px;
      background: #f8fafc;
    }
    .pd-variant-title {
      font-size: 13px;
      font-weight: 700;
      color: #334155;
      margin-bottom: 10px;
    }
    .pd-variant-list {
      display: flex;
      flex-wrap: wrap;
      gap: 8px;
    }
    .pd-variant-option {
      border: 1px solid #cbd5e1;
      background: #fff;
      border-radius: 10px;
      padding: 9px 12px;
      cursor: pointer;
      font-size: 13px;
      color: #0f172a;
      text-align: left;
      min-width: 116px;
    }
    .pd-variant-option.active {
      border-color: #0ea5e9;
      box-shadow: 0 0 0 2px rgba(14, 165, 233, 0.15);
    }
    .pd-variant-option:disabled {
      opacity: 0.45;
      cursor: not-allowed;
      text-decoration: line-through;
    }
    .pd-variant-name {
      display: block;
      font-weight: 700;
      margin-bottom: 2px;
    }
    .pd-variant-meta {
      display: block;
      color: #64748b;
      font-size: 12px;
    }
    .pd-variant-sku {
      margin-top: 8px;
      color: #64748b;
      font-size: 12px;
    }
  </style>
</head>
<body>

<?php include '../../../includes/header.php'; ?>
<?php include '../../../includes/shopping_commerce_header.php'; ?>

<div class="product-detail-page">
  <nav class="commerce-product-breadcrumb" aria-label="Điều hướng sản phẩm">
    <a href="/HeThongChamSocCaKoi/frontend/customer/shopping/products.php">Mua sắm</a>
    <span>/</span>
    <a href="/HeThongChamSocCaKoi/frontend/customer/shopping/products.php?category=<?= (int)$product['CategoryID'] ?>">
      <?= htmlspecialchars($product['CategoryName'] ?? 'Sản phẩm') ?>
    </a>
    <span>/</span>
    <strong><?= htmlspecialchars($product['Name']) ?></strong>
  </nav>
  <div class="product-detail-main">
    <!-- Cột gallery -->
    <div class="gallery-column">
      <!-- Media chính: ảnh đại diện hoặc video -->
      <div class="main-image-box" id="pd-main-box">
        <?php if (($primaryMedia['MediaType'] ?? 'image') === 'video'): ?>
          <video
            id="pd-main-media"
            src="<?= htmlspecialchars($primaryMedia['ImageURL']) ?>"
            controls
            playsinline
          ></video>
        <?php else: ?>
          <img
            id="pd-main-media"
            src="<?= htmlspecialchars($primaryMedia['ImageURL']) ?>"
            alt="<?= htmlspecialchars($product['Name']) ?>"
            decoding="async"
            fetchpriority="high"
          >
        <?php endif; ?>
      </div>

      <?php if (!empty($mediaItems)): ?>
        <div class="thumb-list">
          <?php foreach ($mediaItems as $index => $img): ?>
            <?php
              $src  = $img['ImageURL'];
              $type = $img['MediaType'] ?? 'image';
            ?>
            <div class="pd-thumb <?= $index === 0 ? 'active' : '' ?>"
                 data-src="<?= htmlspecialchars($src) ?>"
                 data-type="<?= htmlspecialchars($type) ?>">
              <?php if ($type === 'video'): ?>
                <video src="<?= htmlspecialchars($src) ?>" muted preload="metadata"></video>
                <span class="pd-thumb-play"></span>
              <?php else: ?>
                <img src="<?= htmlspecialchars($src) ?>" alt="thumb" loading="lazy" decoding="async">
              <?php endif; ?>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>

    <!-- Cột thông tin -->
    <div class="info-column">
      <div class="pd-title-row">
        <h1 class="pd-name"><?= htmlspecialchars($product['Name']) ?></h1>
        <button
          type="button"
          class="pd-wishlist-btn<?= $isFavorite ? ' active' : '' ?>"
          onclick="toggleWishlist(<?= $productID ?>, this)"
          aria-label="<?= $isFavorite ? 'Bỏ khỏi yêu thích' : 'Thêm vào yêu thích' ?>"
        >
          <i class="fas fa-heart" aria-hidden="true"></i>
        </button>
      </div>

      <div class="pd-meta-top">
        <div class="pd-rating-block">
          <?php if ($ratingCount > 0 && $ratingAvg > 0): ?>
            <span class="pd-rating-score"><?= number_format($ratingAvg, 1) ?></span>
            <span class="pd-stars">
              <?php
              $fullStars = (int)round($ratingAvg);
              for ($i = 1; $i <= 5; $i++) {
                  echo $i <= $fullStars ? '★' : '☆';
              }
              ?>
            </span>
            <span class="pd-rating-count">(<?= $ratingCount ?> đánh giá)</span>
          <?php else: ?>
            <span class="pd-rating-empty">Chưa có đánh giá</span>
          <?php endif; ?>
        </div>

        <div class="pd-sold-block">
          Đã bán <strong><?= $soldCount ?></strong>
        </div>

        <div class="pd-fav-block" data-favorite-count-for="<?= $productID ?>">
          <i class="far fa-heart" aria-hidden="true"></i>
          <span><strong><?= $favoriteCount ?></strong> lượt yêu thích</span>
        </div>
      </div>

      <div class="pd-price-block">
        <span class="pd-price" id="pd-price"><?= $priceFormatted ?> đ</span>
      </div>

      <?php if ($showVariantPicker): ?>
        <div class="pd-variant-block">
          <div class="pd-variant-title">Phân loại sản phẩm</div>
          <div class="pd-variant-list" id="pd-variant-list">
            <?php foreach ($variants as $idx => $variant): ?>
              <button
                type="button"
                class="pd-variant-option <?= $idx === 0 ? 'active' : '' ?>"
                data-variant-id="<?= (int)$variant['VariantID'] ?>"
                <?= (int)$variant['Stock'] <= 0 ? 'disabled' : '' ?>
              >
                <span class="pd-variant-name"><?= htmlspecialchars($variant['VariantName']) ?></span>
                <span class="pd-variant-meta">
                  <?= number_format((float)$variant['Price'], 0, ',', '.') ?> đ · Kho <?= (int)$variant['Stock'] ?>
                </span>
              </button>
            <?php endforeach; ?>
          </div>
          <div class="pd-variant-sku" id="pd-variant-sku">
            SKU: <?= htmlspecialchars($selectedVariant['SKU'] ?? ('P' . $productID)) ?>
          </div>
        </div>
      <?php endif; ?>

      <div class="pd-extra-info">
        <div class="pd-row">
          <span class="label">Danh mục:</span>
          <span class="value"><?= htmlspecialchars($product['CategoryName'] ?? 'Khác') ?></span>
        </div>
        <div class="pd-row">
          <span class="label">Mã sản phẩm:</span>
          <span class="value">#<?= $productID ?></span>
        </div>
        <div class="pd-row">
          <span class="label">Tình trạng:</span>
          <span class="value" id="pd-stock-status">
            <?php if ($stock > 0): ?>
              Còn hàng (Kho: <?= $stock ?>)
            <?php else: ?>
              <span class="pd-out-stock">Hết hàng</span>
            <?php endif; ?>
          </span>
        </div>
      </div>

      <div class="pd-buy-row">
        <div class="pd-qty-group">
          <span class="label">Số lượng</span>
          <div class="pd-qty-control">
            <button type="button" id="pd-qty-minus" <?= $outOfStock ? 'disabled' : '' ?>>−</button>
            <input
              type="number"
              id="pd-qty"
              min="1"
              max="<?= $stock > 0 ? $stock : 1 ?>"
              value="1"
              <?= $outOfStock ? 'disabled' : '' ?>
            >
            <button type="button" id="pd-qty-plus" <?= $outOfStock ? 'disabled' : '' ?>>+</button>
          </div>
        </div>

        <div class="pd-cta-group">
          <button
            type="button"
            class="btn pd-btn-add"
            id="btn-add-cart"
            <?= $outOfStock ? 'disabled' : '' ?>
          >
            <?= $outOfStock ? 'Hết hàng' : 'Thêm vào giỏ' ?>
          </button>
          <button
            type="button"
            class="btn pd-btn-buy"
            id="btn-buy-now"
            <?= $outOfStock ? 'disabled' : '' ?>
          >
            <i class="fas fa-bolt" aria-hidden="true"></i> Mua ngay
          </button>
          <?php if ($canChatWithShop): ?>
            <button
              type="button"
              class="btn pd-btn-chat js-chat-shop"
              id="btn-chat-shop"
              data-shop-id="<?= $shopChatId ?>"
              data-shop-name="<?= htmlspecialchars($shopInfo['FullName'] ?? 'Shop KoiCareS') ?>"
            >
              Chat với shop
            </button>
          <?php endif; ?>
        </div>
      </div>

      <div class="pd-trust-row">
        <a class="pd-trust-link" href="/HeThongChamSocCaKoi/frontend/customer/shopping/policies.php#buyer-protection">
          <i class="fas fa-shield-alt" aria-hidden="true"></i><span>Bảo vệ đơn hàng và thanh toán an toàn</span>
        </a>
        <a class="pd-trust-link" href="/HeThongChamSocCaKoi/frontend/customer/shopping/policies.php#shipping">
          <i class="fas fa-truck-fast" aria-hidden="true"></i><span>Vận chuyển có tracking và hướng dẫn rõ ràng</span>
        </a>
        <a class="pd-trust-link" href="/HeThongChamSocCaKoi/frontend/customer/shopping/policies.php#returns">
          <i class="fas fa-scale-balanced" aria-hidden="true"></i><span>Khiếu nại / hoàn tiền theo quy trình</span>
        </a>
      </div>
    </div>
  </div>

  <?php if ($shopInfo): ?>
    <section class="pd-shop-card">
      <div class="pd-shop-main">
        <img
          class="pd-shop-avatar"
          src="<?= htmlspecialchars($shopInfo['AvatarURL'] ?: '/HeThongChamSocCaKoi/assets/images/default_avatar.png') ?>"
          alt="<?= htmlspecialchars($shopInfo['FullName'] ?? 'Shop KoiCareS') ?>"
          loading="lazy"
          decoding="async"
        >
        <div class="pd-shop-copy">
          <p class="pd-section-eyebrow">Thông tin shop</p>
          <h2><?= htmlspecialchars($shopInfo['FullName'] ?? 'Shop KoiCareS') ?></h2>
          <p><?= htmlspecialchars($shopInfo['Title'] ?: 'Gian hàng KoiCareS') ?></p>
          <?php if (!empty($shopInfo['Address'])): ?>
            <span class="pd-shop-address"><i class="fas fa-location-dot" aria-hidden="true"></i> <?= htmlspecialchars($shopInfo['Address']) ?></span>
          <?php endif; ?>
        </div>
      </div>
      <div class="pd-shop-stats">
        <div><strong><?= $shopProductCount ?></strong><span>Sản phẩm</span></div>
        <div><strong><?= $shopSoldCount ?></strong><span>Đã bán</span></div>
        <div><strong><?= $shopRatingAverage > 0 ? number_format($shopRatingAverage, 1) : '–' ?></strong><span>Điểm shop</span></div>
        <div><strong><?= $shopReviewCount ?></strong><span>Đánh giá</span></div>
        <div><strong><?= $shopCompletedOrders ?></strong><span>Đơn hoàn tất</span></div>
        <?php if ($shopJoinedAt): ?>
          <div><strong><?= htmlspecialchars($shopJoinedAt) ?></strong><span>Tham gia</span></div>
        <?php endif; ?>
      </div>
      <div class="pd-shop-actions">
        <a class="pd-shop-visit" href="<?= htmlspecialchars($shopPublicUrl) ?>">Xem gian hàng</a>
        <?php if ($canChatWithShop): ?>
          <button
            type="button"
            class="pd-shop-chat js-chat-shop"
            data-shop-id="<?= $shopChatId ?>"
            data-shop-name="<?= htmlspecialchars($shopInfo['FullName'] ?? 'Shop KoiCareS') ?>"
          >
            Chat với shop
          </button>
        <?php endif; ?>
      </div>
    </section>
  <?php endif; ?>

  <!-- Tabs mô tả / đánh giá -->
  <div class="product-detail-extra">
    <div class="pd-tabs">
      <button class="pd-tab-btn active" data-tab="description">Mô tả</button>
      <button class="pd-tab-btn" data-tab="reviews">Đánh giá</button>
    </div>

    <!-- Tab Mô tả -->
    <div class="pd-tab-panel active" id="tab-description">
      <div class="pd-description-card pd-description-pro">
        <div class="pd-desc-layout">
          <div class="pd-desc-main">
            <div class="pd-desc-heading">
              <p class="pd-section-eyebrow">Chi tiết sản phẩm</p>
              <h2><?= htmlspecialchars($product['Name']) ?></h2>
              <p class="pd-desc-lede"><?= htmlspecialchars($descriptionIntro) ?></p>
            </div>

            <?php if (!empty($descriptionHighlights)): ?>
              <div class="pd-desc-highlight-block">
                <h3>Điểm nổi bật</h3>
                <div class="pd-desc-highlight-grid">
                  <?php
                    $descIcons = ['fa-screwdriver-wrench', 'fa-circle-check', 'fa-water', 'fa-box-open'];
                    foreach ($descriptionHighlights as $idx => $highlight):
                  ?>
                    <div class="pd-desc-highlight">
                      <span><i class="fas <?= htmlspecialchars($descIcons[$idx % count($descIcons)]) ?>" aria-hidden="true"></i></span>
                      <p><?= htmlspecialchars($highlight) ?></p>
                    </div>
                  <?php endforeach; ?>
                </div>
              </div>
            <?php endif; ?>

            <div class="pd-desc-longform">
              <h3>Nội dung chi tiết</h3>
              <?php if (!empty($descriptionParagraphs)): ?>
                <?php foreach ($descriptionParagraphs as $paragraph): ?>
                  <p><?= htmlspecialchars($paragraph) ?></p>
                <?php endforeach; ?>
              <?php else: ?>
                <p>Sản phẩm đang được cập nhật mô tả chi tiết. Bạn có thể chat với shop để hỏi thêm trước khi mua.</p>
              <?php endif; ?>
            </div>
          </div>

          <aside class="pd-desc-aside" aria-label="Thông tin nhanh">
            <h3>Thông tin nhanh</h3>
            <dl>
              <div>
                <dt>Danh mục</dt>
                <dd><?= htmlspecialchars($product['CategoryName'] ?? 'Khác') ?></dd>
              </div>
              <div>
                <dt>Tình trạng</dt>
                <dd><?= $stock > 0 ? 'Còn hàng' : 'Hết hàng' ?></dd>
              </div>
              <div>
                <dt>Tồn kho</dt>
                <dd><?= max(0, $stock) ?> sản phẩm</dd>
              </div>
              <div>
                <dt>Đã bán</dt>
                <dd><?= $soldCount ?> sản phẩm</dd>
              </div>
              <div>
                <dt>Đánh giá</dt>
                <dd><?= $ratingCount > 0 ? number_format($ratingAvg, 1) . '/5 từ ' . $ratingCount . ' lượt' : 'Chưa có đánh giá' ?></dd>
              </div>
              <div>
                <dt>Gian hàng</dt>
                <dd><?= htmlspecialchars($shopInfo['FullName'] ?? 'KoiCareS Shop') ?></dd>
              </div>
            </dl>
            <div class="pd-desc-service">
              <strong>Trước khi mua</strong>
              <p>Kiểm tra phân loại, tồn kho và nhắn shop nếu cần tư vấn theo hồ Koi thực tế.</p>
            </div>
          </aside>
        </div>
      </div>
    </div>

    <!-- Tab Đánh giá -->
    <div class="pd-tab-panel" id="tab-reviews">
      <div class="reviews-wrap" data-product-id="<?= $productID ?>">
        <div class="review-section-head">
          <div>
            <p class="review-eyebrow">Người mua nói gì</p>
            <h2>Đánh giá sản phẩm</h2>
          </div>
          <a id="rv-write-link" class="review-write-link" href="/HeThongChamSocCaKoi/frontend/customer/shopping/orders.php?status=Completed">
            Đánh giá đơn đã mua
          </a>
        </div>

        <div class="reviews-header">
          <div class="reviews-summary-box">
            <div>
              <div class="rv-score" id="rv-avg">–</div>
              <div class="rv-stars" id="rv-stars">☆☆☆☆☆</div>
            </div>
            <div>
              <div class="rv-count-text" id="rv-count-text">Chưa có đánh giá</div>
            </div>
          </div>
          <div class="reviews-breakdown" id="rv-breakdown">
            <!-- render bằng JS -->
          </div>
        </div>

        <div class="review-filter-row" id="rv-filter-row">
          <button type="button" class="active" data-filter="all">Tất cả <span id="rv-filter-all">0</span></button>
          <button type="button" data-filter="5">5 sao <span id="rv-filter-5">0</span></button>
          <button type="button" data-filter="4">4 sao <span id="rv-filter-4">0</span></button>
          <button type="button" data-filter="3">3 sao <span id="rv-filter-3">0</span></button>
          <button type="button" data-filter="2">2 sao <span id="rv-filter-2">0</span></button>
          <button type="button" data-filter="1">1 sao <span id="rv-filter-1">0</span></button>
          <button type="button" data-filter="media">Có ảnh/video <span id="rv-filter-media">0</span></button>
          <button type="button" data-filter="reply">Có phản hồi shop <span id="rv-filter-reply">0</span></button>
        </div>

        <div class="rv-notice" id="rv-notice">
          Bạn có thể đánh giá sản phẩm và shop sau khi đơn hàng hoàn thành.
        </div>

        <div class="shop-reviews-wrap" data-product-id="<?= $productID ?>">
          <div class="shop-review-head">
            <div>
              <strong>Đánh giá shop</strong>
              <p id="shop-review-subtitle">Tổng hợp trải nghiệm dịch vụ, đóng gói và vận chuyển từ người mua.</p>
            </div>
            <div class="shop-review-score" id="shop-review-score">–</div>
          </div>
          <div class="shop-review-summary" id="shop-review-summary">Đang tải đánh giá shop...</div>
          <div class="shop-review-list" id="shop-review-list"></div>
        </div>

        <div class="reviews-list" id="reviews-list">
          <!-- danh sách review -->
        </div>
      </div>
    </div>
  </div>

  <?php if (!empty($relatedProducts)): ?>
    <section class="pd-related-section">
      <div class="pd-related-head">
        <div>
          <p class="pd-section-eyebrow">Có thể bạn cũng thích</p>
          <h2>Sản phẩm tương tự</h2>
          <span>Dựa trên danh mục, shop và các từ khóa liên quan tới sản phẩm bạn đang xem.</span>
        </div>
        <a href="/HeThongChamSocCaKoi/frontend/customer/shopping/products.php">Xem thêm</a>
      </div>
      <div class="pd-related-grid">
        <?php foreach ($relatedProducts as $item): ?>
          <?= pd_product_card_html($item) ?>
        <?php endforeach; ?>
      </div>
    </section>
  <?php endif; ?>

  <div id="toast-stack" class="toast-stack"></div>
</div>

<!-- Modal xác nhận thông tin giao hàng -->
<div id="confirm-info-modal" class="pd-modal" style="display:none;">
  <div class="pd-modal-content">
    <button class="pd-close-btn" onclick="closeConfirmModal()">&times;</button>
    <h3>Xác nhận thông tin giao hàng</h3>

    <label>Họ tên</label>
    <input type="text" id="userFullName" readonly>

    <label>Số điện thoại</label>
    <input type="text" id="userPhone" placeholder="Nhập SĐT...">

    <label>Địa chỉ nhận hàng</label>
    <input type="text" id="userAddress" placeholder="Nhập địa chỉ...">

    <div class="pd-modal-actions">
      <button class="btn pd-btn-buy" onclick="saveUserInfo()">Xác nhận</button>
    </div>
  </div>
</div>

<!-- Modal Mua Ngay -->
<div id="buy-modal" class="buy-modal" style="display:none;">
  <div class="modal-content">
    <button class="close-btn" onclick="closeBuyModal()">&times;</button>
    <h3>Xác nhận mua hàng</h3>
    <div class="buy-body">
      <img id="buy-img" src="/HeThongChamSocCaKoi/assets/images/default_product.png" alt="Sản phẩm" decoding="async">
      <div class="buy-info">
        <div id="buy-name" class="buy-name"></div>
        <div id="buy-price" class="buy-price"></div>
        <label for="buy-quantity">Số lượng:</label>
        <input type="number" id="buy-quantity" min="1" value="1">
        <div id="buy-total" class="buy-total"></div>

        <div class="buy-method" style="margin-top:10px;">
          <label for="pay-method"><b>Chọn cổng thanh toán:</b></label><br>
          <select id="pay-method" style="padding:5px;width:100%;max-width:260px;">
            <option value="vietqr">VietQR (Chuyển khoản thật qua PayOS)</option>
            <option value="vnpay">VNPay (Môi trường test)</option>
          </select>
        </div>

        <div style="margin-top:20px;">
          <button class="btn pd-btn-buy" onclick="confirmBuyNow()">Thanh toán</button>
          <button class="btn pd-btn-add" onclick="closeBuyModal()">Hủy</button>
        </div>
      </div>
    </div>
  </div>
</div>

<!-- Loading overlay -->
<div id="global-loading">
  <div class="spinner-container">
    <div class="spinner"></div>
    <div class="logo-text">Koi<span>CareS</span></div>
  </div>
</div>

<?php include '../../../includes/footer.php'; ?>
<?php include_once '../../../includes/chat_widget_include.php'; ?>

<script>
  window.role = "<?= $_SESSION['role'] ?? 'Customer' ?>";
  window.PD_STOCK = <?= $stock ?>;
  window.PD_VARIANTS = <?= json_encode($variants, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE) ?>;
  window.PD_SELECTED_VARIANT_ID = <?= ($showVariantPicker && $selectedVariant) ? (int)$selectedVariant['VariantID'] : 'null' ?>;
  window.PD_PRODUCT_ID = <?= $productID ?>;
  window.PD_IS_LOGGED_IN = <?= !empty($_SESSION['userid']) ? 'true' : 'false' ?>;
  window.PD_PRODUCT_CONTEXT = <?= json_encode([
    'shopId' => (int)$shopChatId,
    'sourceShopId' => (int)($product['ShopID'] ?? 0),
    'shopName' => (string)($shopInfo['FullName'] ?? 'Shop KoiCareS'),
    'shopAvatar' => normalize_media_url($shopInfo['AvatarURL'] ?? '/HeThongChamSocCaKoi/assets/images/logo_koi6.png'),
    'productId' => $productID,
    'productName' => (string)($product['Name'] ?? 'Sản phẩm'),
    'imageUrl' => normalize_media_url($product['ImageURL'] ?? ''),
    'productImage' => normalize_media_url($product['ImageURL'] ?? ''),
    'price' => number_format((float)($selectedVariant['Price'] ?? $product['Price'] ?? 0), 0, ',', '.') . ' đ',
    'productPrice' => (float)($selectedVariant['Price'] ?? $product['Price'] ?? 0),
    'productUrl' => pd_public_product_url($productID),
  ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE) ?>;
</script>
<script src="/HeThongChamSocCaKoi/assets/js/shop/products.js?v=<?= filemtime(__DIR__ . '/../../../assets/js/shop/products.js') ?>"></script>

<script>
// Thay đổi media chính khi click thumbnail + xử lý số lượng, mua ngay
document.addEventListener('DOMContentLoaded', function () {
  const thumbs    = document.querySelectorAll('.pd-thumb');
  const mainBox   = document.getElementById('pd-main-box');
  let   mainMedia = document.getElementById('pd-main-media');
  const qtyInput  = document.getElementById('pd-qty');
  const minusBtn  = document.getElementById('pd-qty-minus');
  const plusBtn   = document.getElementById('pd-qty-plus');
  const addBtn    = document.getElementById('btn-add-cart');
  const buyBtn    = document.getElementById('btn-buy-now');
  const priceEl   = document.getElementById('pd-price');
  const stockEl   = document.getElementById('pd-stock-status');
  const skuEl     = document.getElementById('pd-variant-sku');
  const variantButtons = document.querySelectorAll('.pd-variant-option');
  const variants = Array.isArray(window.PD_VARIANTS) ? window.PD_VARIANTS : [];
  let selectedVariant = variants.find(v => Number(v.VariantID) === Number(window.PD_SELECTED_VARIANT_ID)) || variants[0] || null;
  let maxStock  = selectedVariant ? Number(selectedVariant.Stock || 0) : (typeof window.PD_STOCK === 'number' ? window.PD_STOCK : <?= $stock ?>);
  let outOfStock = maxStock <= 0;

  const formatMoney = value => Number(value || 0).toLocaleString('vi-VN') + ' đ';

  function setBuyControlsState() {
    outOfStock = maxStock <= 0;
    if (qtyInput) {
      qtyInput.max = Math.max(maxStock, 1);
      qtyInput.disabled = outOfStock;
      const current = parseInt(qtyInput.value) || 1;
      qtyInput.value = outOfStock ? 1 : Math.min(Math.max(current, 1), maxStock);
    }
    if (minusBtn) minusBtn.disabled = outOfStock || (parseInt(qtyInput?.value || '1') <= 1);
    if (plusBtn) plusBtn.disabled = outOfStock || (parseInt(qtyInput?.value || '1') >= maxStock);
    if (addBtn) {
      addBtn.disabled = outOfStock;
      addBtn.textContent = outOfStock ? 'Hết hàng' : 'Thêm vào giỏ';
    }
    if (buyBtn) buyBtn.disabled = outOfStock;
  }

  function applyVariant(variant) {
    if (!variant) return;
    selectedVariant = variant;
    window.PD_SELECTED_VARIANT_ID = Number(variant.VariantID);
    maxStock = Number(variant.Stock || 0);
    if (priceEl) priceEl.textContent = formatMoney(variant.Price);
    if (stockEl) {
      stockEl.innerHTML = maxStock > 0
        ? `Còn hàng (Kho: ${maxStock})`
        : '<span class="pd-out-stock">Hết hàng</span>';
    }
    if (skuEl) skuEl.textContent = 'SKU: ' + (variant.SKU || ('P' + window.PD_PRODUCT_ID));
    setBuyControlsState();
  }

  variantButtons.forEach(btn => {
    btn.addEventListener('click', () => {
      const variantId = Number(btn.dataset.variantId || 0);
      const variant = variants.find(v => Number(v.VariantID) === variantId);
      if (!variant) return;
      variantButtons.forEach(x => x.classList.remove('active'));
      btn.classList.add('active');
      applyVariant(variant);
    });
  });

  // đổi media chính theo thumbnail
  thumbs.forEach(t => {
    t.addEventListener('click', () => {
      const src  = t.getAttribute('data-src');
      const type = t.getAttribute('data-type') || 'image';
      if (src && mainBox) {
        if (type === 'video') {
          mainBox.innerHTML =
            '<video id="pd-main-media" src="' + src + '" controls playsinline autoplay preload="metadata"></video>';
        } else {
          mainBox.innerHTML =
            '<img id="pd-main-media" src="' + src + '" alt="" decoding="async" fetchpriority="high">';
        }
        mainMedia = document.getElementById('pd-main-media');
      }
      thumbs.forEach(x => x.classList.remove('active'));
      t.classList.add('active');
    });
  });

  if (qtyInput) {
    if (minusBtn) {
      minusBtn.addEventListener('click', () => {
        let v = parseInt(qtyInput.value) || 1;
        v = Math.max(1, v - 1);
        qtyInput.value = v;
      });
    }
    if (plusBtn) {
      plusBtn.addEventListener('click', () => {
        let v = parseInt(qtyInput.value) || 1;
        const limit = maxStock || 9999;
        v = Math.min(limit, v + 1);
        qtyInput.value = v;
      });
    }
    if (addBtn) {
      addBtn.addEventListener('click', () => {
        if (outOfStock) {
          toast('Sản phẩm đã hết hàng.', 'warn');
          return;
        }
        let v = parseInt(qtyInput.value) || 1;
        const limit = maxStock || 9999;
        v = Math.min(Math.max(v, 1), limit);
        qtyInput.value = v;
        addToCart(window.PD_PRODUCT_ID, v, mainMedia, window.PD_SELECTED_VARIANT_ID || null);
      });
    }
    if (buyBtn) {
      buyBtn.addEventListener('click', () => {
        if (outOfStock) {
          toast('Sản phẩm đã hết hàng.', 'warn');
          return;
        }
        let v = 1;
        if (qtyInput) {
          v = parseInt(qtyInput.value) || 1;
          const limit = maxStock || 9999;
          v = Math.min(Math.max(v, 1), limit);
          qtyInput.value = v;
        }
        const unitPrice = selectedVariant ? Number(selectedVariant.Price || 0) : <?= (float)$product['Price'] ?>;
        checkUserInfoBeforeBuy(window.PD_PRODUCT_ID, unitPrice, v, window.PD_SELECTED_VARIANT_ID || null);
      });
    }
  } else {
    if (addBtn) {
      addBtn.addEventListener('click', () => {
        toast('Sản phẩm đã hết hàng.', 'warn');
      });
    }
    if (buyBtn) {
      buyBtn.addEventListener('click', () => {
        toast('Sản phẩm đã hết hàng.', 'warn');
      });
    }
  }

  initTabs();
  bindProductChatButtons();
  initReviewFilters();
  loadReviews();
  loadShopReviews();
});

// Tabs mô tả / đánh giá
function initTabs() {
  const buttons = document.querySelectorAll('.pd-tab-btn');
  const panels  = document.querySelectorAll('.pd-tab-panel');
  buttons.forEach(btn => {
    btn.addEventListener('click', () => {
      const tab = btn.dataset.tab;
      buttons.forEach(b => b.classList.remove('active'));
      panels.forEach(p => p.classList.remove('active'));
      btn.classList.add('active');
      document.getElementById('tab-' + tab).classList.add('active');
    });
  });
}

// ------- Review hiển thị theo chuẩn sàn TMĐT -------

let rvCurrentRating  = 0;
let rvUserCanReview  = false;
let rvUserHasReview  = false;
let rvSelectedFiles  = [];
let rvAllReviews     = [];
let rvSummary        = {};
let rvActiveFilter   = 'all';
let shopReviewRatings = { service: 0, shipping: 0, packing: 0 };

function rvEscapeHtml(value) {
  return String(value || '').replace(/[&<>"']/g, ch => ({
    '&': '&amp;',
    '<': '&lt;',
    '>': '&gt;',
    '"': '&quot;',
    "'": '&#039;'
  }[ch]));
}

function rvNormalizeMedia(url) {
  if (!url) return '';
  if (/^https?:\/\//i.test(url)) return url;
  return '/' + String(url).replace(/^\/+/, '');
}

function rvMediaFromReview(review) {
  if (Array.isArray(review?.Media) && review.Media.length) {
    return review.Media;
  }
  return (review?.Images || []).map(url => ({ url, type: 'image' }));
}

function renderStarText(score) {
  let full = Math.round(score);
  let s = '';
  for (let i = 1; i <= 5; i++) {
    s += i <= full ? '★' : '☆';
  }
  return s;
}

function reviewMatchesFilter(review, filter) {
  if (filter === 'all') return true;
  if (filter === 'media') return rvMediaFromReview(review).length > 0;
  if (filter === 'reply') return !!String(review.ShopReply || '').trim();
  return Number(review.Rating || 0) === Number(filter);
}

function updateReviewFilterCounts() {
  const counts = {
    all: rvAllReviews.length,
    media: rvAllReviews.filter(item => rvMediaFromReview(item).length > 0).length,
    reply: rvAllReviews.filter(item => !!String(item.ShopReply || '').trim()).length,
    5: 0,
    4: 0,
    3: 0,
    2: 0,
    1: 0,
  };

  rvAllReviews.forEach(item => {
    const rating = Number(item.Rating || 0);
    if (rating >= 1 && rating <= 5) counts[rating]++;
  });

  Object.entries(counts).forEach(([key, value]) => {
    const el = document.getElementById(`rv-filter-${key}`);
    if (el) el.textContent = String(value);
  });
}

function renderReviewList() {
  const listEl = document.getElementById('reviews-list');
  if (!listEl) return;

  const reviews = rvAllReviews.filter(item => reviewMatchesFilter(item, rvActiveFilter));
  if (!reviews.length) {
    listEl.innerHTML = '<p style="font-size:14px;color:#64748b;margin:12px 0;">Không có đánh giá phù hợp với bộ lọc này.</p>';
    return;
  }

  listEl.innerHTML = reviews.map(r => {
    const dateStr = r.UpdatedAt || r.CreatedAt || '';
    const dateView = dateStr ? new Date(dateStr).toLocaleString('vi-VN') : '';
    const stars = renderStarText(r.Rating || 0);
    const avatar = rvNormalizeMedia(r.AvatarURL || '/HeThongChamSocCaKoi/assets/images/default_avatar.png');
    const media = rvMediaFromReview(r);
    const mediaHtml = media.length ? `
      <div class="review-images">
        ${media.map(item => {
          const src = rvNormalizeMedia(item.url || item);
          const type = item.type || 'image';
          return type === 'video'
            ? `<a href="${rvEscapeHtml(src)}" target="_blank" rel="noopener" class="review-media-tile video"><video src="${rvEscapeHtml(src)}" muted preload="metadata"></video><span>▶</span></a>`
            : `<a href="${rvEscapeHtml(src)}" target="_blank" rel="noopener" class="review-media-tile"><img src="${rvEscapeHtml(src)}" alt="Ảnh đánh giá" loading="lazy" decoding="async"></a>`;
        }).join('')}
      </div>
    ` : '';
    const replyDate = r.ShopReplyAt ? new Date(r.ShopReplyAt).toLocaleString('vi-VN') : '';
    const shopReplyHtml = r.ShopReply ? `
      <div class="review-shop-reply">
        <div class="review-shop-reply-title">Phản hồi từ shop ${replyDate ? `<span>${rvEscapeHtml(replyDate)}</span>` : ''}</div>
        <div>${rvEscapeHtml(r.ShopReply).replace(/\n/g, '<br>')}</div>
      </div>
    ` : '';
    const shopReplyForm = r.CanShopReply ? `
      <div class="review-reply-form">
        <textarea id="rv-shop-reply-${Number(r.ReviewID)}" placeholder="Phản hồi công khai tới khách hàng...">${rvEscapeHtml(r.ShopReply || '')}</textarea>
        <button type="button" onclick="submitShopReviewReply(${Number(r.ReviewID)})">Gửi phản hồi shop</button>
      </div>
    ` : '';

    return `
      <div class="review-item">
        <div class="review-avatar"><img src="${rvEscapeHtml(avatar)}" alt="avatar" loading="lazy" decoding="async"></div>
        <div class="review-body">
          <div class="review-name">${rvEscapeHtml(r.FullName || 'Người dùng')}</div>
          <div class="review-meta-line">
            <span class="review-stars">${stars}</span>
            <span class="review-date">${rvEscapeHtml(dateView)}</span>
            <span class="review-verified">Đã mua hàng</span>
          </div>
          <div class="review-comment">${rvEscapeHtml(r.Comment || '').replace(/\n/g, '<br>')}</div>
          ${mediaHtml}
          ${shopReplyHtml}
          ${shopReplyForm}
        </div>
      </div>
    `;
  }).join('');
}

function initReviewFilters() {
  document.querySelectorAll('#rv-filter-row button[data-filter]').forEach(button => {
    button.addEventListener('click', () => {
      rvActiveFilter = button.dataset.filter || 'all';
      document.querySelectorAll('#rv-filter-row button[data-filter]').forEach(item => {
        item.classList.toggle('active', item === button);
      });
      renderReviewList();
    });
  });
}

async function loadReviews() {
  const wrap = document.querySelector('.reviews-wrap');
  if (!wrap) return;
  const pid = wrap.dataset.productId;

  try {
    const res = await fetch(`/HeThongChamSocCaKoi/backend/api/customer/reviews/list.php?product_id=${pid}&per_page=30&page=1`);
    const data = await res.json();
    if (!data.success) return;

    const summary   = data.summary || {};
    const avg       = summary.average || 0;
    const count     = summary.count || 0;
    const breakdown = summary.breakdown || {};
    rvUserCanReview = !!summary.user_can_review;
    rvUserHasReview = !!summary.user_review;
    rvAllReviews = Array.isArray(data.reviews) ? data.reviews : [];
    rvSummary = summary;

    const avgEl   = document.getElementById('rv-avg');
    const starsEl = document.getElementById('rv-stars');
    const countEl = document.getElementById('rv-count-text');
    if (avgEl)   avgEl.textContent   = count > 0 ? avg.toFixed(1) : '–';
    if (starsEl) starsEl.textContent = count > 0 ? renderStarText(avg) : '☆☆☆☆☆';
    if (countEl) {
      countEl.textContent = count > 0
        ? `Dựa trên ${count} đánh giá từ người mua`
        : 'Chưa có đánh giá nào cho sản phẩm này.';
    }

    const brEl = document.getElementById('rv-breakdown');
    if (brEl) {
      const total = count || 1;
      let html = '';
      for (let s = 5; s >= 1; s--) {
        const c       = breakdown[s] || 0;
        const percent = Math.round((c / total) * 100);
        html += `
          <div class="rv-bar-row">
            <span class="rv-bar-label">${s}★</span>
            <div class="rv-bar">
              <div class="rv-bar-inner" style="width:${percent}%;"></div>
            </div>
            <span>${c}</span>
          </div>
        `;
      }
      brEl.innerHTML = html;
    }

    const noticeEl  = document.getElementById('rv-notice');
    const writeLink = document.getElementById('rv-write-link');
    if (noticeEl) {
      noticeEl.textContent = rvUserCanReview
        ? (rvUserHasReview
            ? 'Bạn đã đánh giá sản phẩm này. Hãy mở đơn đã hoàn thành để cập nhật đánh giá.'
            : 'Bạn có đơn đủ điều kiện đánh giá. Hãy mở đơn đã hoàn thành để nhận Koi xu.')
        : 'Bạn có thể đánh giá sản phẩm và shop sau khi đơn hàng hoàn thành.';
    }
    if (writeLink) {
      writeLink.textContent = rvUserCanReview ? 'Đánh giá đơn đã mua' : 'Xem đơn hàng của tôi';
    }
    updateReviewFilterCounts();
    renderReviewList();
  } catch (error) {
    console.warn('Không thể tải đánh giá sản phẩm:', error);
    const listEl = document.getElementById('reviews-list');
    if (listEl) {
      listEl.innerHTML = '<p style="font-size:14px;color:#b91c1c;margin:12px 0;">Không thể tải đánh giá. Vui lòng thử lại sau.</p>';
    }
  }
}

function renderReviewImagePreview(images = [], existing = false) {
  const preview = document.getElementById('rv-image-preview');
  if (!preview) return;

  if (!images.length) {
    preview.innerHTML = '';
    return;
  }

  preview.innerHTML = images.map((item, idx) => {
    const isFile = typeof File !== 'undefined' && item instanceof File;
    const type = isFile
      ? (item.type.startsWith('video/') ? 'video' : 'image')
      : (item.type || 'image');
    const src = isFile ? URL.createObjectURL(item) : rvNormalizeMedia(item.url || item);
    const label = existing ? 'Media đã lưu' : `Media ${idx + 1}`;
    return `
      <div class="rv-preview-thumb">
        ${type === 'video'
          ? `<video src="${src}" muted playsinline preload="metadata"></video>`
          : `<img src="${src}" alt="${label}" loading="lazy" decoding="async">`}
        ${existing ? '' : `<button type="button" data-remove-review-image="${idx}" title="Bỏ media">×</button>`}
      </div>
    `;
  }).join('');

  if (!existing) {
    preview.querySelectorAll('[data-remove-review-image]').forEach(btn => {
      btn.addEventListener('click', () => {
        const idx = Number(btn.dataset.removeReviewImage);
        rvSelectedFiles.splice(idx, 1);
        renderReviewImagePreview(rvSelectedFiles);
      });
    });
  }
}

function updateStarInputView() {
  const stars = document.querySelectorAll('#rv-stars-input span');
  stars.forEach(el => {
    const v = parseInt(el.dataset.v || '0');
    if (v <= rvCurrentRating) el.classList.add('active');
    else el.classList.remove('active');
  });
}

function bindProductChatButtons() {
  document.querySelectorAll('.js-chat-shop').forEach((chatBtn) => {
    if (chatBtn.dataset.chatBound === '1') return;
    chatBtn.dataset.chatBound = '1';

    chatBtn.addEventListener('click', () => {
      if (!window.PD_IS_LOGGED_IN) {
        toast('Vui lòng đăng nhập để chat với shop.', 'warn');
        setTimeout(() => {
          location.href = '/HeThongChamSocCaKoi/frontend/auth/login_normal.php';
        }, 800);
        return;
      }

      const context = Object.assign({}, window.PD_PRODUCT_CONTEXT || {});
      const buttonShopId = Number(chatBtn.dataset.shopId || 0);
      if (buttonShopId > 0) {
        context.shopId = buttonShopId;
      }
      if (chatBtn.dataset.shopName) {
        context.shopName = chatBtn.dataset.shopName;
      }

      if (typeof window.openProductChatWithShop === 'function') {
        window.openProductChatWithShop(context);
        return;
      }
      if (typeof window.openGlobalChatWith === 'function' && Number(context.shopId || 0) > 0) {
        window.openGlobalChatWith(Number(context.shopId), context.shopName || 'Shop KoiCareS', context);
        return;
      }
      toast('Chat đang tải, vui lòng thử lại sau.', 'warn');
    });
  });
}

function initReviewForm(productId) {
  const starEls = document.querySelectorAll('#rv-stars-input span');
  starEls.forEach(el => {
    el.onclick = () => {
      rvCurrentRating = parseInt(el.dataset.v || '0');
      updateStarInputView();
    };
  });

  const imgInput = document.getElementById('rv-images');
  if (imgInput) {
    imgInput.onchange = () => {
      const files = [];
      let rejected = 0;
      Array.from(imgInput.files || []).forEach(file => {
        const isImage = file.type.startsWith('image/');
        const isVideo = file.type.startsWith('video/');
        const maxBytes = isVideo ? 150 * 1024 * 1024 : 15 * 1024 * 1024;
        if ((!isImage && !isVideo) || file.size <= 0 || file.size > maxBytes || files.length >= 6) {
          rejected++;
          return;
        }
        files.push(file);
      });
      if (rejected > 0) {
        toast('Một số file bị bỏ qua. Tối đa 6 media, ảnh 15MB và video 150MB.', 'warn');
      }
      rvSelectedFiles = files;
      renderReviewImagePreview(rvSelectedFiles);
      imgInput.value = '';
    };
  }

  const btn = document.getElementById('rv-submit-btn');
  if (btn) {
    btn.onclick = async () => {
      if (!rvUserCanReview) {
        toast('Bạn cần mua sản phẩm trước khi đánh giá.', 'warn');
        return;
      }
      if (rvCurrentRating < 1 || rvCurrentRating > 5) {
        toast('Vui lòng chọn số sao (1–5).', 'warn');
        return;
      }
      const cmtEl  = document.getElementById('rv-comment');
      const comment = (cmtEl?.value || '').trim();
      try {
        const body = new FormData();
        body.append('product_id', productId);
        body.append('rating', rvCurrentRating);
        body.append('comment', comment);
        if (window.KoiCareSGetCommerceCsrf) {
          const csrfToken = window.KoiCareSGetCommerceCsrf();
          if (csrfToken) body.append('_csrf', csrfToken);
        }
        rvSelectedFiles.forEach(file => body.append('ReviewMedia[]', file));

        const res = await fetch('/HeThongChamSocCaKoi/backend/api/customer/reviews/add_or_update.php', {
          method: 'POST',
          body
        });
        const data = await res.json();
        if (!data.success) {
          toast(data.error || 'Không thể lưu đánh giá', 'error');
          return;
        }
        toast('Đã ghi nhận đánh giá của bạn. Cảm ơn!', 'success');
        rvSelectedFiles = [];
        renderReviewImagePreview([]);
        loadReviews();
      } catch {
        toast('Lỗi kết nối máy chủ khi gửi đánh giá.', 'error');
      }
    };
  }
}

async function submitShopReviewReply(reviewId) {
  const textarea = document.getElementById(`rv-shop-reply-${reviewId}`);
  const reply = (textarea?.value || '').trim();
  if (!reply) {
    toast('Vui lòng nhập nội dung phản hồi shop.', 'warn');
    return;
  }

  try {
    const res = await fetch('/HeThongChamSocCaKoi/backend/api/shop/reviews/reply.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ review_id: reviewId, reply })
    });
    const data = await res.json();
    if (!data.success) {
      toast(data.error || 'Không thể gửi phản hồi shop.', 'error');
      return;
    }
    toast('Đã gửi phản hồi shop.', 'success');
    loadReviews();
  } catch {
    toast('Lỗi kết nối khi gửi phản hồi shop.', 'error');
  }
}

async function loadShopReviews() {
  const wrap = document.querySelector('.shop-reviews-wrap');
  if (!wrap) return;

  const pid = wrap.dataset.productId;
  try {
    const res = await fetch(`/HeThongChamSocCaKoi/backend/api/customer/reviews/shop_list.php?product_id=${pid}&per_page=6`);
    const data = await res.json();
    if (!data.success) {
      const subtitle = document.getElementById('shop-review-subtitle');
      const score = document.getElementById('shop-review-score');
      const summaryEl = document.getElementById('shop-review-summary');
      const listEl = document.getElementById('shop-review-list');
      const shopName = window.PD_PRODUCT_CONTEXT?.shopName || 'Shop';
      if (subtitle) subtitle.textContent = `${shopName} - đánh giá shop sẽ xuất hiện khi có đơn hàng hoàn tất.`;
      if (score) score.textContent = '–';
      if (summaryEl) summaryEl.innerHTML = '<span>Shop chưa có đánh giá nào. Đánh giá đầu tiên sẽ xuất hiện sau khi khách hoàn tất đơn hàng.</span>';
      if (listEl) listEl.innerHTML = '';
      return;
    }

    const shop = data.shop || {};
    const summary = data.summary || {};
    const count = Number(summary.count || 0);
    const avg = Number(summary.average || 0);

    const subtitle = document.getElementById('shop-review-subtitle');
    if (subtitle) {
      subtitle.textContent = `${shop.name || 'Shop'} - tổng hợp trải nghiệm dịch vụ, đóng gói và vận chuyển.`;
    }

    const score = document.getElementById('shop-review-score');
    if (score) score.textContent = count > 0 ? avg.toFixed(1) : '–';

    const summaryEl = document.getElementById('shop-review-summary');
    if (summaryEl) {
      summaryEl.innerHTML = count > 0 ? `
        <div><strong>${renderStarText(avg)}</strong><span>${count} đánh giá shop</span></div>
        <div>Dịch vụ: <b>${Number(summary.service_average || 0).toFixed(1)}</b></div>
        <div>Vận chuyển: <b>${Number(summary.shipping_average || 0).toFixed(1)}</b></div>
        <div>Đóng gói: <b>${Number(summary.packing_average || 0).toFixed(1)}</b></div>
      ` : '<span>Shop chưa có đánh giá nào. Đánh giá đầu tiên sẽ xuất hiện sau khi khách hoàn tất đơn hàng.</span>';
    }

    const listEl = document.getElementById('shop-review-list');
    if (listEl) {
      const reviews = data.reviews || [];
      listEl.innerHTML = reviews.length ? reviews.map(item => {
        const avatar = item.AvatarURL || '/HeThongChamSocCaKoi/assets/images/default_avatar.png';
        const dateStr = item.UpdatedAt || item.CreatedAt || '';
        const dateView = dateStr ? new Date(dateStr).toLocaleString('vi-VN') : '';
        return `
          <div class="shop-review-item">
            <img src="${rvEscapeHtml(avatar)}" alt="avatar" loading="lazy" decoding="async">
            <div>
              <div class="shop-review-meta">
                <strong>${rvEscapeHtml(item.FullName || 'Người dùng')}</strong>
                <span>${rvEscapeHtml(dateView)}</span>
              </div>
              <div class="shop-review-stars">${renderStarText(item.OverallRating || 0)}</div>
              <div class="shop-review-badges">
                <span>Dịch vụ ${Number(item.ServiceRating || 0)}★</span>
                <span>Vận chuyển ${Number(item.ShippingRating || 0)}★</span>
                <span>Đóng gói ${Number(item.PackingRating || 0)}★</span>
              </div>
              ${item.Comment ? `<p>${rvEscapeHtml(item.Comment).replace(/\n/g, '<br>')}</p>` : ''}
            </div>
          </div>
        `;
      }).join('') : '';
    }
  } catch (error) {
    console.warn('Không thể tải đánh giá shop:', error);
  }
}

// Flow xác nhận thông tin giao hàng
function closeConfirmModal() {
  const modal = document.getElementById('confirm-info-modal');
  if (modal) modal.style.display = 'none';
}

function saveUserInfo() {
  const phone   = (document.getElementById('userPhone')?.value || '').trim();
  const address = (document.getElementById('userAddress')?.value || '').trim();

  if (!phone || !address) {
    toast('⚠️ Vui lòng nhập đầy đủ SĐT và địa chỉ!', 'warn');
    return;
  }

  const loader = document.getElementById("global-loading");
  if (loader) loader.classList.add("show");

  fetch('/HeThongChamSocCaKoi/backend/api/users/profile/update_info.php', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ Phone: phone, Address: address })
  })
    .then(r => r.json())
    .then(res => {
      if (loader) loader.classList.remove("show");
      if (res.success) {
        closeConfirmModal();
        toast("✅ Thông tin đã cập nhật, đang chuẩn bị đơn hàng...", "success");
      } else {
        toast('❌ ' + (res.error || 'Lỗi cập nhật thông tin.'), 'error');
      }
    })
    .catch(() => {
      if (loader) loader.classList.remove("show");
      toast('❌ Lỗi kết nối máy chủ.', 'error');
    });
}
</script>
</body>
</html>
