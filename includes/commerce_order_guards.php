<?php

if (!function_exists('kcs_order_shop_scope')) {
    function kcs_order_shop_scope(mysqli $conn, int $orderId): array
    {
        $stmt = $conn->prepare("
            SELECT
                COUNT(*) AS item_count,
                COUNT(DISTINCT COALESCE(p.ShopID, 0)) AS shop_count,
                MIN(COALESCE(p.ShopID, 0)) AS shop_id
            FROM OrderDetail od
            JOIN Product p ON p.ProductID = od.ProductID
            WHERE od.OrderID = ?
        ");
        $stmt->bind_param('i', $orderId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc() ?: [];
        $stmt->close();

        return [
            'item_count' => (int)($row['item_count'] ?? 0),
            'shop_count' => (int)($row['shop_count'] ?? 0),
            'shop_id' => (int)($row['shop_id'] ?? 0),
        ];
    }
}

if (!function_exists('kcs_order_require_single_shop')) {
    function kcs_order_require_single_shop(mysqli $conn, int $orderId): int
    {
        $scope = kcs_order_shop_scope($conn, $orderId);
        if ($scope['item_count'] <= 0) {
            throw new RuntimeException('Don hang khong co san pham.');
        }
        if ($scope['shop_count'] !== 1) {
            throw new RuntimeException('Don hang co san pham tu nhieu shop. Vui long tach don hoac de Admin xu ly.');
        }
        return $scope['shop_id'];
    }
}

if (!function_exists('kcs_order_assert_shop_owns_entire_order')) {
    function kcs_order_assert_shop_owns_entire_order(mysqli $conn, int $orderId, int $shopId): void
    {
        $ownerShopId = kcs_order_require_single_shop($conn, $orderId);
        if ($ownerShopId !== $shopId) {
            throw new RuntimeException('Ban khong co quyen xu ly don hang nay.');
        }
    }
}
