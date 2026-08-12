<?php
// D:\Xampp\htdocs\HeThongChamSocCaKoi\backend\api\customer\reviews\add_or_update.php
require_once '../../../../includes/db.php';
require_once '../../../../includes/review_reward_helpers.php';
session_start();
require_once '../../../../includes/security/csrf.php';
header('Content-Type: application/json; charset=utf-8');

const PRODUCT_REVIEW_REWARD_COINS = 200;

function review_response(array $payload, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function review_input(): array
{
    $contentType = $_SERVER['CONTENT_TYPE'] ?? '';
    if (stripos($contentType, 'multipart/form-data') !== false) {
        return [
            'product_id' => $_POST['product_id'] ?? 0,
            'order_id' => $_POST['order_id'] ?? 0,
            'order_detail_id' => $_POST['order_detail_id'] ?? 0,
            'rating' => $_POST['rating'] ?? 0,
            'comment' => $_POST['comment'] ?? '',
        ];
    }

    $json = json_decode(file_get_contents('php://input'), true);
    return is_array($json) ? $json : [];
}

function normalize_review_image_path(?string $url): ?string
{
    if (!$url || preg_match('#^https?://#i', $url)) {
        return null;
    }

    $relative = ltrim($url, '/');
    if (str_starts_with($relative, 'HeThongChamSocCaKoi/')) {
        $relative = substr($relative, strlen('HeThongChamSocCaKoi/'));
    }

    $root = realpath(__DIR__ . '/../../../../');
    if (!$root) {
        return null;
    }

    $path = realpath($root . DIRECTORY_SEPARATOR . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $relative));
    if (!$path || !str_starts_with($path, $root)) {
        return null;
    }

    return $path;
}

