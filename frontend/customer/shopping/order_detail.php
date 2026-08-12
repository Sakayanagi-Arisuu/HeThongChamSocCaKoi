<?php
// D:\Xampp\htdocs\HeThongChamSocCaKoi\frontend\customer\shopping\order_detail.php
session_start();
require_once '../../../includes/db.php';
require_once '../../../includes/check_login.php';
require_once '../../../includes/dispute_helpers.php';

$orderId = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$userId = $_SESSION['userid'];

// 1. Lấy thông tin đơn hàng
$sql = "SELECT * FROM Orders WHERE OrderID = ? AND UserID = ?";
$stmt = $conn->prepare($sql);
$stmt->bind_param("ii", $orderId, $userId);
$stmt->execute();
$order = $stmt->get_result()->fetch_assoc();

if (!$order) exit("Không tìm thấy đơn hàng.");

// 2. Lấy chi tiết sản phẩm (Lấy thêm ShopID để biết chủ shop)
$sqlItems = "SELECT od.*, p.Name, COALESCE(pv.ImageURL, p.ImageURL) AS ImageURL, p.ShopID
             FROM OrderDetail od
             JOIN Product p ON od.ProductID = p.ProductID
             LEFT JOIN ProductVariant pv ON pv.VariantID = od.VariantID
             WHERE od.OrderID = ?";
$stmtItems = $conn->prepare($sqlItems);
$stmtItems->bind_param("i", $orderId);
$stmtItems->execute();
$resItems = $stmtItems->get_result();
$items = [];
while ($row = $resItems->fetch_assoc()) $items[] = $row;

// Xác định ShopID của đơn hàng này (Lấy từ sản phẩm đầu tiên)
$shopId = !empty($items) ? (int)$items[0]['ShopID'] : 0;

