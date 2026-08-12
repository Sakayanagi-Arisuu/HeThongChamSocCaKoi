<?php
// D:\Xampp\htdocs\HeThongChamSocCaKoi\backend\api\shop\reviews\reply.php
require_once '../../../../includes/db.php';
session_start();
require_once '../../../../includes/security/csrf.php';
header('Content-Type: application/json; charset=utf-8');

function reply_response(array $payload, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

if (empty($_SESSION['userid'])) {
    reply_response(['success' => false, 'error' => 'Bạn cần đăng nhập để phản hồi đánh giá.'], 401);
}

$userId = (int)$_SESSION['userid'];
kcs_csrf_verify_request('commerce');
$input = json_decode(file_get_contents('php://input'), true);
if (!is_array($input)) {
    $input = $_POST;
}

$reviewId = (int)($input['review_id'] ?? 0);
$reply = trim((string)($input['reply'] ?? ''));

if ($reviewId <= 0 || $reply === '') {
    reply_response(['success' => false, 'error' => 'Nội dung phản hồi không hợp lệ.'], 400);
}

if (mb_strlen($reply) > 1000) {
    reply_response(['success' => false, 'error' => 'Phản hồi tối đa 1000 ký tự.'], 400);
}

$userStmt = $conn->prepare("SELECT Role, FullName FROM Users WHERE UserID = ? LIMIT 1");
$userStmt->bind_param("i", $userId);
$userStmt->execute();
$user = $userStmt->get_result()->fetch_assoc();
$userStmt->close();

$role = strtolower((string)($user['Role'] ?? ''));
if (!in_array($role, ['shop', 'admin'], true)) {
    reply_response(['success' => false, 'error' => 'Chỉ shop hoặc admin được phản hồi đánh giá.'], 403);
}

$reviewStmt = $conn->prepare("
    SELECT r.ReviewID, p.ShopID
    FROM ProductReview r
    JOIN Product p ON p.ProductID = r.ProductID
    WHERE r.ReviewID = ?
    LIMIT 1
");
$reviewStmt->bind_param("i", $reviewId);
$reviewStmt->execute();
$review = $reviewStmt->get_result()->fetch_assoc();
$reviewStmt->close();

if (!$review) {
    reply_response(['success' => false, 'error' => 'Không tìm thấy đánh giá.'], 404);
}

$shopId = (int)($review['ShopID'] ?? 0);
if ($role === 'shop' && $shopId !== $userId) {
    reply_response(['success' => false, 'error' => 'Bạn chỉ có thể phản hồi đánh giá sản phẩm của shop mình.'], 403);
}

$update = $conn->prepare("
    UPDATE ProductReview
    SET ShopReply = ?, ShopReplyAt = NOW(), ShopReplyByUserID = ?, UpdatedAt = COALESCE(UpdatedAt, NOW())
    WHERE ReviewID = ?
");
$update->bind_param("sii", $reply, $userId, $reviewId);
$update->execute();
$update->close();

reply_response([
    'success' => true,
    'message' => 'Đã gửi phản hồi đánh giá.',
    'reply' => [
        'text' => $reply,
        'by' => $user['FullName'] ?? 'Shop',
        'at' => date('Y-m-d H:i:s'),
    ],
]);
