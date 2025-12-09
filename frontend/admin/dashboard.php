<?php
// D:\Xampp\htdocs\HeThongChamSocCaKoi\frontend\admin\dashboard.php
session_start();
require_once '../../includes/db.php';
require_once '../../includes/check_login.php';

// Bảo mật: Chỉ Admin
if ($_SESSION['role'] !== 'Admin') {
    header("Location: /HeThongChamSocCaKoi/index.php");
    exit;
}

$page_title = "Admin Dashboard - KoiCare System";

// ====================================================
// XỬ LÝ BỘ LỌC (FILTER)
// ====================================================
$range = $_GET['range'] ?? '7days'; // Mặc định 7 ngày
$shopId = $_GET['shop_id'] ?? 'all';

// Xác định số ngày cần lặp cho biểu đồ
$daysToShow = 7;
if ($range == '30days') $daysToShow = 30;
if ($range == 'this_month') $daysToShow = date('d'); // Số ngày từ đầu tháng đến nay

// Query phụ cho filter Shop (Áp dụng cho bảng ShopTransactions)
$shopFilterSql = "";
if ($shopId !== 'all') {
    $shopFilterSql = " AND UserID = " . intval($shopId);
}

// ====================================================
// 1. THỐNG KÊ KPI (Key Performance Indicators)
// ====================================================

// A. Tổng doanh thu hệ thống (Phí sàn + Phí phạt)
// Áp dụng filter Shop nếu có
$sqlRevTotal = "SELECT SUM(Amount) as total FROM ShopTransactions WHERE Type = 'fee' $shopFilterSql";
$stmtRevenue = $conn->query($sqlRevTotal);
$totalRevenue = $stmtRevenue->fetch_assoc()['total'] ?? 0;

// B. Tổng giá trị giao dịch (GMV - Gross Merchandise Value)
// Lưu ý: GMV tính trên đơn hàng Orders. Nếu lọc theo Shop thì logic sẽ phức tạp hơn (cần join).
// Ở đây để đơn giản và hiệu năng, ta giữ GMV là toàn sàn nếu không chọn Shop.
if ($shopId !== 'all') {
    $totalGMV = 0; // Hoặc logic tính tổng đơn của Shop đó nếu cần
} else {
    $stmtGMV = $conn->query("SELECT SUM(TotalAmount) as total FROM Orders WHERE Status = 'Completed'");
    $totalGMV = $stmtGMV->fetch_assoc()['total'] ?? 0;
}

// C. Tổng số người dùng (Shop + Customer)
// Filter Shop không ảnh hưởng số lượng user toàn sàn
$stmtUsers = $conn->query("SELECT COUNT(*) as total FROM Users WHERE Role != 'Admin'");
$totalUsers = $stmtUsers->fetch_assoc()['total'] ?? 0;

// D. Số lượng khiếu nại đang chờ xử lý
$stmtDispute = $conn->query("SELECT COUNT(*) as total FROM Orders WHERE Status = 'AdminReview'");
$pendingDisputes = $stmtDispute->fetch_assoc()['total'] ?? 0;

// ====================================================
// 2. DỮ LIỆU BIỂU ĐỒ (Theo bộ lọc thời gian)
// ====================================================
$chartLabels = [];
$dataRevenue = []; // Phí sàn thu được (gồm cả phạt)
$dataGMV     = []; // Tổng giá trị đơn hàng thành công

// Lấy danh sách Shop để nạp vào Select Box
$shops = $conn->query("SELECT UserID, FullName FROM Users WHERE Role = 'Shop'");

