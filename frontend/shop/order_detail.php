<?php
// D:\Xampp\htdocs\HeThongChamSocCaKoi\frontend\shop\order_detail.php
session_start();
require_once '../../includes/db.php';
require_once '../../includes/check_login.php';
require_once '../../includes/dispute_helpers.php';
require_once '../../backend/api/utils/fee_calculator.php';

// Chỉ cho Shop hoặc Admin truy cập
if ($_SESSION['role'] !== 'Shop' && $_SESSION['role'] !== 'Admin') {
    header("Location: /HeThongChamSocCaKoi/index.php");
    exit;
}

$shopId = $_SESSION['userid'];
$orderId = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if ($orderId === 0) die("Đơn hàng không tồn tại.");

// 1. LẤY THÔNG TIN ĐƠN HÀNG & NGƯỜI MUA
// Lưu ý: Join với bảng Users để lấy info người mua thực tế
$sqlOrder = "
    SELECT 
        o.*, 
        u.FullName as BuyerName, u.Username as BuyerUser, u.Email as BuyerEmail, u.Phone as BuyerPhone,
        p.PaymentMethod as PayMethodDetail, p.PaymentStatus as PayStatusDetail, p.PaidAt
    FROM Orders o
    JOIN Users u ON o.UserID = u.UserID
    LEFT JOIN Payment p ON o.OrderID = p.OrderID
    WHERE o.OrderID = ?
";
$stmt = $conn->prepare($sqlOrder);
$stmt->bind_param("i", $orderId);
$stmt->execute();
$order = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$order) die("Không tìm thấy đơn hàng.");

// 2. LẤY CHI TIẾT SẢN PHẨM (CHỈ LẤY SẢN PHẨM CỦA SHOP NÀY)
// Tránh trường hợp đơn hàng gộp nhiều shop (nếu hệ thống sau này mở rộng)
$sqlItems = "
    SELECT od.*, p.Name as ProductName, COALESCE(pv.ImageURL, p.ImageURL) AS ImageURL, p.Price, p.ShopID
    FROM OrderDetail od
    JOIN Product p ON od.ProductID = p.ProductID
    LEFT JOIN ProductVariant pv ON pv.VariantID = od.VariantID
    WHERE od.OrderID = ? AND p.ShopID = ?
";
$stmtItems = $conn->prepare($sqlItems);
$stmtItems->bind_param("ii", $orderId, $shopId);
$stmtItems->execute();
$resultItems = $stmtItems->get_result();
$items = [];
$subTotalShop = 0; // Tính lại tổng tiền hàng của riêng shop này
while ($row = $resultItems->fetch_assoc()) {
    $items[] = $row;
    $subTotalShop += $row['UnitPrice'] * $row['Quantity'];
}
$stmtItems->close();

// Nếu không có sản phẩm nào của shop trong đơn này (hack url)
if (empty($items) && $_SESSION['role'] !== 'Admin') {
    die("Bạn không có quyền xem đơn hàng này.");
}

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
            $event['Description'] = 'Theo thông tin từ đơn vị vận chuyển, đơn đã tới địa chỉ nhận hàng. Khách có thể kiểm tra sản phẩm/cá Koi trước khi xác nhận đã nhận.';
        }

        $filtered[] = $event;
    }

    return $filtered;
}

$trackingEvents = kcs_filter_tracking_events_for_display($trackingEvents);

