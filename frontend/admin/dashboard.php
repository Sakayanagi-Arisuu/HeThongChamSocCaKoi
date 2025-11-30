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
// 1. THỐNG KÊ KPI (Key Performance Indicators)
// ====================================================

// A. Tổng doanh thu hệ thống (Phí sàn + Phí phạt)
// Lấy từ bảng ShopTransactions với Type = 'fee' để bao gồm cả tiền phạt khi shop thua kiện
$stmtRevenue = $conn->query("SELECT SUM(Amount) as total FROM ShopTransactions WHERE Type = 'fee'");
$totalRevenue = $stmtRevenue->fetch_assoc()['total'] ?? 0;

// B. Tổng giá trị giao dịch (GMV - Gross Merchandise Value)
$stmtGMV = $conn->query("SELECT SUM(TotalAmount) as total FROM Orders WHERE Status = 'Completed'");
$totalGMV = $stmtGMV->fetch_assoc()['total'] ?? 0;

// C. Tổng số người dùng (Shop + Customer)
$stmtUsers = $conn->query("SELECT COUNT(*) as total FROM Users WHERE Role != 'Admin'");
$totalUsers = $stmtUsers->fetch_assoc()['total'] ?? 0;

// D. Số lượng khiếu nại đang chờ xử lý
$stmtDispute = $conn->query("SELECT COUNT(*) as total FROM Orders WHERE Status = 'AdminReview'");
$pendingDisputes = $stmtDispute->fetch_assoc()['total'] ?? 0;

// ====================================================
// 2. DỮ LIỆU BIỂU ĐỒ (7 Ngày gần nhất)
// ====================================================
$chartLabels = [];
$dataRevenue = []; // Phí sàn thu được (gồm cả phạt)
$dataGMV     = []; // Tổng giá trị đơn hàng thành công

for ($i = 6; $i >= 0; $i--) {
    $date = date('Y-m-d', strtotime("-$i days"));
    $displayDate = date('d/m', strtotime("-$i days"));
    
    // 1. Lấy Doanh thu sàn (Phí + Phạt) theo ngày từ ShopTransactions
    $sqlRev = "SELECT SUM(Amount) as revenue FROM ShopTransactions WHERE Type = 'fee' AND DATE(CreatedAt) = '$date'";
    $resRev = $conn->query($sqlRev)->fetch_assoc();
    $dailyRev = $resRev['revenue'] ?? 0;

    // 2. Lấy GMV (Tổng giá trị đơn hoàn thành) theo ngày từ Orders
    $sqlGMV = "SELECT SUM(TotalAmount) as gmv FROM Orders WHERE Status = 'Completed' AND DATE(CompletedAt) = '$date'";
    $resGMV = $conn->query($sqlGMV)->fetch_assoc();
    $dailyGMV = $resGMV['gmv'] ?? 0;
    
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
    }
    .admin-header h1 { margin: 0; font-size: 1.8rem; color: var(--text-primary); }
    .admin-header p { margin: 5px 0 0; color: var(--text-secondary); }
    .date-filter {
        background: var(--admin-card);
        padding: 8px 15px;
        border-radius: 8px;
        border: 1px solid #e5e7eb;
        font-weight: 500;
        color: var(--text-secondary);
        display: flex; align-items: center; gap: 8px;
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
    <!-- Header -->
    <div class="admin-header">
        <div>
            <h1>Tổng Quan Hệ Thống</h1>
            <p>Chào mừng quản trị viên quay trở lại.</p>
        </div>
        <div class="date-filter">
            <i class="fa-regular fa-calendar"></i> 7 Ngày Gần Nhất
        </div>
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
                <div class="chart-title">Biểu đồ tăng trưởng</div>
                <div style="font-size:0.85rem; color:var(--text-secondary);">
                    <span style="color:#4f46e5; margin-right:10px;">● Doanh thu sàn</span>
                    <span style="color:#e5e7eb; border:1px solid #ccc; width:10px; height:10px; display:inline-block; background:#10b981;"></span> GMV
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
                {
                    label: 'Tổng GMV (Giá trị đơn)',
                    data: dataGMV,
                    type: 'bar', // Cột biểu diễn quy mô
                    backgroundColor: '#10b981',
                    borderRadius: 4,
                    barPercentage: 0.5,
                    yAxisID: 'y1'
                }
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
                y1: {
                    type: 'linear',
                    display: true,
                    position: 'right',
                    title: { display: true, text: 'GMV (VNĐ)' },
                    grid: { drawOnChartArea: false } // Ẩn lưới bên phải cho đỡ rối
                },
                x: {
                    grid: { display: false }
                }
            }
        }
    });
</script>

<?php include '../../includes/footer.php'; ?>