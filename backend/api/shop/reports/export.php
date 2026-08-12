<?php
require_once __DIR__ . '/../../../../includes/db.php';
require_once __DIR__ . '/../../../../includes/report_csv_helpers.php';
session_start();

if (empty($_SESSION['userid']) || ($_SESSION['role'] ?? '') !== 'Shop') {
    http_response_code(401);
    echo 'Unauthorized';
    exit;
}

$shopId = (int)$_SESSION['userid'];
$type = strtolower(trim($_GET['type'] ?? 'sales'));
$range = report_date_range(30);

$validTypes = ['sales', 'orders', 'inventory', 'disputes'];
if (!in_array($type, $validTypes, true)) {
    http_response_code(400);
    echo 'Loại báo cáo không hợp lệ.';
    exit;
}

function shop_report_order_exists_clause(): string
{
    return "
        EXISTS (
            SELECT 1
            FROM OrderDetail odx
            JOIN Product px ON px.ProductID = odx.ProductID
            WHERE odx.OrderID = o.OrderID AND px.ShopID = ?
        )
    ";
}

try {
    $filename = 'shop_' . $type . '_' . $range['from'] . '_to_' . $range['to'] . '.csv';
    report_csv_start($filename);
    $out = fopen('php://output', 'w');

    if ($type === 'sales') {
        report_csv_row($out, [
            'Ngày',
            'Số đơn hoàn thành',
            'Tổng tiền khách trả',
            'Voucher shop',
            'Voucher sàn tài trợ',
            'Phí sàn',
            'Thực nhận shop',
        ]);

        $sql = "
            SELECT
                DATE(o.CompletedAt) AS ReportDate,
                COUNT(*) AS CompletedOrders,
                COALESCE(SUM(o.TotalAmount), 0) AS GrossAmount,
                COALESCE(SUM(o.VoucherDiscount), 0) AS VoucherDiscount,
                COALESCE(SUM(o.PlatformVoucherAmount), 0) AS PlatformVoucherAmount,
                COALESCE(SUM(o.PlatformFee), 0) AS PlatformFee,
                COALESCE(SUM(o.NetEarnings), 0) AS NetEarnings
            FROM Orders o
            WHERE o.Status = 'Completed'
              AND o.CompletedAt BETWEEN ? AND ?
              AND " . shop_report_order_exists_clause() . "
            GROUP BY DATE(o.CompletedAt)
            ORDER BY ReportDate ASC
        ";
        $res = report_query($conn, $sql, 'ssi', [$range['from_ts'], $range['to_ts'], $shopId]);
        while ($row = $res->fetch_assoc()) {
            report_csv_row($out, [
                $row['ReportDate'],
                (int)$row['CompletedOrders'],
                report_money_value($row['GrossAmount']),
                report_money_value($row['VoucherDiscount']),
                report_money_value($row['PlatformVoucherAmount']),
                report_money_value($row['PlatformFee']),
                report_money_value($row['NetEarnings']),
            ]);
        }
        exit;
    }

    if ($type === 'orders') {
        $status = trim($_GET['status'] ?? 'all');
        $allowedStatuses = ['all', 'Pending', 'Processing', 'Shipped', 'Delivered', 'Completed', 'Dispute', 'AdminReview', 'Refunded', 'Cancelled'];
        if (!in_array($status, $allowedStatuses, true)) {
            $status = 'all';
        }

        report_csv_row($out, [
            'Mã đơn',
            'Ngày tạo',
            'Ngày hoàn thành',
            'Khách hàng',
            'SĐT nhận hàng',
            'Trạng thái',
            'Thanh toán',
            'Phương thức',
            'Tạm tính sản phẩm shop',
            'SubTotal đơn',
            'Giảm giá voucher',
            'Voucher sàn tài trợ',
            'Tổng tiền khách trả',
            'Phí sàn',
            'Thực nhận shop',
            'Đơn vị vận chuyển',
            'Mã vận đơn',
            'Sản phẩm của shop',
        ]);

        $where = "p.ShopID = ? AND COALESCE(o.CompletedAt, o.OrderDate) BETWEEN ? AND ?";
        $types = 'iss';
        $params = [$shopId, $range['from_ts'], $range['to_ts']];
        if ($status !== 'all') {
            $where .= " AND o.Status = ?";
            $types .= 's';
            $params[] = $status;
        }

        $sql = "
            SELECT
                o.OrderID,
                o.OrderDate,
                o.CompletedAt,
                u.FullName AS CustomerName,
                o.ReceiverPhone,
                o.Status,
                o.PaymentStatus,
                o.PaymentMethod,
                COALESCE(SUM(od.Quantity * od.UnitPrice), 0) AS ShopItemSubtotal,
                o.SubTotal,
                o.VoucherDiscount,
                o.PlatformVoucherAmount,
                o.TotalAmount,
                o.PlatformFee,
                o.NetEarnings,
                o.ShippingCarrier,
                o.ShippingCode,
                GROUP_CONCAT(
                    CONCAT(
                        p.Name,
                        IF(od.VariantNameSnapshot IS NULL OR od.VariantNameSnapshot = '', '', CONCAT(' - ', od.VariantNameSnapshot)),
                        ' x', od.Quantity,
                        ' @', FORMAT(od.UnitPrice, 0)
                    )
                    ORDER BY od.OrderDetailID SEPARATOR ' | '
                ) AS ProductSummary
            FROM Orders o
            JOIN Users u ON u.UserID = o.UserID
            JOIN OrderDetail od ON od.OrderID = o.OrderID
            JOIN Product p ON p.ProductID = od.ProductID
            WHERE $where
            GROUP BY o.OrderID
            ORDER BY COALESCE(o.CompletedAt, o.OrderDate) DESC, o.OrderID DESC
        ";
        $res = report_query($conn, $sql, $types, $params);
        while ($row = $res->fetch_assoc()) {
            report_csv_row($out, [
                $row['OrderID'],
                $row['OrderDate'],
                $row['CompletedAt'],
                $row['CustomerName'],
                $row['ReceiverPhone'],
                $row['Status'],
                $row['PaymentStatus'],
                $row['PaymentMethod'],
                report_money_value($row['ShopItemSubtotal']),
                report_money_value($row['SubTotal']),
                report_money_value($row['VoucherDiscount']),
                report_money_value($row['PlatformVoucherAmount']),
                report_money_value($row['TotalAmount']),
                report_money_value($row['PlatformFee']),
                report_money_value($row['NetEarnings']),
                $row['ShippingCarrier'],
                $row['ShippingCode'],
                $row['ProductSummary'],
            ]);
        }
        exit;
    }

    if ($type === 'inventory') {
        report_csv_row($out, [
            'Mã sản phẩm',
            'Tên sản phẩm',
            'Danh mục',
            'Giá sản phẩm',
            'Tồn kho sản phẩm',
            'Đã bán',
            'Điểm đánh giá',
            'Số đánh giá',
            'Mã phân loại',
            'SKU',
            'Tên phân loại',
            'Giá phân loại',
            'Tồn kho phân loại',
            'Trạng thái phân loại',
        ]);

        $sql = "
            SELECT
                p.ProductID,
                p.Name,
                c.CategoryName,
                p.Price,
                p.Stock,
                p.SoldCount,
                p.RatingAverage,
                p.RatingCount,
                pv.VariantID,
                pv.SKU,
                pv.VariantName,
                pv.Price AS VariantPrice,
                pv.Stock AS VariantStock,
                pv.Status AS VariantStatus
            FROM Product p
            LEFT JOIN Category c ON c.CategoryID = p.CategoryID
            LEFT JOIN ProductVariant pv ON pv.ProductID = p.ProductID
            WHERE p.ShopID = ?
            ORDER BY p.Stock ASC, p.ProductID DESC, pv.VariantID ASC
        ";
        $res = report_query($conn, $sql, 'i', [$shopId]);
        while ($row = $res->fetch_assoc()) {
            report_csv_row($out, [
                $row['ProductID'],
                $row['Name'],
                $row['CategoryName'],
                report_money_value($row['Price']),
                (int)$row['Stock'],
                (int)$row['SoldCount'],
                $row['RatingAverage'],
                (int)$row['RatingCount'],
                $row['VariantID'],
                $row['SKU'],
                $row['VariantName'],
                $row['VariantPrice'] !== null ? report_money_value($row['VariantPrice']) : '',
                $row['VariantStock'] !== null ? (int)$row['VariantStock'] : '',
                $row['VariantStatus'],
            ]);
        }
        exit;
    }

    report_csv_row($out, [
        'Mã đơn',
        'Ngày tạo',
        'Ngày hoàn tất/xử lý',
        'Khách hàng',
        'Trạng thái',
        'Tổng tiền',
        'Phí sàn',
        'Thực nhận',
        'Lý do khách khiếu nại',
        'Bằng chứng',
        'Phán quyết cuối',
    ]);

    $sql = "
        SELECT
            o.OrderID,
            o.OrderDate,
            o.CompletedAt,
            u.FullName AS CustomerName,
            o.Status,
            o.TotalAmount,
            o.PlatformFee,
            o.NetEarnings,
            o.DisputeReason,
            CASE WHEN o.DisputeEvidence IS NULL OR o.DisputeEvidence = '' THEN 'Không' ELSE 'Có' END AS HasEvidence,
            (
                SELECT Note
                FROM OrderStatusHistory
                WHERE OrderID = o.OrderID
                  AND (NewStatus = 'Completed' OR NewStatus = 'Refunded')
                  AND Note LIKE 'Admin%'
                ORDER BY ChangedAt DESC
                LIMIT 1
            ) AS AdminVerdict
        FROM Orders o
        JOIN Users u ON u.UserID = o.UserID
        WHERE o.DisputeReason IS NOT NULL
          AND COALESCE(o.CompletedAt, o.OrderDate) BETWEEN ? AND ?
          AND " . shop_report_order_exists_clause() . "
        ORDER BY COALESCE(o.CompletedAt, o.OrderDate) DESC, o.OrderID DESC
    ";
    $res = report_query($conn, $sql, 'ssi', [$range['from_ts'], $range['to_ts'], $shopId]);
    while ($row = $res->fetch_assoc()) {
        report_csv_row($out, [
            $row['OrderID'],
            $row['OrderDate'],
            $row['CompletedAt'],
            $row['CustomerName'],
            $row['Status'],
            report_money_value($row['TotalAmount']),
            report_money_value($row['PlatformFee']),
            report_money_value($row['NetEarnings']),
            $row['DisputeReason'],
            $row['HasEvidence'],
            $row['AdminVerdict'],
        ]);
    }
    exit;
} catch (Throwable $e) {
    report_csv_error($e);
}