$stmtTracking = $conn->prepare("
    SELECT TrackingEventID, EventType, StatusCode, Title, Description, LocationName,
           Latitude, Longitude, EvidenceURL, WaterTempC, OxygenNote, HandlerName, EventTime
    FROM OrderTrackingEvent
    WHERE OrderID = ?
    ORDER BY EventTime ASC, TrackingEventID ASC
");
$stmtTracking->bind_param("i", $orderId);
$stmtTracking->execute();
$trackingEvents = $stmtTracking->get_result()->fetch_all(MYSQLI_ASSOC);
$stmtTracking->close();

function paymentMethodLabel($method) {
    return match ((string)$method) {
        'vietqr' => 'VietQR',
        'vnpay' => 'VNPay',
        'koipay' => 'KoiPay',
        'free' => 'Voucher 100%',
        default => $method ? ucfirst((string)$method) : 'Chưa chọn',
    };
}

// 3. LOGIC MỚI: Lấy phản hồi của Shop (nếu có tranh chấp)
$shopResponse = "";
if (
    $order['Status'] == 'AdminReview' ||
    ($order['DisputeReason'] && ($order['Status'] == 'Completed' || $order['Status'] == 'Refunded'))
) {
    $stmtHist = $conn->prepare("
        SELECT Note 
        FROM OrderStatusHistory 
        WHERE OrderID = ? AND NewStatus = 'AdminReview' 
        ORDER BY ChangedAt DESC 
        LIMIT 1
    ");
    $stmtHist->bind_param("i", $orderId);
    $stmtHist->execute();
    $hist = $stmtHist->get_result()->fetch_assoc();
    if ($hist) {
        $shopResponse = $hist['Note'];
    }
}

$trackingStmt = $conn->prepare("
    SELECT TrackingEventID, EventType, StatusCode, Title, Description, LocationName,
           Latitude, Longitude, EvidenceURL, WaterTempC, OxygenNote, HandlerName,
           EventTime, CreatedAt
    FROM OrderTrackingEvent
    WHERE OrderID = ?
    ORDER BY EventTime ASC, TrackingEventID ASC
");
$trackingStmt->bind_param("i", $orderId);
$trackingStmt->execute();
$trackingEvents = $trackingStmt->get_result()->fetch_all(MYSQLI_ASSOC);
$trackingStmt->close();

function kcs_filter_tracking_events_for_display(array $events): array
{
    $filtered = [];
    $handoverSeen = false;

    foreach ($events as $event) {
        $status = strtolower((string)($event['StatusCode'] ?? ''));
        $titleRaw = (string)($event['Title'] ?? '');
        $title = function_exists('mb_strtolower') ? mb_strtolower($titleRaw, 'UTF-8') : strtolower($titleRaw);
        $isHandover = $status === 'handover'
            || str_contains($title, 'bàn giao cho đơn vị vận chuyển')
            || str_contains($title, 'bàn giao vận chuyển');
        $isDeliveredByCarrier = $status === 'delivered'
            || str_contains($title, 'đã giao đến người nhận')
            || str_contains($title, 'đã giao tới người nhận')
            || str_contains($title, 'đã giao tới khách');

        if ($isHandover) {
            if ($handoverSeen) {
                continue;
            }
            $handoverSeen = true;
            $event['StatusCode'] = 'handover';
            $event['Title'] = 'Đã bàn giao cho đơn vị vận chuyển';
        }

        if ($isDeliveredByCarrier) {
            $event['StatusCode'] = 'delivered';
            $event['Title'] = 'Nhà xe báo đã giao tới người nhận';
            $event['Description'] = 'Theo thông tin từ đơn vị vận chuyển, đơn đã tới địa chỉ nhận hàng. Bạn có thể kiểm tra sản phẩm/cá Koi trước khi xác nhận đã nhận.';
        }

        $filtered[] = $event;
    }

    return $filtered;
}

$trackingEvents = kcs_filter_tracking_events_for_display($trackingEvents);

$statusSteps = [
    ['key' => 'Pending', 'label' => 'Đã đặt hàng'],
    ['key' => 'Processing', 'label' => 'Shop chuẩn bị'],
    ['key' => 'Shipped', 'label' => 'Đang vận chuyển'],
    ['key' => 'Delivered', 'label' => 'Nhà xe báo đã giao'],
    ['key' => 'Completed', 'label' => 'Hoàn thành'],
];
$stepIndexMap = ['Pending' => 0, 'Paid' => 1, 'Processing' => 1, 'Shipped' => 2, 'Delivered' => 3, 'Completed' => 4, 'Dispute' => 3, 'AdminReview' => 3, 'Refunded' => 4, 'Cancelled' => 0];
$currentStepIndex = $stepIndexMap[$order['Status']] ?? 0;
$canCustomerAct = $order['Status'] === 'Delivered';
$orderItemLines = count($items);
$orderTotalQuantity = array_sum(array_map(static fn($item) => (int)($item['Quantity'] ?? 0), $items));
$trackingCount = count($trackingEvents);

$page_title = "Chi tiết đơn hàng #" . $orderId;
include '../../../includes/header.php';
?>

<style>
    /* === Order Detail Styles (Đã loại bỏ Chat CSS) === */
    .order-detail-container { max-width: 900px; margin: 30px auto; padding: 0 15px; }
    .card { background: #fff; border-radius: 12px; box-shadow: 0 4px 15px rgba(0,0,0,0.05); padding: 25px; margin-bottom: 20px; }
    .header-row { display: flex; justify-content: space-between; align-items: center; border-bottom: 1px solid #eee; padding-bottom: 15px; margin-bottom: 20px; }
    
    .status-badge { padding: 6px 12px; border-radius: 20px; font-weight: 600; font-size: 0.9rem; }
    .status-Pending { background: #fff7ed; color: #c2410c; }
    .status-Processing { background: #eff6ff; color: #1d4ed8; }
    .status-Shipped { background: #fef08a; color: #854d0e; }
    .status-Delivered { background: #ccfbf1; color: #0f766e; }
    .status-Completed { background: #dcfce7; color: #15803d; }
    .status-Dispute { background: #fee2e2; color: #b91c1c; } 
    .status-AdminReview { background: #ffedd5; color: #9a3412; }
    .status-Refunded { background: #f3f4f6; color: #374151; text-decoration: line-through; }

    .shipping-box { background: #f8fafc; border: 1px dashed #cbd5e1; border-radius: 8px; padding: 15px; margin-top: 20px; }
    .ship-row { display: flex; justify-content: space-between; margin-bottom: 8px; font-size: 0.95rem; }
    .ship-label { color: #64748b; }
    .ship-val { font-weight: 600; color: #0f172a; }
    .order-progress { display: grid; grid-template-columns: repeat(5, minmax(0, 1fr)); gap: 8px; margin: 18px 0; }
    .progress-step { position: relative; padding-top: 28px; text-align: center; color: #94a3b8; font-size: 12px; font-weight: 700; }
    .progress-step:before { content: ""; position: absolute; top: 9px; left: 0; right: 0; height: 3px; background: #e2e8f0; z-index: 0; }
    .progress-step:first-child:before { left: 50%; }
    .progress-step:last-child:before { right: 50%; }
    .progress-dot { position: absolute; top: 0; left: 50%; transform: translateX(-50%); width: 21px; height: 21px; border-radius: 999px; background: #e2e8f0; border: 3px solid #fff; box-shadow: 0 0 0 1px #cbd5e1; z-index: 1; }
    .progress-step.done { color: #0f766e; }
    .progress-step.done:before { background: #99f6e4; }
    .progress-step.done .progress-dot { background: #0f766e; box-shadow: 0 0 0 1px #0f766e; }
    .tracking-box { margin-top: 20px; border: 1px solid #e2e8f0; border-radius: 12px; overflow: hidden; background: #fff; }
    .tracking-head { display: flex; justify-content: space-between; gap: 12px; padding: 14px 16px; background: #f8fafc; border-bottom: 1px solid #e2e8f0; }
    .tracking-head h3 { margin: 0; color: #0f172a; }
    .tracking-head span { color: #64748b; font-size: 13px; }
    .tracking-list { padding: 14px 16px; }
    .tracking-item { display: grid; grid-template-columns: 84px 1fr; gap: 14px; position: relative; padding-bottom: 16px; }
    .tracking-item:not(:last-child):after { content: ""; position: absolute; left: 96px; top: 22px; bottom: 0; width: 2px; background: #e2e8f0; }
    .tracking-time { color: #64748b; font-size: 12px; line-height: 1.35; }
    .tracking-content { position: relative; padding-left: 18px; }
    .tracking-content:before { content: ""; position: absolute; left: 0; top: 3px; width: 10px; height: 10px; border-radius: 999px; background: #0ea5e9; box-shadow: 0 0 0 3px #e0f2fe; z-index: 1; }
    .tracking-title { font-weight: 800; color: #0f172a; }
    .tracking-desc { margin-top: 3px; color: #475569; font-size: 13px; line-height: 1.45; }
    .tracking-meta { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 7px; }
    .tracking-meta span, .tracking-meta a { border-radius: 999px; background: #f1f5f9; color: #475569; padding: 4px 8px; font-size: 12px; text-decoration: none; }
    .tracking-empty { padding: 14px 16px; color: #64748b; font-size: 14px; }
    .action-note { margin-top: 14px; padding: 12px; border-radius: 10px; background: #f8fafc; color: #64748b; font-size: 14px; }
    .order-policy-grid {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: 10px;
        margin-top: 18px;
    }
    .order-policy-grid a {
        min-height: 48px;
        display: flex;
        align-items: center;
        gap: 9px;
        padding: 11px 12px;
        border: 1px solid #dbe7ec;
        border-radius: 12px;
        background: #fbfdfd;
        color: #334155;
        font-size: 13px;
        font-weight: 800;
        line-height: 1.35;
        text-decoration: none;
    }
    .order-policy-grid a:hover {
        border-color: #7dd3fc;
        background: #f0f9ff;
    }
    .order-policy-grid i {
        color: #087782;
    }
    
    .item-row { display: flex; gap: 15px; padding: 15px 0; border-bottom: 1px solid #f1f5f9; }
    .item-img { width: 70px; height: 70px; object-fit: cover; border-radius: 8px; border: 1px solid #e2e8f0; }
    .item-info { flex: 1; }
    .item-price { font-weight: 600; }

    /* Dispute Section Styles */
    .dispute-timeline { margin-top: 20px; border: 1px solid #e5e7eb; border-radius: 12px; overflow: hidden; }
    .dispute-header { background: #fee2e2; padding: 15px; font-weight: 700; color: #b91c1c; display: flex; align-items: center; gap: 10px; }
    .dispute-body { padding: 20px; background: #fff; }
    
    .d-step { margin-bottom: 20px; padding-left: 15px; border-left: 3px solid #e5e7eb; position: relative; }
    .d-step:last-child { margin-bottom: 0; border-left: none; }
    .d-step.active { border-left-color: #ef4444; }
    .d-title { font-weight: 700; color: #374151; margin-bottom: 5px; }
    .d-content { font-size: 0.95rem; color: #4b5563; background: #f9fafb; padding: 10px; border-radius: 8px; }
    
    .evidence-grid { display: flex; gap: 10px; flex-wrap: wrap; margin-top: 10px; }
    .ev-thumb { width: 60px; height: 60px; object-fit: cover; border-radius: 4px; border: 1px solid #ddd; cursor: pointer; }
    .ev-card { width: 104px; color: #334155; text-decoration: none; }
    .ev-card img, .ev-card video, .ev-file-icon { width: 104px; height: 72px; object-fit: cover; border-radius: 8px; border: 1px solid #e2e8f0; background: #0f172a; display: flex; align-items: center; justify-content: center; color: #fff; font-weight: 800; }
    .ev-card span { display: block; margin-top: 5px; font-size: 11px; line-height: 1.25; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }

    /* Action Buttons */
    .action-buttons { display: flex; gap: 10px; margin-top: 20px; }
    .btn-action { flex: 1; padding: 12px; border-radius: 8px; border: none; font-weight: 600; font-size: 1rem; cursor: pointer; transition: 0.2s; }
    .btn-confirm { background: #22c55e; color: white; }
    .btn-confirm:hover { background: #16a34a; }
    .btn-dispute { background: #ef4444; color: white; }
    .btn-dispute:hover { background: #dc2626; }

    /* Modal */
    .modal { display: none; position: fixed; z-index: 2000; left: 0; top: 0; width: 100%; height: 100%; background-color: rgba(0,0,0,0.5); }
    .modal-content { background: #fff; margin: 5% auto; padding: 25px; width: 90%; max-width: 560px; border-radius: 12px; position: relative; }
    .close-modal { position: absolute; right: 20px; top: 15px; cursor: pointer; font-size: 24px; }
    #receiptModal {
        align-items: center;
        justify-content: center;
        padding: 22px;
        background: rgba(10, 18, 28, .64);
        backdrop-filter: blur(7px);
    }
    #receiptModal.is-open {
        display: flex !important;
    }
    body.receipt-modal-open #chat-widget-container,
    body.receipt-modal-open #ai-robot-launcher,
    body.receipt-modal-open #chatbot-container {
        display: none !important;
    }
    .receipt-modal-card {
        overflow: hidden;
        width: min(94vw, 600px) !important;
        max-width: 600px !important;
        margin: 0 !important;
        padding: 0 !important;
        border: 1px solid rgba(203, 213, 225, .92) !important;
        border-radius: 18px !important;
        background: #fff !important;
        box-shadow: 0 26px 80px rgba(15, 23, 42, .32) !important;
    }
    .receipt-modal-close {
        top: 18px !important;
        right: 18px !important;
        display: inline-flex;
        width: 40px;
        height: 40px;
        align-items: center;
        justify-content: center;
        border: 1px solid #dbe7ed;
        border-radius: 999px;
        background: rgba(255,255,255,.86);
        color: #475569;
        font-size: 16px !important;
        transition: .16s ease;
    }
    .receipt-modal-close:hover {
        background: #fff7ed;
        color: #c2410c;
        transform: translateY(-1px);
    }
    .receipt-modal-top {
        display: grid;
        grid-template-columns: 62px minmax(0, 1fr);
        gap: 16px;
        padding: 28px 28px 20px;
        background:
            radial-gradient(circle at top right, rgba(249, 115, 22, .14), transparent 34%),
            linear-gradient(135deg, #fbfdfd 0%, #f6fbfb 100%);
        border-bottom: 1px solid #e2edf1;
    }
    .receipt-modal-icon {
        display: inline-flex;
        width: 58px;
        height: 58px;
        align-items: center;
        justify-content: center;
        border-radius: 18px;
        background: #e8f7f3;
        color: #08765f;
        font-size: 24px;
        box-shadow: inset 0 0 0 1px #bfe8dc;
    }
    .receipt-modal-icon.success {
        background: #fff7ed;
        color: #ea580c;
        box-shadow: inset 0 0 0 1px #fed7aa;
    }
    .receipt-modal-copy {
        padding-right: 42px;
    }
    .receipt-kicker {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        margin-bottom: 8px;
        color: #087782;
        font-size: 12px;
        font-weight: 900;
        text-transform: uppercase;
    }
    .receipt-modal-card h2 {
        margin: 0;
        color: #10202e;
        font-size: clamp(22px, 3vw, 28px);
        font-weight: 950;
        line-height: 1.12;
    }
    .receipt-modal-card p {
        margin: 10px 0 0;
        color: #52697a;
        font-size: 15px;
        line-height: 1.58;
    }
    .receipt-modal-body {
        padding: 20px 28px 26px;
    }
    .receipt-impact-list {
        display: grid;
        gap: 10px;
        margin: 0;
        padding: 0;
        list-style: none;
    }
    .receipt-impact-list li {
        display: grid;
        grid-template-columns: 34px minmax(0, 1fr);
        gap: 10px;
        align-items: start;
        padding: 12px;
        border: 1px solid #e2edf1;
        border-radius: 13px;
        background: #fbfdfd;
        color: #334155;
        font-size: 14px;
        line-height: 1.45;
    }
    .receipt-impact-list i {
        display: inline-flex;
        width: 34px;
        height: 34px;
        align-items: center;
        justify-content: center;
        border-radius: 11px;
        background: #eaf7f6;
        color: #087782;
    }
    .receipt-modal-actions {
        display: grid;
        grid-template-columns: minmax(0, 1fr) minmax(0, 1.08fr);
        gap: 12px;
        margin-top: 18px;
    }
    .receipt-cancel,
    .receipt-confirm,
    .receipt-review {
        display: inline-flex;
        min-height: 48px;
        align-items: center;
        justify-content: center;
        gap: 8px;
        padding: 0 16px;
        border-radius: 12px;
        font-weight: 900;
        text-decoration: none;
        cursor: pointer;
        transition: transform .16s ease, box-shadow .16s ease, background .16s ease, color .16s ease, border-color .16s ease;
    }
    .receipt-cancel {
        border: 1px solid #cbdce4;
        background: #fff;
        color: #40596b;
    }
    .receipt-confirm,
    .receipt-review {
        border: 1px solid #04525a;
        background: #04525a;
        color: #fff;
        box-shadow: 0 12px 24px rgba(4, 82, 90, .18);
    }
    .receipt-confirm:hover,
    .receipt-review:hover {
        background: #0d2233;
        border-color: #0d2233;
        color: #fff;
    }
    .receipt-cancel:hover {
        background: #f8fbfc;
        border-color: #9eb8c4;
    }
    .receipt-confirm:disabled {
        opacity: .72;
        cursor: wait;
    }
    .receipt-cancel:hover,
    .receipt-confirm:hover,
    .receipt-review:hover {
        transform: translateY(-1px);
    }
    @media (max-width: 560px) {
        #receiptModal { padding: 12px; align-items: flex-end; }
        .receipt-modal-card { width: 100% !important; border-radius: 18px 18px 14px 14px !important; }
        .receipt-modal-top { grid-template-columns: 1fr; padding: 24px 20px 18px; }
        .receipt-modal-copy { padding-right: 0; }
        .receipt-modal-body { padding: 18px 20px 22px; }
        .receipt-modal-actions { grid-template-columns: 1fr; }
        .order-policy-grid { grid-template-columns: 1fr; }
    }
    .form-group { margin-bottom: 15px; }
    .form-group input, .form-group textarea { width: 100%; padding: 10px; border: 1px solid #ddd; border-radius: 8px; }
    .dispute-upload-box { border: 1.5px dashed #cbd5e1; border-radius: 12px; padding: 14px; background: #f8fafc; }
    .dispute-upload-actions { display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap; }
    .dispute-file-input { position: absolute; opacity: 0; pointer-events: none; width: 1px; height: 1px; }
    .dispute-file-trigger { display: inline-flex; align-items: center; gap: 8px; padding: 9px 13px; border-radius: 8px; border: 1px solid #0f766e; background: #ecfdf5; color: #0f766e; font-weight: 700; cursor: pointer; }
    .dispute-upload-hint { color: #64748b; font-size: 12px; line-height: 1.4; }
    .dispute-file-list { display: grid; gap: 8px; margin-top: 12px; }
    .dispute-file-item { display: grid; grid-template-columns: 38px 1fr auto; gap: 10px; align-items: center; padding: 9px; border: 1px solid #e2e8f0; border-radius: 10px; background: #fff; }
    .dispute-file-type { width: 38px; height: 38px; border-radius: 8px; background: #e0f2fe; color: #0369a1; display: flex; align-items: center; justify-content: center; font-size: 11px; font-weight: 800; }
    .dispute-file-name { color: #0f172a; font-weight: 700; font-size: 13px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .dispute-file-meta { color: #64748b; font-size: 12px; margin-top: 2px; }
    .dispute-file-remove { border: none; background: #fee2e2; color: #b91c1c; border-radius: 8px; padding: 6px 8px; cursor: pointer; font-weight: 700; }
    .dispute-progress { display: none; margin: 12px 0 0; }
    .dispute-progress-track { height: 9px; background: #e2e8f0; border-radius: 999px; overflow: hidden; }
    .dispute-progress-bar { width: 0%; height: 100%; background: #0f766e; transition: width .15s ease; }
    .dispute-progress-text { margin-top: 6px; font-size: 12px; color: #475569; }
    .tracking-list { display: flex; flex-direction: column; gap: 14px; }
    .tracking-item { display: grid; grid-template-columns: 120px 1fr; gap: 16px; position: relative; }
    .tracking-time { color: #64748b; font-size: 0.88rem; }
    .tracking-content { border-left: 3px solid #bfdbfe; padding-left: 16px; padding-bottom: 4px; }
    .tracking-title { font-weight: 700; color: #0f172a; margin-bottom: 4px; }
    .tracking-desc { color: #475569; line-height: 1.45; }
    .tracking-meta { margin-top: 8px; display: flex; flex-wrap: wrap; gap: 8px; color: #0369a1; font-size: 0.86rem; }
    .tracking-pill { background: #eff6ff; border: 1px solid #bfdbfe; border-radius: 999px; padding: 4px 9px; }
    .tracking-evidence { margin-top: 10px; max-width: 160px; border-radius: 8px; border: 1px solid #e2e8f0; }
    @media (max-width: 640px) { .tracking-item { grid-template-columns: 1fr; gap: 6px; } }
</style>
<link rel="stylesheet" href="/HeThongChamSocCaKoi/assets/css/shop/customer-commerce.css?v=<?= filemtime(__DIR__ . '/../../../assets/css/shop/customer-commerce.css') ?>">
<link rel="stylesheet" href="/HeThongChamSocCaKoi/assets/css/shop/customer-flow.css?v=<?= filemtime(__DIR__ . '/../../../assets/css/shop/customer-flow.css') ?>">

<div class="order-detail-container">
    <a href="orders.php" class="flow-back-link"><i class="fas fa-arrow-left"></i> Quay lại danh sách</a>
    <h1 style="margin-top:10px;">Chi tiết đơn hàng #<?= $orderId ?></h1>

    <?php
        $statusLabel = $order['Status'];
        if ($order['Status'] == 'Dispute')      $statusLabel = 'ĐANG KHIẾU NẠI';
        if ($order['Status'] == 'AdminReview') $statusLabel = 'CHỜ ADMIN PHÁN QUYẾT';
        if ($order['Status'] == 'Refunded')     $statusLabel = 'ĐÃ HOÀN TIỀN';
        if ($order['Status'] == 'Pending')      $statusLabel = 'CHỜ XÁC NHẬN';
        if ($order['Status'] == 'Processing')   $statusLabel = 'SHOP ĐANG CHUẨN BỊ';
        if ($order['Status'] == 'Shipped')      $statusLabel = 'ĐANG VẬN CHUYỂN';
        if ($order['Status'] == 'Delivered')    $statusLabel = 'ĐÃ GIAO - CHỜ XÁC NHẬN';
        if ($order['Status'] == 'Completed')    $statusLabel = 'HOÀN THÀNH';
    ?>
    <section class="order-detail-hero" aria-label="Hồ sơ đơn hàng">
        <div>
            <span class="order-detail-kicker">Hồ sơ đơn hàng</span>
            <div class="order-detail-hero-title">
                <strong>#<?= $orderId ?></strong>
                <span class="status-badge status-<?= htmlspecialchars($order['Status']) ?>"><?= htmlspecialchars($statusLabel) ?></span>
            </div>
            <p>Đặt lúc <?= date('d/m/Y H:i', strtotime($order['OrderDate'])) ?>. Thanh toán bằng <strong><?= htmlspecialchars(paymentMethodLabel($order['PaymentMethod'] ?? '')) ?></strong>.</p>
        </div>
        <div class="order-detail-meta-grid">
            <div>
                <span>Tổng tiền</span>
                <strong><?= number_format((float)$order['TotalAmount'], 0, ',', '.') ?> đ</strong>
            </div>
            <div>
                <span>Sản phẩm</span>
                <strong><?= number_format($orderTotalQuantity, 0, ',', '.') ?> món</strong>
            </div>
            <div>
                <span>Dòng hàng</span>
                <strong><?= number_format($orderItemLines, 0, ',', '.') ?></strong>
            </div>
            <div>
                <span>Mốc tracking</span>
                <strong><?= number_format($trackingCount, 0, ',', '.') ?></strong>
            </div>
        </div>
    </section>

    <div class="card">
        <div class="header-row">
            <div>
                <div style="font-size:0.9rem; color:#64748b;">
                    Ngày đặt: <?= date('d/m/Y H:i', strtotime($order['OrderDate'])) ?>
                </div>
                <div style="margin-top:5px;">
                    Thanh toán: <strong><?= htmlspecialchars(paymentMethodLabel($order['PaymentMethod'] ?? '')) ?></strong>
                </div>
            </div>
            
            <span class="status-badge status-<?= $order['Status'] ?>">
                <?= $statusLabel ?>
            </span>
        </div>

        <?php
            $progressStatuses = ['Pending', 'Processing', 'Shipped', 'Delivered', 'Completed'];
            $progressLabels = ['Đặt hàng', 'Xử lý đơn', 'Đang vận chuyển', 'Nhà xe báo đã giao', 'Hoàn thành'];
            $progressStatus = $order['Status'];
            if (in_array($progressStatus, ['Dispute', 'AdminReview'], true)) $progressStatus = 'Delivered';
            if ($progressStatus === 'Refunded') $progressStatus = 'Completed';
            $progressIndex = array_search($progressStatus, $progressStatuses, true);
            if ($progressIndex === false) $progressIndex = 0;
        ?>
        <div class="order-progress" aria-label="Tiến trình đơn hàng">
            <?php foreach ($progressLabels as $index => $label): ?>
                <div class="progress-step <?= $index <= $progressIndex ? 'done' : '' ?>">
                    <span class="progress-dot"></span>
                    <?= htmlspecialchars($label) ?>
                </div>
            <?php endforeach; ?>
        </div>

        <h3>Sản phẩm</h3>
        <?php foreach ($items as $item): 
            $img = $item['ImageURL']
                ? (str_starts_with($item['ImageURL'], '/') ? $item['ImageURL'] : '/' . ltrim($item['ImageURL'], '/'))
                : '/HeThongChamSocCaKoi/assets/images/default_product.png';
        ?>
        <div class="item-row">
            <img src="<?= htmlspecialchars($img) ?>" class="item-img" alt="<?= htmlspecialchars($item['Name']) ?>" loading="lazy" decoding="async">
            <div class="item-info">
                <div style="font-weight:600;"><?= htmlspecialchars($item['Name']) ?></div>
                <?php if (!empty($item['VariantNameSnapshot'])): ?>
                    <div style="color:#64748b; font-size:0.86rem;">
                        Phân loại: <?= htmlspecialchars($item['VariantNameSnapshot']) ?>
                        <?php if (!empty($item['SkuSnapshot'])): ?>
                            · SKU: <?= htmlspecialchars($item['SkuSnapshot']) ?>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
                <div style="color:#64748b; font-size:0.9rem;">x <?= (int)$item['Quantity'] ?></div>
            </div>
            <div class="item-price"><?= number_format($item['UnitPrice']) ?> đ</div>
        </div>
        <?php endforeach; ?>
        
        <div style="text-align:right; margin-top:15px; font-size:1.2rem; font-weight:700; color:#b91c1c;">
            Tổng tiền: <?= number_format($order['TotalAmount']) ?> đ
        </div>

        <div class="shipping-box">
            <h3><i class="fas fa-route"></i> Theo dõi vận chuyển</h3>
            <?php if (empty($trackingEvents)): ?>
                <div style="color:#64748b;">Chưa có mốc tracking chi tiết. Khi shop cập nhật vận chuyển, timeline sẽ hiển thị tại đây.</div>
            <?php else: ?>
                <div class="tracking-list">
                    <?php foreach ($trackingEvents as $ev): ?>
                        <div class="tracking-item">
                            <div class="tracking-time">
                                <?= date('H:i', strtotime($ev['EventTime'])) ?><br>
                                <?= date('d/m/Y', strtotime($ev['EventTime'])) ?>
                            </div>
                            <div class="tracking-content">
                                <div class="tracking-title"><?= htmlspecialchars($ev['Title']) ?></div>
                                <?php if (!empty($ev['Description'])): ?>
                                    <div class="tracking-desc"><?= nl2br(htmlspecialchars($ev['Description'])) ?></div>
                                <?php endif; ?>
                                <div class="tracking-meta">
                                    <?php if (!empty($ev['LocationName'])): ?>
                                        <span class="tracking-pill"><i class="fas fa-location-dot"></i> <?= htmlspecialchars($ev['LocationName']) ?></span>
                                    <?php endif; ?>
                                    <?php if ($ev['Latitude'] !== null && $ev['Longitude'] !== null): ?>
                                        <a class="tracking-pill" target="_blank" href="https://www.openstreetmap.org/?mlat=<?= urlencode($ev['Latitude']) ?>&mlon=<?= urlencode($ev['Longitude']) ?>#map=15/<?= urlencode($ev['Latitude']) ?>/<?= urlencode($ev['Longitude']) ?>">Xem bản đồ</a>
                                    <?php endif; ?>
                                    <?php if ($ev['WaterTempC'] !== null): ?>
                                        <span class="tracking-pill"><i class="fas fa-temperature-half"></i> <?= htmlspecialchars($ev['WaterTempC']) ?>°C</span>
                                    <?php endif; ?>
                                    <?php if (!empty($ev['OxygenNote'])): ?>
                                        <span class="tracking-pill">Oxy: <?= htmlspecialchars($ev['OxygenNote']) ?></span>
                                    <?php endif; ?>
                                    <?php if (!empty($ev['HandlerName'])): ?>
                                        <span class="tracking-pill">Phụ trách: <?= htmlspecialchars($ev['HandlerName']) ?></span>
                                    <?php endif; ?>
                                </div>
                                <?php if (!empty($ev['EvidenceURL'])): ?>
                                    <a href="<?= htmlspecialchars($ev['EvidenceURL']) ?>" target="_blank">
                                        <img src="<?= htmlspecialchars($ev['EvidenceURL']) ?>" class="tracking-evidence" alt="Bằng chứng vận chuyển" loading="lazy" decoding="async">
                                    </a>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <?php if ($order['ShippingCarrier']): ?>
        <div class="shipping-box">
            <h3><i class="fas fa-truck-fast"></i> Thông tin vận chuyển</h3>
            <div class="ship-row">
                <span class="ship-label">Nhà xe:</span>
                <span class="ship-val"><?= htmlspecialchars($order['ShippingCarrier']) ?></span>
            </div>
            <div class="ship-row">
                <span class="ship-label">Mã vận đơn:</span>
                <span class="ship-val"><?= htmlspecialchars($order['ShippingCode']) ?></span>
            </div>
            
            <?php if ($order['CarrierContact']): ?>
            <div class="ship-row">
                <span class="ship-label">Liên hệ:</span>
                <span class="ship-val">
                    <a href="tel:<?= htmlspecialchars($order['CarrierContact']) ?>">
                        <?= htmlspecialchars($order['CarrierContact']) ?>
                    </a>
                </span>
            </div>
            <?php endif; ?>

            <?php if ($order['EstimatedArrival']): ?>
            <div class="ship-row">
                <span class="ship-label">Dự kiến đến:</span>
                <span class="ship-val" style="color:#0ea5e9;">
                    <?= date('H:i - d/m/Y', strtotime($order['EstimatedArrival'])) ?>
                </span>
            </div>
            <?php endif; ?>

            <?php if ($order['ShippingNote']): ?>
            <div class="ship-row" style="display:block; margin-top:10px; border-top:1px dashed #e2e8f0; padding-top:10px;">
                <span class="ship-label"><i class="fas fa-clipboard-list"></i> Hướng dẫn:</span>
                <span class="ship-val" style="font-weight:400;">
                    <?= nl2br(htmlspecialchars($order['ShippingNote'])) ?>
                </span>
            </div>
            <?php endif; ?>
        </div>
        <?php endif; ?>

        <nav class="order-policy-grid" aria-label="Chính sách hỗ trợ đơn hàng">
            <a href="/HeThongChamSocCaKoi/frontend/customer/shopping/policies.php#shipping"><i class="fas fa-truck-fast"></i> Chính sách vận chuyển</a>
            <a href="/HeThongChamSocCaKoi/frontend/customer/shopping/policies.php#returns"><i class="fas fa-scale-balanced"></i> Khiếu nại / hoàn tiền</a>
            <a href="/HeThongChamSocCaKoi/frontend/customer/shopping/policies.php#buyer-protection"><i class="fas fa-shield-alt"></i> Bảo vệ đơn hàng</a>
        </nav>

        <?php if (
            $order['Status'] == 'Dispute' ||
            $order['Status'] == 'AdminReview' ||
            ($order['DisputeReason'] && ($order['Status'] == 'Completed' || $order['Status'] == 'Refunded'))
        ): ?>
            
            <div class="dispute-timeline">
                <div class="dispute-header"><i class="fas fa-scale-balanced"></i> TIẾN TRÌNH GIẢI QUYẾT KHIẾU NẠI</div>
                <div class="dispute-body">
                    
                    <div class="d-step active">
                        <div class="d-title">1. Bạn đã gửi yêu cầu:</div>
                        <div class="d-content">
                            <strong>Lý do:</strong> <?= htmlspecialchars($order['DisputeReason']) ?>
                            <div class="evidence-grid">
                                <?php foreach (normalize_dispute_evidence($order['DisputeEvidence'] ?? '') as $evidence): ?>
                                    <?php
                                        $safeUrl = htmlspecialchars($evidence['url']);
                                        $safeName = htmlspecialchars($evidence['name']);
                                        $safeSize = htmlspecialchars(format_dispute_file_size((int)$evidence['size']));
                                    ?>
                                    <a href="<?= $safeUrl ?>" target="_blank" class="ev-card" title="<?= $safeName ?>">
                                        <?php if ($evidence['type'] === 'video'): ?>
                                            <video src="<?= $safeUrl ?>" muted preload="metadata"></video>
                                        <?php else: ?>
                                            <img src="<?= $safeUrl ?>" alt="<?= $safeName ?>" loading="lazy" decoding="async">
                                        <?php endif; ?>
                                        <span><?= $safeName ?><?= $safeSize ? ' · ' . $safeSize : '' ?></span>
                                    </a>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>

                    <?php if ($order['Status'] == 'AdminReview' || $order['Status'] == 'Refunded' || ($order['Status'] == 'Completed' && $order['DisputeReason'])): ?>
                        <div class="d-step active">
                            <div class="d-title">2. Phản hồi từ Shop:</div>
                            <div class="d-content" style="background:#fff1f2; color:#b91c1c;">
                                <?php if ($order['Status'] == 'Refunded' && !$shopResponse): ?>
                                    <em>Shop đã chấp nhận hoàn tiền.</em>
                                <?php else: ?>
                                    <strong>Shop từ chối với lý do:</strong><br>
                                    <?= htmlspecialchars($shopResponse ?: "Đang chờ admin trích xuất dữ liệu...") ?>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php else: ?>
                        <div class="d-step">
                            <div class="d-title" style="color:#9ca3af;">2. Chờ Shop phản hồi...</div>
                        </div>
                    <?php endif; ?>

                    <?php if ($order['Status'] == 'AdminReview'): ?>
                        <div class="d-step">
                            <div class="d-title" style="color:#d97706;">3. ⚖️ Đang chờ Admin phán quyết...</div>
                            <div class="d-content">Admin đang xem xét bằng chứng hai bên. Vui lòng chờ.</div>
                        </div>
                    <?php elseif ($order['Status'] == 'Refunded'): ?>
                        <div class="d-step active">
                            <div class="d-title" style="color:#16a34a;">3. Kết quả: Hoàn tiền</div>
                            <div class="d-content">Tiền sẽ được hoàn về ví/tài khoản của bạn.</div>
                        </div>
                    <?php elseif ($order['Status'] == 'Completed' && $order['DisputeReason']): ?>
                        <div class="d-step active">
                            <div class="d-title" style="color:#b91c1c;">3. Kết quả: Khiếu nại bị từ chối</div>
                            <div class="d-content">Admin phán quyết Shop thắng. Tiền đã chuyển cho Shop.</div>
                        </div>
                    <?php endif; ?>

                </div>
            </div>

        <?php endif; ?>

        <?php if ($order['Status'] == 'Shipped'): ?>
            <div class="action-note">
                Đơn đang được vận chuyển. Nút xác nhận nhận hàng và khiếu nại sẽ mở sau khi nhà xe/đơn vị vận chuyển báo đã giao tới bạn.
            </div>
        <?php endif; ?>

        <?php if ($order['Status'] == 'Completed' && empty($order['DisputeReason'])): ?>
            <div class="review-invite-card">
                <div>
                    <strong>Đơn đã hoàn thành, bạn có thể đánh giá ngay</strong>
                    <span>Đánh giá sản phẩm và shop để nhận Koi xu cộng trực tiếp vào ví KoiPay.</span>
                </div>
                <a href="/HeThongChamSocCaKoi/frontend/customer/shopping/review_order.php?order_id=<?= $orderId ?>">Đánh giá đơn hàng</a>
            </div>
        <?php endif; ?>

        <?php if ($canCustomerAct): ?>
            <div class="action-buttons">
                <button class="btn-action btn-dispute" onclick="openDisputeModal()"><i class="fas fa-circle-exclamation"></i> Khiếu nại / Hoàn tiền</button>
                <button class="btn-action btn-confirm" onclick="confirmReceipt(<?= $orderId ?>)"><i class="fas fa-check"></i> Đã nhận hàng</button>
            </div>
        <?php endif; ?>

    </div>
</div>

<!-- Modal xác nhận nhận hàng / mời đánh giá -->
<div id="receiptModal" class="modal" aria-hidden="true">
    <div class="modal-content receipt-modal-card" role="dialog" aria-modal="true" aria-labelledby="receiptModalTitle">
        <button type="button" class="close-modal receipt-modal-close" onclick="closeReceiptModal()" aria-label="Đóng">
            <i class="fas fa-xmark"></i>
        </button>
        <div class="receipt-modal-top">
            <div id="receiptModalIcon" class="receipt-modal-icon">
                <i class="fas fa-check"></i>
            </div>
            <div class="receipt-modal-copy">
                <span class="receipt-kicker"><i class="fas fa-clipboard-check"></i> Xác nhận nhận hàng</span>
                <h2 id="receiptModalTitle">Bạn đã kiểm tra sản phẩm?</h2>
                <p id="receiptModalText">
                    Xác nhận khi sản phẩm đã đúng tình trạng nhận. Sau bước này đơn chuyển sang hoàn thành và tiền sẽ được ghi nhận cho shop.
                </p>
            </div>
        </div>
        <div class="receipt-modal-body">
            <ul class="receipt-impact-list" id="receiptImpactList">
                <li><i class="fas fa-money-check-dollar"></i><span>Doanh thu đơn hàng sẽ được ghi nhận cho shop theo chính sách phí sàn.</span></li>
                <li><i class="fas fa-triangle-exclamation"></i><span>Nếu sản phẩm có vấn đề, hãy chọn khiếu nại/hoàn tiền trước khi xác nhận.</span></li>
            </ul>
            <div class="receipt-modal-actions" id="receiptModalActions">
                <button type="button" class="receipt-cancel" onclick="closeReceiptModal()">Kiểm tra lại</button>
                <button type="button" class="receipt-confirm" id="receiptConfirmBtn" onclick="submitReceiptConfirm()">
                    <i class="fas fa-check"></i> Xác nhận hoàn thành
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Modal Khiếu nại -->
<div id="disputeModal" class="modal">
    <div class="modal-content">
        <span class="close-modal" onclick="document.getElementById('disputeModal').style.display='none'">&times;</span>
        <h2 style="color:#b91c1c;"><i class="fas fa-circle-exclamation"></i> Yêu cầu hỗ trợ / hoàn tiền</h2>
        <form id="disputeForm" onsubmit="submitDispute(event)">
            <input type="hidden" name="order_id" value="<?= $orderId ?>">
            
            <div class="form-group">
                <label>Lý do khiếu nại (sản phẩm lỗi, sai mô tả, cá gặp vấn đề...)</label>
                <textarea name="reason" rows="3" required placeholder="Mô tả chi tiết tình trạng sản phẩm khi nhận hàng..."></textarea>
            </div>
            
            <div class="form-group">
                <label>Ảnh/Video bằng chứng (bắt buộc)</label>
                <div class="dispute-upload-box">
                    <div class="dispute-upload-actions">
                        <label for="disputeEvidence" class="dispute-file-trigger">Chọn file bằng chứng</label>
                        <span id="disputeFileCounter" class="dispute-upload-hint">Chưa chọn file nào</span>
                    </div>
                    <input id="disputeEvidence" class="dispute-file-input" type="file" name="evidence[]" accept="image/*,video/*" multiple required>
                    <div class="dispute-upload-hint" style="margin-top:8px;">
                        Tối đa 6 file. Ảnh tối đa 15MB, video tối đa 150MB/file.
                    </div>
                    <div id="disputeFileList" class="dispute-file-list"></div>
                    <div id="disputeProgress" class="dispute-progress">
                        <div class="dispute-progress-track">
                            <div id="disputeProgressBar" class="dispute-progress-bar"></div>
                        </div>
                        <div id="disputeProgressText" class="dispute-progress-text">Đang chuẩn bị tải lên...</div>
                    </div>
                </div>
            </div>
            
            <button id="disputeSubmitBtn" type="submit" class="btn-action btn-dispute">Gửi yêu cầu</button>
        </form>
    </div>
</div>

<!-- ============================================== -->
<!-- Nhúng Chat Widget từ file include riêng -->
<!-- ============================================== -->
<?php include_once '../../../includes/chat_widget_include.php'; ?>

<!-- Script cho Order (Đã loại bỏ Chat Logic UI) -->
<script>
    // --- Logic Order ---
    let pendingReceiptOrderId = 0;
    let lastReviewUrl = '';

    function showOrderToast(message, type = 'success') {
        let stack = document.getElementById('orderToastStack');
        if (!stack) {
            stack = document.createElement('div');
            stack.id = 'orderToastStack';
            stack.className = 'order-toast-stack';
            document.body.appendChild(stack);
        }
        const el = document.createElement('div');
        el.className = `order-toast ${type}`;
        el.textContent = message;
        stack.appendChild(el);
        setTimeout(() => el.remove(), 3600);
    }

    function confirmReceipt(orderId) {
        pendingReceiptOrderId = Number(orderId || 0);
        lastReviewUrl = '';
        const modal = document.getElementById('receiptModal');
        const icon = document.getElementById('receiptModalIcon');
        const title = document.getElementById('receiptModalTitle');
        const text = document.getElementById('receiptModalText');
        const actions = document.getElementById('receiptModalActions');
        const impact = document.getElementById('receiptImpactList');
        if (icon) {
            icon.classList.remove('success');
            icon.innerHTML = '<i class="fas fa-check"></i>';
        }
        if (title) title.textContent = 'Bạn đã kiểm tra sản phẩm?';
        if (text) text.textContent = 'Xác nhận khi sản phẩm đã đúng tình trạng nhận. Sau bước này đơn chuyển sang hoàn thành và tiền sẽ được ghi nhận cho shop.';
        if (impact) {
            impact.innerHTML = `
                <li><i class="fas fa-money-check-dollar"></i><span>Doanh thu đơn hàng sẽ được ghi nhận cho shop theo chính sách phí sàn.</span></li>
                <li><i class="fas fa-triangle-exclamation"></i><span>Nếu sản phẩm có vấn đề, hãy chọn khiếu nại/hoàn tiền trước khi xác nhận.</span></li>
            `;
        }
        if (actions) {
            actions.innerHTML = `
                <button type="button" class="receipt-cancel" onclick="closeReceiptModal()">Kiểm tra lại</button>
                <button type="button" class="receipt-confirm" id="receiptConfirmBtn" onclick="submitReceiptConfirm()">
                    <i class="fas fa-check"></i> Xác nhận hoàn thành
                </button>
            `;
        }
        if (modal) {
            modal.classList.add('is-open');
            modal.setAttribute('aria-hidden', 'false');
            document.body.classList.add('receipt-modal-open');
        }
    }

    function closeReceiptModal() {
        const modal = document.getElementById('receiptModal');
        if (modal) {
            modal.classList.remove('is-open');
            modal.setAttribute('aria-hidden', 'true');
        }
        document.body.classList.remove('receipt-modal-open');
        if (lastReviewUrl) {
            location.reload();
        }
    }

    async function submitReceiptConfirm() {
        const orderId = pendingReceiptOrderId;
        if (!orderId) return;
        const btn = document.getElementById('receiptConfirmBtn');
        if (btn) {
            btn.disabled = true;
            btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Đang hoàn thành...';
        }
        try {
            const res = await fetch('/HeThongChamSocCaKoi/backend/api/shop/order_process/confirm_receipt.php', {
                method: 'POST',
                headers: {'Content-Type': 'application/json'},
                body: JSON.stringify({ order_id: orderId })
            });
            const data = await res.json();
            if (data.success) {
                lastReviewUrl = data.review_url || `/HeThongChamSocCaKoi/frontend/customer/shopping/review_order.php?order_id=${orderId}`;
                const icon = document.getElementById('receiptModalIcon');
                const title = document.getElementById('receiptModalTitle');
                const text = document.getElementById('receiptModalText');
                const actions = document.getElementById('receiptModalActions');
                const impact = document.getElementById('receiptImpactList');
                if (icon) {
                    icon.classList.add('success');
                    icon.innerHTML = '<i class="fas fa-star"></i>';
                }
                if (title) title.textContent = 'Đơn hàng đã hoàn thành';
                if (text) text.textContent = data.review_reward_hint || 'Đánh giá ngay để nhận Koi xu vào ví KoiPay.';
                if (impact) {
                    impact.innerHTML = `
                        <li><i class="fas fa-gift"></i><span>Bạn có thể đánh giá sản phẩm và shop để nhận thưởng Koi xu.</span></li>
                        <li><i class="fas fa-store"></i><span>Shop đã được ghi nhận doanh thu của đơn hàng này.</span></li>
                    `;
                }
                if (actions) {
                    actions.innerHTML = `
                        <button type="button" class="receipt-cancel" onclick="closeReceiptModal()">Để sau</button>
                        <a class="receipt-review" href="${lastReviewUrl}"><i class="fas fa-star"></i> Đánh giá và nhận xu</a>
                    `;
                }
                showOrderToast('Đơn đã hoàn thành. Bạn có thể đánh giá để nhận Koi xu.', 'success');
            } else {
                showOrderToast(data.error || 'Có lỗi xảy ra', 'error');
                if (btn) {
                    btn.disabled = false;
                    btn.innerHTML = '<i class="fas fa-check"></i> Xác nhận hoàn thành';
                }
            }
        } catch (err) {
            showOrderToast('Lỗi kết nối máy chủ.', 'error');
            if (btn) {
                btn.disabled = false;
                btn.innerHTML = '<i class="fas fa-check"></i> Xác nhận hoàn thành';
            }
        }
    }

    const disputeFileInput = document.getElementById('disputeEvidence');
    const disputeFileList = document.getElementById('disputeFileList');
    const disputeFileCounter = document.getElementById('disputeFileCounter');
    const disputeProgress = document.getElementById('disputeProgress');
    const disputeProgressBar = document.getElementById('disputeProgressBar');
    const disputeProgressText = document.getElementById('disputeProgressText');
    let disputeFiles = [];

    function openDisputeModal() {
        resetDisputeProgress();
        document.getElementById('disputeModal').style.display = 'block';
    }

    function resetDisputeProgress() {
        const progress = document.getElementById('disputeProgress');
        const progressBar = document.getElementById('disputeProgressBar');
        const progressText = document.getElementById('disputeProgressText');
        if (!progress || !progressBar || !progressText) return;
        progress.style.display = 'none';
        progressBar.style.width = '0%';
        progressText.textContent = 'Đang chuẩn bị tải lên...';
    }

    function formatUploadSize(bytes) {
        if (!bytes) return '0 B';
        const units = ['B', 'KB', 'MB', 'GB'];
        let size = bytes;
        let unit = 0;
        while (size >= 1024 && unit < units.length - 1) {
            size /= 1024;
            unit++;
        }
        return `${size.toFixed(size >= 10 || unit === 0 ? 0 : 1)} ${units[unit]}`;
    }

    function renderDisputeFiles() {
        if (!disputeFileList || !disputeFileCounter) return;

        if (disputeFiles.length === 0) {
            disputeFileCounter.textContent = 'Chưa chọn file nào';
            disputeFileList.innerHTML = '';
            return;
        }

        disputeFileCounter.textContent = `${disputeFiles.length} file đã chọn`;
        disputeFileList.innerHTML = disputeFiles.map((file, index) => {
            const kind = file.type && file.type.startsWith('video/') ? 'VID' : 'IMG';
            return `
                <div class="dispute-file-item">
                    <div class="dispute-file-type">${kind}</div>
                    <div style="min-width:0;">
                        <div class="dispute-file-name" title="${escapeDisputeHtml(file.name)}">${escapeDisputeHtml(file.name)}</div>
                        <div class="dispute-file-meta">${formatUploadSize(file.size)} · ${escapeDisputeHtml(file.type || 'file')}</div>
                    </div>
                    <button type="button" class="dispute-file-remove" data-index="${index}">Bỏ</button>
                </div>
            `;
        }).join('');

        disputeFileList.querySelectorAll('.dispute-file-remove').forEach((btn) => {
            btn.addEventListener('click', () => {
                disputeFiles.splice(Number(btn.dataset.index), 1);
                syncDisputeInput();
                renderDisputeFiles();
            });
        });
    }

    function syncDisputeInput() {
        if (!disputeFileInput || !window.DataTransfer) return;
        const dataTransfer = new DataTransfer();
        disputeFiles.forEach((file) => dataTransfer.items.add(file));
        disputeFileInput.files = dataTransfer.files;
    }

    function escapeDisputeHtml(value) {
        return String(value).replace(/[&<>"']/g, (char) => ({
            '&': '&amp;',
            '<': '&lt;',
            '>': '&gt;',
            '"': '&quot;',
            "'": '&#039;'
        }[char]));
    }

    if (disputeFileInput) {
        disputeFileInput.addEventListener('change', () => {
            disputeFiles = Array.from(disputeFileInput.files || []).slice(0, 6);
            syncDisputeInput();
            renderDisputeFiles();
            resetDisputeProgress();
        });
    }
    
    function submitDispute(e) {
        e.preventDefault();
        const formEl = document.getElementById('disputeForm');
        const formData = new FormData(formEl);
        const btn = document.getElementById('disputeSubmitBtn');

        if (!disputeFileInput || disputeFileInput.files.length === 0) {
            showOrderToast('Vui lòng chọn ít nhất 1 ảnh hoặc video bằng chứng.', 'warn');
            return;
        }

        btn.disabled = true;
        btn.innerText = 'Đang gửi khiếu nại...';
        disputeProgress.style.display = 'block';
        disputeProgressBar.style.width = '0%';
        disputeProgressText.textContent = 'Đang bắt đầu tải file lên...';

        const xhr = new XMLHttpRequest();
        xhr.open('POST', '/HeThongChamSocCaKoi/backend/api/shop/order_process/submit_dispute.php');
        if (window.KoiCareSGetCommerceCsrf) {
            xhr.setRequestHeader('X-CSRF-Token', window.KoiCareSGetCommerceCsrf());
        }
        xhr.responseType = 'json';
        xhr.timeout = 60000;

        xhr.upload.onprogress = (event) => {
            if (!event.lengthComputable) {
                disputeProgressText.textContent = 'Đang tải file lên...';
                return;
            }
            const percent = Math.max(1, Math.min(99, Math.round((event.loaded / event.total) * 100)));
            disputeProgressBar.style.width = `${percent}%`;
            disputeProgressText.textContent = percent >= 99
                ? 'File đã tải xong, hệ thống đang lưu khiếu nại...'
                : `Đã tải lên ${percent}% (${formatUploadSize(event.loaded)} / ${formatUploadSize(event.total)})`;
        };

        xhr.onload = () => {
            const data = xhr.response;
            if (xhr.status >= 200 && xhr.status < 300 && data && data.success) {
                disputeProgressBar.style.width = '100%';
                disputeProgressText.textContent = 'Tải lên hoàn tất, đang làm mới đơn hàng...';
                showOrderToast(data.message || 'Đã gửi yêu cầu khiếu nại thành công.', 'success');
                setTimeout(() => location.reload(), 800);
                return;
            }

            showOrderToast((data && data.error) || 'Không gửi được khiếu nại.', 'error');
            btn.disabled = false;
            btn.innerText = 'Gửi yêu cầu';
            disputeProgressText.textContent = 'Tải lên thất bại. Vui lòng kiểm tra file và thử lại.';
        };

        xhr.onerror = () => {
            retryDisputeWithFetch(formEl, btn, 'Kết nối upload bị ngắt, đang thử lại bằng chế độ tương thích...');
        };

        xhr.ontimeout = () => {
            retryDisputeWithFetch(formEl, btn, 'Upload phản hồi quá lâu, đang thử lại bằng chế độ tương thích...');
        };

        xhr.send(formData);
    }

    async function retryDisputeWithFetch(formEl, btn, message) {
        try {
            disputeProgress.style.display = 'block';
            disputeProgressBar.style.width = '100%';
            disputeProgressText.textContent = message;

            const res = await fetch('/HeThongChamSocCaKoi/backend/api/shop/order_process/submit_dispute.php', {
                method: 'POST',
                body: new FormData(formEl),
                credentials: 'same-origin'
            });

            const text = await res.text();
            let data = null;
            try {
                data = JSON.parse(text);
            } catch (error) {
                data = null;
            }

            if (res.ok && data && data.success) {
                disputeProgressText.textContent = 'Gửi khiếu nại thành công, đang làm mới đơn hàng...';
                showOrderToast(data.message || 'Đã gửi yêu cầu khiếu nại thành công.', 'success');
                setTimeout(() => location.reload(), 800);
                return;
            }

            const serverMessage = data && data.error
                ? data.error
                : `Máy chủ trả về HTTP ${res.status}.`;
            throw new Error(serverMessage);
        } catch (error) {
            const hint = location.hostname !== 'localhost' && location.hostname !== '127.0.0.1'
                ? ' Nếu bạn đang mở qua koicares.xyz/Cloudflare Tunnel, hãy kiểm tra lại cloudflared vì tunnel đang có dấu hiệu timeout.'
                : '';
            showOrderToast('Không gửi được bằng chứng: ' + error.message + hint, 'error');
            btn.disabled = false;
            btn.innerText = 'Gửi yêu cầu';
            disputeProgressBar.style.width = '0%';
            disputeProgressText.textContent = 'Gửi thất bại. Vui lòng thử lại hoặc mở bằng localhost nếu tunnel Cloudflare đang lỗi.';
        }
    }


    
    window.onclick = function(event) {
        if (event.target === document.getElementById('disputeModal')) {
            document.getElementById('disputeModal').style.display = "none";
        }
        if (event.target === document.getElementById('receiptModal')) {
            closeReceiptModal();
        }
    }
</script>

<?php include '../../../includes/footer.php'; ?>
