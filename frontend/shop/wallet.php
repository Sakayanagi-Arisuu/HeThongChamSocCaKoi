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

// 1. Lấy thông tin số dư hiện tại VÀ số dư ký quỹ
// Đã thêm DepositBalance vào câu lệnh SELECT
$stmtUser = $conn->prepare("SELECT FullName, AccountBalance, DepositBalance FROM Users WHERE UserID = ?");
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
$transactions = $stmtTrans->get_result(); 
?>

<?php 
$page_title = "Ví của Shop";
include '../../includes/header.php';
include '../../includes/navbar.php'; 
?>

<style>
    .wallet-container { max-width: 1000px; margin: 40px auto; padding: 0 15px; font-family: system-ui, -apple-system, sans-serif; }
    
    /* Layout Grid cho 2 loại ví */
    .balance-grid {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 20px;
        margin-bottom: 30px;
    }
    
    @media (max-width: 768px) {
        .balance-grid { grid-template-columns: 1fr; }
    }

    /* Style chung cho Card */
    .balance-card {
        color: white;
        padding: 25px;
        border-radius: 16px;
        display: flex;
        flex-direction: column;
        justify-content: space-between;
        min-height: 180px;
        position: relative;
        overflow: hidden;
        transition: transform 0.2s;
    }
    .balance-card:hover { transform: translateY(-5px); }

    /* Card Số dư khả dụng (Xanh) */
    .card-available {
        background: linear-gradient(135deg, #0ea5e9 0%, #2563eb 100%);
        box-shadow: 0 10px 20px -5px rgba(37, 99, 235, 0.4);
    }

    /* Card Ký quỹ (Tím/Hồng) */
    .card-deposit {
        background: linear-gradient(135deg, #8b5cf6 0%, #d946ef 100%);
        box-shadow: 0 10px 20px -5px rgba(139, 92, 246, 0.4);
    }

    .balance-label { font-size: 0.95rem; opacity: 0.9; font-weight: 500; display: flex; align-items: center; gap: 8px; }
    .balance-amount { font-size: 2.2rem; font-weight: 700; margin: 15px 0; letter-spacing: -1px; }
    
    .card-actions { margin-top: auto; }
    
    .btn-wallet {
        background: rgba(255,255,255,0.2);
        border: 1px solid rgba(255,255,255,0.4);
        color: white;
        padding: 10px 20px;
        border-radius: 8px;
        font-weight: 600;
        cursor: pointer;
        transition: 0.2s;
        text-decoration: none;
        display: inline-block;
        font-size: 0.9rem;
    }
    .btn-wallet:hover { background: rgba(255,255,255,0.35); }

    /* Icon trang trí nền */
    .bg-icon {
        position: absolute;
        right: -20px;
        bottom: -20px;
        font-size: 8rem;
        opacity: 0.1;
        pointer-events: none;
    }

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
    <div class="balance-grid">
        <!-- Card 1: Số dư khả dụng -->
        <div class="balance-card card-available">
            <div class="bg-icon">💸</div>
            <div>
                <div class="balance-label">
                    <i class="fas fa-wallet"></i> Số dư khả dụng
                </div>
                <div class="balance-amount">
                    <?= number_format($user['AccountBalance'], 0, ',', '.') ?> đ
                </div>
            </div>
            <div class="card-actions">
                <button onclick="requestWithdraw()" class="btn-wallet">
                    <i class="fas fa-arrow-down"></i> Rút tiền về NH
                </button>
            </div>
        </div>

        <!-- Card 2: Tiền ký quỹ (MỚI) -->
        <div class="balance-card card-deposit">
            <div class="bg-icon">🛡️</div>
            <div>
                <div class="balance-label">
                    <i class="fas fa-shield-alt"></i> Quỹ bảo đảm (Ký quỹ)
                </div>
                <div class="balance-amount">
                    <?= number_format($user['DepositBalance'] ?? 0, 0, ',', '.') ?> đ
                </div>
            </div>
            <div class="card-actions">
                <button onclick="depositInfo()" class="btn-wallet">
                    <i class="fas fa-info-circle"></i> Chính sách
                </button>
                <!-- Bạn có thể thêm nút Nạp quỹ ở đây nếu muốn -->
            </div>
        </div>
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
        const balance = <?= $user['AccountBalance'] ?>;
        if (balance < 50000) {
            alert("❌ Số dư tối thiểu để rút là 50.000 đ");
            return;
        }
        
        const amount = prompt("Nhập số tiền muốn rút (VNĐ):");
        if (amount) {
            // Giả lập logic rút tiền
            alert("✅ Đã gửi yêu cầu rút " + Number(amount).toLocaleString() + "đ đến Admin. Tiền sẽ về tài khoản trong 24h.");
        }
    }

    function depositInfo() {
        alert("ℹ️ Đây là số tiền bạn ký quỹ để đảm bảo uy tín Shop.\nSố tiền này sẽ được hoàn lại khi bạn đóng Shop và hoàn tất mọi nghĩa vụ với khách hàng.");
    }
</script>

<?php include '../../includes/footer.php'; ?>
<?php $stmtTrans->close(); ?>