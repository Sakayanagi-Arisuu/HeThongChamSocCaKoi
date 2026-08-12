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

// Danh sách các ngân hàng lớn tại Việt Nam (Dùng cho Dropdown)
$vietnameseBanks = [
    '' => '--- Chọn Ngân hàng ---', // Placeholder option
    'Vietcombank' => 'Ngân hàng TMCP Ngoại thương Việt Nam (Vietcombank)',
    'VietinBank' => 'Ngân hàng TMCP Công Thương Việt Nam (VietinBank)',
    'BIDV' => 'Ngân hàng TMCP Đầu tư và Phát triển Việt Nam (BIDV)',
    'Agribank' => 'Ngân hàng Nông nghiệp và Phát triển Nông thôn Việt Nam (Agribank)',
    'Techcombank' => 'Ngân hàng TMCP Kỹ thương Việt Nam (Techcombank)',
    'MBBank' => 'Ngân hàng TMCP Quân đội (MBBank)',
    'ACB' => 'Ngân hàng TMCP Á Châu (ACB)',
    'VPBank' => 'Ngân hàng TMCP Việt Nam Thịnh Vượng (VPBank)',
    'Sacombank' => 'Ngân hàng TMCP Sài Gòn Thương Tín (Sacombank)',
    'HDBank' => 'Ngân hàng TMCP Phát triển Thành phố Hồ Chí Minh (HDBank)',
    'TPBank' => 'Ngân hàng TMCP Tiên Phong (TPBank)',
    'VIB' => 'Ngân hàng TMCP Quốc tế Việt Nam (VIB)',
    'Eximbank' => 'Ngân hàng TMCP Xuất Nhập khẩu Việt Nam (Eximbank)',
    'SHB' => 'Ngân hàng TMCP Sài Gòn - Hà Nội (SHB)',
    'MSB' => 'Ngân hàng TMCP Hàng Hải Việt Nam (MSB)',
    'SeABank' => 'Ngân hàng TMCP Đông Nam Á (SeABank)',
    'OCB' => 'Ngân hàng TMCP Phương Đông (OCB)',
    'LPBank' => 'Ngân hàng TMCP Bưu điện Liên Việt (LPBank)',
    'Nam A Bank' => 'Ngân hàng TMCP Nam Á',
    'VietBank' => 'Ngân hàng TMCP Việt Nam Thương Tín (VietBank)',
    'BaoVietBank' => 'Ngân hàng TMCP Bảo Việt',
    'PVcomBank' => 'Ngân hàng TMCP Đại Chúng Việt Nam (PVcomBank)',
    // Thêm các ngân hàng nước ngoài lớn tại VN nếu cần
    'HSBC' => 'Ngân hàng TNHH MTV HSBC (Việt Nam)',
    'Standard Chartered' => 'Ngân hàng Standard Chartered Bank (Việt Nam)',
    'Shinhan Bank' => 'Ngân hàng Shinhan Bank (Việt Nam)',
];


// Khởi tạo biến cho thông báo rút tiền
$withdrawal_message = '';
$withdrawal_status = ''; // 'success' hoặc 'error'
$pending_request = null;
$currentBalance = 0; // Khởi tạo trước