// 3. TÍNH TOÁN TÀI CHÍNH (Hiển thị cho Shop xem lời lãi)
// Giả sử phí sàn được lưu trong Orders hoặc tính nóng (ở đây lấy từ DB nếu có, hoặc hiển thị tạm)
$storedPlatformFee = (float)($order['PlatformFee'] ?? 0);
$storedNetEarnings = (float)($order['NetEarnings'] ?? 0);
$platformVoucherAmount = (float)($order['PlatformVoucherAmount'] ?? 0);
$grossForFee = max(0, (float)($order['TotalAmount'] ?? 0) + $platformVoucherAmount);
$estimatedPlatformFee = $storedPlatformFee > 0 ? $storedPlatformFee : calculatePlatformFee($grossForFee);
$estimatedNetEarnings = max(0, $grossForFee - $estimatedPlatformFee);
$isFinancialFinal = ($order['Status'] === 'Completed' && $storedNetEarnings > 0);
$platformFee = $isFinancialFinal ? $storedPlatformFee : $estimatedPlatformFee;
$netEarnings = $isFinancialFinal ? $storedNetEarnings : $estimatedNetEarnings;
$netEarningsLabel = $isFinancialFinal ? 'THỰC NHẬN ĐÃ GHI NHẬN' : 'DỰ KIẾN THỰC NHẬN';
$trackingEditableStatuses = ['Processing', 'Shipped', 'Delivered'];
$canAddTracking = in_array((string)($order['Status'] ?? ''), $trackingEditableStatuses, true);
$trackingLockedReason = 'Tracking chỉ mở khi đơn đang xử lý, đang vận chuyển hoặc vừa được nhà xe báo đã giao.';
if (in_array((string)($order['Status'] ?? ''), ['Dispute', 'AdminReview'], true)) {
    $trackingLockedReason = 'Đơn đang trong luồng khiếu nại. Hệ thống khóa thêm mốc tracking mới để giữ nguyên bằng chứng trước khi xử lý tranh chấp.';
} elseif (in_array((string)($order['Status'] ?? ''), ['Completed', 'Refunded', 'Cancelled'], true)) {
    $trackingLockedReason = 'Đơn đã kết thúc nên tracking được lưu ở trạng thái chỉ đọc.';
}

$page_title = "Chi tiết đơn hàng #" . $orderId;
include '../../includes/header.php';
?>

