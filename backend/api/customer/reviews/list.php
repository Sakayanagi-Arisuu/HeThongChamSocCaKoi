<?php
// D:\Xampp\htdocs\HeThongChamSocCaKoi\backend\api\customer\reviews\list.php
require_once '../../../../includes/db.php';
session_start();
header('Content-Type: application/json; charset=utf-8');

function review_list_response(array $payload, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

$productId = (int)($_GET['product_id'] ?? 0);
$page = max(1, (int)($_GET['page'] ?? 1));
$limit = min(30, max(1, (int)($_GET['per_page'] ?? 10)));
$offset = ($page - 1) * $limit;

if ($productId <= 0) {
    review_list_response(['success' => false, 'reviews' => [], 'summary' => []], 400);
}

$productStmt = $conn->prepare("SELECT ProductID, ShopID FROM Product WHERE ProductID = ? LIMIT 1");
$productStmt->bind_param("i", $productId);
$productStmt->execute();
$product = $productStmt->get_result()->fetch_assoc();
$productStmt->close();

if (!$product) {
    review_list_response(['success' => false, 'reviews' => [], 'summary' => []], 404);
}

$currentUserId = isset($_SESSION['userid']) ? (int)$_SESSION['userid'] : 0;
$currentRole = '';
if ($currentUserId > 0) {
    $roleStmt = $conn->prepare("SELECT Role FROM Users WHERE UserID = ? LIMIT 1");
    $roleStmt->bind_param("i", $currentUserId);
    $roleStmt->execute();
    $roleRow = $roleStmt->get_result()->fetch_assoc();
    $roleStmt->close();
    $currentRole = strtolower((string)($roleRow['Role'] ?? ($_SESSION['role'] ?? '')));
}

$shopId = (int)($product['ShopID'] ?? 0);
$canShopReply = $currentUserId > 0 && ($currentRole === 'admin' || ($currentRole === 'shop' && $shopId === $currentUserId));

$stmt = $conn->prepare("
    SELECT
        r.*,
        u.FullName,
        u.AvatarURL,
        replyUser.FullName AS ShopReplyByName
    FROM ProductReview r
    JOIN Users u ON r.UserID = u.UserID
    JOIN Orders ro ON ro.OrderID = r.OrderID
    JOIN OrderDetail rod ON rod.OrderID = ro.OrderID AND rod.ProductID = r.ProductID
    LEFT JOIN Users replyUser ON replyUser.UserID = r.ShopReplyByUserID
    WHERE r.ProductID = ?
      AND r.Status = 'approved'
      AND r.IsVerifiedPurchase = 1
      AND ro.Status IN ('Delivered', 'Completed')
    ORDER BY r.CreatedAt DESC
    LIMIT ? OFFSET ?
");
$stmt->bind_param("iii", $productId, $limit, $offset);
$stmt->execute();
$res = $stmt->get_result();

$reviews = [];
while ($row = $res->fetch_assoc()) {
    $row['Images'] = [];
    $row['Media'] = [];
    $row['CanShopReply'] = $canShopReply;
    $reviews[] = $row;
}
$stmt->close();

if (!empty($reviews)) {
    $reviewIds = array_map(fn($row) => (int)$row['ReviewID'], $reviews);
    $reviewIdList = implode(',', $reviewIds);
    $mediaRes = $conn->query("
        SELECT ReviewID, ImageURL, MediaType, OriginalName, FileSize
        FROM ProductReviewImage
        WHERE ReviewID IN ($reviewIdList)
        ORDER BY SortOrder ASC, ReviewImageID ASC
    ");

    $mediaByReview = [];
    while ($media = $mediaRes->fetch_assoc()) {
        $rid = (int)$media['ReviewID'];
        $type = $media['MediaType'] ?: 'image';
        $entry = [
            'url' => $media['ImageURL'],
            'type' => $type,
            'original_name' => $media['OriginalName'],
            'file_size' => isset($media['FileSize']) ? (int)$media['FileSize'] : null,
        ];
        $mediaByReview[$rid][] = $entry;
    }

    foreach ($reviews as &$review) {
        $media = $mediaByReview[(int)$review['ReviewID']] ?? [];
        $review['Media'] = $media;
        $review['Images'] = array_values(array_map(
            fn($item) => $item['url'],
            array_filter($media, fn($item) => ($item['type'] ?? 'image') === 'image')
        ));
    }
    unset($review);
}

$summaryStmt = $conn->prepare("
    SELECT Rating, COUNT(*) AS cnt
    FROM ProductReview pr
    JOIN Orders ro ON ro.OrderID = pr.OrderID
    JOIN OrderDetail rod ON rod.OrderID = ro.OrderID AND rod.ProductID = pr.ProductID
    WHERE pr.ProductID = ?
      AND pr.Status = 'approved'
      AND pr.IsVerifiedPurchase = 1
      AND ro.Status IN ('Delivered', 'Completed')
    GROUP BY Rating
");
$summaryStmt->bind_param("i", $productId);
$summaryStmt->execute();
$summaryRes = $summaryStmt->get_result();

$breakdown = [1=>0, 2=>0, 3=>0, 4=>0, 5=>0];
$totalCount = 0;
$totalScore = 0;
while ($row = $summaryRes->fetch_assoc()) {
    $r = (int)$row['Rating'];
    $c = (int)$row['cnt'];
    if ($r >= 1 && $r <= 5) {
        $breakdown[$r] = $c;
        $totalCount += $c;
        $totalScore += ($r * $c);
    }
}
$summaryStmt->close();

$average = $totalCount > 0 ? round($totalScore / $totalCount, 1) : 0;
$userCanReview = false;
$userReview = null;
$latestCompletedOrderId = null;
$latestCompletedOrderDetailId = null;

if ($currentUserId > 0) {
    $buyStmt = $conn->prepare("
        SELECT o.OrderID, od.OrderDetailID
        FROM Orders o
        JOIN OrderDetail od ON o.OrderID = od.OrderID
        WHERE o.UserID = ? AND od.ProductID = ? AND o.Status = 'Completed'
        ORDER BY COALESCE(o.CompletedAt, o.OrderDate) DESC, o.OrderID DESC
        LIMIT 1
    ");
    $buyStmt->bind_param("ii", $currentUserId, $productId);
    $buyStmt->execute();
    $latestOrder = $buyStmt->get_result()->fetch_assoc();
    $userCanReview = (bool)$latestOrder;
    if ($latestOrder) {
        $latestCompletedOrderId = (int)$latestOrder['OrderID'];
        $latestCompletedOrderDetailId = (int)$latestOrder['OrderDetailID'];
    }
    $buyStmt->close();

    if ($userCanReview) {
        $myStmt = $conn->prepare("SELECT * FROM ProductReview WHERE UserID = ? AND ProductID = ? LIMIT 1");
        $myStmt->bind_param("ii", $currentUserId, $productId);
        $myStmt->execute();
        $userReview = $myStmt->get_result()->fetch_assoc();
        $myStmt->close();

        if ($userReview) {
            $reviewId = (int)$userReview['ReviewID'];
            $mediaStmt = $conn->prepare("
                SELECT ImageURL, MediaType, OriginalName, FileSize
                FROM ProductReviewImage
                WHERE ReviewID = ?
                ORDER BY SortOrder ASC, ReviewImageID ASC
            ");
            $mediaStmt->bind_param("i", $reviewId);
            $mediaStmt->execute();
            $mediaRows = $mediaStmt->get_result();
            $userReview['Images'] = [];
            $userReview['Media'] = [];
            while ($media = $mediaRows->fetch_assoc()) {
                $type = $media['MediaType'] ?: 'image';
                $entry = [
                    'url' => $media['ImageURL'],
                    'type' => $type,
                    'original_name' => $media['OriginalName'],
                    'file_size' => isset($media['FileSize']) ? (int)$media['FileSize'] : null,
                ];
                $userReview['Media'][] = $entry;
                if ($type === 'image') {
                    $userReview['Images'][] = $media['ImageURL'];
                }
            }
            $mediaStmt->close();
        }
    }
}

review_list_response([
    'success' => true,
    'reviews' => $reviews,
    'summary' => [
        'average' => $average,
        'count' => $totalCount,
        'breakdown' => $breakdown,
        'user_can_review' => $userCanReview,
        'user_review' => $userReview,
        'latest_completed_order_id' => $latestCompletedOrderId,
        'latest_completed_order_detail_id' => $latestCompletedOrderDetailId,
        'can_shop_reply' => $canShopReply,
    ],
]);
