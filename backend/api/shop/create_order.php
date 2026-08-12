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

if (!isset($_SESSION['userid'])) {
    jsonResponse(['success' => false, 'error' => 'Bạn cần đăng nhập để mua hàng.'], 401);
}

kcs_csrf_verify_request('commerce');

$userID = (int)$_SESSION['userid'];
$data = json_decode(file_get_contents('php://input'), true) ?: [];

$productID = (int)($data['ProductID'] ?? 0);
$variantID = isset($data['VariantID']) && $data['VariantID'] !== null ? (int)$data['VariantID'] : 0;
$qty = (int)($data['Quantity'] ?? 0);
$method = $data['PaymentMethod'] ?? 'vietqr';

$receiverName = trim($data['ReceiverName'] ?? '');
$receiverPhone = trim($data['ReceiverPhone'] ?? '');
$receiverAddress = trim($data['ReceiverAddress'] ?? '');

if ($productID <= 0 || $qty <= 0) {
    jsonResponse(['success' => false, 'error' => 'Dữ liệu sản phẩm hoặc số lượng không hợp lệ.'], 400);
}

try {
    $conn->begin_transaction();

    $stmt = $conn->prepare("
        SELECT
            p.Price AS ProductPrice,
            p.Stock AS ProductStock,
            pv.VariantID,
            pv.Price AS VariantPrice,
            pv.Stock AS VariantStock,
            pv.VariantName,
            pv.AttributesJson,
            pv.SKU
        FROM Product p
        LEFT JOIN ProductVariant pv
            ON pv.VariantID = ? AND pv.ProductID = p.ProductID AND pv.Status = 'active'
        WHERE p.ProductID = ?
        FOR UPDATE
    ");
    $stmt->bind_param("ii", $variantID, $productID);
    $stmt->execute();
    $product = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$product) {
        throw new Exception('Sản phẩm không tồn tại.');
    }
    if ($variantID > 0 && empty($product['VariantID'])) {
        throw new Exception('Phân loại sản phẩm không hợp lệ.');
    }

    $stock = $variantID > 0 ? (int)$product['VariantStock'] : (int)$product['ProductStock'];
    if ($stock < $qty) {
        throw new Exception('Số lượng đặt vượt quá tồn kho hiện tại.');
    }

    $unitPrice = $variantID > 0 ? (float)$product['VariantPrice'] : (float)$product['ProductPrice'];
    $totalAmount = $unitPrice * $qty;

    if ($receiverName === '' || $receiverPhone === '' || $receiverAddress === '') {
        $uStmt = $conn->prepare("SELECT FullName, Phone, Address FROM Users WHERE UserID = ? LIMIT 1");
        $uStmt->bind_param("i", $userID);
        $uStmt->execute();
        $userRow = $uStmt->get_result()->fetch_assoc();
        $uStmt->close();

        if ($receiverName === '' && !empty($userRow['FullName'])) {
            $receiverName = $userRow['FullName'];
        }
        if ($receiverPhone === '' && !empty($userRow['Phone'])) {
            $receiverPhone = $userRow['Phone'];
        }
        if ($receiverAddress === '' && !empty($userRow['Address'])) {
            $receiverAddress = $userRow['Address'];
        }
    }

    $stmtOrder = $conn->prepare("
        INSERT INTO Orders (UserID, ReceiverName, ReceiverPhone, ReceiverAddress, SubTotal, TotalAmount, PaymentMethod, Status)
        VALUES (?, ?, ?, ?, ?, ?, ?, 'Pending')
    ");
    $stmtOrder->bind_param("isssdds", $userID, $receiverName, $receiverPhone, $receiverAddress, $totalAmount, $totalAmount, $method);
    $stmtOrder->execute();
    $orderID = $stmtOrder->insert_id;
    $stmtOrder->close();

    $variantParam = $variantID > 0 ? $variantID : null;
    $variantName = $variantID > 0 ? ($product['VariantName'] ?? null) : null;
    $variantAttrs = $variantID > 0 ? ($product['AttributesJson'] ?? null) : null;
    $sku = $variantID > 0 ? ($product['SKU'] ?? null) : null;

    $stmtDetail = $conn->prepare("
        INSERT INTO OrderDetail
            (OrderID, ProductID, VariantID, Quantity, UnitPrice, VariantNameSnapshot, VariantAttributesSnapshot, SkuSnapshot)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?)
    ");
    $stmtDetail->bind_param("iiiidsss", $orderID, $productID, $variantParam, $qty, $unitPrice, $variantName, $variantAttrs, $sku);
    $stmtDetail->execute();
    $stmtDetail->close();

    $note = 'Tạo đơn hàng (mua ngay 1 sản phẩm)';
    $stmtHist = $conn->prepare("
        INSERT INTO OrderStatusHistory (OrderID, OldStatus, NewStatus, Note, ChangedByUserID)
        VALUES (?, NULL, 'Pending', ?, ?)
    ");
    $stmtHist->bind_param("isi", $orderID, $note, $userID);
    $stmtHist->execute();
    $stmtHist->close();

    $conn->commit();

    jsonResponse([
        'success' => true,
        'order_id' => $orderID,
        'total_amount' => $totalAmount
    ]);
} catch (Exception $e) {
    $conn->rollback();
    jsonResponse([
        'success' => false,
        'error' => $e->getMessage()
    ], 400);
}
