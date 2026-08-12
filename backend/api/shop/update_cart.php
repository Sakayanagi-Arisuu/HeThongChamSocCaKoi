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
    jsonResponse(['success' => false, 'error' => 'Bạn chưa đăng nhập'], 401);
}

kcs_csrf_verify_request('commerce');

$username = $_SESSION['username'];
$stmt = $conn->prepare("SELECT UserID FROM Users WHERE Username = ? LIMIT 1");
$stmt->bind_param("s", $username);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();
$stmt->close();

$userID = (int)($user['UserID'] ?? 0);
if ($userID <= 0) {
    jsonResponse(['success' => false, 'error' => 'Không tìm thấy người dùng'], 404);
}

$data = $_POST['quantities'] ?? null;
if (!$data || !is_array($data)) {
    jsonResponse(['success' => false, 'error' => 'Không có dữ liệu cập nhật'], 400);
}

$updated = 0;
foreach ($data as $cartID => $qty) {
    $cartID = (int)$cartID;
    $qty = max(1, (int)$qty);
    if ($cartID <= 0) {
        continue;
    }

    $stockStmt = $conn->prepare("
        SELECT c.CartID, c.ProductID, c.VariantID, COALESCE(pv.Stock, p.Stock) AS Stock, p.Name, pv.VariantName
        FROM Cart c
        JOIN Product p ON p.ProductID = c.ProductID
        LEFT JOIN ProductVariant pv ON pv.VariantID = c.VariantID AND pv.ProductID = c.ProductID AND pv.Status = 'active'
        WHERE c.CartID = ? AND c.UserID = ?
        LIMIT 1
    ");
    $stockStmt->bind_param("ii", $cartID, $userID);
    $stockStmt->execute();
    $cartRow = $stockStmt->get_result()->fetch_assoc();
    $stockStmt->close();

    if (!$cartRow) {
        continue;
    }

    if (!empty($cartRow['VariantID']) && empty($cartRow['VariantName'])) {
        jsonResponse(['success' => false, 'error' => 'Phân loại sản phẩm không còn khả dụng.'], 400);
    }

    $stock = (int)$cartRow['Stock'];
    if ($qty > $stock) {
        jsonResponse([
            'success' => false,
            'error' => 'Số lượng vượt quá tồn kho hiện tại của sản phẩm "' . $cartRow['Name'] . '".'
        ], 400);
    }

    $update = $conn->prepare("UPDATE Cart SET Quantity = ? WHERE CartID = ? AND UserID = ?");
    $update->bind_param("iii", $qty, $cartID, $userID);
    $update->execute();
    if ($update->affected_rows > 0) {
        $updated++;
    }
    $update->close();
}

jsonResponse(['success' => true, 'updated' => $updated]);
