<?php
// D:\Xampp\htdocs\HeThongChamSocCaKoi\frontend\shop\wallet.php
session_start();
require_once '../../includes/db.php';
require_once '../../includes/check_login.php';

// Chỉ Shop/Admin được vào
if ($_SESSION['role'] !== 'Shop' && $_SESSION['role'] !== 'Admin') {
    header("Location: /HeThongChamSocCaKoi/index.php");
    exit;
}

$userId = $_SESSION['userid'];

// 1. Lấy thông tin số dư hiện tại
$stmtUser = $conn->prepare("SELECT FullName, AccountBalance FROM Users WHERE UserID = ?");
$stmtUser->bind_param("i", $userId);
$stmtUser->execute();
$user = $stmtUser->get_result()->fetch_assoc();
$stmtUser->close();

// 2. Lấy lịch sử giao dịch (Mới nhất lên đầu)
$stmtTrans = $conn->prepare("
    SELECT * FROM ShopTransactions 
    WHERE UserID = ? 
    ORDER BY CreatedAt DESC
");
$stmtTrans->bind_param("i", $userId);
$stmtTrans->execute();
$transactions = $stmtTrans->get_result(); // Dùng để loop bên dưới
// Không close stmtTrans ngay để fetch dữ liệu trong HTML
?>

<?php 
$page_title = "Ví của Shop";
include '../../includes/header.php';
include '../../includes/navbar.php'; 
?>

<style>
    .wallet-container { max-width: 1000px; margin: 40px auto; padding: 0 15px; font-family: system-ui, -apple-system, sans-serif; }
    
    /* Card Số dư */
    .balance-card {
        background: linear-gradient(135deg, #0ea5e9 0%, #2563eb 100%);
        color: white;
        padding: 30px;
        border-radius: 16px;
        box-shadow: 0 10px 25px -5px rgba(37, 99, 235, 0.4);
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-bottom: 30px;
    }
    .balance-info h2 { margin: 0; font-size: 1rem; opacity: 0.9; font-weight: 500; }
    .balance-amount { font-size: 2.5rem; font-weight: 700; margin-top: 10px; }
    
    .btn-withdraw {
        background: rgba(255,255,255,0.2);
        border: 1px solid rgba(255,255,255,0.4);
        color: white;
        padding: 12px 24px;
        border-radius: 8px;
        font-weight: 600;
        cursor: pointer;
        transition: 0.2s;
        text-decoration: none;
        display: inline-block;
    }
    .btn-withdraw:hover { background: rgba(255,255,255,0.3); }

    /* Lịch sử giao dịch */
    .history-section h3 { color: #334155; margin-bottom: 15px; font-size: 1.2rem; }
    .trans-list { background: white; border-radius: 12px; border: 1px solid #e2e8f0; overflow: hidden; }
    .trans-item {
        display: flex;
        justify-content: space-between;
        align-items: center;
        padding: 20px;
        border-bottom: 1px solid #f1f5f9;
        transition: 0.1s;
    }
    .trans-item:last-child { border-bottom: none; }
    .trans-item:hover { background-color: #f8fafc; }

    .trans-icon {
        width: 45px; height: 45px;
        border-radius: 50%;
        display: flex; align-items: center; justify-content: center;
        font-size: 1.2rem;
        margin-right: 15px;
        flex-shrink: 0;
    }
    .icon-income { background: #dcfce7; color: #16a34a; }   /* Xanh lá - Tiền vào */
    .icon-fee { background: #fee2e2; color: #dc2626; }      /* Đỏ - Phí sàn */
    .icon-withdraw { background: #f1f5f9; color: #475569; } /* Xám - Rút tiền */

    .trans-details { flex: 1; }
    .trans-desc { font-weight: 600; color: #0f172a; margin-bottom: 4px; }
    .trans-date { font-size: 0.85rem; color: #64748b; }
    
    .trans-amount { font-weight: 700; font-size: 1.1rem; }
    .amount-plus { color: #16a34a; }
    .amount-minus { color: #dc2626; }
</style>

<div class="wallet-container">
    <div class="balance-card">
        <div class="balance-info">
            <h2>Số dư khả dụng</h2>
            <div class="balance-amount"><?= number_format($user['AccountBalance'], 0, ',', '.') ?> đ</div>
        </div>
        <button onclick="requestWithdraw()" class="btn-withdraw">💸 Rút tiền về NH</button>
    </div>

    <div class="history-section">
        <h3>Lịch sử biến động số dư</h3>
        
        <div class="trans-list">
            <?php if ($transactions->num_rows > 0): ?>
                <?php while ($row = $transactions->fetch_assoc()): ?>
                    <?php
                        // Xác định Icon và Màu sắc dựa trên loại giao dịch
                        $iconClass = '';
                        $iconSymbol = '';
                        $amountClass = '';
                        $sign = '';

                        switch ($row['Type']) {
                            case 'income':
                                $iconClass = 'icon-income';
                                $iconSymbol = '💰'; // Tiền vào
                                $amountClass = 'amount-plus';
                                $sign = '+';
                                break;
                            case 'fee':
                                $iconClass = 'icon-fee';
                                $iconSymbol = '🧾'; // Phí
                                $amountClass = 'amount-minus';
                                $sign = '-';
                                break;
                            case 'withdraw':
                                $iconClass = 'icon-withdraw';
                                $iconSymbol = '🏦'; // Rút
                                $amountClass = 'amount-minus';
                                $sign = '-';
                                break;
                            default:
                                $iconClass = 'icon-withdraw';
                                $iconSymbol = '🔄';
                        }
                    ?>
                    <div class="trans-item">
                        <div style="display:flex; align-items:center;">
                            <div class="trans-icon <?= $iconClass ?>">
                                <?= $iconSymbol ?>
                            </div>
                            <div class="trans-details">
                                <div class="trans-desc">
                                    <?= htmlspecialchars($row['Description']) ?>
                                    <?php if($row['OrderID']): ?>
                                        <a href="/HeThongChamSocCaKoi/frontend/customer/shopping/order_detail.php?id=<?= $row['OrderID'] ?>" style="font-size:0.8rem; text-decoration:none; color:#3b82f6;">(Xem đơn)</a>
                                    <?php endif; ?>
                                </div>
                                <div class="trans-date"><?= date('H:i - d/m/Y', strtotime($row['CreatedAt'])) ?></div>
                            </div>
                        </div>
                        <div class="trans-amount <?= $amountClass ?>">
                            <?= $sign ?> <?= number_format($row['Amount'], 0, ',', '.') ?> đ
                        </div>
                    </div>
                <?php endwhile; ?>
            <?php else: ?>
                <div style="padding:40px; text-align:center; color:#64748b;">
                    Chưa có giao dịch nào. Hãy bán thêm cá nhé! 🐟
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<script>
    function requestWithdraw() {
        // Đây là tính năng giả lập cho đồ án
        const balance = <?= $user['AccountBalance'] ?>;
        if (balance < 50000) {
            alert("❌ Số dư tối thiểu để rút là 50.000 đ");
            return;
        }
        
        const amount = prompt("Nhập số tiền muốn rút (VNĐ):");
        if (amount) {
            // Ở đây bạn có thể gọi API withdraw thật nếu muốn phát triển thêm
            alert("✅ Đã gửi yêu cầu rút " + Number(amount).toLocaleString() + "đ đến Admin. Tiền sẽ về tài khoản trong 24h.");
        }
    }
</script>

<?php include '../../includes/footer.php'; ?>
<?php $stmtTrans->close(); ?>