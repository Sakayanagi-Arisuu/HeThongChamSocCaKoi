<?php
session_start();
require_once '../../includes/db.php';
require_once '../../includes/check_login.php';

if (($_SESSION['role'] ?? '') !== 'Shop') {
    if (isset($_GET['ajax'])) {
        http_response_code(403);
        echo json_encode(['error' => 'Unauthorized']);
        exit;
    }
    header("Location: /HeThongChamSocCaKoi/index.php");
    exit;
}

$shopId = (int)$_SESSION['userid'];
$shopName = $_SESSION['username'] ?? 'Shop';

function shop_money(float $amount): string
{
    return number_format($amount, 0, ',', '.') . ' đ';
}

function shop_date_or_default(?string $value, string $fallback): string
{
    if (!$value) return $fallback;
    $dt = DateTime::createFromFormat('Y-m-d', $value);
    return $dt ? $dt->format('Y-m-d') : $fallback;
}

function seller_order_status_label(string $status): string
{
    $labels = [
        'Pending' => 'Chờ xác nhận',
        'Processing' => 'Chuẩn bị hàng',
        'Shipped' => 'Đang vận chuyển',
        'Delivered' => 'Nhà xe báo đã giao',
        'Completed' => 'Hoàn thành',
        'Dispute' => 'Đang khiếu nại',
        'AdminReview' => 'Chờ Admin xử lý',
        'Refunded' => 'Đã hoàn tiền',
        'Cancelled' => 'Đã hủy',
    ];
    return $labels[$status] ?? $status;
}

function seller_payment_status_label(string $status): string
{
    $labels = [
        'PAID' => 'Đã thanh toán',
        'PENDING' => 'Chưa thanh toán',
        'FAILED' => 'Thanh toán lỗi',
        'CANCELLED' => 'Đã hủy',
    ];
    return $labels[$status] ?? $status;
}

$defaultStart = date('Y-m-d', strtotime('-13 days'));
$defaultEnd = date('Y-m-d');
$filterStart = shop_date_or_default($_GET['start_date'] ?? null, $defaultStart);
$filterEnd = shop_date_or_default($_GET['end_date'] ?? null, $defaultEnd);
if ($filterStart > $filterEnd) {
    [$filterStart, $filterEnd] = [$filterEnd, $filterStart];
}

$chartSql = "
    SELECT DATE(o.CompletedAt) AS report_date, COALESCE(SUM(o.NetEarnings), 0) AS revenue
    FROM Orders o
    WHERE o.Status = 'Completed'
      AND DATE(o.CompletedAt) BETWEEN ? AND ?
      AND EXISTS (
          SELECT 1
          FROM OrderDetail od
          JOIN Product p ON p.ProductID = od.ProductID
          WHERE od.OrderID = o.OrderID
            AND p.ShopID = ?
      )
    GROUP BY DATE(o.CompletedAt)
    ORDER BY report_date ASC
";
$stmtChart = $conn->prepare($chartSql);
$stmtChart->bind_param('ssi', $filterStart, $filterEnd, $shopId);
$stmtChart->execute();
$resultChart = $stmtChart->get_result();
$dbData = [];
while ($row = $resultChart->fetch_assoc()) {
    $dbData[$row['report_date']] = (float)$row['revenue'];
}
$stmtChart->close();

$chartLabels = [];
$chartData = [];
$period = new DatePeriod(
    new DateTime($filterStart),
    DateInterval::createFromDateString('1 day'),
    (new DateTime($filterEnd))->modify('+1 day')
);
foreach ($period as $dt) {
    $key = $dt->format('Y-m-d');
    $chartLabels[] = $dt->format('d/m');
    $chartData[] = $dbData[$key] ?? 0;
}
$totalPeriodRevenue = array_sum($chartData);