<style>
    .order-detail-page { max-width: 1000px; margin: 30px auto; padding: 0 15px; }
    .card-box { background: #fff; border: 1px solid #e2e8f0; border-radius: 12px; padding: 25px; margin-bottom: 20px; box-shadow: 0 4px 6px -1px rgba(0,0,0,0.05); }
    
    .section-title { font-size: 1.1rem; font-weight: 700; color: #334155; margin-bottom: 15px; padding-bottom: 10px; border-bottom: 1px solid #f1f5f9; display: flex; justify-content: space-between; align-items: center; }
    
    .info-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 20px; }
    .info-item label { display: block; font-size: 0.85rem; color: #64748b; margin-bottom: 4px; }
    .info-item div { font-weight: 600; color: #0f172a; }

    /* Table Styles */
    .item-table { width: 100%; border-collapse: collapse; margin-top: 10px; }
    .item-table th { text-align: left; padding: 12px; background: #f8fafc; color: #64748b; font-size: 0.9rem; border-bottom: 2px solid #e2e8f0; }
    .item-table td { padding: 12px; border-bottom: 1px solid #f1f5f9; vertical-align: middle; }
    .prod-img { width: 50px; height: 50px; object-fit: cover; border-radius: 6px; border: 1px solid #e2e8f0; margin-right: 10px; }
    .prod-name { font-weight: 500; display: flex; align-items: center; }

    /* Financial Summary */
    .financial-box { background: #f0f9ff; border: 1px solid #bae6fd; border-radius: 8px; padding: 15px; margin-top: 20px; }
    .fin-row { display: flex; justify-content: space-between; margin-bottom: 8px; font-size: 0.95rem; }
    .fin-row.total { font-weight: 700; font-size: 1.1rem; border-top: 1px dashed #0ea5e9; padding-top: 10px; margin-top: 10px; color: #0284c7; }
    .fin-row.fee { color: #ef4444; }
    .evidence-grid { display: flex; gap: 10px; flex-wrap: wrap; margin-top: 8px; }
    .evidence-card { width: 116px; color: #334155; text-decoration: none; }
    .evidence-card img, .evidence-card video { width: 116px; height: 78px; object-fit: cover; border: 1px solid #cbd5e1; border-radius: 8px; background: #0f172a; }
    .evidence-card span { display: block; margin-top: 5px; font-size: 11px; line-height: 1.25; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }

    /* Badges */
    .badge { padding: 5px 12px; border-radius: 99px; font-size: 0.85rem; font-weight: 600; }
    .badge-PAID { background: #dcfce7; color: #166534; }
    .badge-PENDING { background: #fef9c3; color: #854d0e; }
    .badge-Delivered { background: #ccfbf1; color: #0f766e; }
    .badge-Completed { background: #dcfce7; color: #166534; }
    .badge-Dispute { background: #fee2e2; color: #991b1b; }

    .tracking-list { display: flex; flex-direction: column; gap: 14px; margin-bottom: 20px; }
    .tracking-item { display: grid; grid-template-columns: 120px 1fr; gap: 16px; }
    .tracking-time { color: #64748b; font-size: 0.88rem; }
    .tracking-content { border-left: 3px solid #bfdbfe; padding-left: 16px; }
    .tracking-title { font-weight: 700; color: #0f172a; }
    .tracking-desc { color: #475569; margin-top: 4px; line-height: 1.45; }
    .tracking-meta { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 8px; font-size: 0.85rem; }
    .tracking-pill { background: #eff6ff; color: #0369a1; border: 1px solid #bfdbfe; border-radius: 999px; padding: 4px 9px; }
    .tracking-evidence { margin-top: 10px; max-width: 140px; border-radius: 8px; border: 1px solid #e2e8f0; }
    .tracking-form { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 12px; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 12px; padding: 16px; }
    .tracking-form .full { grid-column: 1 / -1; }
    .tracking-form label { display: block; font-size: 0.82rem; font-weight: 700; color: #475569; margin-bottom: 5px; }
    .tracking-form input, .tracking-form select, .tracking-form textarea { width: 100%; border: 1px solid #cbd5e1; border-radius: 8px; padding: 9px 10px; font: inherit; }
    .tracking-form textarea { min-height: 76px; resize: vertical; }
    .tracking-submit { border: none; background: #0284c7; color: #fff; border-radius: 9px; padding: 10px 16px; font-weight: 700; cursor: pointer; }
    .tracking-guidance { margin: 18px 0 12px; padding: 14px; border: 1px solid #cde8ee; border-radius: 12px; background: linear-gradient(135deg, #f8fdff, #eefafa); }
    .tracking-guidance h3 { margin: 0 0 5px; color: #0f3440; font-size: 1rem; }
    .tracking-guidance p { margin: 0 0 10px; color: #5b6b7c; line-height: 1.45; }
    .tracking-template-row { display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: 10px; align-items: end; }
    .tracking-template-row label { display: grid; gap: 5px; color: #334155; font-size: .82rem; font-weight: 800; }
    .tracking-template-row select { min-height: 44px; border: 1px solid #cbd5e1; border-radius: 10px; padding: 0 10px; font: inherit; background: #fff; }
    .tracking-locked-card { margin-top: 18px; padding: 15px; border: 1px solid #fed7aa; border-radius: 12px; background: #fff7ed; color: #8a4b0f; line-height: 1.5; }
    .tracking-locked-card strong { display: block; margin-bottom: 4px; color: #9a3412; }
    @media (max-width: 700px) { .tracking-form, .tracking-item { grid-template-columns: 1fr; } }

    /* Print Styles */
    @media print {
        header, nav, .btn-print, footer, .no-print { display: none !important; }
        .order-detail-page { margin: 0; padding: 0; max-width: 100%; }
        .card-box { border: none; box-shadow: none; padding: 0; margin-bottom: 30px; }
        body { background: white; }
    }
</style>

<div class="order-detail-page">
    <div style="margin-bottom: 20px; display: flex; justify-content: space-between; align-items: center;" class="no-print">
        <a href="orders_manage.php" style="text-decoration: none; color: #64748b; font-weight: 500;">&larr; Quay lại danh sách</a>
        <div>
            <button onclick="window.print()" class="btn-action" style="background: #334155; color: white; border:none; padding: 10px 20px; border-radius: 8px; cursor: pointer;">
                🖨️ In hóa đơn
            </button>
        </div>
    </div>

    <!-- THÔNG TIN CHUNG -->
    <div class="card-box">
        <div class="section-title">
            <span>Thông tin đơn hàng #<?= $orderId ?></span>
            <span class="badge badge-<?= $order['Status'] ?>"><?= $order['Status'] ?></span>
        </div>
        <div class="info-grid">
            <div class="info-item">
                <label>Ngày đặt hàng</label>
                <div><?= date('d/m/Y H:i', strtotime($order['OrderDate'])) ?></div>
            </div>
            <div class="info-item">
                <label>Phương thức thanh toán</label>
                <div><?= $order['PaymentMethod'] ?></div>
            </div>
            <div class="info-item">
                <label>Trạng thái thanh toán</label>
                <div>
                    <?php if($order['PaymentStatus'] == 'PAID'): ?>
                        <span style="color: #16a34a;">✅ Đã thanh toán (<?= date('d/m/Y', strtotime($order['PaidAt'])) ?>)</span>
                    <?php else: ?>
                        <span style="color: #ea580c;">⏳ Chưa thanh toán</span>
                    <?php endif; ?>
                </div>
            </div>
            <div class="info-item">
                <label>Mã vận chuyển</label>
                <div><?= $order['ShippingCode'] ?: 'Chưa có' ?></div>
            </div>
        </div>
    </div>

    <!-- THÔNG TIN KHÁCH HÀNG & GIAO HÀNG -->
    <div class="card-box">
        <div class="section-title">Thông tin giao nhận</div>
        <div class="info-grid">
            <div class="info-item">
                <label>Người nhận</label>
                <div><?= htmlspecialchars($order['ReceiverName']) ?></div>
            </div>
            <div class="info-item">
                <label>Số điện thoại</label>
                <div><?= htmlspecialchars($order['ReceiverPhone']) ?></div>
            </div>
            <div class="info-item" style="grid-column: span 2;">
                <label>Địa chỉ giao hàng</label>
                <div><?= htmlspecialchars($order['ReceiverAddress']) ?></div>
            </div>
            <?php if($order['ShippingNote']): ?>
            <div class="info-item" style="grid-column: span 2;">
                <label>Ghi chú giao hàng</label>
                <div style="font-style: italic; color: #64748b;">"<?= htmlspecialchars($order['ShippingNote']) ?>"</div>
            </div>
            <?php endif; ?>
        </div>
        
        <!-- Thông tin người mua gốc (User account) -->
        <div style="margin-top: 15px; padding-top: 15px; border-top: 1px dashed #e2e8f0;">
            <div class="info-item">
                <label>Tài khoản đặt hàng</label>
                <div style="display: flex; align-items: center; gap: 10px;">
                    <img src="https://ui-avatars.com/api/?name=<?= urlencode($order['BuyerName']) ?>&background=random" style="width: 24px; height: 24px; border-radius: 50%;">
                    <?= htmlspecialchars($order['BuyerName']) ?> (@<?= htmlspecialchars($order['BuyerUser']) ?>)
                    <a href="#" onclick="openChatWith(<?= $order['UserID'] ?>, '<?= htmlspecialchars($order['BuyerName']) ?>'); return false;" class="no-print" style="font-size: 0.8rem; color: #0ea5e9;">💬 Chat ngay</a>
                </div>
            </div>
        </div>
    </div>

    <!-- DANH SÁCH SẢN PHẨM -->
    <div class="card-box">
        <div class="section-title">Sản phẩm</div>
        <table class="item-table">
            <thead>
                <tr>
                    <th>Sản phẩm</th>
                    <th style="text-align: center;">Đơn giá</th>
                    <th style="text-align: center;">SL</th>
                    <th style="text-align: right;">Thành tiền</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach($items as $item): 
                    $img = $item['ImageURL'] ? (str_starts_with($item['ImageURL'], '/') ? $item['ImageURL'] : '/HeThongChamSocCaKoi/' . $item['ImageURL']) : '/HeThongChamSocCaKoi/assets/images/default_product.png';
                ?>
                <tr>
                    <td>
                        <div class="prod-name">
                            <img src="<?= htmlspecialchars($img) ?>" class="prod-img">
                            <div>
                                <div><?= htmlspecialchars($item['ProductName']) ?></div>
                                <?php if (!empty($item['VariantNameSnapshot'])): ?>
                                    <small style="color: #64748b;">
                                        Phân loại: <?= htmlspecialchars($item['VariantNameSnapshot']) ?>
                                        <?php if (!empty($item['SkuSnapshot'])): ?>
                                            · SKU: <?= htmlspecialchars($item['SkuSnapshot']) ?>
                                        <?php endif; ?>
                                    </small><br>
                                <?php endif; ?>
                                <small style="color: #94a3b8;">ID: #<?= $item['ProductID'] ?></small>
                            </div>
                        </div>
                    </td>
                    <td style="text-align: center;"><?= number_format($item['UnitPrice']) ?> đ</td>
                    <td style="text-align: center;">x<?= $item['Quantity'] ?></td>
                    <td style="text-align: right; font-weight: 600;"><?= number_format($item['UnitPrice'] * $item['Quantity']) ?> đ</td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>

        <!-- Bảng tính tài chính cho Shop -->
        <div class="financial-box">
            <div class="fin-row">
                <span>Tổng tiền hàng (Subtotal)</span>
                <span><?= number_format($subTotalShop) ?> đ</span>
            </div>
            
            <?php if($order['ShippingFeeEstimate'] > 0): ?>
            <div class="fin-row">
                <span>Phí vận chuyển (Thu của khách)</span>
                <span>+ <?= number_format($order['ShippingFeeEstimate']) ?> đ</span>
            </div>
            <?php endif; ?>

            <?php if($order['VoucherDiscount'] > 0): ?>
            <div class="fin-row fee">
                <span>Voucher giảm giá </span>
                <span>- <?= number_format($order['VoucherDiscount']) ?> đ</span>
            </div>
            <?php endif; ?>

            <?php if($platformVoucherAmount > 0): ?>
            <div class="fin-row">
                <span>Voucher sàn tài trợ cho shop</span>
                <span>+ <?= number_format($platformVoucherAmount) ?> đ</span>
            </div>
            <?php endif; ?>
            
            <div class="fin-row fee">
                <span><?= $isFinancialFinal ? 'Phí dịch vụ sàn đã ghi nhận' : 'Phí dịch vụ sàn dự kiến' ?></span>
                <span>- <?= number_format($platformFee) ?> đ</span>
            </div>

            <div class="fin-row total">
                <span><?= $netEarningsLabel ?></span>
                <span><?= number_format($netEarnings) ?> đ</span>
            </div>
            <div style="text-align: right; font-size: 0.8rem; color: #64748b; margin-top: 5px;">
                <?php if ($isFinancialFinal): ?>
                    * Số tiền này đã được cộng vào ví Shop khi đơn hoàn thành.
                <?php else: ?>
                    * Đây là số dự kiến. Hệ thống sẽ chốt và cộng ví Shop khi khách xác nhận đã nhận hàng hoặc admin xử lý shop thắng khiếu nại.
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- TRACKING -->
    <div class="card-box no-print">
        <div class="section-title">Theo dõi vận chuyển</div>

        <?php if (empty($trackingEvents)): ?>
            <div style="color:#64748b; margin-bottom: 16px;">Chưa có mốc tracking chi tiết cho đơn này.</div>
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
                                <?php if (!empty($ev['EventType'])): ?><span class="tracking-pill"><?= htmlspecialchars($ev['EventType']) ?></span><?php endif; ?>
                                <?php if (!empty($ev['LocationName'])): ?><span class="tracking-pill">📌 <?= htmlspecialchars($ev['LocationName']) ?></span><?php endif; ?>
                                <?php if ($ev['Latitude'] !== null && $ev['Longitude'] !== null): ?>
                                    <a class="tracking-pill" target="_blank" href="https://www.openstreetmap.org/?mlat=<?= urlencode($ev['Latitude']) ?>&mlon=<?= urlencode($ev['Longitude']) ?>#map=15/<?= urlencode($ev['Latitude']) ?>/<?= urlencode($ev['Longitude']) ?>">Map</a>
                                <?php endif; ?>
                                <?php if ($ev['WaterTempC'] !== null): ?><span class="tracking-pill"><?= htmlspecialchars($ev['WaterTempC']) ?>°C</span><?php endif; ?>
                                <?php if (!empty($ev['OxygenNote'])): ?><span class="tracking-pill">Oxy: <?= htmlspecialchars($ev['OxygenNote']) ?></span><?php endif; ?>
                                <?php if (!empty($ev['HandlerName'])): ?><span class="tracking-pill">Phụ trách: <?= htmlspecialchars($ev['HandlerName']) ?></span><?php endif; ?>
                            </div>
                            <?php if (!empty($ev['EvidenceURL'])): ?>
                                <a href="<?= htmlspecialchars($ev['EvidenceURL']) ?>" target="_blank">
                                    <img src="<?= htmlspecialchars($ev['EvidenceURL']) ?>" class="tracking-evidence" alt="Bằng chứng vận chuyển">
                                </a>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <?php if ($canAddTracking): ?>
        <div class="tracking-guidance">
            <h3>Nhật ký chăm sóc & vận chuyển nội bộ</h3>
            <p>Vì KoiCareS chưa kết nối trực tiếp hãng vận chuyển, shop nên ghi các mốc kiểm soát quan trọng: sức khỏe cá, đóng oxy/túi vận chuyển, bàn giao nhà xe và mốc nhà xe báo đã giao.</p>
            <div class="tracking-template-row">
                <label>
                    Chọn mẫu cập nhật nhanh
                    <select id="tracking-template">
                        <option value="">Tự nhập thủ công</option>
                        <option value="koi_health">Kiểm tra sức khỏe cá Koi trước khi giao</option>
                        <option value="koi_packaging">Đóng oxy/túi vận chuyển cá sống</option>
                        <option value="handover">Bàn giao cho nhà xe/đơn vị vận chuyển</option>
                        <option value="delivery">Hàng đã tới điểm giao/khách nhận kiểm tra</option>
                        <option value="incident">Ghi nhận bất thường cần theo dõi</option>
                    </select>
                </label>
            </div>
        </div>

        <form id="tracking-form" class="tracking-form" enctype="multipart/form-data">
            <input type="hidden" name="order_id" value="<?= $orderId ?>">
            <div>
                <label>Loại mốc</label>
                <select name="event_type">
                    <option value="general">Thông thường</option>
                    <option value="shipping">Vận chuyển</option>
                    <option value="koi_health">Kiểm tra cá koi</option>
                    <option value="koi_packaging">Đóng gói cá koi</option>
                    <option value="handover">Bàn giao</option>
                    <option value="delivery">Đang giao</option>
                </select>
            </div>
            <div>
                <label>Trạng thái liên quan</label>
                <input name="status_code" placeholder="VD: Processing, Shipped">
            </div>
            <div class="full">
                <label>Tiêu đề *</label>
                <input name="title" required placeholder="VD: Cá đã được kiểm tra sức khỏe trước khi giao">
            </div>
            <div class="full">
                <label>Mô tả</label>
                <textarea name="description" placeholder="Mô tả ngắn gọn tình trạng đơn hàng/cá koi"></textarea>
            </div>
            <div>
                <label>Địa điểm</label>
                <input name="location_name" placeholder="VD: Trại koi quận 12">
            </div>
            <div>
                <label>Thời gian</label>
                <input type="datetime-local" name="event_time">
            </div>
            <div>
                <label>Latitude</label>
                <input name="latitude" placeholder="10.762622">
            </div>
            <div>
                <label>Longitude</label>
                <input name="longitude" placeholder="106.660172">
            </div>
            <div>
                <label>Nhiệt độ nước (cá koi)</label>
                <input name="water_temp_c" placeholder="24.5">
            </div>
            <div>
                <label>Oxy/đóng gói</label>
                <input name="oxygen_note" placeholder="Túi oxy kép / tank sục khí">
            </div>
            <div>
                <label>Người phụ trách</label>
                <input name="handler_name" placeholder="Tên nhân viên/đơn vị vận chuyển">
            </div>
            <div>
                <label>Ảnh bằng chứng</label>
                <input type="file" name="evidence" accept="image/png,image/jpeg,image/webp">
            </div>
            <div class="full" style="display:flex; justify-content:flex-end;">
                <button type="submit" class="tracking-submit">Lưu nhật ký vận chuyển</button>
            </div>
        </form>
        <?php else: ?>
            <div class="tracking-locked-card">
                <strong>Tracking đang ở chế độ chỉ đọc</strong>
                <?= htmlspecialchars($trackingLockedReason) ?>
            </div>
        <?php endif; ?>
    </div>

    <!-- KHIẾU NẠI (NẾU CÓ) -->
    <?php if($order['Status'] == 'Dispute' || $order['Status'] == 'AdminReview' || $order['DisputeReason']): ?>
    <div class="card-box" style="border: 1px solid #fca5a5; background: #fef2f2;">
        <div class="section-title" style="color: #b91c1c; border-bottom-color: #fecaca;">⚠️ Thông tin khiếu nại</div>
        <div style="margin-bottom: 10px;">
            <strong>Lý do khách báo:</strong> <?= htmlspecialchars($order['DisputeReason']) ?>
        </div>
        <?php if($order['DisputeEvidence']): ?>
        <div>
            <strong>Bằng chứng:</strong>
            <div class="evidence-grid">
                <?php foreach (normalize_dispute_evidence($order['DisputeEvidence'] ?? '') as $evidence): ?>
                    <?php
                        $safeUrl = htmlspecialchars($evidence['url']);
                        $safeName = htmlspecialchars($evidence['name']);
                        $safeSize = htmlspecialchars(format_dispute_file_size((int)$evidence['size']));
                    ?>
                    <a href="<?= $safeUrl ?>" target="_blank" class="evidence-card" title="<?= $safeName ?>">
                        <?php if ($evidence['type'] === 'video'): ?>
                            <video src="<?= $safeUrl ?>" muted preload="metadata"></video>
                        <?php else: ?>
                            <img src="<?= $safeUrl ?>" alt="<?= $safeName ?>">
                        <?php endif; ?>
                        <span><?= $safeName ?><?= $safeSize ? ' · ' . $safeSize : '' ?></span>
                    </a>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>
        
        <?php if(!empty($order['AdminVerdict'])): ?>
        <div style="margin-top: 15px; padding-top: 10px; border-top: 1px solid #fecaca; color: #9a3412;">
            <strong>👮 Phán quyết của Admin:</strong> <?= htmlspecialchars($order['AdminVerdict']) ?>
        </div>
        <?php endif; ?>
    </div>
    <?php endif; ?>

</div>

<!-- Nhúng Chat Widget vào để nút Chat hoạt động -->
<?php include 'orders_manage.php_chat_partial.php'; // Hoặc include lại file chat_widget nếu cần ?>
<script src="/HeThongChamSocCaKoi/assets/js/chat/chat_widget.js"></script>
<script>
const trackingTemplates = {
    koi_health: {
        event_type: 'koi_health',
        status_code: 'Processing',
        title: 'Đã kiểm tra sức khỏe cá Koi trước khi giao',
        description: 'Cá bơi ổn định, không ghi nhận dấu hiệu bất thường rõ rệt trước khi đóng gói.',
        oxygen_note: 'Chưa đóng oxy',
        handler_name: 'Nhân viên kiểm tra hồ/cá'
    },
    koi_packaging: {
        event_type: 'koi_packaging',
        status_code: 'Processing',
        title: 'Đã đóng oxy và chuẩn bị vận chuyển cá sống',
        description: 'Cá được đóng túi/tank theo quy trình vận chuyển cá Koi sống. Shop khuyến nghị khách kiểm tra ngay khi nhận.',
        oxygen_note: 'Túi oxy kép / tank sục khí',
        handler_name: 'Nhân viên đóng gói'
    },
    handover: {
        event_type: 'handover',
        status_code: 'Shipped',
        title: 'Đã bàn giao cho đơn vị vận chuyển',
        description: 'Đơn đã rời shop. Shop tiếp tục theo dõi tiến trình và hỗ trợ khách nếu phát sinh bất thường.',
        oxygen_note: 'Đã bàn giao kèm hướng dẫn giữ nhiệt/oxy',
        handler_name: 'Nhân viên bàn giao'
    },
    delivery: {
        event_type: 'delivery',
        status_code: 'Delivered',
        title: 'Nhà xe báo đã tới điểm giao',
        description: 'Theo thông tin từ nhà xe/đơn vị vận chuyển, đơn đã tới địa chỉ nhận. Khách nên kiểm tra sản phẩm/cá Koi trước khi xác nhận đã nhận.',
        oxygen_note: '',
        handler_name: 'Đơn vị vận chuyển'
    },
    incident: {
        event_type: 'general',
        status_code: 'Shipped',
        title: 'Ghi nhận bất thường trong quá trình vận chuyển',
        description: 'Shop ghi nhận tình huống cần theo dõi thêm và sẽ cập nhật cho khách ngay khi có thông tin mới.',
        oxygen_note: '',
        handler_name: 'Nhân viên phụ trách'
    }
};

document.getElementById('tracking-template')?.addEventListener('change', (event) => {
    const tpl = trackingTemplates[event.target.value];
    const form = document.getElementById('tracking-form');
    if (!tpl || !form) return;
    Object.entries(tpl).forEach(([name, value]) => {
        const field = form.elements[name];
        if (field) field.value = value;
    });
});

function shopOrderToast(message, type = 'info') {
    let stack = document.getElementById('shop-order-toast-stack');
    if (!stack) {
        stack = document.createElement('div');
        stack.id = 'shop-order-toast-stack';
        stack.style.cssText = 'position:fixed;right:18px;bottom:86px;z-index:2500;display:grid;gap:10px;max-width:min(360px,calc(100vw - 32px));';
        document.body.appendChild(stack);
    }
    const item = document.createElement('div');
    const palette = {
        success: ['#dcfce7', '#166534'],
        error: ['#fee2e2', '#991b1b'],
        info: ['#e0f2fe', '#075985']
    }[type] || ['#e0f2fe', '#075985'];
    item.style.cssText = `padding:13px 15px;border-radius:14px;border:1px solid rgba(15,23,42,.1);background:${palette[0]};color:${palette[1]};box-shadow:0 16px 36px rgba(15,23,42,.16);font-weight:800;line-height:1.4;`;
    item.textContent = message;
    stack.appendChild(item);
    setTimeout(() => item.remove(), 3600);
}

document.getElementById('tracking-form')?.addEventListener('submit', async (event) => {
    event.preventDefault();
    const form = event.currentTarget;
    const submitBtn = form.querySelector('.tracking-submit');
    const originalText = submitBtn.textContent;
    submitBtn.disabled = true;
    submitBtn.textContent = 'Đang lưu...';

    try {
        const res = await fetch('/HeThongChamSocCaKoi/backend/api/shop/tracking/add_event.php', {
            method: 'POST',
            body: new FormData(form)
        });
        const data = await res.json();
        if (!data.success) {
            shopOrderToast(data.error || 'Không thể thêm tracking.', 'error');
            return;
        }
        shopOrderToast('Đã lưu nhật ký vận chuyển.', 'success');
        setTimeout(() => window.location.reload(), 450);
    } catch (err) {
        shopOrderToast('Lỗi kết nối khi thêm tracking.', 'error');
    } finally {
        submitBtn.disabled = false;
        submitBtn.textContent = originalText;
    }
});
</script>

<?php include '../../includes/footer.php'; ?>
