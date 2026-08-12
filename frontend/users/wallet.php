<?php
// D:\Xampp\htdocs\HeThongChamSocCaKoi\frontend\users\wallet.php
session_start();

require_once '../../includes/db.php';
require_once '../../includes/check_login.php';

if (!isset($_SESSION['role'])) {
    header("Location: /HeThongChamSocCaKoi/index.php");
    exit;
}

$userId = (int)$_SESSION['userid'];
$role = $_SESSION['role'];
$page_title = "Ví KoiPay của tôi";

$stmtUser = $conn->prepare("SELECT FullName, AccountBalance FROM Users WHERE UserID = ? LIMIT 1");
$stmtUser->bind_param("i", $userId);
$stmtUser->execute();
$userData = $stmtUser->get_result()->fetch_assoc() ?: [];
$stmtUser->close();

$fullName = $userData['FullName'] ?: ($_SESSION['fullname'] ?? $_SESSION['username'] ?? 'Khách hàng');
$balance = (float)($userData['AccountBalance'] ?? 0);

if ($role === 'Shop') {
    $table = 'ShopTransactions';
    $walletTitle = 'Ví Shop (KoiPay)';
    $walletSubtitle = 'Theo dõi giao dịch KoiPay liên quan đến gian hàng.';
    $orderDetailUrl = '/HeThongChamSocCaKoi/frontend/shop/order_detail.php?id=';
} else {
    $table = 'CustomerTransactions';
    $walletTitle = 'Ví khách hàng (KoiPay)';
    $walletSubtitle = 'Thanh toán đơn hàng, nhận hoàn tiền và tích Koi xu sau đánh giá.';
    $orderDetailUrl = '/HeThongChamSocCaKoi/frontend/customer/shopping/order_detail.php?id=';
}

$transactions = [];
$summary = [
    'TransactionCount' => 0,
    'TotalIn' => 0,
    'TotalOut' => 0,
    'TotalRefund' => 0,
    'TotalDeposit' => 0,
    'TotalPayment' => 0,
    'MonthOut' => 0,
];

$checkTable = $conn->query("SHOW TABLES LIKE '$table'");
if ($checkTable && $checkTable->num_rows > 0) {
    if ($table === 'CustomerTransactions') {
        $summarySql = "
            SELECT
                COUNT(*) AS TransactionCount,
                COALESCE(SUM(CASE WHEN Type IN ('deposit', 'refund') THEN Amount ELSE 0 END), 0) AS TotalIn,
                COALESCE(SUM(CASE WHEN Type = 'payment' THEN Amount ELSE 0 END), 0) AS TotalOut,
                COALESCE(SUM(CASE WHEN Type = 'refund' THEN Amount ELSE 0 END), 0) AS TotalRefund,
                COALESCE(SUM(CASE WHEN Type = 'deposit' THEN Amount ELSE 0 END), 0) AS TotalDeposit,
                COALESCE(SUM(CASE WHEN Type = 'payment' THEN Amount ELSE 0 END), 0) AS TotalPayment,
                COALESCE(SUM(CASE WHEN Type = 'payment' AND CreatedAt >= DATE_FORMAT(CURRENT_DATE, '%Y-%m-01') THEN Amount ELSE 0 END), 0) AS MonthOut
            FROM CustomerTransactions
            WHERE UserID = ?
        ";
    } else {
        $summarySql = "
            SELECT
                COUNT(*) AS TransactionCount,
                COALESCE(SUM(CASE WHEN Type = 'income' THEN Amount ELSE 0 END), 0) AS TotalIn,
                COALESCE(SUM(CASE WHEN Type IN ('fee', 'withdraw') THEN Amount ELSE 0 END), 0) AS TotalOut,
                COALESCE(SUM(CASE WHEN Type = 'refund' THEN Amount ELSE 0 END), 0) AS TotalRefund,
                0 AS TotalDeposit,
                0 AS TotalPayment,
                COALESCE(SUM(CASE WHEN Type IN ('fee', 'withdraw') AND CreatedAt >= DATE_FORMAT(CURRENT_DATE, '%Y-%m-01') THEN Amount ELSE 0 END), 0) AS MonthOut
            FROM ShopTransactions
            WHERE UserID = ?
        ";
    }

    $stmtSummary = $conn->prepare($summarySql);
    $stmtSummary->bind_param("i", $userId);
    $stmtSummary->execute();
    $summary = array_merge($summary, $stmtSummary->get_result()->fetch_assoc() ?: []);
    $stmtSummary->close();

    $sqlHistory = "
        SELECT TransactionID, Type, Amount, Description, CreatedAt, OrderID
        FROM $table
        WHERE UserID = ?
        ORDER BY CreatedAt DESC
        LIMIT 24
    ";
    $stmtHist = $conn->prepare($sqlHistory);
    $stmtHist->bind_param("i", $userId);
    $stmtHist->execute();
    $historyResult = $stmtHist->get_result();
    while ($row = $historyResult->fetch_assoc()) {
        $transactions[] = $row;
    }
    $stmtHist->close();
}

