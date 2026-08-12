<?php
/**
 * remove_from_cart.php — Xóa sản phẩm khỏi giỏ hàng
 * Author: Giang (cập nhật 2025)
 */

require_once '../../../includes/db.php';
session_start();
require_once '../../../includes/security/csrf.php';
header('Content-Type: application/json; charset=utf-8');

// ✅ Kiểm tra đăng nhập
if (!isset($_SESSION['username'])) {
    http_response_code(401);
    echo json_encode(['error' => 'Bạn chưa đăng nhập']);
    exit;
}

kcs_csrf_verify_request('commerce');

$username = $_SESSION['username'];

// ⚠️ Lấy dữ liệu từ POST JSON Body
$data = json_decode(file_get_contents('php://input'), true) ?: [];
$cartIDs = [];

if (isset($data['cart_ids']) && is_array($data['cart_ids'])) {
    $cartIDs = array_map('intval', $data['cart_ids']);
} elseif (isset($data['cart_id'])) {
    $cartIDs = [(int)$data['cart_id']];
}

$cartIDs = array_values(array_unique(array_filter($cartIDs, fn($id) => $id > 0)));

if (empty($cartIDs)) {
    http_response_code(400);
    echo json_encode(['error' => 'Thiếu ID giỏ hàng']);
    exit;
}

// ✅ Lấy UserID để đảm bảo người dùng chỉ được xóa giỏ hàng của mình
$stmt = $conn->prepare("SELECT UserID FROM Users WHERE Username = ?");
$stmt->bind_param("s", $username);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$user) {
    http_response_code(404);
    echo json_encode(['error' => 'Không tìm thấy người dùng']);
    exit;
}

$userID = (int)$user['UserID'];

// ✅ Xóa sản phẩm thuộc về người dùng
$idsSql = implode(',', $cartIDs);
$del = $conn->prepare("DELETE FROM Cart WHERE UserID = ? AND CartID IN ($idsSql)");
$del->bind_param("i", $userID);

if ($del->execute() && $del->affected_rows > 0) {
    echo json_encode([
        'success' => true,
        'message' => 'Đã xóa sản phẩm khỏi giỏ hàng',
        'deleted_count' => $del->affected_rows
    ]);
} else {
    http_response_code(400);
    echo json_encode(['error' => 'Không thể xóa sản phẩm (hoặc không thuộc quyền sở hữu của bạn)']);
}
?>
