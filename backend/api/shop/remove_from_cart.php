<?php
/**
 * remove_from_cart.php — Xóa sản phẩm khỏi giỏ hàng
 * Author: Giang (cập nhật 2025)
 */

require_once '../../../includes/db.php';
session_start();
header('Content-Type: application/json; charset=utf-8');

// ✅ Kiểm tra đăng nhập
if (!isset($_SESSION['username'])) {
    http_response_code(401);
    echo json_encode(['error' => 'Bạn chưa đăng nhập']);
    exit;
}

$username = $_SESSION['username'];
$cartID = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if ($cartID <= 0) {
    http_response_code(400);
    echo json_encode(['error' => 'Thiếu ID giỏ hàng']);
    exit;
}

// ✅ Lấy UserID để đảm bảo người dùng chỉ được xóa giỏ hàng của mình
$stmt = $conn->prepare("SELECT UserID FROM Users WHERE Username = ?");
$stmt->bind_param("s", $username);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();

if (!$user) {
    http_response_code(404);
    echo json_encode(['error' => 'Không tìm thấy người dùng']);
    exit;
}

$userID = $user['UserID'];

// ✅ Xóa sản phẩm thuộc về người dùng
$del = $conn->prepare("DELETE FROM Cart WHERE CartID = ? AND UserID = ?");
$del->bind_param("ii", $cartID, $userID);

if ($del->execute() && $del->affected_rows > 0) {
    // Nếu gọi qua trình duyệt, chuyển hướng về trang giỏ hàng
    if (empty($_SERVER['HTTP_X_REQUESTED_WITH'])) {
        header("Location: /HeThongChamSocCaKoi/frontend/customer/shopping/cart.php");
        exit;
    }

    echo json_encode(['success' => true, 'message' => 'Đã xóa sản phẩm khỏi giỏ hàng']);
} else {
    http_response_code(400);
    echo json_encode(['error' => 'Không thể xóa sản phẩm (hoặc không thuộc quyền sở hữu của bạn)']);
}
?>
