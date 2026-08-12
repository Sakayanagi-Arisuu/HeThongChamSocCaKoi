<?php
// D:\Xampp\htdocs\HeThongChamSocCaKoi\backend\api\shop\create_order_from_cart.php
require_once '../../../includes/db.php';
session_start();
require_once '../../../includes/security/csrf.php';
header('Content-Type: application/json');

// ✅ Kiểm tra đăng nhập
if (!isset($_SESSION['userid'])) {
    echo json_encode(['success' => false, 'error' => 'Chưa đăng nhập!']);
    exit;
}

kcs_csrf_verify_request('commerce');

$userID = (int)$_SESSION['userid'];

// ✅ Lấy phương thức thanh toán từ request
$data = json_decode(file_get_contents('php://input'), true) ?? [];
$paymentMethod = $data['PaymentMethod'] ?? 'vietqr';
$selectedCartIDs = [];

if (isset($data['cart_ids']) && is_array($data['cart_ids'])) {
    $selectedCartIDs = array_map('intval', $data['cart_ids']);
    $selectedCartIDs = array_values(array_unique(array_filter($selectedCartIDs, fn($id) => $id > 0)));
}

try {
    $conn->begin_transaction();

    // 🧾 Lấy thông tin nhận hàng mặc định từ Users
    $receiverName      = '';
    $receiverPhone     = '';
    $receiverAddress   = '';

    $uStmt = $conn->prepare("SELECT FullName, Phone, Address FROM Users WHERE UserID = ?");
    $uStmt->bind_param("i", $userID);
    $uStmt->execute();
    $userRow = $uStmt->get_result()->fetch_assoc();
    $uStmt->close();

    if (!empty($userRow)) {
        $receiverName      = $userRow['FullName'] ?? '';
        $receiverPhone     = $userRow['Phone'] ?? '';
        $receiverAddress   = $userRow['Address'] ?? '';
    }

    // 🛒 Lấy danh sách sản phẩm trong giỏ hàng + lock tồn kho
    $cartFilterSql = '';
    if (!empty($selectedCartIDs)) {
        $idsSql = implode(',', $selectedCartIDs);
        $cartFilterSql = " AND c.CartID IN ($idsSql)";
    }

    $cartQuery = $conn->prepare("
        SELECT
            c.CartID,
            c.ProductID,
            c.VariantID,
            c.Quantity,
            COALESCE(pv.Price, p.Price) AS Price,
            COALESCE(pv.Stock, p.Stock) AS Stock,
            COALESCE(p.ShopID, 0) AS ShopID,
            p.Name,
            pv.VariantName,
            pv.AttributesJson,
            pv.SKU
        FROM Cart c
        JOIN Product p ON c.ProductID = p.ProductID
        LEFT JOIN ProductVariant pv ON pv.VariantID = c.VariantID AND pv.ProductID = c.ProductID AND pv.Status = 'active'
        WHERE c.UserID = ? {$cartFilterSql}
        FOR UPDATE
    ");
    $cartQuery->bind_param("i", $userID);
    $cartQuery->execute();
    $cartResult = $cartQuery->get_result();

    if ($cartResult->num_rows === 0) {
        throw new Exception(empty($selectedCartIDs) ? "Giỏ hàng trống!" : "Không tìm thấy sản phẩm đã chọn trong giỏ hàng!");
    }

    $totalAmount = 0;
    $cartItems   = [];
    $shopIds     = [];

    while ($row = $cartResult->fetch_assoc()) {
        $productID = (int)$row['ProductID'];
        $variantID = isset($row['VariantID']) ? (int)$row['VariantID'] : 0;
        $qty       = (int)$row['Quantity'];
        $stock     = (int)$row['Stock'];
        $shopIds[(int)($row['ShopID'] ?? 0)] = true;

        if ($variantID > 0 && empty($row['VariantName'])) {
            throw new Exception("Phân loại của sản phẩm \"{$row['Name']}\" không còn khả dụng.");
        }

        if ($qty <= 0) {
            throw new Exception("Số lượng không hợp lệ cho sản phẩm ID {$productID}.");
        }

        if ($qty > $stock) {
            throw new Exception("Sản phẩm \"{$row['Name']}\" vượt quá số lượng tồn kho!");
        }

        $cartItems[] = $row;
        $totalAmount += ((float)$row['Price']) * $qty;
    }

    $cartQuery->close();

    if (!empty($selectedCartIDs) && count($cartItems) !== count($selectedCartIDs)) {
        throw new Exception("Một số sản phẩm đã chọn không còn tồn tại trong giỏ hàng.");
    }

    // 🧾 Tạo đơn hàng
    if (count($shopIds) > 1) {
        throw new Exception("Vui lòng thanh toán riêng từng shop để đơn hàng được xử lý và đối soát chính xác.");
    }

    $stmt = $conn->prepare("
        INSERT INTO Orders (UserID, ReceiverName, ReceiverPhone, ReceiverAddress, SubTotal, TotalAmount, PaymentMethod, Status)
        VALUES (?, ?, ?, ?, ?, ?, ?, 'Pending')
    ");
    $stmt->bind_param(
        "isssdds",
        $userID,
        $receiverName,
        $receiverPhone,
        $receiverAddress,
        $totalAmount,
        $totalAmount,
        $paymentMethod
    );
    $stmt->execute();
    $orderID = $stmt->insert_id;
    $stmt->close();

    // 📦 Thêm chi tiết đơn hàng
    $detailStmt = $conn->prepare("
        INSERT INTO OrderDetail
            (OrderID, ProductID, VariantID, Quantity, UnitPrice, VariantNameSnapshot, VariantAttributesSnapshot, SkuSnapshot)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?)
    ");

    foreach ($cartItems as $item) {
        $pid   = (int)$item['ProductID'];
        $variantID = !empty($item['VariantID']) ? (int)$item['VariantID'] : null;
        $qty   = (int)$item['Quantity'];
        $price = (float)$item['Price'];
        $variantName = $item['VariantName'] ?? null;
        $variantAttrs = $item['AttributesJson'] ?? null;
        $sku = $item['SKU'] ?? null;

        $detailStmt->bind_param("iiiidsss", $orderID, $pid, $variantID, $qty, $price, $variantName, $variantAttrs, $sku);
        $detailStmt->execute();

        // Tồn kho sẽ trừ sau khi thanh toán thành công (PayOS / VNPay / KoiPay...)
    }

    $detailStmt->close();

    // 🕒 Lưu lịch sử trạng thái đơn
    $note = 'Tạo đơn hàng từ giỏ hàng';
    $stmtHist = $conn->prepare("
        INSERT INTO OrderStatusHistory (OrderID, OldStatus, NewStatus, Note, ChangedByUserID)
        VALUES (?, NULL, 'Pending', ?, ?)
    ");
    $stmtHist->bind_param("isi", $orderID, $note, $userID);
    $stmtHist->execute();
    $stmtHist->close();

    // [ĐÃ XÓA] Logic xóa giỏ hàng ở đây đã được loại bỏ

    $conn->commit();

    echo json_encode([
        'success'      => true,
        'order_id'     => $orderID,
        'total_amount' => $totalAmount,
        'cart_ids'     => array_map('intval', array_column($cartItems, 'CartID'))
    ]);
} catch (Exception $e) {
    $conn->rollback();
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'error'   => $e->getMessage()
    ]);
}