$rewardCoins = 0;
$checkReward = $conn->query("SHOW TABLES LIKE 'ReviewReward'");
if ($checkReward && $checkReward->num_rows > 0) {
    $stmtReward = $conn->prepare("SELECT COALESCE(SUM(Coins), 0) AS TotalCoins FROM ReviewReward WHERE UserID = ?");
    if ($stmtReward) {
        $stmtReward->bind_param("i", $userId);
        $stmtReward->execute();
        $rewardCoins = (int)($stmtReward->get_result()->fetch_assoc()['TotalCoins'] ?? 0);
        $stmtReward->close();
    }
}

$transactionCount = (int)($summary['TransactionCount'] ?? 0);
$totalIn = (float)($summary['TotalIn'] ?? 0);
$totalOut = (float)($summary['TotalOut'] ?? 0);
$totalRefund = (float)($summary['TotalRefund'] ?? 0);
$totalPayment = (float)($summary['TotalPayment'] ?? 0);
$monthOut = (float)($summary['MonthOut'] ?? 0);
$lastTransactionAt = !empty($transactions[0]['CreatedAt'])
    ? date('H:i - d/m/Y', strtotime($transactions[0]['CreatedAt']))
    : 'Chưa có giao dịch';

function walletFormatMoney($amount): string {
    return number_format((float)$amount, 0, ',', '.') . ' đ';
}

function walletTransactionLabel($type): string {
    return match ($type) {
        'income' => 'Doanh thu',
        'fee' => 'Phí / Phạt',
        'deposit' => 'Koi xu / Nạp tiền',
        'refund' => 'Hoàn tiền',
        'payment' => 'Thanh toán đơn',
        'withdraw' => 'Rút tiền',
        default => ucfirst((string)$type),
    };
}

function walletIsPositiveTransaction($type, $table): bool {
    if ($table === 'CustomerTransactions') {
        return in_array($type, ['refund', 'deposit'], true);
    }
    return in_array($type, ['income'], true);
}

function walletTransactionMeta($type, $table): array {
    $positive = walletIsPositiveTransaction($type, $table);
    return match ($type) {
        'payment' => ['icon' => 'fa-bag-shopping', 'tone' => 'payment', 'sign' => '-', 'positive' => false],
        'refund' => ['icon' => 'fa-rotate-left', 'tone' => 'refund', 'sign' => '+', 'positive' => true],
        'deposit' => ['icon' => 'fa-coins', 'tone' => 'deposit', 'sign' => '+', 'positive' => true],
        'income' => ['icon' => 'fa-sack-dollar', 'tone' => 'deposit', 'sign' => '+', 'positive' => true],
        'fee' => ['icon' => 'fa-receipt', 'tone' => 'payment', 'sign' => '-', 'positive' => false],
        'withdraw' => ['icon' => 'fa-building-columns', 'tone' => 'withdraw', 'sign' => '-', 'positive' => false],
        default => ['icon' => 'fa-wallet', 'tone' => $positive ? 'deposit' : 'payment', 'sign' => $positive ? '+' : '-', 'positive' => $positive],
    };
}

include '../../includes/header.php';
?>

