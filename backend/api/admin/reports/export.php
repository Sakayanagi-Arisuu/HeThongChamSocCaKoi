<?php
require_once __DIR__ . '/../../../../includes/db.php';
require_once __DIR__ . '/../../../../includes/report_csv_helpers.php';
session_start();

if (empty($_SESSION['userid']) || ($_SESSION['role'] ?? '') !== 'Admin') {
    http_response_code(401);
    echo 'Unauthorized';
    exit;
}

$type = strtolower(trim($_GET['type'] ?? 'platform'));
$range = report_date_range(30);
$shopFilter = trim($_GET['shop_id'] ?? 'all');
$shopId = ($shopFilter !== 'all') ? max(0, (int)$shopFilter) : 0;

$validTypes = ['platform', 'shops', 'orders', 'disputes', 'withdrawals'];
if (!in_array($type, $validTypes, true)) {
    http_response_code(400);
    echo 'Loại báo cáo không hợp lệ.';
    exit;
}

function admin_order_shop_filter(int $shopId): string
{
    if ($shopId <= 0) {
        return '';
    }

    return "
        AND EXISTS (
            SELECT 1
            FROM OrderDetail odf
            JOIN Product pf ON pf.ProductID = odf.ProductID
            WHERE odf.OrderID = o.OrderID AND pf.ShopID = ?
        )
    ";
}

function admin_build_dates(string $from, string $to): array
{
    $rows = [];
    $cursor = new DateTime($from);
    $end = new DateTime($to);
    while ($cursor <= $end) {
        $key = $cursor->format('Y-m-d');
        $rows[$key] = [
            'date' => $key,
            'fee_count' => 0,
            'platform_revenue' => 0,
            'completed_orders' => 0,
            'gmv' => 0,
            'refunded_orders' => 0,
            'dispute_orders' => 0,
        ];
        $cursor->modify('+1 day');
    }
    return $rows;
}

