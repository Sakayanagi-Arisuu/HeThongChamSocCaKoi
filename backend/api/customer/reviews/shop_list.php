<?php
// D:\Xampp\htdocs\HeThongChamSocCaKoi\backend\api\customer\reviews\shop_list.php
require_once '../../../../includes/db.php';
session_start();
header('Content-Type: application/json; charset=utf-8');

function shop_review_list_response(array $payload, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

$productId = (int)($_GET['product_id'] ?? 0);
$limit = min(20, max(1, (int)($_GET['per_page'] ?? 6)));

if ($productId <= 0) {
    shop_review_list_response(['success' => false, 'error' => 'Thiếu sản phẩm cần xem đánh giá shop.'], 400);
}

$productStmt = $conn->prepare("
    SELECT p.ProductID, p.ShopID, u.FullName AS ShopName, u.AvatarURL AS ShopAvatar
    FROM Product p
    LEFT JOIN Users u ON u.UserID = p.ShopID
    WHERE p.ProductID = ?
    LIMIT 1
");
$productStmt->bind_param("i", $productId);
$productStmt->execute();
$product = $productStmt->get_result()->fetch_assoc();
$productStmt->close();

if (!$product) {
    shop_review_list_response(['success' => false, 'error' => 'Không tìm thấy sản phẩm.'], 404);
}

if (empty($product['ShopID'])) {
    shop_review_list_response([
        'success' => true,
        'shop' => [
            'id' => 0,
            'name' => 'KoiCareS Shop',
            'avatar' => '/HeThongChamSocCaKoi/assets/images/logo_koi6.png',
        ],
        'summary' => [
            'count' => 0,
            'average' => 0,
            'service_average' => 0,
            'shipping_average' => 0,
            'packing_average' => 0,
            'user_can_review' => false,
            'user_review' => null,
            'latest_order_id' => null,
        ],
        'reviews' => [],
    ]);
}

$shopId = (int)$product['ShopID'];

$summaryStmt = $conn->prepare("
    SELECT
        COUNT(*) AS cnt,
        AVG(ServiceRating) AS service_avg,
        AVG(ShippingRating) AS shipping_avg,
        AVG(PackingRating) AS packing_avg,
        AVG((ServiceRating + ShippingRating + PackingRating) / 3) AS overall_avg
    FROM ShopReview
    WHERE ShopID = ? AND Status = 'approved'
");
$summaryStmt->bind_param("i", $shopId);
$summaryStmt->execute();
$summary = $summaryStmt->get_result()->fetch_assoc() ?: [];
$summaryStmt->close();

$reviewsStmt = $conn->prepare("
    SELECT
        sr.ShopReviewID,
        sr.ServiceRating,
        sr.ShippingRating,
        sr.PackingRating,
        sr.Comment,
        sr.CreatedAt,
        sr.UpdatedAt,
        u.FullName,
        u.AvatarURL,
        o.OrderID
    FROM ShopReview sr
    JOIN Users u ON u.UserID = sr.UserID
    JOIN Orders o ON o.OrderID = sr.OrderID
    WHERE sr.ShopID = ? AND sr.Status = 'approved'
    ORDER BY COALESCE(sr.UpdatedAt, sr.CreatedAt) DESC, sr.ShopReviewID DESC
    LIMIT ?
");
$reviewsStmt->bind_param("ii", $shopId, $limit);
$reviewsStmt->execute();
$reviewsRes = $reviewsStmt->get_result();

$reviews = [];
while ($row = $reviewsRes->fetch_assoc()) {
    $row['OverallRating'] = round(((int)$row['ServiceRating'] + (int)$row['ShippingRating'] + (int)$row['PackingRating']) / 3, 1);
    $reviews[] = $row;
}
$reviewsStmt->close();

$currentUserId = isset($_SESSION['userid']) ? (int)$_SESSION['userid'] : 0;
$userCanReview = false;
$userReview = null;
$latestOrderId = null;

if ($currentUserId > 0 && $currentUserId !== $shopId) {
    $orderStmt = $conn->prepare("
        SELECT o.OrderID
        FROM Orders o
        JOIN OrderDetail od ON od.OrderID = o.OrderID
        JOIN Product p ON p.ProductID = od.ProductID
        WHERE o.UserID = ?
          AND p.ShopID = ?
          AND o.Status IN ('Completed', 'Delivered')
        ORDER BY COALESCE(o.CompletedAt, o.OrderDate) DESC, o.OrderID DESC
        LIMIT 1
    ");
    $orderStmt->bind_param("ii", $currentUserId, $shopId);
    $orderStmt->execute();
    $order = $orderStmt->get_result()->fetch_assoc();
    $orderStmt->close();

    if ($order) {
        $latestOrderId = (int)$order['OrderID'];
        $userCanReview = true;

        $myStmt = $conn->prepare("
            SELECT *
            FROM ShopReview
            WHERE ShopID = ? AND UserID = ? AND OrderID = ?
            LIMIT 1
        ");
        $myStmt->bind_param("iii", $shopId, $currentUserId, $latestOrderId);
        $myStmt->execute();
        $userReview = $myStmt->get_result()->fetch_assoc();
        $myStmt->close();
    }
}

shop_review_list_response([
    'success' => true,
    'shop' => [
        'id' => $shopId,
        'name' => $product['ShopName'] ?: 'Shop KoiCareS',
        'avatar' => $product['ShopAvatar'] ?: '/HeThongChamSocCaKoi/assets/images/default_avatar.png',
    ],
    'summary' => [
        'count' => (int)($summary['cnt'] ?? 0),
        'average' => round((float)($summary['overall_avg'] ?? 0), 1),
        'service_average' => round((float)($summary['service_avg'] ?? 0), 1),
        'shipping_average' => round((float)($summary['shipping_avg'] ?? 0), 1),
        'packing_average' => round((float)($summary['packing_avg'] ?? 0), 1),
        'user_can_review' => $userCanReview,
        'user_review' => $userReview,
        'latest_order_id' => $latestOrderId,
    ],
    'reviews' => $reviews,
]);