<style>
    .customer-wallet-page {
        width: min(100% - 32px, 1180px);
        margin: 34px auto 64px;
        color: #12263a;
        font-family: Outfit, system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
    }
    .customer-wallet-hero {
        position: relative;
        display: grid;
        grid-template-columns: minmax(0, 1.08fr) minmax(360px, .92fr);
        gap: 18px;
        align-items: stretch;
        margin-bottom: 18px;
    }
    .wallet-hero-copy,
    .wallet-balance-panel,
    .wallet-stat-card,
    .wallet-usage-card,
    .wallet-history-section {
        border: 1px solid #d6e3ea;
        background: #ffffff;
        box-shadow: 0 16px 38px rgba(15, 48, 70, .08);
    }
    .wallet-hero-copy {
        border-radius: 18px;
        padding: 28px;
        min-height: 260px;
        display: flex;
        flex-direction: column;
        justify-content: space-between;
        overflow: hidden;
    }
    .wallet-eyebrow {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        color: #096a73;
        font-size: 12px;
        font-weight: 900;
        letter-spacing: .08em;
        text-transform: uppercase;
        margin-bottom: 12px;
    }
    .wallet-hero-copy h1 {
        margin: 0;
        color: #081c2e;
        font-size: clamp(30px, 4vw, 48px);
        line-height: 1.02;
        letter-spacing: 0;
        font-weight: 900;
    }
    .wallet-hero-copy p {
        max-width: 650px;
        margin: 14px 0 0;
        color: #5f7285;
        font-size: 15px;
        line-height: 1.65;
    }
    .wallet-hero-actions {
        display: flex;
        flex-wrap: wrap;
        gap: 10px;
        margin-top: 22px;
    }
    .wallet-action {
        min-height: 46px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 8px;
        border-radius: 12px;
        padding: 0 16px;
        border: 1px solid transparent;
        font-weight: 850;
        text-decoration: none;
        cursor: pointer;
        transition: transform .18s ease, box-shadow .18s ease, background .18s ease, border-color .18s ease;
    }
    .wallet-action:hover { transform: translateY(-1px); }
    .wallet-action.primary {
        background: #f97316;
        color: #fff;
        box-shadow: 0 12px 24px rgba(249, 115, 22, .22);
    }
    .wallet-action.secondary {
        background: #f7fafb;
        color: #123047;
        border-color: #d6e3ea;
    }
    .wallet-balance-panel {
        position: relative;
        border-radius: 18px;
        padding: 24px;
        overflow: hidden;
        color: #ffffff;
        background:
            linear-gradient(135deg, rgba(8, 28, 46, .96), rgba(9, 106, 115, .94)),
            radial-gradient(circle at 85% 16%, rgba(249, 115, 22, .36), transparent 34%);
    }
    .wallet-balance-panel::after {
        content: "";
        position: absolute;
        right: -54px;
        bottom: -54px;
        width: 174px;
        height: 174px;
        border-radius: 50%;
        border: 24px solid rgba(255, 255, 255, .08);
    }
    .wallet-balance-top {
        position: relative;
        display: flex;
        justify-content: space-between;
        align-items: flex-start;
        gap: 14px;
        z-index: 1;
    }
    .wallet-balance-label {
        margin: 0 0 10px;
        color: rgba(255, 255, 255, .76);
        font-size: 13px;
        font-weight: 800;
        text-transform: uppercase;
        letter-spacing: .04em;
    }
    .wallet-amount {
        margin: 0;
        color: #fff;
        font-size: clamp(34px, 5vw, 50px);
        line-height: 1;
        font-weight: 950;
        letter-spacing: 0;
        font-variant-numeric: tabular-nums;
    }
    .wallet-amount small {
        font-size: .46em;
        font-weight: 850;
        color: rgba(255, 255, 255, .78);
    }
    .wallet-balance-note {
        position: relative;
        z-index: 1;
        margin-top: 16px;
        color: rgba(255, 255, 255, .78);
        line-height: 1.55;
        font-size: 13px;
    }
    .wallet-card-mark {
        width: 56px;
        height: 56px;
        border-radius: 18px;
        display: grid;
        place-items: center;
        background: rgba(255, 255, 255, .13);
        border: 1px solid rgba(255, 255, 255, .18);
        color: #fff;
        font-size: 24px;
        flex-shrink: 0;
    }
    .wallet-balance-footer {
        position: relative;
        z-index: 1;
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 10px;
        margin-top: 24px;
    }
    .wallet-mini-metric {
        border-radius: 14px;
        padding: 12px;
        background: rgba(255, 255, 255, .10);
        border: 1px solid rgba(255, 255, 255, .14);
    }
    .wallet-mini-metric span {
        display: block;
        color: rgba(255, 255, 255, .66);
        font-size: 11px;
        font-weight: 800;
        text-transform: uppercase;
        margin-bottom: 4px;
    }
    .wallet-mini-metric strong {
        color: #fff;
        font-size: 14px;
        font-variant-numeric: tabular-nums;
    }
    .wallet-stat-grid {
        display: grid;
        grid-template-columns: repeat(4, minmax(0, 1fr));
        gap: 14px;
        margin: 18px 0;
    }
    .wallet-stat-card {
        min-height: 132px;
        border-radius: 16px;
        padding: 18px;
        display: flex;
        flex-direction: column;
        justify-content: space-between;
    }
    .wallet-stat-card .stat-icon {
        width: 42px;
        height: 42px;
        border-radius: 14px;
        display: grid;
        place-items: center;
        background: #effaf8;
        color: #096a73;
    }
    .wallet-stat-card span {
        color: #637789;
        font-size: 12px;
        font-weight: 800;
        text-transform: uppercase;
        line-height: 1.35;
    }
    .wallet-stat-card strong {
        margin-top: 8px;
        color: #081c2e;
        font-size: 22px;
        line-height: 1.1;
        font-weight: 900;
        font-variant-numeric: tabular-nums;
    }
    .wallet-utility-grid {
        display: grid;
        grid-template-columns: 1.1fr .9fr;
        gap: 14px;
        margin-bottom: 18px;
    }
    .wallet-usage-card {
        border-radius: 16px;
        padding: 20px;
    }
    .wallet-section-title {
        display: flex;
        align-items: center;
        gap: 10px;
        margin: 0 0 12px;
        color: #081c2e;
        font-size: 18px;
        font-weight: 900;
    }
    .wallet-section-title i {
        color: #096a73;
    }
    .wallet-usage-list {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: 10px;
        margin: 0;
        padding: 0;
        list-style: none;
    }
    .wallet-usage-list li {
        min-height: 92px;
        border-radius: 14px;
        border: 1px solid #dce8ee;
        background: #f8fbfc;
        padding: 14px;
        color: #536b7d;
        font-size: 13px;
        line-height: 1.45;
    }
    .wallet-usage-list strong {
        display: block;
        margin-bottom: 5px;
        color: #10283d;
        font-size: 14px;
    }
    .wallet-history-section {
        border-radius: 18px;
        padding: 22px;
    }
    .wallet-section-head {
        display: flex;
        justify-content: space-between;
        gap: 14px;
        align-items: flex-start;
        margin-bottom: 14px;
    }
    .wallet-section-head h2 {
        margin: 0;
        color: #081c2e;
        font-size: 22px;
        font-weight: 900;
    }
    .wallet-section-head p {
        margin: 5px 0 0;
        color: #637789;
        line-height: 1.5;
        font-size: 14px;
    }
    .wallet-history-list {
        display: flex;
        flex-direction: column;
        gap: 10px;
    }
    .wallet-transaction {
        display: grid;
        grid-template-columns: minmax(0, 1fr) auto;
        gap: 16px;
        align-items: center;
        padding: 15px;
        border-radius: 15px;
        border: 1px solid #e0ebf0;
        background: #fbfdfe;
    }
    .wallet-transaction-main {
        min-width: 0;
        display: flex;
        align-items: center;
        gap: 12px;
    }
    .wallet-trans-icon {
        width: 44px;
        height: 44px;
        border-radius: 14px;
        display: grid;
        place-items: center;
        flex-shrink: 0;
        color: #096a73;
        background: #e8f8f6;
    }
    .wallet-trans-icon.payment {
        color: #be123c;
        background: #fff1f2;
    }
    .wallet-trans-icon.refund {
        color: #047857;
        background: #ecfdf5;
    }
    .wallet-trans-icon.deposit {
        color: #b45309;
        background: #fffbeb;
    }
    .wallet-trans-icon.withdraw {
        color: #475569;
        background: #f1f5f9;
    }
    .wallet-trans-copy {
        min-width: 0;
    }
    .wallet-trans-topline {
        display: flex;
        align-items: center;
        flex-wrap: wrap;
        gap: 8px;
        margin-bottom: 4px;
    }
    .wallet-trans-label {
        display: inline-flex;
        align-items: center;
        min-height: 24px;
        border-radius: 999px;
        padding: 0 9px;
        background: #eef6f7;
        color: #096a73;
        font-size: 11px;
        font-weight: 900;
    }
    .wallet-trans-desc {
        color: #10283d;
        font-weight: 800;
        line-height: 1.38;
        overflow-wrap: anywhere;
    }
    .wallet-trans-date {
        color: #718496;
        font-size: 12px;
        font-weight: 700;
    }
    .wallet-order-link {
        color: #096a73;
        font-weight: 900;
        text-decoration: none;
    }
    .wallet-order-link:hover {
        text-decoration: underline;
        text-underline-offset: 3px;
    }
    .wallet-trans-amount {
        white-space: nowrap;
        font-size: 17px;
        font-weight: 950;
        font-variant-numeric: tabular-nums;
    }
    .wallet-trans-amount.positive {
        color: #047857;
    }
    .wallet-trans-amount.negative {
        color: #be123c;
    }
    .wallet-empty-state {
        min-height: 220px;
        display: grid;
        place-items: center;
        text-align: center;
        color: #637789;
        border: 1px dashed #c9d9e1;
        border-radius: 16px;
        background: #f8fbfc;
        padding: 26px;
    }
    .wallet-empty-state i {
        display: grid;
        place-items: center;
        width: 58px;
        height: 58px;
        margin: 0 auto 12px;
        border-radius: 20px;
        background: #eef8f8;
        color: #096a73;
        font-size: 24px;
    }
    .wallet-modal {
        position: fixed;
        inset: 0;
        z-index: 200000;
        display: none;
        align-items: center;
        justify-content: center;
        padding: 18px;
        background: rgba(8, 28, 46, .58);
        backdrop-filter: blur(5px);
    }
    .wallet-modal.show {
        display: flex;
    }
    .wallet-modal-card {
        width: min(100%, 460px);
        border-radius: 18px;
        background: #fff;
        box-shadow: 0 24px 70px rgba(8, 28, 46, .28);
        border: 1px solid #d8e6ec;
        overflow: hidden;
    }
    .wallet-modal-head {
        display: flex;
        justify-content: space-between;
        gap: 12px;
        align-items: flex-start;
        padding: 20px 20px 0;
    }
    .wallet-modal-head h3 {
        margin: 0;
        color: #081c2e;
        font-size: 22px;
        font-weight: 900;
    }
    .wallet-modal-close {
        width: 40px;
        height: 40px;
        border-radius: 12px;
        border: 1px solid #d8e6ec;
        background: #f8fbfc;
        color: #31475a;
        cursor: pointer;
    }
    .wallet-modal-body {
        padding: 16px 20px 20px;
        color: #536b7d;
        line-height: 1.6;
    }
    .wallet-modal-note {
        display: flex;
        gap: 10px;
        padding: 13px;
        margin: 14px 0;
        border-radius: 14px;
        background: #fff7ed;
        color: #9a3412;
        border: 1px solid #fed7aa;
        font-weight: 750;
    }
    .wallet-modal-actions {
        display: flex;
        gap: 10px;
        justify-content: flex-end;
        padding: 0 20px 20px;
    }
    body.wallet-modal-open {
        overflow: hidden;
    }

    @media (max-width: 980px) {
        .customer-wallet-hero,
        .wallet-utility-grid {
            grid-template-columns: 1fr;
        }
        .wallet-stat-grid {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }
    }
    @media (max-width: 640px) {
        .customer-wallet-page {
            width: min(100% - 20px, 1180px);
            margin-top: 18px;
        }
        .wallet-hero-copy,
        .wallet-balance-panel,
        .wallet-history-section,
        .wallet-usage-card {
            border-radius: 14px;
            padding: 18px;
        }
        .wallet-balance-footer,
        .wallet-stat-grid,
        .wallet-usage-list {
            grid-template-columns: 1fr;
        }
        .wallet-section-head {
            flex-direction: column;
        }
        .wallet-transaction {
            grid-template-columns: 1fr;
            align-items: flex-start;
        }
        .wallet-trans-amount {
            justify-self: flex-start;
            padding-left: 56px;
        }
        .wallet-hero-actions,
        .wallet-modal-actions {
            flex-direction: column;
        }
        .wallet-action {
            width: 100%;
        }
    }