try {
    $filename = 'admin_' . $type . '_' . $range['from'] . '_to_' . $range['to'] . '.csv';
    report_csv_start($filename);
    $out = fopen('php://output', 'w');

    if ($type === 'platform') {
        report_csv_row($out, [
            'Ngày',
            'Số giao dịch phí',
            'Doanh thu sàn/phí',
            'Số đơn hoàn thành',
            'GMV',
            'Đơn hoàn tiền',
            'Đơn đang tranh chấp',
        ]);

        $rows = admin_build_dates($range['from'], $range['to']);

        $feeSql = "
            SELECT DATE(CreatedAt) AS ReportDate, COUNT(*) AS FeeCount, COALESCE(SUM(Amount), 0) AS PlatformRevenue
            FROM ShopTransactions
            WHERE Type = 'fee' AND CreatedAt BETWEEN ? AND ?
        ";
        $feeTypes = 'ss';
        $feeParams = [$range['from_ts'], $range['to_ts']];
        if ($shopId > 0) {
            $feeSql .= " AND UserID = ?";
            $feeTypes .= 'i';
            $feeParams[] = $shopId;
        }
        $feeSql .= " GROUP BY DATE(CreatedAt)";

        $feeRes = report_query($conn, $feeSql, $feeTypes, $feeParams);
        while ($row = $feeRes->fetch_assoc()) {
            $d = $row['ReportDate'];
            if (isset($rows[$d])) {
                $rows[$d]['fee_count'] = (int)$row['FeeCount'];
                $rows[$d]['platform_revenue'] = (float)$row['PlatformRevenue'];
            }
        }

        $orderSql = "
            SELECT
                DATE(COALESCE(o.CompletedAt, o.OrderDate)) AS ReportDate,
                SUM(CASE WHEN o.Status = 'Completed' THEN 1 ELSE 0 END) AS CompletedOrders,
                COALESCE(SUM(CASE WHEN o.Status = 'Completed' THEN o.TotalAmount ELSE 0 END), 0) AS GMV,
                SUM(CASE WHEN o.Status = 'Refunded' THEN 1 ELSE 0 END) AS RefundedOrders,
                SUM(CASE WHEN o.Status IN ('Dispute', 'AdminReview') THEN 1 ELSE 0 END) AS DisputeOrders
            FROM Orders o
            WHERE COALESCE(o.CompletedAt, o.OrderDate) BETWEEN ? AND ?
            " . admin_order_shop_filter($shopId) . "
            GROUP BY DATE(COALESCE(o.CompletedAt, o.OrderDate))
        ";
        $orderTypes = 'ss' . ($shopId > 0 ? 'i' : '');
        $orderParams = [$range['from_ts'], $range['to_ts']];
        if ($shopId > 0) {
            $orderParams[] = $shopId;
        }
        $orderRes = report_query($conn, $orderSql, $orderTypes, $orderParams);
        while ($row = $orderRes->fetch_assoc()) {
            $d = $row['ReportDate'];
            if (isset($rows[$d])) {
                $rows[$d]['completed_orders'] = (int)$row['CompletedOrders'];
                $rows[$d]['gmv'] = (float)$row['GMV'];
                $rows[$d]['refunded_orders'] = (int)$row['RefundedOrders'];
                $rows[$d]['dispute_orders'] = (int)$row['DisputeOrders'];
            }
        }

        foreach ($rows as $row) {
            report_csv_row($out, [
                $row['date'],
                $row['fee_count'],
                report_money_value($row['platform_revenue']),
                $row['completed_orders'],
                report_money_value($row['gmv']),
                $row['refunded_orders'],
                $row['dispute_orders'],
            ]);
        }
        exit;
    }

    if ($type === 'shops') {
        report_csv_row($out, [
            'Mã shop',
            'Tên shop',
            'Email',
            'SĐT',
            'Số dư ví',
            'Số sản phẩm',
            'Đơn hoàn thành',
            'GMV',
            'Phí sàn từ đơn',
            'Thực nhận từ đơn',
            'Giao dịch income',
            'Giao dịch fee/phạt',
            'Khiếu nại đang mở',
        ]);

        $whereShop = $shopId > 0 ? ' AND u.UserID = ?' : '';

        $sql = "
            SELECT
                u.UserID,
                u.FullName,
                u.Email,
                u.Phone,
                u.AccountBalance,
                (SELECT COUNT(*) FROM Product p WHERE p.ShopID = u.UserID) AS ProductCount,
                (
                    SELECT COUNT(DISTINCT o.OrderID)
                    FROM Orders o
                    WHERE o.Status = 'Completed'
                      AND o.CompletedAt BETWEEN ? AND ?
                      AND EXISTS (
                        SELECT 1 FROM OrderDetail od JOIN Product p ON p.ProductID = od.ProductID
                        WHERE od.OrderID = o.OrderID AND p.ShopID = u.UserID
                      )
                ) AS CompletedOrders,
                (
                    SELECT COALESCE(SUM(o.TotalAmount), 0)
                    FROM Orders o
                    WHERE o.Status = 'Completed'
                      AND o.CompletedAt BETWEEN ? AND ?
                      AND EXISTS (
                        SELECT 1 FROM OrderDetail od JOIN Product p ON p.ProductID = od.ProductID
                        WHERE od.OrderID = o.OrderID AND p.ShopID = u.UserID
                      )
                ) AS GMV,
                (
                    SELECT COALESCE(SUM(o.PlatformFee), 0)
                    FROM Orders o
                    WHERE o.Status = 'Completed'
                      AND o.CompletedAt BETWEEN ? AND ?
                      AND EXISTS (
                        SELECT 1 FROM OrderDetail od JOIN Product p ON p.ProductID = od.ProductID
                        WHERE od.OrderID = o.OrderID AND p.ShopID = u.UserID
                      )
                ) AS PlatformFee,
                (
                    SELECT COALESCE(SUM(o.NetEarnings), 0)
                    FROM Orders o
                    WHERE o.Status = 'Completed'
                      AND o.CompletedAt BETWEEN ? AND ?
                      AND EXISTS (
                        SELECT 1 FROM OrderDetail od JOIN Product p ON p.ProductID = od.ProductID
                        WHERE od.OrderID = o.OrderID AND p.ShopID = u.UserID
                      )
                ) AS NetEarnings,
                (
                    SELECT COALESCE(SUM(st.Amount), 0)
                    FROM ShopTransactions st
                    WHERE st.UserID = u.UserID AND st.Type = 'income' AND st.CreatedAt BETWEEN ? AND ?
                ) AS TransactionIncome,
                (
                    SELECT COALESCE(SUM(st.Amount), 0)
                    FROM ShopTransactions st
                    WHERE st.UserID = u.UserID AND st.Type = 'fee' AND st.CreatedAt BETWEEN ? AND ?
                ) AS TransactionFee,
                (
                    SELECT COUNT(DISTINCT o.OrderID)
                    FROM Orders o
                    WHERE o.Status IN ('Dispute', 'AdminReview')
                      AND EXISTS (
                        SELECT 1 FROM OrderDetail od JOIN Product p ON p.ProductID = od.ProductID
                        WHERE od.OrderID = o.OrderID AND p.ShopID = u.UserID
                      )
                ) AS OpenDisputes
            FROM Users u
            WHERE u.Role = 'Shop' $whereShop
            ORDER BY GMV DESC, u.UserID DESC
        ";

        $types = str_repeat('ss', 6) . ($shopId > 0 ? 'i' : '');
        $params = [
            $range['from_ts'], $range['to_ts'],
            $range['from_ts'], $range['to_ts'],
            $range['from_ts'], $range['to_ts'],
            $range['from_ts'], $range['to_ts'],
            $range['from_ts'], $range['to_ts'],
            $range['from_ts'], $range['to_ts'],
        ];
        if ($shopId > 0) {
            $params[] = $shopId;
        }

        $res = report_query($conn, $sql, $types, $params);
        while ($row = $res->fetch_assoc()) {
            report_csv_row($out, [
                $row['UserID'],
                $row['FullName'],
                $row['Email'],
                $row['Phone'],
                report_money_value($row['AccountBalance']),
                (int)$row['ProductCount'],
                (int)$row['CompletedOrders'],
                report_money_value($row['GMV']),
                report_money_value($row['PlatformFee']),
                report_money_value($row['NetEarnings']),
                report_money_value($row['TransactionIncome']),
                report_money_value($row['TransactionFee']),
                (int)$row['OpenDisputes'],
            ]);
        }
        exit;
    }

    if ($type === 'orders') {
        report_csv_row($out, [
            'Mã đơn',
            'Ngày tạo',
            'Ngày hoàn thành',
            'Khách hàng',
            'Shop liên quan',
            'Trạng thái',
            'Thanh toán',
            'Phương thức',
            'SubTotal',
            'Giảm giá voucher',
            'Voucher sàn tài trợ',
            'Tổng tiền khách trả',
            'Phí sàn',
            'Thực nhận',
            'Sản phẩm',
        ]);

        $types = 'ss' . ($shopId > 0 ? 'i' : '');
        $params = [$range['from_ts'], $range['to_ts']];
        if ($shopId > 0) {
            $params[] = $shopId;
        }

        $sql = "
            SELECT
                o.OrderID,
                o.OrderDate,
                o.CompletedAt,
                u.FullName AS CustomerName,
                o.Status,
                o.PaymentStatus,
                o.PaymentMethod,
                o.SubTotal,
                o.VoucherDiscount,
                o.PlatformVoucherAmount,
                o.TotalAmount,
                o.PlatformFee,
                o.NetEarnings,
                GROUP_CONCAT(DISTINCT shop.FullName ORDER BY shop.FullName SEPARATOR ' | ') AS ShopNames,
                GROUP_CONCAT(CONCAT(p.Name, ' x', od.Quantity, ' @', FORMAT(od.UnitPrice, 0)) ORDER BY od.OrderDetailID SEPARATOR ' | ') AS ProductSummary
            FROM Orders o
            JOIN Users u ON u.UserID = o.UserID
            JOIN OrderDetail od ON od.OrderID = o.OrderID
            JOIN Product p ON p.ProductID = od.ProductID
            LEFT JOIN Users shop ON shop.UserID = p.ShopID
            WHERE COALESCE(o.CompletedAt, o.OrderDate) BETWEEN ? AND ?
            " . admin_order_shop_filter($shopId) . "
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
                $row['ShopNames'],
                $row['Status'],
                $row['PaymentStatus'],
                $row['PaymentMethod'],
                report_money_value($row['SubTotal']),
                report_money_value($row['VoucherDiscount']),
                report_money_value($row['PlatformVoucherAmount']),
                report_money_value($row['TotalAmount']),
                report_money_value($row['PlatformFee']),
                report_money_value($row['NetEarnings']),
                $row['ProductSummary'],
            ]);
        }
        exit;
    }

    if ($type === 'disputes') {
        report_csv_row($out, [
            'Mã đơn',
            'Ngày tạo',
            'Ngày xử lý',
            'Khách hàng',
            'Shop',
            'Trạng thái',
            'Tổng tiền',
            'Phí sàn/phạt',
            'Thực nhận',
            'Lý do khách khiếu nại',
            'Có bằng chứng',
            'Lý do shop',
            'Phán quyết admin',
        ]);

        $types = 'ss' . ($shopId > 0 ? 'i' : '');
        $params = [$range['from_ts'], $range['to_ts']];
        if ($shopId > 0) {
            $params[] = $shopId;
        }

        $sql = "
            SELECT
                o.OrderID,
                o.OrderDate,
                o.CompletedAt,
                u.FullName AS CustomerName,
                GROUP_CONCAT(DISTINCT shop.FullName ORDER BY shop.FullName SEPARATOR ' | ') AS ShopNames,
                o.Status,
                o.TotalAmount,
                o.PlatformFee,
                o.NetEarnings,
                o.DisputeReason,
                CASE WHEN o.DisputeEvidence IS NULL OR o.DisputeEvidence = '' THEN 'Không' ELSE 'Có' END AS HasEvidence,
                (
                    SELECT Note FROM OrderStatusHistory
                    WHERE OrderID = o.OrderID AND NewStatus = 'AdminReview'
                    ORDER BY ChangedAt DESC LIMIT 1
                ) AS ShopReason,
                (
                    SELECT Note FROM OrderStatusHistory
                    WHERE OrderID = o.OrderID
                      AND (NewStatus = 'Completed' OR NewStatus = 'Refunded')
                      AND Note LIKE 'Admin%'
                    ORDER BY ChangedAt DESC LIMIT 1
                ) AS AdminVerdict
            FROM Orders o
            JOIN Users u ON u.UserID = o.UserID
            JOIN OrderDetail od ON od.OrderID = o.OrderID
            JOIN Product p ON p.ProductID = od.ProductID
            LEFT JOIN Users shop ON shop.UserID = p.ShopID
            WHERE o.DisputeReason IS NOT NULL
              AND COALESCE(o.CompletedAt, o.OrderDate) BETWEEN ? AND ?
              " . admin_order_shop_filter($shopId) . "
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
                $row['ShopNames'],
                $row['Status'],
                report_money_value($row['TotalAmount']),
                report_money_value($row['PlatformFee']),
                report_money_value($row['NetEarnings']),
                $row['DisputeReason'],
                $row['HasEvidence'],
                $row['ShopReason'],
                $row['AdminVerdict'],
            ]);
        }
        exit;
    }

    report_csv_row($out, [
        'Mã yêu cầu',
        'Shop',
        'Số tiền',
        'Ngân hàng',
        'Chủ tài khoản',
        'Số tài khoản',
        'Trạng thái',
        'Ngày yêu cầu',
        'Ngày xử lý',
        'Admin xử lý',
        'Ghi chú admin',
    ]);

    $where = "wr.RequestedAt BETWEEN ? AND ?";
    $types = 'ss';
    $params = [$range['from_ts'], $range['to_ts']];
    if ($shopId > 0) {
        $where .= " AND wr.UserID = ?";
        $types .= 'i';
        $params[] = $shopId;
    }
    $sql = "
        SELECT
            wr.RequestID,
            u.FullName AS ShopName,
            wr.Amount,
            wr.BankName,
            wr.AccountName,
            wr.AccountNumber,
            wr.Status,
            wr.RequestedAt,
            wr.ProcessedAt,
            admin.FullName AS AdminName,
            wr.AdminNote
        FROM WithdrawalRequests wr
        JOIN Users u ON u.UserID = wr.UserID
        LEFT JOIN Users admin ON admin.UserID = wr.ProcessedByAdminID
        WHERE $where
        ORDER BY wr.RequestedAt DESC, wr.RequestID DESC
    ";
    $res = report_query($conn, $sql, $types, $params);
    while ($row = $res->fetch_assoc()) {
        report_csv_row($out, [
            $row['RequestID'],
            $row['ShopName'],
            report_money_value($row['Amount']),
            $row['BankName'],
            $row['AccountName'],
            $row['AccountNumber'],
            $row['Status'],
            $row['RequestedAt'],
            $row['ProcessedAt'],
            $row['AdminName'],
            $row['AdminNote'],
        ]);
    }
    exit;
} catch (Throwable $e) {
    report_csv_error($e);
}