function save_review_media(mysqli $conn, int $reviewId): array
{
    $field = null;
    if (!empty($_FILES['ReviewMedia']['name']) && is_array($_FILES['ReviewMedia']['name'])) {
        $field = 'ReviewMedia';
    } elseif (!empty($_FILES['ReviewImages']['name']) && is_array($_FILES['ReviewImages']['name'])) {
        $field = 'ReviewImages';
    }

    if (!$field) {
        return [];
    }

    $maxFiles = 6;
    $maxImageBytes = 15 * 1024 * 1024;
    $maxVideoBytes = 150 * 1024 * 1024;
    $allowedImages = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
    $allowedVideos = ['mp4', 'webm', 'mov', 'm4v'];
    $uploadDir = __DIR__ . '/../../../../uploads/reviews/';
    if (!is_dir($uploadDir)) {
        @mkdir($uploadDir, 0777, true);
    }

    $saved = [];
    $count = count($_FILES[$field]['name']);
    $sort = 0;
    for ($i = 0; $i < $count && $sort < $maxFiles; $i++) {
        if (($_FILES[$field]['error'][$i] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            continue;
        }

        $size = (int)($_FILES[$field]['size'][$i] ?? 0);
        $originalName = (string)($_FILES[$field]['name'][$i] ?? '');
        $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        $mediaType = in_array($ext, $allowedVideos, true) ? 'video' : 'image';

        if ($mediaType === 'image') {
            if (!in_array($ext, $allowedImages, true)) {
                throw new Exception('Media đánh giá chỉ hỗ trợ ảnh JPG, PNG, GIF, WEBP hoặc video MP4, WEBM, MOV.');
            }
            if ($size <= 0 || $size > $maxImageBytes) {
                throw new Exception('Mỗi ảnh đánh giá tối đa 15MB.');
            }
        } else {
            if ($size <= 0 || $size > $maxVideoBytes) {
                throw new Exception('Mỗi video đánh giá tối đa 150MB.');
            }
        }

        $tmpName = $_FILES[$field]['tmp_name'][$i];
        $newName = 'review_' . $reviewId . '_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
        $dest = $uploadDir . $newName;

        if (!move_uploaded_file($tmpName, $dest)) {
            throw new Exception('Không lưu được media đánh giá. Vui lòng thử lại.');
        }

        $url = '/HeThongChamSocCaKoi/uploads/reviews/' . $newName;
        $saved[] = [
            'url' => $url,
            'path' => $dest,
            'sort' => $sort,
            'type' => $mediaType,
            'original_name' => mb_substr($originalName, 0, 255),
            'file_size' => $size,
        ];
        $sort++;
    }

    if (empty($saved)) {
        return [];
    }

    $oldStmt = $conn->prepare("SELECT ImageURL FROM ProductReviewImage WHERE ReviewID = ?");
    $oldStmt->bind_param("i", $reviewId);
    $oldStmt->execute();
    $oldRows = $oldStmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $oldStmt->close();

    $delStmt = $conn->prepare("DELETE FROM ProductReviewImage WHERE ReviewID = ?");
    $delStmt->bind_param("i", $reviewId);
    $delStmt->execute();
    $delStmt->close();

    foreach ($oldRows as $old) {
        $oldPath = normalize_review_image_path($old['ImageURL'] ?? null);
        if ($oldPath && is_file($oldPath)) {
            @unlink($oldPath);
        }
    }

    $insert = $conn->prepare("
        INSERT INTO ProductReviewImage (ReviewID, ImageURL, MediaType, OriginalName, FileSize, SortOrder)
        VALUES (?, ?, ?, ?, ?, ?)
    ");

    $media = [];
    foreach ($saved as $item) {
        $url = $item['url'];
        $type = $item['type'];
        $originalName = $item['original_name'];
        $fileSize = (int)$item['file_size'];
        $sortOrder = (int)$item['sort'];
        $insert->bind_param("isssii", $reviewId, $url, $type, $originalName, $fileSize, $sortOrder);
        $insert->execute();
        $media[] = ['url' => $url, 'type' => $type, 'original_name' => $originalName, 'file_size' => $fileSize];
    }

    $insert->close();
    return $media;
}

if (!isset($_SESSION['userid'])) {
    review_response(['success' => false, 'error' => 'Bạn cần đăng nhập để đánh giá.'], 401);
}

$userId = (int)$_SESSION['userid'];
kcs_csrf_verify_request('commerce');
review_reward_ensure_table($conn);
$data = review_input();

$productId = (int)($data['product_id'] ?? 0);
$requestedOrderId = (int)($data['order_id'] ?? 0);
$requestedOrderDetailId = (int)($data['order_detail_id'] ?? 0);
$rating = (int)($data['rating'] ?? 0);
$comment = trim((string)($data['comment'] ?? ''));

if ($productId <= 0 || $rating < 1 || $rating > 5) {
    review_response(['success' => false, 'error' => 'Dữ liệu đánh giá không hợp lệ.'], 400);
}

try {
    $conn->begin_transaction();

    if ($requestedOrderId > 0 && $requestedOrderDetailId > 0) {
        $check = $conn->prepare("
            SELECT o.OrderID, od.OrderDetailID
            FROM Orders o
            JOIN OrderDetail od ON o.OrderID = od.OrderID
            WHERE o.UserID = ?
              AND o.OrderID = ?
              AND od.OrderDetailID = ?
              AND od.ProductID = ?
              AND o.Status = 'Completed'
            LIMIT 1
        ");
        $check->bind_param("iiii", $userId, $requestedOrderId, $requestedOrderDetailId, $productId);
    } elseif ($requestedOrderId > 0) {
        $check = $conn->prepare("
            SELECT o.OrderID, od.OrderDetailID
            FROM Orders o
            JOIN OrderDetail od ON o.OrderID = od.OrderID
            WHERE o.UserID = ?
              AND o.OrderID = ?
              AND od.ProductID = ?
              AND o.Status = 'Completed'
            ORDER BY od.OrderDetailID ASC
            LIMIT 1
        ");
        $check->bind_param("iii", $userId, $requestedOrderId, $productId);
    } else {
        $check = $conn->prepare("
            SELECT o.OrderID, od.OrderDetailID
            FROM Orders o
            JOIN OrderDetail od ON o.OrderID = od.OrderID
            WHERE o.UserID = ? AND od.ProductID = ? AND o.Status = 'Completed'
            ORDER BY o.OrderID DESC
            LIMIT 1
        ");
        $check->bind_param("ii", $userId, $productId);
    }
    $check->execute();
    $purchase = $check->get_result()->fetch_assoc();
    $check->close();

    if (!$purchase) {
        throw new Exception('Bạn chỉ có thể đánh giá sau khi đơn hàng đã hoàn thành.');
    }

    $existing = $conn->prepare("
        SELECT ReviewID
        FROM ProductReview
        WHERE ProductID = ? AND UserID = ?
        LIMIT 1
        FOR UPDATE
    ");
    $existing->bind_param("ii", $productId, $userId);
    $existing->execute();
    $existingRow = $existing->get_result()->fetch_assoc();
    $existing->close();

    $orderId = (int)$purchase['OrderID'];
    $orderDetailId = !empty($purchase['OrderDetailID']) ? (int)$purchase['OrderDetailID'] : null;

    if ($existingRow) {
        $reviewId = (int)$existingRow['ReviewID'];
        $update = $conn->prepare("
            UPDATE ProductReview
            SET OrderID = ?, OrderDetailID = ?, Rating = ?, Comment = ?, IsVerifiedPurchase = 1,
                Status = 'approved', UpdatedAt = NOW()
            WHERE ReviewID = ?
        ");
        $update->bind_param("iiisi", $orderId, $orderDetailId, $rating, $comment, $reviewId);
        $update->execute();
        $update->close();
    } else {
        $insert = $conn->prepare("
            INSERT INTO ProductReview
                (ProductID, UserID, OrderID, OrderDetailID, Rating, Comment, IsVerifiedPurchase, Status, CreatedAt)
            VALUES (?, ?, ?, ?, ?, ?, 1, 'approved', NOW())
        ");
        $insert->bind_param("iiiiis", $productId, $userId, $orderId, $orderDetailId, $rating, $comment);
        $insert->execute();
        $reviewId = (int)$insert->insert_id;
        $insert->close();
    }

    $uploadedMedia = save_review_media($conn, $reviewId);

    $calc = $conn->prepare("
        SELECT COUNT(*) AS cnt, AVG(Rating) AS avg_score
        FROM ProductReview
        WHERE ProductID = ? AND Status = 'approved'
    ");
    $calc->bind_param("i", $productId);
    $calc->execute();
    $stats = $calc->get_result()->fetch_assoc();
    $calc->close();

    $newCount = (int)($stats['cnt'] ?? 0);
    $newAvg = (float)($stats['avg_score'] ?? 0);
    $prodUp = $conn->prepare("UPDATE Product SET RatingAverage = ?, RatingCount = ? WHERE ProductID = ?");
    $prodUp->bind_param("dii", $newAvg, $newCount, $productId);
    $prodUp->execute();
    $prodUp->close();

    $reviewUrl = '/HeThongChamSocCaKoi/frontend/customer/shopping/review_order.php?order_id=' . $orderId;
    $rewardKey = $orderDetailId
        ? 'product_review:' . $orderDetailId
        : 'product_review:' . $orderId . ':' . $productId;
    $reward = award_review_reward(
        $conn,
        $userId,
        $orderId,
        $orderDetailId,
        $reviewId,
        null,
        'product_review',
        $rewardKey,
        PRODUCT_REVIEW_REWARD_COINS,
        $reviewUrl
    );

    $conn->commit();

    review_response([
        'success' => true,
        'message' => 'Đã ghi nhận đánh giá của bạn.',
        'review_id' => $reviewId,
        'order_id' => $orderId,
        'order_detail_id' => $orderDetailId,
        'reward' => $reward,
        'media' => $uploadedMedia,
        'images' => array_values(array_map(
            fn($item) => $item['url'],
            array_filter($uploadedMedia, fn($item) => ($item['type'] ?? 'image') === 'image')
        )),
    ]);
} catch (Exception $e) {
    $conn->rollback();
    review_response(['success' => false, 'error' => $e->getMessage()], 400);
}
