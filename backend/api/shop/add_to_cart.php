<?php
require_once '../../../includes/db.php';
session_start();
require_once '../../../includes/security/csrf.php';
header('Content-Type: application/json; charset=utf-8');

function jsonResponse($payload, $statusCode = 200) {
    http_response_code($statusCode);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

if (!isset($_SESSION['username'])) {
    jsonResponse(['error' => 'Bạn chưa đăng nhập'], 401);
}

kcs_csrf_verify_request('commerce');

$username = $_SESSION['username'];
$user = $conn->prepare("SELECT UserID FROM Users WHERE Username=? LIMIT 1");
$user->bind_param("s", $username);
$user->execute();
$resultUser = $user->get_result();
$user->close();

if ($resultUser->num_rows === 0) {
    jsonResponse(['error' => 'Không tìm thấy tài khoản'], 404);
}

$uid = (int)$resultUser->fetch_assoc()['UserID'];
$data = json_decode(file_get_contents("php://input"), true) ?: [];
$productID = (int)($data['ProductID'] ?? 0);
$quantity = (int)($data['Quantity'] ?? 1);
$variantID = isset($data['VariantID']) && $data['VariantID'] !== null ? (int)$data['VariantID'] : 0;
$variantParam = $variantID > 0 ? $variantID : null;

if ($productID <= 0 || $quantity <= 0) {
    jsonResponse(['error' => 'Dữ liệu không hợp lệ'], 400);
}

$stock = 0;
if ($variantID > 0) {
    $variantStmt = $conn->prepare("
        SELECT VariantID, Stock
        FROM ProductVariant
        WHERE VariantID = ? AND ProductID = ? AND Status = 'active'
        LIMIT 1
    ");
    $variantStmt->bind_param("ii", $variantID, $productID);
    $variantStmt->execute();
    $variant = $variantStmt->get_result()->fetch_assoc();
    $variantStmt->close();

    if (!$variant) {
        jsonResponse(['error' => 'Phân loại sản phẩm không hợp lệ'], 400);
    }
    $stock = (int)$variant['Stock'];
} else {
    $productStmt = $conn->prepare("SELECT Stock FROM Product WHERE ProductID = ? LIMIT 1");
    $productStmt->bind_param("i", $productID);
    $productStmt->execute();
    $product = $productStmt->get_result()->fetch_assoc();
    $productStmt->close();

    if (!$product) {
        jsonResponse(['error' => 'Sản phẩm không tồn tại'], 404);
    }
    $stock = (int)$product['Stock'];
}

if ($stock <= 0) {
    jsonResponse(['error' => 'Sản phẩm đã hết hàng'], 400);
}

$stmt = $conn->prepare("
    SELECT CartID, Quantity
    FROM Cart
    WHERE UserID = ? AND ProductID = ? AND VariantID <=> ?
    LIMIT 1
");
$stmt->bind_param("iii", $uid, $productID, $variantParam);
$stmt->execute();
$res = $stmt->get_result();
$stmt->close();

if ($res->num_rows > 0) {
    $cartRow = $res->fetch_assoc();
    $cartID = (int)$cartRow['CartID'];
    $newQuantity = (int)$cartRow['Quantity'] + $quantity;

    if ($newQuantity > $stock) {
        jsonResponse(['error' => 'Số lượng trong giỏ vượt quá tồn kho hiện tại'], 400);
    }

    $update = $conn->prepare("UPDATE Cart SET Quantity = ? WHERE CartID = ? AND UserID = ?");
    $update->bind_param("iii", $newQuantity, $cartID, $uid);
    $update->execute();
    $update->close();
} else {
    if ($quantity > $stock) {
        jsonResponse(['error' => 'Số lượng thêm vào giỏ vượt quá tồn kho'], 400);
    }

    $insert = $conn->prepare("INSERT INTO Cart (UserID, ProductID, VariantID, Quantity) VALUES (?, ?, ?, ?)");
    $insert->bind_param("iiii", $uid, $productID, $variantParam, $quantity);
    $insert->execute();
    $insert->close();
}

$countStmt = $conn->prepare("SELECT COUNT(*) AS distinct_items FROM Cart WHERE UserID = ?");
$countStmt->bind_param("i", $uid);
$countStmt->execute();
$distinct = $countStmt->get_result()->fetch_assoc()['distinct_items'] ?? 0;
$countStmt->close();

jsonResponse([
    'success' => true,
    'message' => 'Đã thêm sản phẩm vào giỏ hàng',
    'distinct_count' => (int)$distinct
]);