</style>

<main class="customer-wallet-page">
    <section class="customer-wallet-hero" aria-label="Tổng quan ví KoiPay">
        <div class="wallet-hero-copy">
            <div>
                <span class="wallet-eyebrow"><i class="fas fa-wallet" aria-hidden="true"></i> KoiPay Wallet</span>
                <h1>Ví KoiPay của tôi</h1>
                <p><?= htmlspecialchars($walletSubtitle) ?> Ví giúp bạn thanh toán nhanh trong cửa hàng KoiCareS và xem lại toàn bộ biến động số dư.</p>
            </div>
            <div class="wallet-hero-actions">
                <button type="button" class="wallet-action primary" onclick="openTopupModal()">
                    <i class="fas fa-plus" aria-hidden="true"></i> Nạp tiền
                </button>
                <a class="wallet-action secondary" href="/HeThongChamSocCaKoi/frontend/customer/shopping/orders.php">
                    <i class="fas fa-box-open" aria-hidden="true"></i> Đơn hàng của tôi
                </a>
                <a class="wallet-action secondary" href="/HeThongChamSocCaKoi/frontend/customer/shopping/wishlist.php">
                    <i class="far fa-heart" aria-hidden="true"></i> Yêu thích
                </a>
            </div>
        </div>

        <article class="wallet-balance-panel">
            <div class="wallet-balance-top">
                <div>
                    <p class="wallet-balance-label"><?= htmlspecialchars($walletTitle) ?></p>
                    <div class="wallet-amount"><?= number_format($balance, 0, ',', '.') ?> <small>đ</small></div>
                </div>
                <div class="wallet-card-mark" aria-hidden="true"><i class="fas fa-shield-halved"></i></div>
            </div>
            <div class="wallet-balance-note">
                Xin chào, <strong><?= htmlspecialchars($fullName) ?></strong>. Số dư này có thể dùng để thanh toán đơn hàng bằng KoiPay nếu đủ tiền tại bước checkout.
            </div>
            <div class="wallet-balance-footer">
                <div class="wallet-mini-metric">
                    <span>Giao dịch gần nhất</span>
                    <strong><?= htmlspecialchars($lastTransactionAt) ?></strong>
                </div>
                <div class="wallet-mini-metric">
                    <span>Trạng thái ví</span>
                    <strong>Sẵn sàng thanh toán</strong>
                </div>
            </div>
        </article>
    </section>

    <section class="wallet-stat-grid" aria-label="Chỉ số ví KoiPay">
        <article class="wallet-stat-card">
            <div class="stat-icon"><i class="fas fa-cart-shopping" aria-hidden="true"></i></div>
            <div>
                <span>Đã thanh toán</span>
                <strong><?= walletFormatMoney($totalPayment ?: $totalOut) ?></strong>
            </div>
        </article>
        <article class="wallet-stat-card">
            <div class="stat-icon"><i class="fas fa-rotate-left" aria-hidden="true"></i></div>
            <div>
                <span>Đã hoàn về ví</span>
                <strong><?= walletFormatMoney($totalRefund) ?></strong>
            </div>
        </article>
        <article class="wallet-stat-card">
            <div class="stat-icon"><i class="fas fa-coins" aria-hidden="true"></i></div>
            <div>
                <span>Koi xu đánh giá</span>
                <strong><?= number_format($rewardCoins, 0, ',', '.') ?></strong>
            </div>
        </article>
        <article class="wallet-stat-card">
            <div class="stat-icon"><i class="fas fa-calendar-days" aria-hidden="true"></i></div>
            <div>
                <span>Chi trong tháng</span>
                <strong><?= walletFormatMoney($monthOut) ?></strong>
            </div>
        </article>
    </section>

    <section class="wallet-utility-grid">
        <article class="wallet-usage-card">
            <h2 class="wallet-section-title"><i class="fas fa-circle-check" aria-hidden="true"></i> KoiPay dùng để làm gì?</h2>
            <ul class="wallet-usage-list">
                <li><strong>Thanh toán nhanh</strong>Chọn KoiPay ở bước checkout nếu ví đủ số dư.</li>
                <li><strong>Nhận hoàn tiền</strong>Tiền hoàn từ khiếu nại hoặc hủy đơn sẽ quay về ví.</li>
                <li><strong>Tích Koi xu</strong>Đánh giá đơn hoàn thành để nhận thưởng trực tiếp vào ví.</li>
            </ul>
        </article>
        <article class="wallet-usage-card">
            <h2 class="wallet-section-title"><i class="fas fa-lock" aria-hidden="true"></i> An toàn giao dịch</h2>
            <p style="margin:0;color:#5f7285;line-height:1.65;">
                Mỗi biến động ví đều được lưu với thời gian, loại giao dịch và mã đơn liên quan. Khi thanh toán bằng KoiPay, hệ thống kiểm tra số dư trước khi trừ tiền và ghi nhận lịch sử ngay sau khi thành công.
            </p>
        </article>
    </section>

    <section class="wallet-history-section" aria-label="Lịch sử giao dịch ví">
        <div class="wallet-section-head">
            <div>
                <h2>Lịch sử giao dịch</h2>
                <p><?= number_format($transactionCount, 0, ',', '.') ?> giao dịch gần đây, sắp xếp mới nhất trước.</p>
            </div>
        </div>

        <?php if (empty($transactions)): ?>
            <div class="wallet-empty-state">
                <div>
                    <i class="fas fa-file-invoice-dollar" aria-hidden="true"></i>
                    <strong>Chưa có giao dịch nào</strong>
                    <div>Khi bạn thanh toán bằng KoiPay, nhận hoàn tiền hoặc nhận Koi xu, lịch sử sẽ xuất hiện tại đây.</div>
                </div>
            </div>
        <?php else: ?>
            <div class="wallet-history-list">
                <?php foreach ($transactions as $trans): ?>
                    <?php
                        $type = (string)$trans['Type'];
                        $meta = walletTransactionMeta($type, $table);
                        $amountClass = $meta['positive'] ? 'positive' : 'negative';
                    ?>
                    <article class="wallet-transaction">
                        <div class="wallet-transaction-main">
                            <div class="wallet-trans-icon <?= htmlspecialchars($meta['tone']) ?>">
                                <i class="fas <?= htmlspecialchars($meta['icon']) ?>" aria-hidden="true"></i>
                            </div>
                            <div class="wallet-trans-copy">
                                <div class="wallet-trans-topline">
                                    <span class="wallet-trans-label"><?= htmlspecialchars(walletTransactionLabel($type)) ?></span>
                                    <?php if (!empty($trans['OrderID'])): ?>
                                        <a class="wallet-order-link" href="<?= $orderDetailUrl . (int)$trans['OrderID'] ?>">Đơn #<?= (int)$trans['OrderID'] ?></a>
                                    <?php endif; ?>
                                </div>
                                <div class="wallet-trans-desc"><?= htmlspecialchars($trans['Description'] ?: walletTransactionLabel($type)) ?></div>
                                <div class="wallet-trans-date"><?= date('H:i - d/m/Y', strtotime($trans['CreatedAt'])) ?></div>
                            </div>
                        </div>
                        <div class="wallet-trans-amount <?= $amountClass ?>">
                            <?= htmlspecialchars($meta['sign']) ?> <?= walletFormatMoney($trans['Amount']) ?>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