if (isset($_GET['ajax']) && (string)$_GET['ajax'] === '1') {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'labels' => $chartLabels,
        'data' => $chartData,
        'totalRevenue' => $totalPeriodRevenue,
        'formattedTotal' => shop_money((float)$totalPeriodRevenue),
        'startDate' => $filterStart,
        'endDate' => $filterEnd,
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

$walletStmt = $conn->prepare("SELECT FullName, AccountBalance, DepositBalance FROM Users WHERE UserID = ? LIMIT 1");
$walletStmt->bind_param('i', $shopId);
$walletStmt->execute();
$wallet = $walletStmt->get_result()->fetch_assoc() ?: [];
$walletStmt->close();
$displayName = $wallet['FullName'] ?: $shopName;
$availableBalance = (float)($wallet['AccountBalance'] ?? 0);
$depositBalance = (float)($wallet['DepositBalance'] ?? 0);
$depositTarget = 2000000.0;
$depositDeficit = max(0, $depositTarget - $depositBalance);
$depositPercent = $depositTarget > 0 ? max(0, min(100, ($depositBalance / $depositTarget) * 100)) : 100;

$productStmt = $conn->prepare("
    SELECT
        COUNT(p.ProductID) AS ProductCount,
        COALESCE(SUM(s.SoldQty), 0) AS SoldCount,
        SUM(CASE WHEN Stock <= 5 THEN 1 ELSE 0 END) AS LowStockCount,
        COALESCE(SUM(r.RatingSum) / NULLIF(SUM(r.RatingCount), 0), 0) AS RatingAverage,
        COALESCE(SUM(r.RatingCount), 0) AS RatingCount
    FROM Product p
    LEFT JOIN (
        SELECT od.ProductID, SUM(od.Quantity) AS SoldQty
        FROM OrderDetail od
        JOIN Orders o ON o.OrderID = od.OrderID
        WHERE o.Status IN ('Delivered', 'Completed')
        GROUP BY od.ProductID
    ) s ON s.ProductID = p.ProductID
    LEFT JOIN (
        SELECT pr.ProductID, COUNT(*) AS RatingCount, SUM(pr.Rating) AS RatingSum
        FROM ProductReview pr
        JOIN Orders ro ON ro.OrderID = pr.OrderID
        JOIN OrderDetail rod ON rod.OrderID = ro.OrderID AND rod.ProductID = pr.ProductID
        WHERE pr.Status = 'approved'
          AND pr.IsVerifiedPurchase = 1
          AND ro.Status IN ('Delivered', 'Completed')
        GROUP BY pr.ProductID
    ) r ON r.ProductID = p.ProductID
    WHERE p.ShopID = ?
");
$productStmt->bind_param('i', $shopId);
$productStmt->execute();
$productStats = $productStmt->get_result()->fetch_assoc() ?: [];
$productStmt->close();

$voucherStmt = $conn->prepare("SELECT COUNT(*) AS ActiveVoucher FROM Voucher WHERE ShopID = ? AND Status = 'active' AND EndDate >= NOW()");
$voucherStmt->bind_param('i', $shopId);
$voucherStmt->execute();
$activeVoucher = (int)($voucherStmt->get_result()->fetch_assoc()['ActiveVoucher'] ?? 0);
$voucherStmt->close();

$orderStatsStmt = $conn->prepare("
    SELECT
        COUNT(DISTINCT o.OrderID) AS TotalOrders,
        COUNT(DISTINCT CASE WHEN o.Status = 'Pending' THEN o.OrderID END) AS PendingOrders,
        COUNT(DISTINCT CASE WHEN o.Status = 'Pending' AND o.PaymentStatus = 'PAID' THEN o.OrderID END) AS PaidPendingOrders,
        COUNT(DISTINCT CASE WHEN o.Status = 'Pending' AND o.PaymentStatus IN ('PENDING', 'FAILED') AND o.OrderDate < DATE_SUB(NOW(), INTERVAL 24 HOUR) THEN o.OrderID END) AS UnpaidOverdueOrders,
        COUNT(DISTINCT CASE WHEN o.Status = 'Pending' AND o.PaymentStatus = 'PAID' AND o.OrderDate < DATE_SUB(NOW(), INTERVAL 12 HOUR) THEN o.OrderID END) AS PaidOverdueOrders,
        COUNT(DISTINCT CASE WHEN o.Status = 'Processing' THEN o.OrderID END) AS ProcessingOrders,
        COUNT(DISTINCT CASE WHEN o.Status = 'Shipped' THEN o.OrderID END) AS ShippedOrders,
        COUNT(DISTINCT CASE WHEN o.Status = 'Delivered' THEN o.OrderID END) AS DeliveredOrders,
        COUNT(DISTINCT CASE WHEN o.Status = 'Dispute' THEN o.OrderID END) AS DisputeOrders,
        COUNT(DISTINCT CASE WHEN o.Status = 'Completed' AND DATE_FORMAT(o.CompletedAt, '%Y-%m') = DATE_FORMAT(NOW(), '%Y-%m') THEN o.OrderID END) AS CompletedThisMonth,
        COALESCE(SUM(CASE WHEN o.Status = 'Completed' THEN o.NetEarnings ELSE 0 END), 0) AS NetRevenueAllTime
    FROM Orders o
    WHERE EXISTS (
        SELECT 1
        FROM OrderDetail od
        JOIN Product p ON p.ProductID = od.ProductID
        WHERE od.OrderID = o.OrderID
          AND p.ShopID = ?
    )
");
$orderStatsStmt->bind_param('i', $shopId);
$orderStatsStmt->execute();
$orderStats = $orderStatsStmt->get_result()->fetch_assoc() ?: [];
$orderStatsStmt->close();

$recentStmt = $conn->prepare("
    SELECT
        o.OrderID, o.OrderDate, o.TotalAmount, o.Status, o.PaymentStatus, o.ReceiverName,
        (
            SELECT GROUP_CONCAT(CONCAT(p2.Name, ' x', od2.Quantity) ORDER BY od2.OrderDetailID SEPARATOR ', ')
            FROM OrderDetail od2
            JOIN Product p2 ON p2.ProductID = od2.ProductID
            WHERE od2.OrderID = o.OrderID
        ) AS ItemSummary
    FROM Orders o
    WHERE EXISTS (
        SELECT 1
        FROM OrderDetail od
        JOIN Product p ON p.ProductID = od.ProductID
        WHERE od.OrderID = o.OrderID
          AND p.ShopID = ?
    )
    ORDER BY o.OrderDate DESC
    LIMIT 6
");
$recentStmt->bind_param('i', $shopId);
$recentStmt->execute();
$recentOrders = $recentStmt->get_result()->fetch_all(MYSQLI_ASSOC);
$recentStmt->close();

$topStmt = $conn->prepare("
    SELECT
        p.ProductID,
        p.Name,
        p.Stock,
        p.ImageURL,
        COALESCE(s.SoldQty, 0) AS SoldCount,
        COALESCE(r.RatingAverage, 0) AS RatingAverage,
        COALESCE(r.RatingCount, 0) AS RatingCount
    FROM Product p
    LEFT JOIN (
        SELECT od.ProductID, SUM(od.Quantity) AS SoldQty
        FROM OrderDetail od
        JOIN Orders o ON o.OrderID = od.OrderID
        WHERE o.Status IN ('Delivered', 'Completed')
        GROUP BY od.ProductID
    ) s ON s.ProductID = p.ProductID
    LEFT JOIN (
        SELECT pr.ProductID, COUNT(*) AS RatingCount, AVG(pr.Rating) AS RatingAverage
        FROM ProductReview pr
        JOIN Orders ro ON ro.OrderID = pr.OrderID
        JOIN OrderDetail rod ON rod.OrderID = ro.OrderID AND rod.ProductID = pr.ProductID
        WHERE pr.Status = 'approved'
          AND pr.IsVerifiedPurchase = 1
          AND ro.Status IN ('Delivered', 'Completed')
        GROUP BY pr.ProductID
    ) r ON r.ProductID = p.ProductID
    WHERE p.ShopID = ?
    ORDER BY SoldCount DESC, RatingCount DESC, RatingAverage DESC, p.ProductID DESC
    LIMIT 5
");
$topStmt->bind_param('i', $shopId);
$topStmt->execute();
$topProducts = $topStmt->get_result()->fetch_all(MYSQLI_ASSOC);
$topStmt->close();

$page_title = 'KoiCareS Seller Center';
include '../../includes/header.php';
?>

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

<style>
    .seller-dashboard {
        width: min(100% - 32px, 1440px);
        margin: 26px auto 58px;
        color: #102033;
    }

    .seller-hero {
        display: grid;
        grid-template-columns: minmax(0, 1.2fr) minmax(320px, .8fr);
        gap: 18px;
        margin-bottom: 18px;
    }

    .seller-hero-main,
    .seller-hero-wallet,
    .seller-panel,
    .seller-kpi,
    .seller-action-card {
        border: 1px solid #d8e6ec;
        border-radius: 22px;
        background: #fff;
        box-shadow: 0 18px 50px rgba(10, 34, 52, .08);
    }

    .seller-hero-main {
        min-height: 302px;
        padding: 30px;
        overflow: hidden;
        background:
            linear-gradient(135deg, rgba(7, 91, 100, .94), rgba(15, 32, 51, .92)),
            radial-gradient(circle at 80% 10%, rgba(249, 115, 22, .3), transparent 34%),
            url('/HeThongChamSocCaKoi/assets/images/marketplace/market_hero_bundle_commerce.jpg') center/cover;
        color: #fff;
    }

    .seller-eyebrow {
        display: inline-flex;
        min-height: 32px;
        align-items: center;
        gap: 8px;
        padding: 0 12px;
        border-radius: 999px;
        border: 1px solid rgba(255, 255, 255, .28);
        background: rgba(255, 255, 255, .12);
        color: #fff;
        font-size: 12px;
        font-weight: 950;
        text-transform: uppercase;
    }

    .seller-hero h1 {
        max-width: 780px;
        margin: 18px 0 10px;
        font-size: clamp(36px, 5vw, 68px);
        line-height: .94;
        font-weight: 950;
        letter-spacing: 0;
    }

    .seller-hero p {
        max-width: 760px;
        margin: 0;
        color: rgba(255, 255, 255, .82);
        font-size: 15px;
        line-height: 1.65;
    }

    .seller-hero-actions {
        display: flex;
        flex-wrap: wrap;
        gap: 10px;
        margin-top: 24px;
    }

    .seller-btn {
        display: inline-flex;
        min-height: 46px;
        align-items: center;
        justify-content: center;
        gap: 9px;
        border: 0;
        border-radius: 999px;
        padding: 0 17px;
        font-weight: 950;
        text-decoration: none;
        cursor: pointer;
    }

    .seller-btn.primary {
        background: #f97316;
        color: #fff;
        box-shadow: 0 14px 28px rgba(249, 115, 22, .24);
    }

    .seller-btn.secondary {
        border: 1px solid rgba(255, 255, 255, .3);
        background: rgba(255, 255, 255, .12);
        color: #fff;
    }

    .seller-hero-wallet {
        display: grid;
        align-content: space-between;
        gap: 18px;
        padding: 24px;
        background:
            radial-gradient(circle at 100% 0%, rgba(249, 115, 22, .14), transparent 34%),
            #ffffff;
    }

    .seller-wallet-label {
        margin: 0;
        color: #607487;
        font-size: 13px;
        font-weight: 950;
        text-transform: uppercase;
    }

    .seller-wallet-value {
        margin: 8px 0 4px;
        color: #0d2233;
        font-size: clamp(32px, 4vw, 50px);
        font-weight: 950;
        font-variant-numeric: tabular-nums;
    }

    .seller-wallet-note {
        color: #607487;
        line-height: 1.5;
    }

    .seller-reserve-meter {
        display: grid;
        gap: 10px;
        padding: 14px;
        border: 1px solid #e5edf2;
        border-radius: 16px;
        background: #f8fbfc;
    }

    .seller-reserve-bar {
        height: 11px;
        overflow: hidden;
        border-radius: 999px;
        background: #e5edf2;
    }

    .seller-reserve-bar span {
        display: block;
        width: <?= round($depositPercent, 2) ?>%;
        height: 100%;
        border-radius: inherit;
        background: linear-gradient(90deg, #087782, #22c55e);
    }

    .seller-kpi-grid {
        display: grid;
        grid-template-columns: repeat(4, minmax(0, 1fr));
        gap: 14px;
        margin-bottom: 18px;
    }

    .seller-kpi {
        min-height: 132px;
        padding: 18px;
    }

    .seller-kpi span {
        color: #607487;
        font-size: 13px;
        font-weight: 950;
    }

    .seller-kpi strong {
        display: block;
        margin: 8px 0 4px;
        color: #0d2233;
        font-size: 34px;
        font-weight: 950;
        font-variant-numeric: tabular-nums;
    }

    .seller-kpi small {
        color: #607487;
        font-weight: 750;
    }

    .seller-kpi.alert {
        border-color: #fecaca;
        background: #fff7f7;
    }

    .seller-kpi.warning {
        border-color: #fed7aa;
        background: #fff8f1;
    }

    .seller-grid {
        display: grid;
        grid-template-columns: minmax(0, 1.35fr) minmax(340px, .65fr);
        gap: 18px;
        align-items: start;
    }

    .seller-panel {
        padding: 22px;
    }

    .seller-panel-head {
        display: flex;
        align-items: flex-start;
        justify-content: space-between;
        gap: 16px;
        margin-bottom: 18px;
    }

    .seller-panel h2 {
        margin: 0;
        color: #0d2233;
        font-size: 24px;
        font-weight: 950;
    }

    .seller-panel p {
        margin: 4px 0 0;
        color: #607487;
        line-height: 1.5;
    }

    .seller-filter-row,
    .seller-report-actions {
        display: flex;
        flex-wrap: wrap;
        gap: 8px;
        align-items: center;
    }

    .seller-chip {
        display: inline-flex;
        min-height: 36px;
        align-items: center;
        justify-content: center;
        border: 1px solid #d8e6ec;
        border-radius: 999px;
        background: #fff;
        color: #536b7d;
        padding: 0 12px;
        font-size: 13px;
        font-weight: 900;
        text-decoration: none;
        cursor: pointer;
    }

    .seller-chip.active,
    .seller-chip:hover {
        border-color: #087782;
        background: #ecfbfc;
        color: #075b64;
    }

    .seller-date-input {
        min-height: 40px;
        border: 1px solid #cbdce4;
        border-radius: 12px;
        color: #102033;
        padding: 0 10px;
    }

    .seller-chart-wrap {
        position: relative;
        width: 100%;
        height: 330px;
    }

    .seller-action-grid {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: 12px;
        margin-bottom: 18px;
    }

    .seller-action-card {
        display: flex;
        gap: 13px;
        min-height: 118px;
        padding: 17px;
        color: inherit;
        text-decoration: none;
        transition: transform .18s ease, box-shadow .18s ease;
    }

    .seller-action-card:hover {
        transform: translateY(-2px);
        box-shadow: 0 22px 58px rgba(10, 34, 52, .1);
    }

    .seller-action-icon {
        display: inline-flex;
        width: 48px;
        height: 48px;
        flex: 0 0 48px;
        align-items: center;
        justify-content: center;
        border-radius: 16px;
        background: #ecfbfc;
        color: #087782;
        font-size: 18px;
    }

    .seller-action-card strong {
        display: block;
        color: #0d2233;
        font-size: 16px;
        font-weight: 950;
    }

    .seller-action-card span {
        display: block;
        margin-top: 4px;
        color: #607487;
        font-size: 13px;
        line-height: 1.45;
    }

    .seller-list {
        display: grid;
        gap: 10px;
    }

    .seller-list-item {
        display: grid;
        grid-template-columns: 1fr auto;
        gap: 12px;
        align-items: center;
        padding: 13px;
        border: 1px solid #edf3f6;
        border-radius: 15px;
        background: #fbfdfe;
    }

    .seller-list-item.product-row,
    .seller-list-item.order-row {
        grid-template-columns: minmax(0, 1fr) auto;
    }

    .seller-list-main {
        min-width: 0;
    }

    .seller-list-main strong {
        display: block;
        overflow-wrap: anywhere;
        line-height: 1.28;
    }

    .seller-list-main small {
        display: block;
        margin-top: 4px;
        line-height: 1.35;
    }

    .seller-order-meta {
        display: grid;
        justify-items: end;
        gap: 7px;
        min-width: 150px;
        text-align: right;
    }

    .seller-status-stack {
        display: flex;
        flex-wrap: wrap;
        justify-content: flex-end;
        gap: 6px;
    }

    .seller-list-item strong {
        color: #0d2233;
        font-weight: 950;
    }

    .seller-list-item small,
    .seller-list-item span {
        color: #607487;
        font-weight: 700;
    }

    .seller-status-pill {
        display: inline-flex;
        min-height: 28px;
        align-items: center;
        border-radius: 999px;
        background: #edf3f6;
        color: #52697a;
        padding: 0 9px;
        font-size: 12px;
        font-weight: 950;
        white-space: nowrap;
    }

    .seller-status-pill.paid {
        background: #dcfce7;
        color: #166534;
    }

    .seller-status-pill.warning {
        background: #ffedd5;
        color: #9a3412;
    }

    .seller-status-pill.muted {
        background: #f1f5f9;
        color: #64748b;
    }

    .seller-empty {
        padding: 24px;
        border: 1px dashed #bdd1dc;
        border-radius: 16px;
        color: #607487;
        text-align: center;
    }

    @media (max-width: 1100px) {
        .seller-hero,
        .seller-grid {
            grid-template-columns: 1fr;
        }

        .seller-kpi-grid,
        .seller-action-grid {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }
    }

    @media (max-width: 680px) {
        .seller-dashboard {
            width: min(100% - 18px, 1440px);
            margin-top: 14px;
        }

        .seller-hero-main,
        .seller-hero-wallet,
        .seller-panel,
        .seller-kpi {
            border-radius: 17px;
            padding: 18px;
        }

        .seller-kpi-grid,
        .seller-action-grid {
            grid-template-columns: 1fr;
        }

        .seller-panel-head,
        .seller-list-item {
            grid-template-columns: 1fr;
            display: grid;
        }

        .seller-list-item.product-row,
        .seller-list-item.order-row {
            grid-template-columns: 1fr;
        }

        .seller-order-meta {
            justify-items: start;
            min-width: 0;
            text-align: left;
        }

        .seller-status-stack {
            justify-content: flex-start;
        }

        .seller-filter-row {
            width: 100%;
        }

        .seller-date-input {
            flex: 1 1 140px;
            min-width: 0;
        }

        .seller-chart-wrap {
            height: 260px;
        }
    }
</style>

<main class="seller-dashboard">
    <section class="seller-hero" aria-label="Seller Center">
        <div class="seller-hero-main">
            <span class="seller-eyebrow"><i class="fas fa-chart-line"></i> KoiCareS Seller Center</span>
            <h1>Trung tâm vận hành gian hàng</h1>
            <p>
                Xin chào <?= htmlspecialchars($displayName, ENT_QUOTES, 'UTF-8') ?>.
                Dashboard mới gom đơn cần xử lý, tiền khả dụng, quỹ bảo đảm, tồn kho và tăng trưởng vào một màn hình để shop ra quyết định nhanh hơn.
            </p>
            <div class="seller-hero-actions">
                <a class="seller-btn primary" href="orders_manage.php?tab=Pending"><i class="fas fa-bolt"></i> Xử lý đơn ngay</a>
                <a class="seller-btn secondary" href="products.php?action=add"><i class="fas fa-plus"></i> Đăng sản phẩm</a>
                <a class="seller-btn secondary" href="#reports"><i class="fas fa-file-export"></i> Xuất báo cáo</a>
            </div>
        </div>

        <aside class="seller-hero-wallet">
            <div>
                <p class="seller-wallet-label">Số dư khả dụng</p>
                <div class="seller-wallet-value"><?= shop_money($availableBalance) ?></div>
                <div class="seller-wallet-note">Có thể yêu cầu rút khi đủ điều kiện và không có lệnh rút đang chờ.</div>
            </div>
            <div class="seller-reserve-meter">
                <div style="display:flex;justify-content:space-between;gap:12px">
                    <strong>Quỹ bảo đảm</strong>
                    <span><?= shop_money($depositBalance) ?></span>
                </div>
                <div class="seller-reserve-bar"><span></span></div>
                <small>
                    <?= $depositDeficit > 0
                        ? 'Thiếu ' . shop_money($depositDeficit) . '. Doanh thu mới sẽ tự bù quỹ trước.'
                        : 'Quỹ đang đủ mức chuẩn bảo vệ người mua.' ?>
                </small>
                <a class="seller-chip" href="wallet.php"><i class="fas fa-wallet"></i>&nbsp; Mở ví KoiPay</a>
            </div>
        </aside>
    </section>

    <section class="seller-kpi-grid" aria-label="Chỉ số trọng yếu">
        <article class="seller-kpi <?= (int)$orderStats['PaidOverdueOrders'] > 0 ? 'alert' : '' ?>">
            <span>Đơn đã trả tiền quá SLA</span>
            <strong><?= number_format((int)$orderStats['PaidOverdueOrders']) ?></strong>
            <small>Quá 12 giờ chưa xác nhận</small>
        </article>
        <article class="seller-kpi warning">
            <span>Đơn treo chưa thanh toán</span>
            <strong><?= number_format((int)$orderStats['UnpaidOverdueOrders']) ?></strong>
            <small>Quá 24 giờ, có thể hủy không hoàn tiền</small>
        </article>
        <article class="seller-kpi">
            <span>Doanh thu thực nhận</span>
            <strong><?= shop_money((float)$orderStats['NetRevenueAllTime']) ?></strong>
            <small>Sau phí sàn và bù quỹ nếu có</small>
        </article>
        <article class="seller-kpi <?= (int)$productStats['LowStockCount'] > 0 ? 'warning' : '' ?>">
            <span>Sản phẩm sắp hết</span>
            <strong><?= number_format((int)$productStats['LowStockCount']) ?></strong>
            <small>Tồn kho từ 5 trở xuống</small>
        </article>
    </section>

    <section class="seller-action-grid" aria-label="Thao tác ưu tiên">
        <a class="seller-action-card" href="orders_manage.php?tab=Pending">
            <span class="seller-action-icon"><i class="fas fa-clipboard-check"></i></span>
            <span><strong><?= number_format((int)$orderStats['PaidPendingOrders']) ?> đơn chờ xác nhận</strong><span>Ưu tiên đơn đã thanh toán trước, tránh để khách phải chờ.</span></span>
        </a>
        <a class="seller-action-card" href="orders_manage.php?tab=Shipped">
            <span class="seller-action-icon"><i class="fas fa-truck-fast"></i></span>
            <span><strong><?= number_format((int)$orderStats['ShippedOrders']) ?> đơn đang giao</strong><span>Theo dõi nhà xe; chỉ ghi nhận đã giao khi đơn vị vận chuyển báo hàng tới khách.</span></span>
        </a>
        <a class="seller-action-card" href="orders_manage.php?tab=Dispute">
            <span class="seller-action-icon"><i class="fas fa-scale-balanced"></i></span>
            <span><strong><?= number_format((int)$orderStats['DisputeOrders']) ?> khiếu nại</strong><span>Phản hồi kèm bằng chứng, tránh mất uy tín gian hàng.</span></span>
        </a>
    </section>

    <section class="seller-grid">
        <div class="seller-panel">
            <div class="seller-panel-head">
                <div>
                    <h2>Doanh thu thực nhận</h2>
                    <p>Tổng giai đoạn: <strong id="totalRevenueDisplay"><?= shop_money((float)$totalPeriodRevenue) ?></strong></p>
                </div>
                <div class="seller-filter-row">
                    <?php
                    $today = date('Y-m-d');
                    $last7 = date('Y-m-d', strtotime('-6 days'));
                    $last14 = date('Y-m-d', strtotime('-13 days'));
                    $last30 = date('Y-m-d', strtotime('-29 days'));
                    $startMonth = date('Y-m-01');
                    ?>
                    <button class="seller-chip <?= $filterStart === $last14 ? 'active' : '' ?>" type="button" onclick="loadChartData('<?= $last14 ?>', '<?= $today ?>', this)">14 ngày</button>
                    <button class="seller-chip <?= $filterStart === $last30 ? 'active' : '' ?>" type="button" onclick="loadChartData('<?= $last30 ?>', '<?= $today ?>', this)">30 ngày</button>
                    <button class="seller-chip <?= $filterStart === $startMonth ? 'active' : '' ?>" type="button" onclick="loadChartData('<?= $startMonth ?>', '<?= $today ?>', this)">Tháng này</button>
                    <input class="seller-date-input" type="date" id="inputStart" value="<?= htmlspecialchars($filterStart, ENT_QUOTES, 'UTF-8') ?>">
                    <input class="seller-date-input" type="date" id="inputEnd" value="<?= htmlspecialchars($filterEnd, ENT_QUOTES, 'UTF-8') ?>">
                    <button class="seller-chip" id="btnFilter" type="button" onclick="loadChartData(document.getElementById('inputStart').value, document.getElementById('inputEnd').value)">Lọc</button>
                </div>
            </div>
            <div class="seller-chart-wrap">
                <canvas id="revenueChart"></canvas>
            </div>
        </div>

        <aside class="seller-panel">
            <div class="seller-panel-head">
                <div>
                    <h2>Tình hình gian hàng</h2>
                    <p>
                        <?= number_format((int)$productStats['ProductCount']) ?> sản phẩm ·
                        <?= number_format((int)$productStats['SoldCount']) ?> lượt bán
                        <?php if ((int)($productStats['RatingCount'] ?? 0) > 0): ?>
                            · <?= number_format((float)$productStats['RatingAverage'], 1) ?> sao TB / <?= number_format((int)$productStats['RatingCount']) ?> đánh giá
                        <?php else: ?>
                            · Chưa có đánh giá
                        <?php endif; ?>
                    </p>
                </div>
            </div>
            <div class="seller-list">
                <?php foreach ($topProducts as $product): ?>
                    <a class="seller-list-item product-row" href="products.php?focus=<?= (int)$product['ProductID'] ?>">
                        <span class="seller-list-main">
                            <strong><?= htmlspecialchars($product['Name'], ENT_QUOTES, 'UTF-8') ?></strong>
                            <small>
                                <?= (int)$product['SoldCount'] > 0 ? number_format((int)$product['SoldCount']) . ' đã bán' : 'Chưa có lượt bán' ?>
                                · tồn <?= number_format((int)$product['Stock']) ?>
                            </small>
                        </span>
                        <?php if ((int)($product['RatingCount'] ?? 0) > 0): ?>
                            <span class="seller-status-pill paid"><?= number_format((float)$product['RatingAverage'], 1) ?> sao</span>
                        <?php else: ?>
                            <span class="seller-status-pill muted">Chưa đánh giá</span>
                        <?php endif; ?>
                    </a>
                <?php endforeach; ?>
                <?php if (!$topProducts): ?>
                    <div class="seller-empty">Chưa có sản phẩm bán chạy. Hãy đăng sản phẩm đầu tiên để bắt đầu.</div>
                <?php endif; ?>
            </div>
        </aside>
    </section>

    <section class="seller-grid" style="margin-top:18px">
        <div class="seller-panel">
            <div class="seller-panel-head">
                <div>
                    <h2>Đơn mới nhất</h2>
                    <p>Kiểm tra nhanh các đơn vừa phát sinh và trạng thái thanh toán.</p>
                </div>
                <a class="seller-chip" href="orders_manage.php">Xem tất cả</a>
            </div>
            <div class="seller-list">
                <?php foreach ($recentOrders as $order): ?>
                    <a class="seller-list-item order-row" href="order_detail.php?id=<?= (int)$order['OrderID'] ?>">
                        <span class="seller-list-main">
                            <strong>#<?= (int)$order['OrderID'] ?> · <?= htmlspecialchars($order['ReceiverName'] ?: 'Khách hàng', ENT_QUOTES, 'UTF-8') ?></strong>
                            <small><?= htmlspecialchars($order['ItemSummary'] ?: 'Sản phẩm trong đơn', ENT_QUOTES, 'UTF-8') ?></small>
                        </span>
                        <span class="seller-order-meta">
                            <strong><?= shop_money((float)$order['TotalAmount']) ?></strong>
                            <span class="seller-status-stack">
                                <small class="seller-status-pill <?= $order['PaymentStatus'] === 'PAID' ? 'paid' : 'warning' ?>">
                                    <?= htmlspecialchars(seller_payment_status_label((string)$order['PaymentStatus']), ENT_QUOTES, 'UTF-8') ?>
                                </small>
                                <small class="seller-status-pill">
                                    <?= htmlspecialchars(seller_order_status_label((string)$order['Status']), ENT_QUOTES, 'UTF-8') ?>
                                </small>
                            </span>
                        </span>
                    </a>
                <?php endforeach; ?>
                <?php if (!$recentOrders): ?>
                    <div class="seller-empty">Chưa có đơn hàng nào.</div>
                <?php endif; ?>
            </div>
        </div>

        <aside id="reports" class="seller-panel">
            <div class="seller-panel-head">
                <div>
                    <h2>Báo cáo vận hành</h2>
                    <p>Tải Excel/CSV theo khoảng ngày đang lọc trên biểu đồ.</p>
                </div>
            </div>
            <div class="seller-list">
                <?php
                $reports = [
                    ['sales', 'Doanh thu theo ngày', 'Net earnings, phí sàn và số đơn hoàn thành.'],
                    ['orders', 'Danh sách đơn hàng', 'Khách, thanh toán, vận chuyển và sản phẩm.'],
                    ['inventory', 'Tồn kho sản phẩm', 'SKU, phân loại và số lượng còn lại.'],
                    ['disputes', 'Khiếu nại / hoàn tiền', 'Lý do, bằng chứng và phán quyết.'],
                ];
                foreach ($reports as [$type, $label, $desc]):
                    $dateQuery = $type === 'inventory' ? '' : '&from=' . urlencode($filterStart) . '&to=' . urlencode($filterEnd);
                ?>
                    <div class="seller-list-item">
                        <span>
                            <strong><?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?></strong>
                            <small><?= htmlspecialchars($desc, ENT_QUOTES, 'UTF-8') ?></small>
                        </span>
                        <span class="seller-report-actions">
                            <a class="seller-chip shop-report-link" data-report-type="<?= $type ?>" data-report-format="xlsx" href="/HeThongChamSocCaKoi/backend/api/shop/reports/export.php?type=<?= $type ?>&format=xlsx<?= $dateQuery ?>">Excel</a>
                            <a class="seller-chip shop-report-link" data-report-type="<?= $type ?>" data-report-format="csv" href="/HeThongChamSocCaKoi/backend/api/shop/reports/export.php?type=<?= $type ?>&format=csv<?= $dateQuery ?>">CSV</a>
                        </span>
                    </div>
                <?php endforeach; ?>
            </div>
        </aside>
    </section>
</main>

<script>
    const revenueCtx = document.getElementById('revenueChart').getContext('2d');
    const initialLabels = <?= json_encode($chartLabels, JSON_UNESCAPED_UNICODE) ?>;
    const initialData = <?= json_encode($chartData, JSON_UNESCAPED_UNICODE) ?>;

    const revenueChart = new Chart(revenueCtx, {
        type: 'line',
        data: {
            labels: initialLabels,
            datasets: [{
                label: 'Doanh thu thực nhận',
                data: initialData,
                borderColor: '#087782',
                backgroundColor: 'rgba(8, 119, 130, .12)',
                borderWidth: 3,
                fill: true,
                tension: .32,
                pointRadius: 3,
                pointHoverRadius: 6,
                pointBackgroundColor: '#fff',
                pointBorderColor: '#087782'
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: { display: false },
                tooltip: {
                    callbacks: {
                        label(context) {
                            return new Intl.NumberFormat('vi-VN', { style: 'currency', currency: 'VND' }).format(context.parsed.y || 0);
                        }
                    }
                }
            },
            scales: {
                y: {
                    beginAtZero: true,
                    grid: { color: '#edf3f6' },
                    ticks: {
                        callback(value) {
                            return new Intl.NumberFormat('vi-VN', { notation: 'compact' }).format(value) + 'đ';
                        }
                    }
                },
                x: { grid: { display: false } }
            }
        }
    });

    function updateShopReportLinks(start, end) {
        document.querySelectorAll('.shop-report-link').forEach(link => {
            const url = new URL(link.href, window.location.origin);
            const type = link.dataset.reportType;
            url.searchParams.set('type', type);
            url.searchParams.set('format', link.dataset.reportFormat || 'csv');
            if (type === 'inventory') {
                url.searchParams.delete('from');
                url.searchParams.delete('to');
            } else {
                url.searchParams.set('from', start);
                url.searchParams.set('to', end);
            }
            link.href = url.pathname + '?' + url.searchParams.toString();
        });
    }

    function loadChartData(start, end, activeBtn = null) {
        const btn = document.getElementById('btnFilter');
        if (btn) {
            btn.textContent = 'Đang lọc...';
            btn.disabled = true;
        }
        document.getElementById('inputStart').value = start;
        document.getElementById('inputEnd').value = end;
        updateShopReportLinks(start, end);

        fetch(`dashboard.php?ajax=1&start_date=${encodeURIComponent(start)}&end_date=${encodeURIComponent(end)}`)
            .then(response => response.json())
            .then(data => {
                revenueChart.data.labels = data.labels || [];
                revenueChart.data.datasets[0].data = data.data || [];
                revenueChart.update();
                document.getElementById('totalRevenueDisplay').textContent = data.formattedTotal || '0 đ';
                document.querySelectorAll('.seller-filter-row .seller-chip').forEach(item => item.classList.remove('active'));
                if (activeBtn) activeBtn.classList.add('active');
                const url = new URL(window.location.href);
                url.searchParams.set('start_date', start);
                url.searchParams.set('end_date', end);
                history.replaceState({}, '', url);
            })
            .catch(error => console.error('Dashboard chart error:', error))
            .finally(() => {
                if (btn) {
                    btn.textContent = 'Lọc';
                    btn.disabled = false;
                }
            });
    }

    updateShopReportLinks(
        document.getElementById('inputStart').value,
        document.getElementById('inputEnd').value
    );
</script>

<?php include '../../includes/footer.php'; ?>
