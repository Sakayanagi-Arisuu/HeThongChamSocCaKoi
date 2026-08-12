<?php
// D:\Xampp\htdocs\HeThongChamSocCaKoi\backend\api\customer\reviews\shop_add_or_update.php
require_once '../../../../includes/db.php';
require_once '../../../../includes/review_reward_helpers.php';
session_start();
require_once '../../../../includes/security/csrf.php';
header('Content-Type: application/json; charset=utf-8');

const SHOP_REVIEW_REWARD_COINS = 100;

function shop_review_response(array $payload, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function shop_review_input(): array
{
    $json = json_decode(file_get_contents('php://input'), true);
    return is_array($json) ? $json : $_POST;
}

function shop_review_rating(array $data, string $key): int
{
    $value = (int)($data[$key] ?? 0);
    if ($value < 1 || $value > 5) {
        throw new Exception('Điểm đánh giá shop phải nằm trong khoảng 1-5 sao.');
    }
    return $value;
}

if (empty($_SESSION['userid'])) {
    shop_review_response(['success' => false, 'error' => 'Bạn cần đăng nhập để đánh giá shop.'], 401);
}

$userId = (int)$_SESSION['userid'];
kcs_csrf_verify_request('commerce');
review_reward_ensure_table($conn);
$data = shop_review_input();

try {
    $productId = (int)($data['product_id'] ?? 0);
    $orderIdInput = (int)($data['order_id'] ?? 0);
    $shopIdInput = (int)($data['shop_id'] ?? 0);
    $serviceRating = shop_review_rating($data, 'service_rating');
    $shippingRating = shop_review_rating($data, 'shipping_rating');
    $packingRating = shop_review_rating($data, 'packing_rating');
    $comment = trim((string)($data['comment'] ?? ''));

    if ($productId <= 0 && $orderIdInput <= 0) {
        throw new Exception('Thiếu đơn hàng hoặc sản phẩm cần đánh giá shop.');
    }
    if (mb_strlen($comment) > 1500) {
        throw new Exception('Nội dung đánh giá shop tối đa 1500 ký tự.');
    }

    if ($orderIdInput > 0) {
        $orderStmt = $conn->prepare("
            SELECT o.OrderID, p.ShopID
            FROM Orders o
            JOIN OrderDetail od ON od.OrderID = o.OrderID
            JOIN Product p ON p.ProductID = od.ProductID
            WHERE o.UserID = ?
              AND o.OrderID = ?
              AND o.Status = 'Completed'
              AND (? = 0 OR p.ShopID = ?)
            ORDER BY od.OrderDetailID ASC
            LIMIT 1
        ");
        $orderStmt->bind_param("iiii", $userId, $orderIdInput, $shopIdInput, $shopIdInput);
    } else {
        $productStmt = $conn->prepare("SELECT ProductID, ShopID FROM Product WHERE ProductID = ? LIMIT 1");
        $productStmt->bind_param("i", $productId);
        $productStmt->execute();
        $product = $productStmt->get_result()->fetch_assoc();
        $productStmt->close();

        if (!$product || empty($product['ShopID'])) {
            throw new Exception('Sản phẩm chưa gắn shop hợp lệ.');
        }

        $shopIdInput = (int)$product['ShopID'];
        $orderStmt = $conn->prepare("
            SELECT o.OrderID, p.ShopID
            FROM Orders o
            JOIN OrderDetail od ON od.OrderID = o.OrderID
            JOIN Product p ON p.ProductID = od.ProductID
            WHERE o.UserID = ?
              AND p.ShopID = ?
              AND o.Status IN ('Completed', 'Delivered')
            ORDER BY COALESCE(o.CompletedAt, o.OrderDate) DESC, o.OrderID DESC
            LIMIT 1
        ");
        $orderStmt->bind_param("ii", $userId, $shopIdInput);
    }
    $orderStmt->execute();
    $order = $orderStmt->get_result()->fetch_assoc();
    $orderStmt->close();

    if (!$order) {
        throw new Exception('Bạn chỉ có thể đánh giá shop sau khi đơn đã hoàn thành.');
    }

    $orderId = (int)$order['OrderID'];
    $shopId = (int)$order['ShopID'];
    if ($shopId <= 0) {
        throw new Exception('Không tìm thấy shop của đơn hàng.');
    }
    if ($shopId === $userId) {
        throw new Exception('Shop không thể tự đánh giá shop của mình.');
    }

    $stmt = $conn->prepare("
        INSERT INTO ShopReview
            (ShopID, UserID, OrderID, ServiceRating, ShippingRating, PackingRating, Comment, CreatedAt, Status)
        VALUES (?, ?, ?, ?, ?, ?, ?, NOW(), 'approved')
        ON DUPLICATE KEY UPDATE
            ServiceRating = VALUES(ServiceRating),
            ShippingRating = VALUES(ShippingRating),
            PackingRating = VALUES(PackingRating),
            Comment = VALUES(Comment),
            UpdatedAt = NOW(),
            Status = 'approved'
    ");
    $stmt->bind_param(
        "iiiiiis",
        $shopId,
        $userId,
        $orderId,
        $serviceRating,
        $shippingRating,
        $packingRating,
        $comment
    );
    $stmt->execute();
    $stmt->close();

    $reviewIdStmt = $conn->prepare("
        SELECT ShopReviewID
        FROM ShopReview
        WHERE ShopID = ? AND UserID = ? AND OrderID = ?
        LIMIT 1
    ");
    $reviewIdStmt->bind_param("iii", $shopId, $userId, $orderId);
    $reviewIdStmt->execute();
    $reviewRow = $reviewIdStmt->get_result()->fetch_assoc();
    $reviewIdStmt->close();

    $shopReviewId = (int)($reviewRow['ShopReviewID'] ?? 0);
    $reviewUrl = '/HeThongChamSocCaKoi/frontend/customer/shopping/review_order.php?order_id=' . $orderId;
    $reward = award_review_reward(
        $conn,
        $userId,
        $orderId,
        null,
        null,
        $shopReviewId ?: null,
        'shop_review',
        'shop_review:' . $orderId . ':' . $shopId,
        SHOP_REVIEW_REWARD_COINS,
        $reviewUrl
    );

    shop_review_response([
        'success' => true,
        'message' => 'Đã ghi nhận đánh giá shop.',
        'shop_id' => $shopId,
        'order_id' => $orderId,
        'shop_review_id' => $shopReviewId,
        'reward' => $reward,
    ]);
} catch (Exception $e) {
    shop_review_response(['success' => false, 'error' => $e->getMessage()], 400);
}