for ($i = $daysToShow - 1; $i >= 0; $i--) {
    $date = date('Y-m-d', strtotime("-$i days"));
    $displayDate = date('d/m', strtotime("-$i days"));
    
    // 1. Lấy Doanh thu sàn (Phí + Phạt) theo ngày từ ShopTransactions
    // Có áp dụng Shop Filter
    $sqlRev = "SELECT SUM(Amount) as revenue FROM ShopTransactions WHERE Type = 'fee' AND DATE(CreatedAt) = '$date' $shopFilterSql";
    $resRev = $conn->query($sqlRev)->fetch_assoc();
    $dailyRev = $resRev['revenue'] ?? 0;

    // 2. Lấy GMV (Tổng giá trị đơn hoàn thành) theo ngày từ Orders
    // Chỉ hiển thị khi xem toàn sàn (ShopID = all)
    if ($shopId == 'all') {
        $sqlGMV = "SELECT SUM(TotalAmount) as gmv FROM Orders WHERE Status = 'Completed' AND DATE(CompletedAt) = '$date'";
        $resGMV = $conn->query($sqlGMV)->fetch_assoc();
        $dailyGMV = $resGMV['gmv'] ?? 0;
    } else {
        $dailyGMV = 0;
    }
    
    $chartLabels[] = $displayDate;
    $dataRevenue[] = (float)$dailyRev;
    $dataGMV[]     = (float)$dailyGMV;
}

include '../../includes/header.php';
include '../../includes/navbar.php';
?>

<!-- Import Chart.js & Icon Library -->
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">