</main>

<div id="topupModal" class="wallet-modal" role="dialog" aria-modal="true" aria-labelledby="topupModalTitle">
    <div class="wallet-modal-card">
        <div class="wallet-modal-head">
            <h3 id="topupModalTitle">Nạp tiền vào KoiPay</h3>
            <button type="button" class="wallet-modal-close" onclick="closeTopupModal()" aria-label="Đóng">
                <i class="fas fa-times" aria-hidden="true"></i>
            </button>
        </div>
        <div class="wallet-modal-body">
            <p>Chức năng nạp tiền trực tiếp đang được kiểm thử trước khi mở chính thức để đảm bảo đối soát chính xác.</p>
            <div class="wallet-modal-note">
                <i class="fas fa-circle-info" aria-hidden="true"></i>
                <span>Hiện ví vẫn tự ghi nhận hoàn tiền, thưởng Koi xu và các giao dịch được hệ thống xác nhận.</span>
            </div>
            <p>Khi nạp tiền được mở, bạn sẽ có thể chọn VietQR hoặc VNPay ngay trong màn hình này.</p>
        </div>
        <div class="wallet-modal-actions">
            <a class="wallet-action secondary" href="/HeThongChamSocCaKoi/frontend/customer/shopping/products.php">Tiếp tục mua sắm</a>
            <button type="button" class="wallet-action primary" onclick="closeTopupModal()">Đã hiểu</button>
        </div>
    </div>
</div>

<script>
    function openTopupModal() {
        document.getElementById('topupModal')?.classList.add('show');
        document.body.classList.add('wallet-modal-open');
    }

    function closeTopupModal() {
        document.getElementById('topupModal')?.classList.remove('show');
        document.body.classList.remove('wallet-modal-open');
    }

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') closeTopupModal();
    });

    document.getElementById('topupModal')?.addEventListener('click', function (event) {
        if (event.target === this) closeTopupModal();
    });
</script>

<?php include '../../includes/footer.php'; ?>