// ====================================================
// 1. Xử lý yêu cầu Rút tiền (Chỉ cho Shop)
// ====================================================
if ($_SESSION['role'] === 'Shop' && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_withdrawal'])) {
    $amount = filter_var($_POST['amount'] ?? 0, FILTER_VALIDATE_FLOAT);
    $bankName = trim($_POST['bank_name'] ?? '');
    $accountName = trim($_POST['account_name'] ?? '');
    $accountNumber = trim($_POST['account_number'] ?? '');

    // 1.1. Validation
    if ($amount <= 0 || $amount < 50000) { // Ví dụ: Rút tối thiểu 50k
        $withdrawal_message = "Số tiền rút không hợp lệ hoặc phải lớn hơn 50,000 đ.";
        $withdrawal_status = 'error';
    } elseif (empty($bankName) || empty($accountName) || empty($accountNumber)) {
        $withdrawal_message = "Vui lòng điền đầy đủ thông tin tài khoản ngân hàng.";
        $withdrawal_status = 'error';
    } else {
        // 1.2. Kiểm tra số dư hiện tại (lấy lại số dư)
        $stmtBalanceCheck = $conn->prepare("SELECT AccountBalance FROM Users WHERE UserID = ?");
        $stmtBalanceCheck->bind_param("i", $userId);
        $stmtBalanceCheck->execute();
        $balanceCheckResult = $stmtBalanceCheck->get_result();
        $currentBalance = $balanceCheckResult->fetch_assoc()['AccountBalance'] ?? 0;
        $stmtBalanceCheck->close();

        if ($amount > $currentBalance) {
            $withdrawal_message = "Số dư khả dụng không đủ để thực hiện giao dịch này.";
            $withdrawal_status = 'error';
        } else {
            // 1.3. Kiểm tra yêu cầu rút tiền đang chờ
            $stmtPendingCheck = $conn->prepare("SELECT RequestID FROM WithdrawalRequests WHERE UserID = ? AND Status = 'Pending'");
            $stmtPendingCheck->bind_param("i", $userId);
            $stmtPendingCheck->execute();
            if ($stmtPendingCheck->get_result()->num_rows > 0) {
                $withdrawal_message = "Bạn đã có yêu cầu rút tiền đang chờ xử lý. Vui lòng đợi Admin duyệt trước khi gửi yêu cầu mới.";
                $withdrawal_status = 'error';
            } else {
                // 1.4. Chèn yêu cầu rút tiền vào DB
                // Lấy Tên đầy đủ ngân hàng để lưu vào DB (dễ nhìn hơn)
                $fullBankName = $vietnameseBanks[$bankName] ?? $bankName; 

                $stmtInsert = $conn->prepare("
                    INSERT INTO WithdrawalRequests (UserID, Amount, BankName, AccountName, AccountNumber, Status)
                    VALUES (?, ?, ?, ?, ?, 'Pending')
                ");
                // Chú ý: dùng $fullBankName để lưu, nhưng vẫn đảm bảo $bankName không rỗng
                $stmtInsert->bind_param("idsss", $userId, $amount, $fullBankName, $accountName, $accountNumber);
                
                if ($stmtInsert->execute()) {
                    $withdrawal_message = "Yêu cầu rút tiền <strong>" . number_format($amount, 0, ',', '.') . " đ</strong> đã được gửi thành công. Admin sẽ xử lý trong vòng 24 giờ.";
                    $withdrawal_status = 'success';
                } else {
                    $withdrawal_message = "Lỗi hệ thống khi gửi yêu cầu. Vui lòng thử lại sau. (" . $stmtInsert->error . ")";
                    $withdrawal_status = 'error';
                }
                $stmtInsert->close();
            }
            $stmtPendingCheck->close();
        }
    }
}


// 2. Lấy thông tin số dư hiện tại VÀ số dư ký quỹ
// Đã thêm DepositBalance vào câu lệnh SELECT
$stmtUser = $conn->prepare("SELECT FullName, AccountBalance, DepositBalance FROM Users WHERE UserID = ?");
$stmtUser->bind_param("i", $userId);
$stmtUser->execute();
$user = $stmtUser->get_result()->fetch_assoc();
$stmtUser->close();
$currentBalance = $user['AccountBalance'] ?? 0; // Cập nhật lại số dư sau khi POST
$depositBalance = (float)($user['DepositBalance'] ?? 0);

// Lấy yêu cầu rút tiền đang chờ (chỉ cho Shop/Admin)
$stmtPending = $conn->prepare("
    SELECT Amount, RequestedAt FROM WithdrawalRequests 
    WHERE UserID = ? 
    AND Status = 'Pending' 
    ORDER BY RequestedAt DESC LIMIT 1
");
$stmtPending->bind_param("i", $userId);
$stmtPending->execute();
$pending_result = $stmtPending->get_result();
$pending_request = $pending_result->fetch_assoc();
$stmtPending->close();

$stmtSummary = $conn->prepare("
    SELECT
        COALESCE(SUM(CASE WHEN Type = 'income' THEN Amount ELSE 0 END), 0) AS TotalIncome,
        COALESCE(SUM(CASE WHEN Type = 'fee' THEN Amount ELSE 0 END), 0) AS TotalFee,
        COALESCE(SUM(CASE WHEN Type = 'reserve' THEN Amount ELSE 0 END), 0) AS TotalReserve,
        COALESCE(SUM(CASE WHEN Type = 'withdraw' THEN Amount ELSE 0 END), 0) AS TotalWithdraw,
        COUNT(*) AS TransactionCount
    FROM ShopTransactions
    WHERE UserID = ?
");
$stmtSummary->bind_param("i", $userId);
$stmtSummary->execute();
$walletSummary = $stmtSummary->get_result()->fetch_assoc() ?: [];
$stmtSummary->close();
$totalIncome = (float)($walletSummary['TotalIncome'] ?? 0);
$totalFee = (float)($walletSummary['TotalFee'] ?? 0);
$totalReserve = (float)($walletSummary['TotalReserve'] ?? 0);
$totalWithdraw = (float)($walletSummary['TotalWithdraw'] ?? 0);
$transactionCount = (int)($walletSummary['TransactionCount'] ?? 0);
$pendingAmount = $pending_request ? (float)($pending_request['Amount'] ?? 0) : 0;
$canWithdraw = $_SESSION['role'] === 'Shop' && $currentBalance >= 50000 && !$pending_request;
$depositTarget = 2000000.0;
$depositDeficit = max(0, $depositTarget - $depositBalance);
$depositPercent = $depositTarget > 0 ? max(0, min(100, ($depositBalance / $depositTarget) * 100)) : 100;

// 3. Lấy lịch sử giao dịch (Mới nhất lên đầu)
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
?>

<style>
    .wallet-container { max-width: 1000px; margin: 40px auto; padding: 0 15px; font-family: system-ui, -apple-system, sans-serif; }
    
    /* Custom Alert */
    .custom-alert {
        padding: 15px; border-radius: 8px; margin-bottom: 20px; font-size: 0.95rem;
        display: flex; align-items: center; gap: 10px;
    }
    .alert-success { background-color: #d1fae5; color: #065f46; border: 1px solid #a7f3d0; }
    .alert-error { background-color: #fef2f2; color: #991b1b; border: 1px solid #fecaca; }
    .alert-icon { font-size: 1.2rem; }
    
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
        box-shadow: 0 5px 15px -5px rgba(0, 0, 0, 0.2);
    }
    .balance-card:hover { transform: translateY(-5px); }

    /* Card Số dư khả dụng (Xanh) */
    .card-available {
        background: linear-gradient(135deg, #0ea5e9 0%, #2563eb 100%);
    }

    /* Card Ký quỹ (Tím/Hồng) */
    .card-deposit {
        background: linear-gradient(135deg, #8b5cf6 0%, #d946ef 100%);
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
        display: inline-block;
        font-size: 0.9rem;
        /* Thêm style cho nút bị disable */
        opacity: 1; /* Override default opacity */
    }
    .btn-wallet:hover:not(:disabled) { background: rgba(255,255,255,0.35); }
    .btn-wallet:disabled {
        cursor: not-allowed;
        background: rgba(255,255,255,0.1);
        border-color: rgba(255,255,255,0.2);
    }

    /* Icon trang trí nền */
    .bg-icon {
        position: absolute;
        right: -20px;
        bottom: -20px;
        font-size: 8rem;
        opacity: 0.1;
        pointer-events: none;
    }

    /* Yêu cầu rút tiền đang chờ */
    .pending-withdrawal {
        background-color: #fffbe6; color: #d97706; padding: 15px; border-radius: 8px; border: 1px solid #fcd34d; margin-top: 15px;
        font-size: 0.9rem; margin-bottom: 25px;
        display: flex; align-items: center; gap: 10px;
    }
    .pending-withdrawal strong { font-weight: 700; }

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
    .icon-withdraw { background: #bfdbfe; color: #1d4ed8; } /* Xanh dương - Rút tiền */
    .icon-reserve { background: #ffedd5; color: #c2410c; }

    .trans-details { flex: 1; }
    .trans-desc { font-weight: 600; color: #0f172a; margin-bottom: 4px; }
    .trans-date { font-size: 0.85rem; color: #64748b; }
    
    .trans-amount { font-weight: 700; font-size: 1.1rem; }
    .amount-plus { color: #16a34a; }
    .amount-minus { color: #dc2626; }
    
    /* Modal Styles */
    .modal {
        display: none; position: fixed; z-index: 1000; left: 0; top: 0; width: 100%; height: 100%;
        overflow: auto; background-color: rgba(0,0,0,0.4);
    }
    .modal-content {
        background-color: #fefefe; margin: 10% auto; padding: 30px; border: 1px solid #888;
        width: 90%; max-width: 500px; border-radius: 12px; position: relative;
        box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1), 0 2px 4px -1px rgba(0, 0, 0, 0.06);
    }
    .close { color: #aaa; float: right; font-size: 28px; font-weight: bold; }
    .close:hover, .close:focus { color: black; text-decoration: none; cursor: pointer; }
    .form-group { margin-bottom: 15px; }
    .form-group label { display: block; margin-bottom: 5px; font-weight: 600; color: #333; }
    .form-group input, .form-group select { 
        width: 100%; padding: 10px; border: 1px solid #ccc; border-radius: 6px; box-sizing: border-box; 
    }
    .btn-submit { background-color: #3b82f6; color: white; padding: 10px 15px; border: none; border-radius: 6px; cursor: pointer; width: 100%; font-weight: 600; }
    .btn-submit:hover { background-color: #2563eb; }

    .shop-wallet-page {
        width: min(100% - 36px, 1380px) !important;
        max-width: 1380px !important;
        margin: 26px auto 56px !important;
        color: #10202e;
    }
    .shop-wallet-hero {
        display: grid;
        grid-template-columns: minmax(0, 1fr) 280px;
        gap: 18px;
        align-items: stretch;
        margin-bottom: 18px;
        padding: 24px;
        border: 1px solid #d4e3e9;
        border-radius: 18px;
        background:
            radial-gradient(circle at 94% 18%, rgba(228, 95, 47, .14), transparent 28%),
            linear-gradient(135deg, #ffffff 0%, #f5fbfb 100%);
        box-shadow: 0 16px 42px rgba(8, 28, 46, .08);
    }
    .wallet-eyebrow {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        color: #087782;
        font-size: 12px;
        font-weight: 950;
        text-transform: uppercase;
    }
    .shop-wallet-hero h1 {
        margin: 8px 0 8px;
        color: #0d2233 !important;
        font-size: clamp(28px, 4vw, 42px);
        font-weight: 950;
        line-height: 1.08;
    }
    .shop-wallet-hero p {
        max-width: 760px;
        margin: 0;
        color: #627789;
        line-height: 1.6;
    }
    .wallet-hero-panel {
        display: flex;
        flex-direction: column;
        justify-content: space-between;
        gap: 14px;
        padding: 18px;
        border: 1px solid #cde1e8;
        border-radius: 16px;
        background: #fff;
        box-shadow: inset 0 1px 0 rgba(255,255,255,.86);
    }
    .wallet-hero-panel span {
        color: #627789;
        font-size: 12px;
        font-weight: 850;
    }
    .wallet-hero-panel strong {
        display: block;
        color: #0d2233;
        font-size: 24px;
        font-weight: 950;
    }
    .wallet-status-chip {
        display: inline-flex;
        width: fit-content;
        min-height: 34px;
        align-items: center;
        gap: 8px;
        padding: 0 12px;
        border-radius: 999px;
        background: #eaf7f6;
        color: #04525a;
        font-size: 12px;
        font-weight: 900;
    }
    .wallet-balance-grid {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 16px;
        margin-bottom: 16px;
    }
    .wallet-balance-card {
        position: relative;
        overflow: hidden;
        min-height: 218px;
        padding: 22px;
        border: 1px solid #d4e3e9;
        border-radius: 18px;
        background: #fff;
        box-shadow: 0 16px 42px rgba(8, 28, 46, .08);
    }
    .wallet-balance-card::after {
        content: "";
        position: absolute;
        right: -42px;
        bottom: -48px;
        width: 170px;
        height: 170px;
        border-radius: 999px;
        background: rgba(8, 119, 130, .08);
        pointer-events: none;
    }
    .wallet-balance-main {
        border-color: #b9dfe1;
        background: linear-gradient(135deg, #f7fefe 0%, #ffffff 58%, #eefafa 100%);
    }
    .wallet-balance-deposit {
        border-color: #f0d3bd;
        background: linear-gradient(135deg, #fffaf6 0%, #ffffff 58%, #fff2e7 100%);
    }
    .wallet-card-top {
        display: flex;
        justify-content: space-between;
        gap: 14px;
        align-items: flex-start;
    }
    .wallet-card-icon {
        display: inline-flex;
        width: 48px;
        height: 48px;
        align-items: center;
        justify-content: center;
        border-radius: 15px;
        background: #eaf7f6;
        color: #087782;
        font-size: 20px;
    }
    .wallet-balance-deposit .wallet-card-icon {
        background: #fff0e5;
        color: #c2410c;
    }
    .wallet-label {
        margin: 0;
        color: #627789;
        font-size: 13px;
        font-weight: 900;
        text-transform: uppercase;
    }
    .wallet-amount {
        margin: 14px 0 6px;
        color: #0d2233 !important;
        font-size: clamp(30px, 4.8vw, 44px);
        font-weight: 950;
        line-height: 1;
        letter-spacing: 0;
        font-variant-numeric: tabular-nums;
    }
    .wallet-amount small {
        color: #627789;
        font-size: 18px;
        font-weight: 900;
    }
    .wallet-card-note {
        max-width: 560px;
        color: #627789;
        font-size: 14px;
        line-height: 1.55;
    }
    .wallet-reserve-meter {
        display: grid;
        gap: 8px;
        margin-top: 14px;
        padding: 12px;
        border: 1px solid #f0d3bd;
        border-radius: 13px;
        background: rgba(255, 248, 241, .78);
        color: #7c4a15;
        font-size: 13px;
        font-weight: 800;
    }
    .wallet-reserve-bar {
        height: 10px;
        overflow: hidden;
        border-radius: 999px;
        background: #f4dfcc;
    }
    .wallet-reserve-bar span {
        display: block;
        width: <?= round($depositPercent, 2) ?>%;
        height: 100%;
        border-radius: inherit;
        background: linear-gradient(90deg, #087782, #22c55e);
    }
    .wallet-card-actions {
        display: flex;
        flex-wrap: wrap;
        gap: 10px;
        margin-top: 18px;
    }
    .wallet-action-btn {
        display: inline-flex;
        min-height: 44px;
        align-items: center;
        justify-content: center;
        gap: 8px;
        padding: 0 15px;
        border: 1px solid #04525a;
        border-radius: 12px;
        background: #04525a;
        color: #fff;
        font-weight: 900;
        cursor: pointer;
        transition: .16s ease;
        text-decoration: none;
    }
    .wallet-action-btn.secondary {
        border-color: #d4e3e9;
        background: #fff;
        color: #40596b;
    }
    .wallet-action-btn:hover:not(:disabled) {
        transform: translateY(-1px);
        box-shadow: 0 12px 24px rgba(4, 82, 90, .15);
    }
    .wallet-action-btn:disabled {
        opacity: .52;
        cursor: not-allowed;
        box-shadow: none;
    }
    .wallet-insight-grid {
        display: grid;
        grid-template-columns: repeat(5, minmax(0, 1fr));
        gap: 12px;
        margin: 0 0 18px;
    }
    .wallet-insight-card {
        padding: 15px;
        border: 1px solid #d4e3e9;
        border-radius: 14px;
        background: #fff;
        box-shadow: 0 10px 28px rgba(8, 28, 46, .06);
    }
    .wallet-insight-card span {
        display: block;
        color: #627789;
        font-size: 12px;
        font-weight: 850;
    }
    .wallet-insight-card strong {
        display: block;
        margin-top: 6px;
        color: #0d2233;
        font-size: 18px;
        font-weight: 950;
        font-variant-numeric: tabular-nums;
    }
    .wallet-notice {
        display: flex;
        align-items: flex-start;
        gap: 12px;
        padding: 14px 16px;
        border-radius: 14px;
        margin: 0 0 20px;
        border: 1px solid #f2d39a;
        background: #fff8e8;
        color: #8a520b;
        line-height: 1.5;
    }
    .wallet-notice.info {
        border-color: #b8ddeb;
        background: #f0f9ff;
        color: #075985;
    }
    .wallet-notice i {
        margin-top: 2px;
    }
    .history-section {
        margin-top: 20px;
    }
    .wallet-section-head {
        display: flex;
        justify-content: space-between;
        gap: 14px;
        align-items: end;
        margin-bottom: 12px;
    }
    .wallet-section-head h3 {
        margin: 0;
        color: #0d2233;
        font-size: 22px;
        font-weight: 950;
    }
    .wallet-section-head p {
        margin: 4px 0 0;
        color: #627789;
    }
    .trans-list {
        border-radius: 16px !important;
        border-color: #d4e3e9 !important;
        box-shadow: 0 16px 42px rgba(8, 28, 46, .07);
    }
    .trans-item {
        gap: 14px;
        padding: 18px 20px !important;
    }
    .trans-desc {
        color: #10202e !important;
        font-weight: 900 !important;
    }
    .trans-desc a {
        margin-left: 7px;
        color: #087782 !important;
        font-weight: 850;
    }
    .trans-icon {
        border-radius: 14px !important;
        font-size: 17px !important;
    }
    .wallet-empty-state {
        padding: 48px 20px;
        color: #627789;
        text-align: center;
    }
    .wallet-empty-state i {
        display: inline-flex;
        width: 54px;
        height: 54px;
        align-items: center;
        justify-content: center;
        margin-bottom: 12px;
        border-radius: 18px;
        background: #eaf7f6;
        color: #087782;
        font-size: 22px;
    }
    .wallet-modal {
        z-index: 2200;
        background: rgba(10, 18, 28, .58);
        backdrop-filter: blur(7px);
        align-items: center;
        justify-content: center;
        padding: 18px;
        overflow: hidden;
    }
    .wallet-modal .modal-content {
        overflow: hidden;
        border: 1px solid #d4e3e9 !important;
        border-radius: 18px !important;
        box-shadow: 0 24px 70px rgba(8, 28, 46, .2) !important;
        margin: 0 !important;
        width: min(720px, calc(100vw - 24px)) !important;
        max-width: 720px !important;
        max-height: min(86dvh, 760px);
        display: flex;
        flex-direction: column;
        padding: 26px 30px 0 !important;
    }
    #depositInfoModal .modal-content {
        width: min(560px, calc(100vw - 24px)) !important;
    }
    .wallet-modal-title {
        margin: 0 0 12px;
        padding-bottom: 14px;
        border-bottom: 1px solid #e2edf1;
        color: #0d2233;
        font-size: 22px;
        font-weight: 950;
    }
    .wallet-modal .close {
        display: inline-flex;
        float: none;
        position: absolute;
        top: 18px;
        right: 18px;
        width: 38px;
        height: 38px;
        align-items: center;
        justify-content: center;
        border-radius: 999px;
        background: #f8fbfc;
        color: #52697a;
        font-size: 20px;
    }
    .wallet-modal .form-group label {
        color: #334155;
        font-weight: 850;
    }
    .wallet-modal .form-group input,
    .wallet-modal .form-group select {
        min-height: 44px;
        border-color: #cbdce4;
        border-radius: 11px;
        color: #10202e;
    }
    .wallet-withdrawal-form {
        min-height: 0;
        display: flex;
        flex-direction: column;
    }
    .wallet-withdrawal-body {
        min-height: 0;
        overflow-y: auto;
        padding: 2px 4px 14px;
    }
    .wallet-withdrawal-grid {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 14px;
    }
    .wallet-withdrawal-grid .full {
        grid-column: 1 / -1;
    }
    .wallet-withdrawal-section-title {
        grid-column: 1 / -1;
        margin: 4px 0 0;
        color: #0d2233;
        font-size: 15px;
        font-weight: 950;
    }
    .wallet-form-warning {
        padding: 12px;
        border: 1px solid #f2d39a;
        border-radius: 12px;
        background: #fff8e8;
        color: #8a520b;
        font-size: 14px;
        line-height: 1.45;
    }
    .wallet-withdrawal-footer {
        display: grid;
        gap: 12px;
        margin: 0 -30px;
        padding: 14px 30px 20px;
        border-top: 1px solid #e2edf1;
        background: #ffffff;
        box-shadow: 0 -10px 24px rgba(8, 28, 46, .05);
    }
    .wallet-modal .btn-submit,
    .wallet-modal-close-btn {
        min-height: 46px;
        border-radius: 12px;
        font-weight: 900;
    }
    .wallet-modal .btn-submit {
        background: #04525a !important;
    }
    .wallet-modal-close-btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        padding: 0 16px;
        border: 1px solid #cbdce4;
        background: #fff;
        color: #40596b;
        cursor: pointer;
    }
    @media (max-width: 980px) {
        .shop-wallet-hero,
        .wallet-balance-grid,
        .wallet-insight-grid {
            grid-template-columns: 1fr;
        }
        .wallet-hero-panel {
            min-height: 140px;
        }
    }
    @media (max-width: 640px) {
        .shop-wallet-page {
            width: min(100% - 18px, 1380px) !important;
        }
        .shop-wallet-hero,
        .wallet-balance-card {
            padding: 18px;
            border-radius: 16px;
        }
        .wallet-section-head,
        .trans-item {
            align-items: flex-start;
            flex-direction: column;
        }
        .wallet-modal {
            padding: 10px;
            align-items: flex-end;
        }
        .wallet-modal .modal-content {
            width: 100% !important;
            max-height: 92dvh;
            border-radius: 18px 18px 0 0 !important;
            padding: 22px 18px 0 !important;
        }
        .wallet-withdrawal-grid {
            grid-template-columns: 1fr;
        }
        .wallet-withdrawal-footer {
            margin: 0 -18px;
            padding: 12px 18px 18px;
        }
        .trans-amount {
            align-self: flex-end;
        }
    }
</style>

<div class="wallet-container shop-wallet-page">
    <section class="shop-wallet-hero" aria-label="Tổng quan ví shop">
        <div>
            <span class="wallet-eyebrow"><i class="fas fa-wallet"></i> KoiPay Seller Wallet</span>
            <h1>Ví tiền của shop</h1>
            <p>Theo dõi doanh thu đã ghi nhận, phí sàn, yêu cầu rút tiền và quỹ bảo đảm dùng cho các giao dịch trên KoiCareS.</p>
        </div>
        <div class="wallet-hero-panel">
            <div>
                <span>Gian hàng</span>
                <strong><?= htmlspecialchars($user['FullName'] ?: ($_SESSION['username'] ?? 'Shop')) ?></strong>
            </div>
            <div class="wallet-status-chip">
                <i class="fas fa-circle-check"></i>
                <?= $pending_request ? 'Có yêu cầu rút chờ duyệt' : 'Sẵn sàng giao dịch' ?>
            </div>
        </div>
    </section>
    
    <?php if ($withdrawal_message): ?>
        <div class="custom-alert alert-<?= $withdrawal_status ?>">
            <span class="alert-icon">
                <i class="fa-solid fa-<?= $withdrawal_status === 'success' ? 'circle-check' : 'circle-xmark' ?>"></i>
            </span>
            <p style="margin:0;"><?= $withdrawal_message ?></p>
        </div>
    <?php endif; ?>

    <section class="wallet-balance-grid" aria-label="Số dư ví shop">
        <article class="wallet-balance-card wallet-balance-main">
            <div class="wallet-card-top">
                <div>
                    <p class="wallet-label">Số dư khả dụng</p>
                    <div class="wallet-amount"><?= number_format($currentBalance, 0, ',', '.') ?> <small>đ</small></div>
                    <div class="wallet-card-note">Khoản có thể yêu cầu rút sau khi đơn hoàn thành và đã trừ phí sàn.</div>
                </div>
                <div class="wallet-card-icon"><i class="fas fa-money-bill-transfer"></i></div>
            </div>
            <div class="wallet-card-actions">
                <button onclick="showWithdrawalModal()"
                        class="wallet-action-btn"
                        <?= $canWithdraw ? '' : 'disabled' ?>
                >
                    <i class="fas fa-building-columns"></i> Rút về ngân hàng
                </button>
            </div>
        </article>

        <article class="wallet-balance-card wallet-balance-deposit">
            <div class="wallet-card-top">
                <div>
                    <p class="wallet-label">Quỹ bảo đảm</p>
                    <div class="wallet-amount"><?= number_format($depositBalance, 0, ',', '.') ?> <small>đ</small></div>
                    <div class="wallet-card-note">Khoản ký quỹ bảo vệ người mua, dùng khi phát sinh bồi thường hoặc phạt theo chính sách.</div>
                </div>
                    <div class="wallet-reserve-meter">
                        <div class="wallet-reserve-bar"><span></span></div>
                        <div>
                            <?= $depositDeficit > 0
                                ? 'Quỹ đang thiếu ' . number_format($depositDeficit, 0, ',', '.') . ' đ. Doanh thu mới sẽ tự bù quỹ trước khi cộng vào số dư khả dụng.'
                                : 'Quỹ đang đủ mức chuẩn 2.000.000 đ.' ?>
                        </div>
                    </div>
                <div class="wallet-card-icon"><i class="fas fa-shield-halved"></i></div>
            </div>
            <div class="wallet-card-actions">
                <button onclick="showDepositInfoModal()" class="wallet-action-btn secondary">
                    <i class="fas fa-circle-info"></i> Xem chính sách
                </button>
            </div>
        </article>
    </section>

    <section class="wallet-insight-grid" aria-label="Chỉ số ví">
        <div class="wallet-insight-card">
            <span>Doanh thu đã ghi nhận</span>
            <strong><?= number_format($totalIncome, 0, ',', '.') ?> đ</strong>
        </div>
        <div class="wallet-insight-card">
            <span>Phí/khấu trừ</span>
            <strong><?= number_format($totalFee, 0, ',', '.') ?> đ</strong>
        </div>
        <div class="wallet-insight-card">
            <span>Bù quỹ bảo đảm</span>
            <strong><?= number_format($totalReserve, 0, ',', '.') ?> đ</strong>
        </div>
        <div class="wallet-insight-card">
            <span>Đã yêu cầu rút</span>
            <strong><?= number_format($totalWithdraw, 0, ',', '.') ?> đ</strong>
        </div>
        <div class="wallet-insight-card">
            <span>Số giao dịch</span>
            <strong><?= number_format($transactionCount, 0, ',', '.') ?></strong>
        </div>
    </section>
    
    <?php if ($pending_request): ?>
        <div class="wallet-notice">
            <i class="fa-solid fa-hourglass-half"></i>
            <div>
                <strong>Yêu cầu rút tiền đang chờ xử lý:</strong>
                <?= number_format($pendingAmount, 0, ',', '.') ?> đ, gửi lúc <?= date('d/m/Y H:i', strtotime($pending_request['RequestedAt'])) ?>.
                <div>Bạn chưa thể tạo yêu cầu mới cho đến khi Admin xử lý yêu cầu này.</div>
            </div>
        </div>
    <?php elseif ($currentBalance < 50000): ?>
        <div class="wallet-notice info">
            <i class="fa-solid fa-circle-info"></i>
            <div><strong>Điều kiện rút tiền:</strong> Số dư tối thiểu để gửi yêu cầu rút là 50.000 đ.</div>
        </div>
    <?php endif; ?>


    <div class="history-section">
        <div class="wallet-section-head">
            <div>
                <h3>Lịch sử biến động số dư</h3>
                <p>Các khoản doanh thu, phí sàn, phạt và rút tiền được ghi theo thời gian mới nhất.</p>
            </div>
        </div>
        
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
                                $iconSymbol = '<i class="fas fa-sack-dollar"></i>';
                                $amountClass = 'amount-plus';
                                $sign = '+';
                                break;
                            case 'fee':
                                $iconClass = 'icon-fee';
                                $iconSymbol = '<i class="fas fa-receipt"></i>';
                                $amountClass = 'amount-minus';
                                $sign = '-';
                                break;
                            case 'withdraw':
                                $iconClass = 'icon-withdraw';
                                $iconSymbol = '<i class="fas fa-building-columns"></i>';
                                $amountClass = 'amount-minus';
                                $sign = '-';
                                break;
                            case 'reserve':
                                $iconClass = 'icon-reserve';
                                $iconSymbol = '<i class="fas fa-shield-halved"></i>';
                                $amountClass = 'amount-plus';
                                $sign = '+';
                                break;
                            default:
                                $iconClass = 'icon-withdraw';
                                $iconSymbol = '<i class="fas fa-rotate"></i>';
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
                                        <a href="/HeThongChamSocCaKoi/frontend/shop/order_detail.php?id=<?= $row['OrderID'] ?>">Xem đơn</a>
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
                <div class="wallet-empty-state">
                    <i class="fas fa-file-invoice-dollar"></i>
                    <div>Chưa có giao dịch nào. Khi đơn hoàn thành, doanh thu và phí sẽ xuất hiện tại đây.</div>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Modal Rút tiền -->
<div id="withdrawalModal" class="modal wallet-modal">
    <div class="modal-content">
        <span class="close" onclick="closeModal('withdrawalModal')">&times;</span>
        <h3 class="wallet-modal-title">Gửi yêu cầu rút tiền</h3>
        <p style="font-size: 0.9rem; color: #64748b;">
            Số dư khả dụng: <strong><?= number_format($currentBalance, 0, ',', '.') ?> đ</strong>. 
            Tối thiểu: 50.000 đ.
        </p>
        <form method="POST" action="wallet.php" class="wallet-withdrawal-form">
            <div class="wallet-withdrawal-body">
                <div class="wallet-withdrawal-grid">
                    <div class="form-group full">
                        <label for="amount">Số tiền muốn rút</label>
                        <input type="number" id="amount" name="amount" min="50000" step="1000" max="<?= floor($currentBalance) ?>" required inputmode="numeric">
                    </div>

                    <div class="wallet-withdrawal-section-title">Thông tin tài khoản nhận</div>

                    <div class="form-group full">
                        <label for="bank_name">Tên Ngân hàng</label>
                        <select id="bank_name" name="bank_name" required>
                            <?php foreach ($vietnameseBanks as $shortName => $fullName): ?>
                                <option value="<?= htmlspecialchars($shortName) ?>" <?= empty($shortName) ? 'disabled selected' : '' ?>>
                                    <?= htmlspecialchars($fullName) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="account_name">Tên Chủ tài khoản</label>
                        <input type="text" id="account_name" name="account_name" required placeholder="Ví dụ: NGUYEN VAN A" autocomplete="name">
                    </div>
                    <div class="form-group">
                        <label for="account_number">Số Tài khoản</label>
                        <input type="text" id="account_number" name="account_number" required placeholder="Ví dụ: 0011000123456" inputmode="numeric" autocomplete="off">
                    </div>
                </div>
            </div>

            <div class="wallet-withdrawal-footer">
                <div class="wallet-form-warning">
                    <strong><i class="fas fa-triangle-exclamation"></i> Kiểm tra kỹ thông tin nhận tiền.</strong>
                    Nếu nhập sai ngân hàng, tên chủ tài khoản hoặc số tài khoản, yêu cầu có thể bị từ chối hoặc cần xử lý thủ công.
                </div>
                <input type="hidden" name="submit_withdrawal" value="1">
                <button type="submit" class="btn-submit">Gửi yêu cầu rút tiền</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Thông tin Ký quỹ -->
<div id="depositInfoModal" class="modal wallet-modal">
    <div class="modal-content">
        <span class="close" onclick="closeModal('depositInfoModal')">&times;</span>
        <h3 class="wallet-modal-title">Quỹ bảo đảm ký quỹ</h3>
        <p style="font-size: 0.95rem; color: #334155;">
            Đây là số tiền bạn ký quỹ để đảm bảo uy tín và chất lượng dịch vụ của Shop. 
            Quỹ này được sử dụng để thanh toán các khoản bồi thường, phạt vi phạm hoặc các khoản chi phí phát sinh khác theo chính sách của hệ thống.
        </p>
        <ul style="list-style: disc; margin-left: 20px; font-size: 0.9rem; color: #475569;">
            <li>Đảm bảo uy tín cho các giao dịch lớn.</li>
            <li>Nếu quỹ bị trừ vì phạt hoặc bồi thường, doanh thu mới sẽ tự động bù về mức chuẩn 2.000.000 đ trước khi cộng vào số dư khả dụng.</li>
            <li>Được hoàn trả khi Shop đóng cửa và đã hoàn tất mọi nghĩa vụ.</li>
            <li>Không thể rút tiền từ quỹ này.</li>
        </ul>
        <button onclick="closeModal('depositInfoModal')" class="wallet-modal-close-btn" style="margin-top: 20px;">Đóng</button>
    </div>
</div>


<script>
    // Hàm hiển thị modal
    function showModal(id) {
        const modal = document.getElementById(id);
        if (!modal) return;
        modal.style.display = modal.classList.contains('wallet-modal') ? 'flex' : 'block';
        document.body.style.overflow = 'hidden';
    }

    // Hàm đóng modal
    function closeModal(id) {
        const modal = document.getElementById(id);
        if (!modal) return;
        modal.style.display = "none";
        document.body.style.overflow = '';
    }
    
    // Hàm mới: thay thế requestWithdraw()
    function showWithdrawalModal() {
        showModal('withdrawalModal');
    }
    
    // Hàm mới: thay thế depositInfo()
    function showDepositInfoModal() {
        showModal('depositInfoModal');
    }

    // Đóng modal khi click ra ngoài
    window.onclick = function(event) {
        const withdrawalModal = document.getElementById('withdrawalModal');
        const depositInfoModal = document.getElementById('depositInfoModal');

        if (withdrawalModal && event.target == withdrawalModal) {
            closeModal('withdrawalModal');
        }
        if (depositInfoModal && event.target == depositInfoModal) {
            closeModal('depositInfoModal');
        }
    }
    
    // Thêm hàm cũ để tránh lỗi (DÙNG TRÁNH LỖI, NHƯNG ĐÃ REPLACE Ở HTML)
    function requestWithdraw() { showWithdrawalModal(); }
    function depositInfo() { showDepositInfoModal(); }
</script>

<?php include '../../includes/footer.php'; ?>
<?php $stmtTrans->close(); ?>
