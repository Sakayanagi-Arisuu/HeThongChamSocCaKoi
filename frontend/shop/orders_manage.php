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
// QUERY LẤY DANH SÁCH ĐƠN HÀNG
// ===============================================
$sql = "
    SELECT 
        o.OrderID, o.OrderDate, o.TotalAmount, o.Status, o.PaymentStatus, o.PaymentMethod,
        o.ReceiverName, o.ReceiverPhone, o.ReceiverAddress, o.UserID, -- Thêm UserID
        o.ShippingCarrier, o.ShippingCode,
        o.DisputeReason, o.DisputeEvidence,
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

$tabs = [
    'Pending'     => 'Chờ xác nhận',
    'Processing'  => 'Chuẩn bị hàng',
    'Shipped'     => 'Đang vận chuyển',
    'Completed'   => 'Hoàn thành',
    'Dispute'     => 'Đang khiếu nại', 
    'AdminReview' => 'Chờ Admin xử lý',
    'Refunded'    => 'Đã hoàn tiền', 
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
    .btn-chat-small { background: #dbeafe; color: #2563eb; padding: 4px 10px; border-radius: 99px; font-size: 0.75rem; text-decoration: none; display: inline-flex; align-items: center; gap: 4px; border: 1px solid #bfdbfe; margin-left: 8px; cursor: pointer; }
    .btn-chat-small:hover { background: #2563eb; color: white; }

    /* Badges */
    .badge { padding: 4px 10px; border-radius: 20px; font-size: 0.75rem; font-weight: 700; text-transform: uppercase; }
    .badge-PAID { background: #dcfce7; color: #166534; }
    .badge-PENDING { background: #fef9c3; color: #854d0e; }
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
    
    /* Dispute Grid */
    .dispute-info-box { background: #fff1f2; border: 1px solid #fecaca; padding: 15px; border-radius: 8px; margin-bottom: 20px; }
    .resolve-btns { display: flex; gap: 15px; margin-top: 20px; }
    .btn-refund { flex: 1; background: #64748b; color: white; border: none; padding: 12px; border-radius: 8px; cursor: pointer; font-weight: 600; }
    .btn-reject { flex: 1; background: #0ea5e9; color: white; border: none; padding: 12px; border-radius: 8px; cursor: pointer; font-weight: 600; }

    /* Chat Widget CSS Embed */
    #chat-widget { position: fixed; bottom: 20px; right: 20px; z-index: 9999; font-family: sans-serif; }
    .chat-toggle-btn { width: 60px; height: 60px; border-radius: 50%; background: #0ea5e9; color: white; display: flex; align-items: center; justify-content: center; cursor: pointer; box-shadow: 0 4px 12px rgba(0,0,0,0.15); transition: transform 0.2s; }
    .chat-toggle-btn:hover { transform: scale(1.1); }
    .chat-window { display: none; width: 350px; height: 450px; background: white; border-radius: 12px; box-shadow: 0 5px 20px rgba(0,0,0,0.2); flex-direction: column; overflow: hidden; position: absolute; bottom: 70px; right: 0; border: 1px solid #e2e8f0; }
    .chat-header { background: #0ea5e9; color: white; padding: 12px; font-weight: bold; display: flex; justify-content: space-between; }
    .chat-inbox { flex: 1; overflow-y: auto; display: none; }
    .chat-inbox.active { display: block; }
    .conv-item { padding: 10px; border-bottom: 1px solid #f1f5f9; cursor: pointer; display: flex; align-items: center; gap: 10px; }
    .conv-item:hover { background: #f8fafc; }
    .conv-avatar { width: 40px; height: 40px; border-radius: 50%; background-color: #ddd; object-fit: cover; }
    .unread-badge { background: red; color: white; font-size: 10px; padding: 2px 6px; border-radius: 10px; margin-left: auto; }
    .chat-messages { flex: 1; overflow-y: auto; padding: 10px; background: #f8fafc; display: flex; flex-direction: column; gap: 8px; }
    .msg { max-width: 80%; padding: 8px 12px; border-radius: 12px; font-size: 13px; line-height: 1.4; }
    .msg.me { align-self: flex-end; background: #0ea5e9; color: white; border-bottom-right-radius: 2px; }
    .msg.them { align-self: flex-start; background: #e2e8f0; color: #334155; border-bottom-left-radius: 2px; }
    .chat-input-area { padding: 10px; border-top: 1px solid #e2e8f0; display: flex; gap: 5px; }
    .chat-input-area input { flex: 1; padding: 8px; border: 1px solid #cbd5e1; border-radius: 20px; outline: none; }
    .chat-input-area button { background: #0ea5e9; color: white; border: none; padding: 0 15px; border-radius: 20px; cursor: pointer; }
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
                            <div style="display:flex; align-items:center;">
                                <?= htmlspecialchars($order['ReceiverName']) ?>
                                <!-- NÚT CHAT VỚI KHÁCH -->
                                <button class="btn-chat-small" onclick="openChatWith(<?= $order['UserID'] ?>, '<?= htmlspecialchars($order['ReceiverName']) ?>')">
                                    💬 Chat
                                </button>
                            </div>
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
                        <a href="/HeThongChamSocCaKoi/frontend/shop/order_detail.php?id=<?= $order['OrderID'] ?>" class="btn-action btn-view" target="_blank">
                            👁️ Xem chi tiết
                        </a>

                        <?php if ($order['Status'] === 'Pending'): ?>
                            <button class="btn-action btn-dispute" onclick="confirmCancel(<?= $order['OrderID'] ?>, false)">
                                ❌ Từ chối đơn
                            </button>
                        <?php endif; ?>

                        <?php if ($currentTab === 'Processing'): ?>
                            <button class="btn-action btn-ship" onclick="openShipModal(<?= $order['OrderID'] ?>)">
                                🚚 Giao hàng
                            </button>
                            <!-- Hủy khi đã thanh toán (Hoàn tiền) -->
                            <button class="btn-action btn-dispute" style="background:#64748b" onclick="confirmCancel(<?= $order['OrderID'] ?>, true)">
                                🚫 Hủy & Hoàn tiền
                            </button>
                        <?php endif; ?>
                        
                        <?php if ($currentTab === 'Dispute'): ?>
                            <button class="btn-action btn-dispute" onclick='openResolveModal(<?= json_encode($order) ?>)'>
                                🚨 Xử lý khiếu nại
                            </button>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</div>

<!-- ================= MODALS ================= -->

<!-- 1. Modal Hủy Đơn -->
<div id="cancelModal" class="modal" style="display:none;">
    <div class="modal-content">
        <span class="close-modal" onclick="closeModal('cancelModal')">&times;</span>
        <h3 style="color:#b91c1c">Xác nhận hủy đơn</h3>
        <p id="cancelWarning" style="font-size:14px; margin-bottom:15px;"></p>
        <textarea id="cancelReason" placeholder="Lý do hủy..." style="width:100%; height:80px; margin-bottom:10px; padding:8px;"></textarea>
        <button onclick="submitShopCancel()" style="width:100%; padding:10px; background:#ef4444; color:white; border:none; border-radius:5px; cursor:pointer;">Xác nhận hủy</button>
    </div>
</div>

<!-- 2. Modal Ship -->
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

<!-- 3. Modal Resolve Dispute -->
<div id="resolveModal" class="modal">
    <div class="modal-content">
        <span class="close-modal" onclick="closeModal('resolveModal')">&times;</span>
        <h2 style="color:#b91c1c;">🚨 Giải quyết khiếu nại</h2>
        <div class="dispute-info-box">
            <strong style="color:#b91c1c;">Lý do khách báo:</strong>
            <p id="disputeReasonText" style="margin:5px 0 15px 0; color:#333;"></p>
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

<!-- ================= CHATBOX WIDGET ================= -->
<div id="chat-widget">
    <!-- Nút mở -->
    <div class="chat-toggle-btn" onclick="toggleChatWindow()">
        <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"></path></svg>
    </div>

    <!-- Khung chat -->
    <div class="chat-window" id="chat-window">
        <div class="chat-header">
            <span id="chat-title">Tin nhắn</span>
            <span onclick="toggleChatWindow()" style="cursor:pointer;">&times;</span>
        </div>

        <!-- 1. Danh sách Inbox -->
        <div class="chat-inbox active" id="chat-inbox">
            <div style="padding:20px; text-align:center; color:#999;">Đang tải...</div>
        </div>

        <!-- 2. Khung chat chi tiết -->
        <div class="chat-detail" id="chat-detail" style="display:none; flex-direction:column; height:100%;">
            <div style="padding:5px; background:#f1f5f9; cursor:pointer; font-size:12px; border-bottom:1px solid #ddd;" onclick="backToInbox()">
                &larr; Quay lại danh sách
            </div>
            <div class="chat-messages" id="chat-messages"></div>
            <div class="chat-input-area">
                <input type="text" id="chat-input" placeholder="Nhập tin nhắn..." onkeypress="if(event.key==='Enter') sendMsg()">
                <button onclick="sendMsg()">Gửi</button>
            </div>
        </div>
    </div>
</div>

<!-- SCRIPTS: Order Logic + Chat Logic -->
<script src="/HeThongChamSocCaKoi/assets/js/shop/products.js"></script>
<!-- Đã thêm ?v=... để xóa cache -->
<script src="/HeThongChamSocCaKoi/assets/js/chat/chat_widget.js?v=<?= time() ?>"></script>

<script>
    // Helper đóng modal cho các nút close
    function closeModal(id) { document.getElementById(id).style.display = 'none'; }
    window.onclick = function(event) { if (event.target.classList.contains('modal')) event.target.style.display = 'none'; }
    
    // -- LƯU Ý: Các hàm logic chat (openChatWith, toggleChatWindow...) ĐÃ ĐƯỢC XÓA Ở ĐÂY 
    // vì chúng đã có trong file chat_widget.js rồi. Tránh định nghĩa trùng lặp. --
    
    function openShipModal(orderId) {
        document.getElementById('shipOrderId').value = orderId;
        document.getElementById('shipModal').style.display = 'block';
    }

    async function submitShipping(e) {
        e.preventDefault();
        const formEl = document.getElementById('shippingForm');
        const form = new FormData(formEl);
        const btn = formEl.querySelector('button[type="submit"]');
        btn.disabled = true; btn.innerText = 'Đang xử lý...';

        try {
            const res = await fetch('/HeThongChamSocCaKoi/backend/api/shop/order_process/update_shipping.php', {
                method: 'POST', body: form
            });
            const data = await res.json();
            if (data.success) { alert("✅ " + data.message); location.reload(); }
            else { alert("❌ " + (data.error || 'Lỗi')); }
        } catch (err) { alert("Lỗi kết nối"); }
        finally { btn.disabled = false; btn.innerText = '✅ Xác nhận đã gửi'; }
    }
</script>

<?php include '../../includes/footer.php'; ?>