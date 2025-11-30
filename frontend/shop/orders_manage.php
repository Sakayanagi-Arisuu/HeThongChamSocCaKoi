<?php
// D:\Xampp\htdocs\HeThongChamSocCaKoi\frontend\shop\orders_manage.php
session_start();
require_once '../../includes/db.php';
require_once '../../includes/check_login.php';

// Chỉ cho Shop hoặc Admin truy cập
if ($_SESSION['role'] !== 'Shop' && $_SESSION['role'] !== 'Admin') {
    header("Location: /HeThongChamSocCaKoi/index.php");
    exit;
}

$shopId = $_SESSION['userid'];
$currentTab = isset($_GET['tab']) ? $_GET['tab'] : 'Pending';

// ===============================================
// QUERY LẤY DANH SÁCH ĐƠN HÀNG + LỜI PHÁN QUYẾT ADMIN (QUAN TRỌNG)
// ===============================================
$sql = "
    SELECT 
        o.OrderID, o.OrderDate, o.TotalAmount, o.Status, o.PaymentStatus, o.PaymentMethod,
        o.ReceiverName, o.ReceiverPhone, o.ReceiverAddress,
        o.ShippingCarrier, o.ShippingCode,
        o.DisputeReason, o.DisputeEvidence,
        -- Subquery lấy lời phán quyết mới nhất của Admin (QUAN TRỌNG)
        (
            SELECT Note 
            FROM OrderStatusHistory 
            WHERE OrderID = o.OrderID AND (NewStatus = 'Completed' OR NewStatus = 'Refunded') AND Note LIKE 'Admin%'
            ORDER BY ChangedAt DESC LIMIT 1
        ) as AdminVerdict
    FROM Orders o
    WHERE o.Status = ?
    AND EXISTS (
        SELECT 1 FROM OrderDetail od 
        JOIN Product p ON od.ProductID = p.ProductID
        WHERE od.OrderID = o.OrderID AND p.ShopID = ?
    )
    ORDER BY o.OrderDate DESC
";

$stmt = $conn->prepare($sql);
$stmt->bind_param("si", $currentTab, $shopId);
$stmt->execute();
$result = $stmt->get_result();
$orders = [];
while ($row = $result->fetch_assoc()) {
    $orders[] = $row;
}
$stmt->close();

// Danh sách các Tab trạng thái (Đã thêm Refunded)
$tabs = [
    'Pending'     => 'Chờ xác nhận',
    'Processing'  => 'Chuẩn bị hàng',
    'Shipped'     => 'Đang vận chuyển',
    'Completed'   => 'Hoàn thành',
    'Dispute'     => 'Đang khiếu nại', 
    'AdminReview' => 'Chờ Admin xử lý',
    'Refunded'    => 'Đã hoàn tiền (Thua kiện)', // Tab mới
    'Cancelled'   => 'Đã hủy'
];

$page_title = "Quản lý đơn hàng";
include '../../includes/header.php';
include '../../includes/navbar.php';
?>

