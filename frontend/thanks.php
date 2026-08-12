<?php
require_once "../includes/db.php";
session_start();

$orderID = (int)($_GET['orderCode'] ?? $_GET['order'] ?? 0);
$requestStatus = strtoupper(trim((string)($_GET['status'] ?? '')));
$requestCode = trim((string)($_GET['code'] ?? ''));

function e($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function formatMoneyVnd($amount): string
{
    return number_format((float)$amount, 0, ',', '.') . ' đ';
}

function formatDateTimeVi($value): string
{
    if (empty($value)) {
        return '-';
    }
    $timestamp = strtotime((string)$value);
    if (!$timestamp) {
        return '-';
    }
    return date('H:i - d/m/Y', $timestamp);
}

function paymentMethodLabel($method): string
{
    $normalized = strtolower(trim((string)$method));
    $labels = [
        'koipay' => 'Ví KoiPay',
        'vietqr' => 'VietQR / PayOS',
        'vnpay' => 'VNPay',
        'free' => 'Miễn phí',
        'vnpayqr' => 'VNPay',
    ];
    return $labels[$normalized] ?? (trim((string)$method) !== '' ? strtoupper((string)$method) : 'Đang cập nhật');
}

function paymentStatusLabel($status): string
{
    $normalized = strtoupper(trim((string)$status));
    $labels = [
        'PENDING' => 'Đang chờ',
        'PAID' => 'Đã thanh toán',
        'FAILED' => 'Thất bại',
        'CANCELLED' => 'Đã hủy',
    ];
    return $labels[$normalized] ?? ($normalized !== '' ? $normalized : 'Đang cập nhật');
}

function orderStatusLabel($status): string
{
    $normalized = strtolower(trim((string)$status));
    $labels = [
        'pending' => 'Chờ xử lý',
        'processing' => 'Shop đang chuẩn bị hàng',
        'shipped' => 'Đang vận chuyển',
        'delivered' => 'Đã giao đến người nhận',
        'completed' => 'Hoàn thành',
        'cancelled' => 'Đã hủy',
        'dispute' => 'Đang khiếu nại',
        'adminreview' => 'Chờ admin xử lý',
        'refunded' => 'Đã hoàn tiền',
    ];
    return $labels[$normalized] ?? (trim((string)$status) !== '' ? (string)$status : 'Đang cập nhật');
}

$order = null;
$payment = null;
$itemStats = ['LineCount' => 0, 'ItemCount' => 0];
$orderItems = [];

if ($orderID > 0) {
    $stmt = $conn->prepare("
        SELECT
            o.OrderID,
            o.UserID,
            o.OrderDate,
            o.Status,
            o.PaymentStatus,
            o.PaymentMethod,
            o.TotalAmount,
            o.ReceiverName,
            o.ReceiverPhone,
            o.ReceiverAddress,
            u.FullName
        FROM Orders o
        JOIN Users u ON u.UserID = o.UserID
        WHERE o.OrderID = ?
        LIMIT 1
    ");
    $stmt->bind_param("i", $orderID);
    $stmt->execute();
    $order = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($order) {
        $stmt = $conn->prepare("
            SELECT PaymentStatus, PaymentMethod, Provider, PaymentDate, PaidAt, Amount, GatewayTxnId, Reference, Bank
            FROM Payment
            WHERE OrderID = ?
            ORDER BY PaymentID DESC
            LIMIT 1
        ");
        $stmt->bind_param("i", $orderID);
        $stmt->execute();
        $payment = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        $stmt = $conn->prepare("
            SELECT COUNT(*) AS LineCount, COALESCE(SUM(Quantity), 0) AS ItemCount
            FROM OrderDetail
            WHERE OrderID = ?
        ");
        $stmt->bind_param("i", $orderID);
        $stmt->execute();
        $stats = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if ($stats) {
            $itemStats = $stats;
        }

        $stmt = $conn->prepare("
            SELECT
                p.Name AS ProductName,
                od.Quantity,
                od.VariantNameSnapshot,
                od.SkuSnapshot
            FROM OrderDetail od
            JOIN Product p ON p.ProductID = od.ProductID
            WHERE od.OrderID = ?
            ORDER BY od.OrderDetailID ASC
            LIMIT 4
        ");
        $stmt->bind_param("i", $orderID);
        $stmt->execute();
        $result = $stmt->get_result();
        while ($row = $result->fetch_assoc()) {
            $orderItems[] = $row;
        }
        $stmt->close();
    }
}

$hasOrder = is_array($order);

if (!$hasOrder) {
    http_response_code($orderID > 0 ? 404 : 400);
}

$paymentStatusUpper = strtoupper((string)($order['PaymentStatus'] ?? ''));
if ($hasOrder && $paymentStatusUpper === 'PAID') {
    $state = 'success';
} elseif ($hasOrder && $paymentStatusUpper === 'CANCELLED') {
    $state = 'cancelled';
} elseif (($hasOrder && $paymentStatusUpper === 'FAILED') || $requestStatus === 'FAILED' || ($requestCode !== '' && $requestCode !== '00' && $requestStatus !== 'PAID')) {
    $state = 'failed';
} elseif ($requestStatus === 'CANCELLED') {
    $state = 'cancelled';
} elseif (!$hasOrder) {
    $state = 'failed';
} else {
    $state = 'pending';
}

$customerName = trim((string)($order['FullName'] ?? 'bạn'));
$orderStatusText = orderStatusLabel($order['Status'] ?? '');
$paymentStatusText = paymentStatusLabel($order['PaymentStatus'] ?? ($requestStatus ?: 'PENDING'));
$methodSource = $order['PaymentMethod'] ?? ($payment['Provider'] ?? ($payment['PaymentMethod'] ?? ''));
$paymentMethodText = paymentMethodLabel($methodSource);
$reference = trim((string)($payment['Reference'] ?? $payment['GatewayTxnId'] ?? ''));
$remainingProductLines = max(0, (int)$itemStats['LineCount'] - count($orderItems));

$stateMeta = [
    'success' => [
        'icon' => 'fa-circle-check',
        'eyebrow' => 'Thanh toán đã xác nhận',
        'title' => 'Thanh toán thành công',
        'lead' => "Cảm ơn {$customerName}. Đơn hàng của bạn đã được ghi nhận và chuyển sang bước xử lý.",
        'badge' => 'Đã thanh toán',
        'notice' => 'Shop sẽ chuẩn bị hàng theo đúng trạng thái đơn. Bạn có thể theo dõi vận chuyển trong trang chi tiết đơn hàng.',
    ],
    'pending' => [
        'icon' => 'fa-clock',
        'eyebrow' => 'Đang đồng bộ thanh toán',
        'title' => 'Đang xác nhận giao dịch',
        'lead' => 'Cổng thanh toán đang gửi kết quả về KoiCareS. Trạng thái có thể mất vài phút để cập nhật.',
        'badge' => 'Đang xử lý',
        'notice' => 'Nếu tài khoản đã bị trừ tiền nhưng trạng thái chưa đổi, hãy kiểm tra lại sau vài phút hoặc liên hệ hỗ trợ với mã đơn.',
    ],
    'failed' => [
        'icon' => 'fa-circle-exclamation',
        'eyebrow' => 'Giao dịch chưa hoàn tất',
        'title' => $hasOrder ? 'Thanh toán chưa thành công' : 'Không thể hiển thị kết quả',
        'lead' => $hasOrder
            ? 'Giao dịch hiện chưa được ghi nhận là đã thanh toán. Bạn có thể kiểm tra lại đơn hoặc chọn phương thức khác.'
            : 'Trang kết quả cần mã đơn hàng hợp lệ. Vui lòng mở lại từ mục đơn hàng để kiểm tra trạng thái mới nhất.',
        'badge' => 'Cần kiểm tra',
        'notice' => 'Trong trường hợp tiền đã bị trừ, hãy giữ lại mã giao dịch và liên hệ KoiCareS để được đối soát.',
    ],
    'cancelled' => [
        'icon' => 'fa-ban',
        'eyebrow' => 'Thanh toán đã hủy',
        'title' => 'Giao dịch đã được hủy',
        'lead' => 'Bạn đã rời khỏi cổng thanh toán hoặc giao dịch không được hoàn tất. Đơn hàng có thể đặt lại khi cần.',
        'badge' => 'Đã hủy',
        'notice' => 'Nếu đây là thao tác nhầm, bạn có thể quay lại cửa hàng và tạo đơn mới với phương thức thanh toán phù hợp.',
    ],
];

$meta = $stateMeta[$state];
$orderDetailUrl = $hasOrder
    ? '/HeThongChamSocCaKoi/frontend/customer/shopping/order_detail.php?id=' . (int)$order['OrderID']
    : '/HeThongChamSocCaKoi/frontend/customer/shopping/orders.php';

$timeline = [
    'success' => [
        ['done', 'Đã xác nhận thanh toán', 'Số tiền đã được ghi nhận trong hệ thống KoiCareS.'],
        ['active', 'Shop chuẩn bị hàng', 'Đơn hiện ở trạng thái ' . $orderStatusText . '.'],
        ['upcoming', 'Theo dõi vận chuyển', 'Thông tin vận chuyển sẽ xuất hiện khi shop bàn giao đơn.'],
    ],
    'pending' => [
        ['active', 'Đang nhận kết quả', 'KoiCareS đang chờ tín hiệu cuối từ cổng thanh toán.'],
        ['upcoming', 'Tự động cập nhật đơn', 'Khi xác nhận thành công, đơn sẽ chuyển sang bước shop xử lý.'],
        ['upcoming', 'Đối soát khi cần', 'Liên hệ hỗ trợ nếu trạng thái không đổi sau vài phút.'],
    ],
    'failed' => [
        ['active', 'Chưa ghi nhận thanh toán', 'Giao dịch hiện chưa đủ điều kiện để xử lý đơn.'],
        ['upcoming', 'Kiểm tra đơn hàng', 'Mở trang chi tiết để xem trạng thái mới nhất của đơn.'],
        ['upcoming', 'Thanh toán lại khi cần', 'Bạn có thể đặt lại đơn hoặc chọn phương thức thanh toán khác.'],
    ],
    'cancelled' => [
        ['active', 'Đã rời cổng thanh toán', 'Giao dịch không được hoàn tất tại cổng thanh toán.'],
        ['upcoming', 'Đơn đã được cập nhật', 'Hệ thống sẽ không xử lý giao hàng cho giao dịch đã hủy.'],
        ['upcoming', 'Mua lại khi cần', 'Quay lại cửa hàng để tạo đơn mới bất kỳ lúc nào.'],
    ],
][$state];
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <title><?= e($meta['title']) ?> - KoiCareS</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        :root {
            --ink: #0f172a;
            --muted: #64748b;
            --line: #dbe6ef;
            --surface: #ffffff;
            --soft: #f6fafc;
            --navy: #081827;
            --teal: #0f9baa;
            --orange: #ff6b1a;
            --success: #12a66a;
            --warning: #d88b00;
            --danger: #d83b3b;
            --shadow: 0 24px 70px rgba(8, 24, 39, .14);
        }

        * { box-sizing: border-box; }

        body {
            margin: 0;
            min-height: 100vh;
            color: var(--ink);
            font-family: "Inter", "Segoe UI", Arial, sans-serif;
            background:
                linear-gradient(135deg, rgba(8, 24, 39, .07), rgba(15, 155, 170, .08)),
                radial-gradient(circle at 14% 18%, rgba(255, 107, 26, .18), transparent 28%),
                #eef6f8;
        }

        a { color: inherit; }

        .result-page {
            min-height: 100vh;
            padding: 32px 18px;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .result-shell {
            width: min(1120px, 100%);
        }

        .brand-line {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 16px;
            margin-bottom: 16px;
            color: #385267;
        }

        .brand-mark {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            font-weight: 900;
            letter-spacing: .01em;
            color: var(--navy);
        }

        .brand-mark span:first-child {
            width: 38px;
            height: 38px;
            border-radius: 12px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            color: #fff;
            background: linear-gradient(135deg, var(--orange), var(--teal));
            box-shadow: 0 12px 24px rgba(255, 107, 26, .23);
        }

        .secure-note {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            font-size: 13px;
            font-weight: 700;
        }

        .result-grid {
            display: grid;
            grid-template-columns: minmax(0, 1.45fr) minmax(330px, .85fr);
            gap: 18px;
        }

        .panel {
            background: rgba(255, 255, 255, .94);
            border: 1px solid rgba(148, 163, 184, .34);
            border-radius: 24px;
            box-shadow: var(--shadow);
        }

        .main-panel {
            position: relative;
            overflow: hidden;
            padding: clamp(24px, 4vw, 42px);
        }

        .main-panel::before {
            content: "";
            position: absolute;
            inset: 0 0 auto;
            height: 8px;
            background: linear-gradient(90deg, var(--state), var(--orange));
        }

        .state-success { --state: var(--success); }
        .state-pending { --state: var(--warning); }
        .state-failed,
        .state-cancelled { --state: var(--danger); }

        .status-heading {
            display: grid;
            grid-template-columns: auto minmax(0, 1fr);
            gap: 18px;
            align-items: center;
        }

        .status-icon {
            width: 74px;
            height: 74px;
            border-radius: 22px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            color: #fff;
            background: linear-gradient(135deg, var(--state), #0b7280);
            box-shadow: 0 18px 36px color-mix(in srgb, var(--state) 30%, transparent);
            font-size: 32px;
        }

        .eyebrow {
            margin: 0 0 8px;
            color: var(--state);
            font-size: 12px;
            font-weight: 900;
            letter-spacing: .09em;
            text-transform: uppercase;
        }

        h1 {
            margin: 0;
            font-size: clamp(30px, 3.5vw, 42px);
            line-height: 1.05;
            letter-spacing: 0;
        }

        .lead {
            max-width: 720px;
            margin: 16px 0 0;
            color: #41566d;
            font-size: 16px;
            line-height: 1.65;
        }

        .notice-card {
            margin-top: 24px;
            padding: 16px 18px;
            border: 1px solid color-mix(in srgb, var(--state) 22%, var(--line));
            border-radius: 18px;
            background: color-mix(in srgb, var(--state) 8%, #fff);
            color: #334155;
            display: flex;
            align-items: flex-start;
            gap: 12px;
            line-height: 1.55;
        }

        .notice-card i {
            margin-top: 4px;
            color: var(--state);
        }

        .steps {
            margin-top: 26px;
            display: grid;
            gap: 12px;
        }

        .step {
            display: grid;
            grid-template-columns: 34px minmax(0, 1fr);
            gap: 12px;
            align-items: flex-start;
            padding: 14px;
            border: 1px solid var(--line);
            border-radius: 18px;
            background: #fff;
        }

        .step-dot {
            width: 34px;
            height: 34px;
            border-radius: 999px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            background: #eaf1f5;
            color: #7890a4;
            font-size: 13px;
        }

        .step.done .step-dot,
        .step.active .step-dot {
            background: var(--state);
            color: #fff;
        }

        .step strong {
            display: block;
            font-size: 15px;
            margin-bottom: 4px;
        }

        .step p {
            margin: 0;
            color: var(--muted);
            line-height: 1.5;
            font-size: 14px;
        }

        .actions {
            display: flex;
            flex-wrap: wrap;
            gap: 12px;
            margin-top: 28px;
        }

        .btn {
            min-height: 48px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 9px;
            border-radius: 14px;
            padding: 12px 18px;
            font-weight: 850;
            text-decoration: none;
            border: 1px solid transparent;
            transition: transform .18s ease, box-shadow .18s ease, background .18s ease;
            overflow-wrap: anywhere;
        }

        .btn:hover {
            transform: translateY(-1px);
        }

        .btn-primary {
            color: #fff;
            background: linear-gradient(135deg, var(--navy), #0b7280);
            box-shadow: 0 18px 36px rgba(8, 24, 39, .22);
        }

        .btn-secondary {
            color: var(--navy);
            background: #fff;
            border-color: #cbd8e3;
        }

        .side-panel {
            padding: 22px;
            display: grid;
            align-content: start;
            gap: 16px;
        }

        .summary-title {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
        }

        .summary-title h2 {
            margin: 0;
            font-size: 18px;
        }

        .status-pill {
            display: inline-flex;
            align-items: center;
            gap: 7px;
            min-height: 32px;
            padding: 6px 10px;
            border-radius: 999px;
            color: var(--state);
            background: color-mix(in srgb, var(--state) 10%, #fff);
            border: 1px solid color-mix(in srgb, var(--state) 28%, var(--line));
            font-size: 12px;
            font-weight: 900;
            white-space: nowrap;
        }

        .summary-list {
            display: grid;
            gap: 10px;
        }

        .summary-row {
            display: grid;
            grid-template-columns: minmax(110px, .82fr) minmax(0, 1fr);
            gap: 12px;
            align-items: start;
            padding-bottom: 10px;
            border-bottom: 1px solid #edf2f6;
        }

        .summary-row:last-child {
            border-bottom: 0;
            padding-bottom: 0;
        }

        .summary-row span:first-child {
            color: var(--muted);
            font-size: 13px;
        }

        .summary-row strong {
            text-align: right;
            font-size: 14px;
            overflow-wrap: anywhere;
        }

        .summary-row.total strong {
            color: #be123c;
            font-size: 22px;
        }

        .summary-row.product-row {
            grid-template-columns: 1fr;
            gap: 8px;
        }

        .product-summary {
            display: grid;
            gap: 8px;
        }

        .product-line {
            display: grid;
            grid-template-columns: minmax(0, 1fr) auto;
            gap: 10px;
            align-items: start;
            padding: 10px;
            border: 1px solid #e1edf5;
            border-radius: 12px;
            background: #f7fbfd;
        }

        .product-name {
            color: var(--ink);
            font-size: 14px;
            font-weight: 900;
            line-height: 1.4;
            overflow-wrap: anywhere;
        }

        .product-meta {
            margin-top: 3px;
            color: var(--muted);
            font-size: 12px;
            line-height: 1.4;
            overflow-wrap: anywhere;
        }

        .product-qty {
            min-width: 34px;
            min-height: 28px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            border-radius: 999px;
            background: #e6f7f5;
            color: #087b7d;
            font-size: 12px;
            font-weight: 950;
            white-space: nowrap;
        }

        .product-more {
            color: var(--muted);
            font-size: 12px;
            font-weight: 800;
            text-align: right;
        }

        .support-card {
            border-radius: 18px;
            padding: 16px;
            color: #fff;
            background: linear-gradient(135deg, #0c2438, #0d7d88);
        }

        .support-card h3 {
            margin: 0 0 8px;
            font-size: 16px;
        }

        .support-card p {
            margin: 0;
            color: rgba(255, 255, 255, .82);
            line-height: 1.55;
            font-size: 14px;
        }

        .support-phone {
            margin-top: 12px;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            font-size: 18px;
            font-weight: 950;
        }

        .fine-print {
            margin: 14px 0 0;
            color: #698093;
            font-size: 12px;
            line-height: 1.6;
            text-align: center;
        }

        @media (max-width: 860px) {
            .result-page {
                align-items: flex-start;
                padding: 18px 12px 28px;
            }

            .brand-line {
                align-items: flex-start;
                flex-direction: column;
            }

            .result-grid {
                grid-template-columns: 1fr;
            }

        }

        @media (max-width: 540px) {
            .main-panel,
            .side-panel {
                border-radius: 18px;
                padding: 18px;
            }

            .status-heading {
                grid-template-columns: 1fr;
            }

            .status-icon {
                width: 62px;
                height: 62px;
                border-radius: 18px;
                font-size: 27px;
            }

            .actions,
            .btn {
                width: 100%;
            }

            .summary-title {
                align-items: flex-start;
                flex-direction: column;
            }

            .summary-row {
                grid-template-columns: 1fr;
                gap: 4px;
            }

            .summary-row strong {
                text-align: left;
            }
        }

        @media (prefers-reduced-motion: reduce) {
            *, *::before, *::after {
                transition: none !important;
                scroll-behavior: auto !important;
            }
        }
    </style>
</head>
<body>
<main class="result-page state-<?= e($state) ?>">
    <div class="result-shell">
        <div class="brand-line">
            <div class="brand-mark">
                <span><i class="fa-solid fa-shield-heart" aria-hidden="true"></i></span>
                <span>KoiCareS Marketplace</span>
            </div>
            <div class="secure-note">
                <i class="fa-solid fa-lock" aria-hidden="true"></i>
                Kết quả thanh toán được đối soát theo dữ liệu đơn hàng
            </div>
        </div>

        <div class="result-grid">
            <section class="panel main-panel" aria-labelledby="payment-result-title">
                <div class="status-heading">
                    <div class="status-icon">
                        <i class="fa-solid <?= e($meta['icon']) ?>" aria-hidden="true"></i>
                    </div>
                    <div>
                        <p class="eyebrow"><?= e($meta['eyebrow']) ?></p>
                        <h1 id="payment-result-title"><?= e($meta['title']) ?></h1>
                    </div>
                </div>

                <p class="lead"><?= e($meta['lead']) ?></p>

                <div class="notice-card">
                    <i class="fa-solid fa-circle-info" aria-hidden="true"></i>
                    <div><?= e($meta['notice']) ?></div>
                </div>

                <div class="steps" aria-label="Các bước tiếp theo">
                    <?php foreach ($timeline as $step): ?>
                        <div class="step <?= e($step[0]) ?>">
                            <span class="step-dot">
                                <?php if ($step[0] === 'done'): ?>
                                    <i class="fa-solid fa-check" aria-hidden="true"></i>
                                <?php elseif ($step[0] === 'active'): ?>
                                    <i class="fa-solid fa-arrow-right" aria-hidden="true"></i>
                                <?php else: ?>
                                    <i class="fa-solid fa-circle" aria-hidden="true"></i>
                                <?php endif; ?>
                            </span>
                            <div>
                                <strong><?= e($step[1]) ?></strong>
                                <p><?= e($step[2]) ?></p>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>

                <div class="actions">
                    <a class="btn btn-primary" href="<?= e($orderDetailUrl) ?>">
                        <i class="fa-solid fa-box-open" aria-hidden="true"></i>
                        <?= $hasOrder ? 'Theo dõi đơn hàng' : 'Kiểm tra đơn hàng' ?>
                    </a>
                    <a class="btn btn-secondary" href="/HeThongChamSocCaKoi/frontend/customer/shopping/products.php">
                        <i class="fa-solid fa-store" aria-hidden="true"></i>
                        Tiếp tục mua sắm
                    </a>
                    <?php if ($state === 'pending' && $hasOrder): ?>
                        <a class="btn btn-secondary" href="/HeThongChamSocCaKoi/frontend/thanks.php?orderCode=<?= (int)$order['OrderID'] ?>">
                            <i class="fa-solid fa-rotate-right" aria-hidden="true"></i>
                            Làm mới trạng thái
                        </a>
                    <?php endif; ?>
                </div>
            </section>

            <aside class="panel side-panel" aria-label="Tóm tắt đơn hàng">
                <div class="summary-title">
                    <h2>Tóm tắt giao dịch</h2>
                    <span class="status-pill">
                        <i class="fa-solid fa-circle" aria-hidden="true"></i>
                        <?= e($meta['badge']) ?>
                    </span>
                </div>

                <div class="summary-list">
                    <div class="summary-row">
                        <span>Mã đơn</span>
                        <strong><?= $hasOrder ? '#' . (int)$order['OrderID'] : 'Không có' ?></strong>
                    </div>
                    <div class="summary-row total">
                        <span>Tổng thanh toán</span>
                        <strong><?= $hasOrder ? e(formatMoneyVnd($order['TotalAmount'])) : '-' ?></strong>
                    </div>
                    <div class="summary-row">
                        <span>Phương thức</span>
                        <strong><?= e($hasOrder ? $paymentMethodText : 'Chưa xác định') ?></strong>
                    </div>
                    <div class="summary-row">
                        <span>Thanh toán</span>
                        <strong><?= e($paymentStatusText) ?></strong>
                    </div>
                    <div class="summary-row">
                        <span>Trạng thái đơn</span>
                        <strong><?= e($hasOrder ? $orderStatusText : 'Không xác định') ?></strong>
                    </div>
                    <div class="summary-row">
                        <span>Thời gian đặt</span>
                        <strong><?= e($hasOrder ? formatDateTimeVi($order['OrderDate']) : '-') ?></strong>
                    </div>
                    <div class="summary-row product-row">
                        <span>Sản phẩm</span>
                        <?php if ($hasOrder && !empty($orderItems)): ?>
                            <div class="product-summary">
                                <?php foreach ($orderItems as $item): ?>
                                    <?php
                                    $variantText = trim((string)($item['VariantNameSnapshot'] ?? ''));
                                    $skuText = trim((string)($item['SkuSnapshot'] ?? ''));
                                    $metaParts = [];
                                    if ($variantText !== '') {
                                        $metaParts[] = $variantText;
                                    }
                                    if ($skuText !== '') {
                                        $metaParts[] = 'SKU: ' . $skuText;
                                    }
                                    ?>
                                    <div class="product-line">
                                        <div>
                                            <div class="product-name"><?= e($item['ProductName']) ?></div>
                                            <?php if (!empty($metaParts)): ?>
                                                <div class="product-meta"><?= e(implode(' · ', $metaParts)) ?></div>
                                            <?php endif; ?>
                                        </div>
                                        <span class="product-qty">x<?= (int)$item['Quantity'] ?></span>
                                    </div>
                                <?php endforeach; ?>
                                <?php if ($remainingProductLines > 0): ?>
                                    <div class="product-more">+<?= (int)$remainingProductLines ?> sản phẩm khác</div>
                                <?php endif; ?>
                            </div>
                        <?php else: ?>
                            <strong>-</strong>
                        <?php endif; ?>
                    </div>
                    <?php if ($hasOrder): ?>
                        <div class="summary-row">
                            <span>Người nhận</span>
                            <strong><?= e(trim((string)$order['ReceiverName']) !== '' ? $order['ReceiverName'] : $customerName) ?></strong>
                        </div>
                        <?php if (!empty($order['ReceiverPhone'])): ?>
                            <div class="summary-row">
                                <span>Điện thoại</span>
                                <strong><?= e($order['ReceiverPhone']) ?></strong>
                            </div>
                        <?php endif; ?>
                    <?php endif; ?>
                    <?php if ($reference !== ''): ?>
                        <div class="summary-row">
                            <span>Mã giao dịch</span>
                            <strong><?= e($reference) ?></strong>
                        </div>
                    <?php endif; ?>
                    <?php if (!empty($payment['Bank'])): ?>
                        <div class="summary-row">
                            <span>Ngân hàng</span>
                            <strong><?= e($payment['Bank']) ?></strong>
                        </div>
                    <?php endif; ?>
                </div>

                <div class="support-card">
                    <h3>Cần hỗ trợ đối soát?</h3>
                    <p>Gửi mã đơn và mã giao dịch cho KoiCareS nếu trạng thái thanh toán chưa khớp với sao kê ngân hàng.</p>
                    <div class="support-phone">
                        <i class="fa-solid fa-headset" aria-hidden="true"></i>
                        0792.299.564
                    </div>
                </div>
            </aside>
        </div>

        <p class="fine-print">
            KoiCareS chỉ xử lý giao hàng khi thanh toán được xác nhận thành công trong hệ thống.
        </p>
    </div>
</main>
</body>
</html>