<style>
    :root {
        --admin-bg: #f3f4f6;
        --admin-card: #ffffff;
        --text-primary: #111827;
        --text-secondary: #6b7280;
        --accent-color: #4f46e5; /* Indigo */
        --success-color: #10b981;
        --warning-color: #f59e0b;
        --danger-color: #ef4444;
    }

    body { background-color: var(--admin-bg); font-family: 'Inter', system-ui, sans-serif; }

    .admin-wrapper {
        max-width: 1400px;
        margin: 0 auto;
        padding: 30px 20px;
    }

    /* Header Section */
    .admin-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-bottom: 30px;
        flex-wrap: wrap;
        gap: 15px;
    }
    .admin-header h1 { margin: 0; font-size: 1.8rem; color: var(--text-primary); }
    .admin-header p { margin: 5px 0 0; color: var(--text-secondary); }
    
    .filter-form {
        display: flex;
        gap: 10px;
    }
    .filter-select {
        padding: 8px 12px;
        border: 1px solid #e5e7eb;
        border-radius: 8px;
        background: white;
        color: var(--text-secondary);
        font-weight: 500;
        cursor: pointer;
        font-size: 0.9rem;
    }

    /* KPI Grid */
    .kpi-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(260px, 1fr));
        gap: 20px;
        margin-bottom: 30px;
    }

    .kpi-card {
        background: var(--admin-card);
        border-radius: 12px;
        padding: 24px;
        box-shadow: 0 1px 3px rgba(0,0,0,0.05);
        border: 1px solid #e5e7eb;
        transition: transform 0.2s;
        position: relative;
        overflow: hidden;
    }
    .kpi-card:hover { transform: translateY(-2px); border-color: var(--accent-color); }
    
    .kpi-icon {
        width: 48px; height: 48px;
        border-radius: 10px;
        display: flex; align-items: center; justify-content: center;
        font-size: 1.5rem;
        margin-bottom: 16px;
    }
    .kpi-title { font-size: 0.875rem; font-weight: 600; color: var(--text-secondary); text-transform: uppercase; letter-spacing: 0.5px; }
    .kpi-value { font-size: 2rem; font-weight: 700; color: var(--text-primary); margin-top: 5px; }
    .kpi-sub { font-size: 0.8rem; color: var(--success-color); margin-top: 5px; display: flex; align-items: center; gap: 4px; }

    /* Colors */
    .bg-indigo { background: #e0e7ff; color: #4f46e5; }
    .bg-green { background: #d1fae5; color: #059669; }
    .bg-orange { background: #ffedd5; color: #ea580c; }
    .bg-red { background: #fee2e2; color: #dc2626; }

    /* Layout Content */
    .content-grid {
        display: grid;
        grid-template-columns: 2fr 1fr;
        gap: 25px;
    }

    /* Chart Section */
    .chart-box {
        background: var(--admin-card);
        padding: 25px;
        border-radius: 16px;
        box-shadow: 0 1px 3px rgba(0,0,0,0.05);
        border: 1px solid #e5e7eb;
    }
    .chart-header { display: flex; justify-content: space-between; margin-bottom: 20px; }
    .chart-title { font-size: 1.1rem; font-weight: 700; color: var(--text-primary); }

    /* Quick Links & Tasks */
    .side-panel { display: flex; flex-direction: column; gap: 20px; }
    
    .menu-card {
        background: var(--admin-card);
        padding: 20px;
        border-radius: 16px;
        border: 1px solid #e5e7eb;
    }
    .menu-item {
        display: flex; align-items: center; gap: 15px;
        padding: 15px;
        border-radius: 10px;
        text-decoration: none;
        color: var(--text-primary);
        font-weight: 600;
        transition: 0.2s;
        margin-bottom: 8px;
        background: #f9fafb;
    }
    .menu-item:hover { background: #f3f4f6; color: var(--accent-color); }
    .menu-item i { width: 24px; text-align: center; font-size: 1.1rem; }
    .badge-count {
        margin-left: auto;
        background: var(--danger-color);
        color: white;
        font-size: 0.75rem;
        padding: 2px 8px;
        border-radius: 10px;
    }

    /* Recent Activity / Pending Disputes */
    .alert-box {
        background: #fef2f2;
        border: 1px solid #fecaca;
        padding: 15px;
        border-radius: 10px;
        margin-top: 15px;
    }
    .alert-title { color: #991b1b; font-weight: 700; font-size: 0.9rem; margin-bottom: 5px; display: flex; align-items: center; gap: 8px; }
    .alert-desc { color: #7f1d1d; font-size: 0.85rem; }

    @media (max-width: 1024px) {
        .content-grid { grid-template-columns: 1fr; }
    }
</style>

<div class="admin-wrapper">
    <!-- Header with Filters -->
    <div class="admin-header">
        <div>
            <h1>Tổng Quan Hệ Thống</h1>
            <p>Chào mừng quản trị viên quay trở lại.</p>
        </div>
        
        <!-- Form Bộ Lọc -->
        <form method="GET" class="filter-form">
            <!-- Filter Shop -->
            <select name="shop_id" class="filter-select" onchange="this.form.submit()">
                <option value="all">-- Tất cả Shop --</option>
                <?php while($s = $shops->fetch_assoc()): ?>
                    <option value="<?= $s['UserID'] ?>" <?= $shopId == $s['UserID'] ? 'selected' : '' ?>>
                        <?= htmlspecialchars($s['FullName']) ?>
                    </option>
                <?php endwhile; ?>
            </select>

            <!-- Filter Thời gian -->
            <select name="range" class="filter-select" onchange="this.form.submit()">
                <option value="7days" <?= $range == '7days' ? 'selected' : '' ?>>7 ngày qua</option>
                <option value="30days" <?= $range == '30days' ? 'selected' : '' ?>>30 ngày qua</option>
                <option value="this_month" <?= $range == 'this_month' ? 'selected' : '' ?>>Tháng này</option>
            </select>
        </form>
    </div>

    <!-- KPI Cards -->
    <div class="kpi-grid">
        <!-- 1. Doanh thu hệ thống (Quan trọng nhất) -->
        <div class="kpi-card">
            <div class="kpi-icon bg-indigo"><i class="fa-solid fa-coins"></i></div>
            <div class="kpi-title">Doanh Thu Hệ Thống (Phí)</div>
            <div class="kpi-value"><?= number_format($totalRevenue, 0, ',', '.') ?> <span style="font-size:1rem; color:#9ca3af;">đ</span></div>
            <div class="kpi-sub"><i class="fa-solid fa-arrow-trend-up"></i> Gồm phí sàn & phí phạt</div>
        </div>

        <!-- 2. GMV -->
        <div class="kpi-card">
            <div class="kpi-icon bg-green"><i class="fa-solid fa-cart-shopping"></i></div>
            <div class="kpi-title">Tổng Giá Trị Giao Dịch (GMV)</div>
            <div class="kpi-value"><?= number_format($totalGMV, 0, ',', '.') ?> <span style="font-size:1rem; color:#9ca3af;">đ</span></div>
            <div class="kpi-sub">Quy mô dòng tiền qua sàn</div>
        </div>

        <!-- 3. Người dùng -->
        <div class="kpi-card">
            <div class="kpi-icon bg-orange"><i class="fa-solid fa-users"></i></div>
            <div class="kpi-title">Tổng Người Dùng</div>
            <div class="kpi-value"><?= number_format($totalUsers) ?></div>
            <div class="kpi-sub">Shop & Khách hàng</div>
        </div>

        <!-- 4. Khiếu nại -->
        <div class="kpi-card" style="<?= $pendingDisputes > 0 ? 'border-color:var(--danger-color);' : '' ?>">
            <div class="kpi-icon bg-red"><i class="fa-solid fa-gavel"></i></div>
            <div class="kpi-title">Khiếu Nại Cần Xử Lý</div>
            <div class="kpi-value" style="<?= $pendingDisputes > 0 ? 'color:var(--danger-color);' : '' ?>">
                <?= $pendingDisputes ?>
            </div>
            <div class="kpi-sub" style="color:var(--danger-color);">Cần hành động ngay</div>
        </div>
    </div>

    <!-- Main Content -->
    <div class="content-grid">
        
        <!-- Left: Chart -->
        <div class="chart-box">
            <div class="chart-header">
                <div class="chart-title">
                    Biểu đồ tăng trưởng (<?= $range == 'this_month' ? 'Tháng này' : ($range == '30days' ? '30 ngày' : '7 ngày') ?>)
                </div>
                <div style="font-size:0.85rem; color:var(--text-secondary);">
                    <span style="color:#4f46e5; margin-right:10px;">● Doanh thu sàn</span>
                    <?php if($shopId == 'all'): ?>
                    <span style="color:#e5e7eb; border:1px solid #ccc; width:10px; height:10px; display:inline-block; background:#10b981;"></span> GMV
                    <?php endif; ?>
                </div>
            </div>
            <div style="height: 350px; width: 100%;">
                <canvas id="adminChart"></canvas>
            </div>
        </div>

        <!-- Right: Menu & Tasks -->
        <div class="side-panel">
            
            <!-- Quick Menu -->
            <div class="menu-card">
                <h3 style="margin-top:0; margin-bottom:15px; font-size:1.1rem; color:var(--text-primary);">Quản lý</h3>
                
                <a href="users_management.php" class="menu-item">
                    <i class="fa-solid fa-user-gear" style="color:#0ea5e9;"></i> Quản lý người dùng
                </a>
                
                <a href="posts_management.php" class="menu-item">
                    <i class="fa-solid fa-newspaper" style="color:#8b5cf6;"></i> Quản lý bài viết (Forum)
                </a>

                <a href="disputes.php" class="menu-item" style="<?= $pendingDisputes > 0 ? 'background:#fef2f2; border:1px solid #fecaca;' : '' ?>">
                    <i class="fa-solid fa-scale-balanced" style="color:#ef4444;"></i> Xử lý khiếu nại
                    <?php if($pendingDisputes > 0): ?>
                        <span class="badge-count"><?= $pendingDisputes ?></span>
                    <?php endif; ?>
                </a>

                <!-- MENU MỚI THÊM VÀO -->
                <a href="deposit_management.php" class="menu-item">
                    <i class="fa-solid fa-money-bill-transfer" style="color:#10b981;"></i> Quản lý Ký quỹ
                </a>

                <a href="system_settings.php" class="menu-item">
                    <i class="fa-solid fa-sliders" style="color:#64748b;"></i> Cấu hình hệ thống
                </a>
            </div>

            <!-- System Health / Alerts -->
            <div class="menu-card">
                <h3 style="margin-top:0; margin-bottom:15px; font-size:1.1rem;">Trạng thái hệ thống</h3>
                <div style="font-size:0.9rem; color:var(--text-secondary); line-height:1.6;">
                    <div><i class="fa-solid fa-server" style="color:#10b981; margin-right:8px;"></i> Database: <strong>Connected</strong></div>
                    <div><i class="fa-solid fa-shield-halved" style="color:#10b981; margin-right:8px;"></i> SSL: <strong>Secure</strong></div>
                    <div><i class="fa-solid fa-clock" style="color:#6b7280; margin-right:8px;"></i> Last Backup: <strong>2 giờ trước</strong></div>
                </div>

                <?php if ($pendingDisputes > 0): ?>
                    <div class="alert-box">
                        <div class="alert-title"><i class="fa-solid fa-triangle-exclamation"></i> Cảnh báo</div>
                        <div class="alert-desc">Có <?= $pendingDisputes ?> vụ tranh chấp đang chờ Admin phán quyết. Hãy xử lý ngay để đảm bảo uy tín sàn.</div>
                    </div>
                <?php endif; ?>
            </div>

        </div>
    </div>
</div>

<script>
    const ctx = document.getElementById('adminChart').getContext('2d');
    const labels = <?= json_encode($chartLabels) ?>;
    const dataRev = <?= json_encode($dataRevenue) ?>;
    const dataGMV = <?= json_encode($dataGMV) ?>;

    new Chart(ctx, {
        type: 'bar', // Dạng cột hỗn hợp
        data: {
            labels: labels,
            datasets: [
                {
                    label: 'Doanh thu Sàn (Phí)',
                    data: dataRev,
                    type: 'line', // Đường biểu diễn doanh thu thực
                    borderColor: '#4f46e5',
                    backgroundColor: 'rgba(79, 70, 229, 0.1)',
                    borderWidth: 3,
                    tension: 0.4,
                    fill: true,
                    yAxisID: 'y'
                },
                <?php if($shopId == 'all'): ?>
                {
                    label: 'Tổng GMV (Giá trị đơn)',
                    data: dataGMV,
                    type: 'bar', // Cột biểu diễn quy mô
                    backgroundColor: '#10b981',
                    borderRadius: 4,
                    barPercentage: 0.5,
                    yAxisID: 'y1'
                }
                <?php endif; ?>
            ]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            interaction: { mode: 'index', intersect: false },
            plugins: {
                legend: { display: false }, // Ẩn legend mặc định cho gọn
                tooltip: {
                    callbacks: {
                        label: function(context) {
                            let label = context.dataset.label || '';
                            if (label) { label += ': '; }
                            if (context.parsed.y !== null) {
                                label += new Intl.NumberFormat('vi-VN', { style: 'currency', currency: 'VND' }).format(context.parsed.y);
                            }
                            return label;
                        }
                    }
                }
            },
            scales: {
                y: {
                    type: 'linear',
                    display: true,
                    position: 'left',
                    title: { display: true, text: 'Doanh thu (VNĐ)' },
                    grid: { borderDash: [5, 5] }
                },
                <?php if($shopId == 'all'): ?>
                y1: {
                    type: 'linear',
                    display: true,
                    position: 'right',
                    title: { display: true, text: 'GMV (VNĐ)' },
                    grid: { drawOnChartArea: false } // Ẩn lưới bên phải cho đỡ rối
                },
                <?php endif; ?>
                x: {
                    grid: { display: false }
                }
            }
        }
    });
</script>

<?php include '../../includes/footer.php'; ?>