<style>
    .shop-order-container { max-width: 1200px; margin: 30px auto; padding: 0 15px; }
    
    /* Tabs Style */
    .status-tabs { display: flex; gap: 10px; border-bottom: 2px solid #eee; margin-bottom: 20px; overflow-x: auto; padding-bottom: 5px; }
    .status-tab { padding: 10px 20px; cursor: pointer; text-decoration: none; color: #64748b; font-weight: 500; white-space: nowrap; border-radius: 5px 5px 0 0; }
    .status-tab:hover { background: #f8fafc; }
    .status-tab.active { border-bottom: 2px solid #0ea5e9; color: #0ea5e9; font-weight: 700; background: #f0f9ff; }
    
    /* Order Card Style */
    .order-card { border: 1px solid #e2e8f0; border-radius: 12px; padding: 20px; margin-bottom: 20px; background: white; box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.05); }
    .order-header { display: flex; justify-content: space-between; align-items: center; border-bottom: 1px dashed #e2e8f0; padding-bottom: 10px; margin-bottom: 15px; }
    .order-id { font-weight: 700; color: #0f172a; font-size: 1.1rem; }
    .order-date { color: #64748b; font-size: 0.9rem; }
    
    .order-body { display: grid; grid-template-columns: 1fr 1fr; gap: 20px; }
    .info-group label { display: block; font-size: 0.85rem; color: #64748b; margin-bottom: 4px; font-weight: 500; }
    .info-group div { font-weight: 500; color: #334155; }
    
    .order-actions { margin-top: 20px; display: flex; justify-content: flex-end; gap: 10px; border-top: 1px solid #f1f5f9; padding-top: 15px; }
    
    /* Buttons */
    .btn-action { border: none; padding: 10px 18px; border-radius: 8px; font-weight: 600; cursor: pointer; display: inline-flex; align-items: center; gap: 6px; font-size: 0.9rem; text-decoration: none; transition: 0.2s; }
    .btn-view { background: #f1f5f9; color: #334155; }
    .btn-view:hover { background: #e2e8f0; }
    .btn-ship { background: #0ea5e9; color: white; }
    .btn-ship:hover { background: #0284c7; }
    .btn-dispute { background: #dc2626; color: white; }
    .btn-dispute:hover { background: #b91c1c; }

    /* Badges */
    .badge { padding: 4px 10px; border-radius: 20px; font-size: 0.75rem; font-weight: 700; text-transform: uppercase; }
    .badge-PAID { background: #dcfce7; color: #166534; }
    .badge-PENDING { background: #fef9c3; color: #854d0e; }
    .badge-CANCELLED { background: #f1f5f9; color: #64748b; }
    .badge-Dispute { background: #fee2e2; color: #991b1b; }
    .badge-AdminReview { background: #ffedd5; color: #9a3412; }
    .badge-Refunded { background: #f3f4f6; color: #374151; text-decoration: line-through; }

    /* Modal Styles */
    .modal { display: none; position: fixed; z-index: 9999; left: 0; top: 0; width: 100%; height: 100%; background-color: rgba(0,0,0,0.6); overflow-y: auto; }
    .modal-content { background-color: #fff; margin: 50px auto; padding: 25px; border-radius: 16px; width: 90%; max-width: 600px; position: relative; box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.25); }
    
    .close-modal { position: absolute; top: 15px; right: 20px; font-size: 28px; cursor: pointer; color: #94a3b8; }
    .form-group { margin-bottom: 15px; }
    .form-group label { display: block; margin-bottom: 6px; font-weight: 600; color: #334155; }
    .form-group input, .form-group textarea, .form-group select { width: 100%; padding: 10px 12px; border: 1px solid #cbd5e1; border-radius: 8px; }
    
    /* Dispute Grid in Modal */
    .dispute-info-box { background: #fff1f2; border: 1px solid #fecaca; padding: 15px; border-radius: 8px; margin-bottom: 20px; }
    .evidence-grid { display: flex; gap: 5px; flex-wrap: wrap; margin-top: 10px; }
    .resolve-btns { display: flex; gap: 15px; margin-top: 20px; }
    .btn-refund { flex: 1; background: #64748b; color: white; border: none; padding: 12px; border-radius: 8px; cursor: pointer; font-weight: 600; }
    .btn-reject { flex: 1; background: #0ea5e9; color: white; border: none; padding: 12px; border-radius: 8px; cursor: pointer; font-weight: 600; }
</style>

<div class="shop-order-container">
    <h1>Quản lý đơn hàng</h1>
    
    <div class="status-tabs">
        <?php foreach ($tabs as $key => $label): ?>
            <a href="?tab=<?= $key ?>" class="status-tab <?= $currentTab === $key ? 'active' : '' ?>">
                <?= $label ?>
            </a>
        <?php endforeach; ?>
    </div>

    <div class="order-list">
        <?php if (empty($orders)): ?>
            <div style="text-align:center; padding: 60px; color: #94a3b8;">
                <p>Không có đơn hàng nào trong mục này.</p>
            </div>
        <?php else: ?>
            <?php foreach ($orders as $order): ?>
                <div class="order-card">
                    <div class="order-header">
                        <div>
                            <span class="order-id">#<?= $order['OrderID'] ?></span>
                            <span class="order-date"> • <?= date('d/m/Y H:i', strtotime($order['OrderDate'])) ?></span>
                        </div>
                        <div>
                            <?php if($order['Status'] == 'Dispute'): ?>
                                <span class="badge badge-Dispute">⚠️ KHIẾU NẠI</span>
                            <?php elseif($order['Status'] == 'AdminReview'): ?>
                                <span class="badge badge-AdminReview">⚖️ CHỜ ADMIN</span>
                            <?php elseif($order['Status'] == 'Refunded'): ?>
                                <span class="badge badge-Refunded">ĐÃ HOÀN TIỀN</span>
                            <?php else: ?>
                                <span class="badge badge-<?= $order['PaymentStatus'] ?>">
                                    <?= $order['PaymentStatus'] === 'PAID' ? 'ĐÃ THANH TOÁN' : 'CHƯA TT' ?>
                                </span>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="order-body">
                        <div class="info-group">
                            <label>Khách hàng:</label>
                            <div><?= htmlspecialchars($order['ReceiverName']) ?></div>
                            <div style="font-size:0.9rem; color:#64748b"><?= htmlspecialchars($order['ReceiverPhone']) ?></div>
                        </div>
                        <div class="info-group">
                            <label>Địa chỉ giao:</label>
                            <div style="font-size:0.9rem;"><?= htmlspecialchars($order['ReceiverAddress']) ?></div>
                        </div>
                        <div class="info-group">
                            <label>Tổng thu:</label>
                            <div style="color:#ef4444; font-weight:700;">
                                <?= number_format($order['TotalAmount']) ?> đ
                            </div>
                        </div>
                        
                        <?php if ($order['ShippingCarrier']): ?>
                        <div class="info-group">
                            <label>Vận chuyển:</label>
                            <div><?= htmlspecialchars($order['ShippingCarrier']) ?></div>
                            <small>Mã: <?= htmlspecialchars($order['ShippingCode']) ?></small>
                        </div>
                        <?php endif; ?>
                    </div>

                    <?php if ($order['AdminVerdict']): ?>
                        <div style="margin-top:15px; padding:10px; background:#f0fdf4; border:1px solid #bbf7d0; border-radius:8px; color:#166534; font-size: 0.95rem;">
                            👮 <strong>Kết quả xử lý:</strong> <?= htmlspecialchars($order['AdminVerdict']) ?>
                        </div>
                    <?php endif; ?>

                    <div class="order-actions">
                        <a href="/HeThongChamSocCaKoi/frontend/customer/shopping/order_detail.php?id=<?= $order['OrderID'] ?>" class="btn-action btn-view" target="_blank">
                            👁️ Xem chi tiết
                        </a>

                        <?php if ($currentTab === 'Processing'): ?>
                            <button class="btn-action btn-ship" onclick="openShipModal(<?= $order['OrderID'] ?>)">🚚 Giao hàng</button>
                        <?php endif; ?>
                        
                        <?php if ($currentTab === 'Dispute'): ?>
                            <button class="btn-action btn-dispute" onclick='openResolveModal(<?= json_encode($order) ?>)'>🚨 Xử lý khiếu nại</button>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</div>

<div id="shipModal" class="modal">
    <div class="modal-content">
        <span class="close-modal" onclick="closeModal('shipModal')">&times;</span>
        <h2>🚚 Cập nhật vận chuyển</h2>
        <form id="shippingForm" onsubmit="submitShipping(event)">
            <input type="hidden" id="shipOrderId" name="order_id">
            <div class="form-group"><label>Đơn vị vận chuyển *</label><input type="text" name="carrier" placeholder="VD: Nhà xe Phương Trang..." required></div>
            <div class="form-group"><label>Mã vận đơn / Biển số *</label><input type="text" name="code" placeholder="VD: 51B-1234..." required></div>
            <div class="form-group"><label>SĐT Nhà xe</label><input type="text" name="carrier_contact" placeholder="VD: 0912..."></div>
            <div class="form-group"><label>Dự kiến đến *</label><input type="datetime-local" name="estimated_date" required></div>
            <div class="form-group"><label>Ghi chú</label><textarea name="shipping_note" placeholder="Hướng dẫn nhận hàng..."></textarea></div>
            <div class="form-group"><label>Phí ship (báo khách)</label><input type="number" name="fee"></div>
            <div class="form-group"><label>Ảnh bill</label><input type="file" name="image" accept="image/*"></div>
            <button type="submit" class="btn-action btn-ship" style="width:100%;">✅ Xác nhận đã gửi</button>
        </form>
    </div>
</div>

<div id="resolveModal" class="modal">
    <div class="modal-content">
        <span class="close-modal" onclick="closeModal('resolveModal')">&times;</span>
        <h2 style="color:#b91c1c;">🚨 Giải quyết khiếu nại</h2>
        
        <div class="dispute-info-box">
            <strong style="color:#b91c1c;">Lý do khách báo:</strong>
            <p id="disputeReasonText" style="margin:5px 0 15px 0; color:#333;"></p>
            <strong>Bằng chứng:</strong>
            <p id="noEvidenceText" style="display:none; color:#64748b; font-style:italic;">(Không có ảnh)</p>
        </div>

        <div class="form-group">
            <label>Phản hồi của Shop:</label>
            <textarea id="disputeReply" rows="3" placeholder="Giải thích lý do từ chối hoặc lời nhắn..."></textarea>
        </div>

        <div class="resolve-btns">
            <button class="btn-refund" onclick="submitResolve('refund')">💸 Chấp nhận hoàn tiền</button>
            <button class="btn-reject" onclick="submitResolve('reject')">🛡️ Từ chối & Gửi Admin</button>
        </div>
    </div>
</div>

<script>
    function closeModal(id) { document.getElementById(id).style.display = 'none'; }
    window.onclick = function(event) { if (event.target.classList.contains('modal')) event.target.style.display = 'none'; }

    // Logic Giao hàng
    function openShipModal(orderId) {
        document.getElementById('shipOrderId').value = orderId;
        document.getElementById('shipModal').style.display = 'block';
    }
    async function submitShipping(e) {
    e.preventDefault();

    const formEl  = document.getElementById('shippingForm'); // element <form>
    const form    = new FormData(formEl);                    // dữ liệu FormData
    const btn     = formEl.querySelector('button[type="submit"]');

    btn.disabled = true;
    btn.innerText = 'Đang xử lý...';

    try {
        const res = await fetch('/HeThongChamSocCaKoi/backend/api/shop/order_process/update_shipping.php', {
            method: 'POST',
            body: form
        });
        const data = await res.json();
        if (data.success) {
            alert("✅ " + data.message);
            location.reload();
        } else {
            alert("❌ " + (data.error || 'Lỗi'));
        }
    } catch (err) {
        alert("Lỗi kết nối");
    } finally {
        btn.disabled = false;
        btn.innerText = '✅ Xác nhận đã gửi';
    }
}


    // Logic Dispute
    let currentDisputeId = 0;
    function openResolveModal(order) {
        currentDisputeId = order.OrderID;
        document.getElementById('disputeReasonText').innerText = order.DisputeReason;
        document.getElementById('disputeReply').value = ''; 

        // XỬ LÝ HIỂN THỊ ẢNH (JSON)
        const container = document.querySelector('.dispute-info-box');
        const oldGrid = container.querySelector('.evidence-grid');
        if(oldGrid) oldGrid.remove();

        const grid = document.createElement('div');
        grid.className = 'evidence-grid';
        
        let files = [];
        try { files = JSON.parse(order.DisputeEvidence); } catch(e) { if(order.DisputeEvidence) files = [order.DisputeEvidence]; }

        if (files && files.length > 0) {
            files.forEach(file => {
                let el = (file.endsWith('.mp4') || file.endsWith('.mov')) ? document.createElement('video') : document.createElement('img');
                el.src = file;
                if(el.tagName === 'VIDEO') el.controls = true;
                el.style.cssText = 'width:80px; height:80px; object-fit:cover; border-radius:4px; cursor:pointer; border:1px solid #ccc;';
                el.onclick = () => window.open(file, '_blank');
                grid.appendChild(el);
            });
            container.appendChild(grid);
            document.getElementById('noEvidenceText').style.display = 'none';
        } else {
            document.getElementById('noEvidenceText').style.display = 'block';
        }
        document.getElementById('resolveModal').style.display = 'block';
    }

    async function submitResolve(action) {
        const reply = document.getElementById('disputeReply').value.trim();
        if (!reply) { alert("Vui lòng nhập phản hồi."); return; }
        if (!confirm(action === 'refund' ? "Chấp nhận hoàn tiền?" : "Từ chối và gửi Admin?")) return;

        try {
            const res = await fetch('/HeThongChamSocCaKoi/backend/api/shop/order_process/resolve_dispute.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ order_id: currentDisputeId, action: action, reply: reply })
            });
            const data = await res.json();
            if (data.success) { alert("✅ " + data.message); location.reload(); } else { alert("❌ " + data.error); }
        } catch (err) { alert("Lỗi kết nối."); }
    }
</script>

<?php include '../../includes/footer.php'; ?>