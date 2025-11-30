<?php
// D:\Xampp\htdocs\HeThongChamSocCaKoi\frontend\shop\dashboard.php
session_start();
require_once '../../includes/db.php';
require_once '../../includes/check_login.php';

// Chỉ cho phép Shop truy cập
if ($_SESSION['role'] !== 'Shop') {
    header("Location: /HeThongChamSocCaKoi/index.php");
    exit;
}

$shopId = $_SESSION['userid'];
$page_title = "Kênh Người Bán - Dashboard";

// ====================================================
// 1. THỐNG KÊ SỐ LIỆU TỔNG QUAN (CARD)
// ====================================================

// A. Tổng sản phẩm
$stmtProd = $conn->prepare("SELECT COUNT(*) as total FROM Product WHERE ShopID = ?");
$stmtProd->bind_param("i", $shopId);
$stmtProd->execute();
$prodCount = $stmtProd->get_result()->fetch_assoc()['total'];
$stmtProd->close();

// B. Đơn cần xử lý (Pending + Processing)
$stmtOrder = $conn->prepare("
    SELECT COUNT(DISTINCT o.OrderID) as total
    FROM Orders o
    JOIN OrderDetail od ON o.OrderID = od.OrderID
    JOIN Product p ON od.ProductID = p.ProductID
    WHERE p.ShopID = ? AND o.Status IN ('Pending', 'Processing')
");
$stmtOrder->bind_param("i", $shopId);
$stmtOrder->execute();
$orderPendingCount = $stmtOrder->get_result()->fetch_assoc()['total'];
$stmtOrder->close();

// C. Số dư ví
$stmtWallet = $conn->prepare("SELECT AccountBalance FROM Users WHERE UserID = ?");
$stmtWallet->bind_param("i", $shopId);
$stmtWallet->execute();
$walletBalance = $stmtWallet->get_result()->fetch_assoc()['AccountBalance'] ?? 0;
$stmtWallet->close();

// D. Voucher Active
$stmtVoucher = $conn->prepare("SELECT COUNT(*) as total FROM Voucher WHERE ShopID = ? AND Status = 'active' AND EndDate >= NOW()");
$stmtVoucher->bind_param("i", $shopId);
$stmtVoucher->execute();
$voucherCount = $stmtVoucher->get_result()->fetch_assoc()['total'];
$stmtVoucher->close();

// ====================================================
// 2. CHUẨN BỊ DỮ LIỆU BIỂU ĐỒ (7 NGÀY GẦN NHẤT)
// ====================================================

$chartLabels = []; // Chứa ngày (vd: "29/11", "30/11")
$chartData   = []; // Chứa doanh thu tương ứng

// Lấy ngày hiện tại lùi về 6 ngày trước
for ($i = 6; $i >= 0; $i--) {
    $date = date('Y-m-d', strtotime("-$i days"));
    $displayDate = date('d/m', strtotime("-$i days"));
    
    // Query tính tổng NetEarnings của đơn hàng HOÀN THÀNH trong ngày đó
    // Lưu ý: Cần join để chắc chắn đơn thuộc Shop này
    $sqlChart = "
        SELECT SUM(o.NetEarnings) as revenue
        FROM Orders o
        JOIN OrderDetail od ON o.OrderID = od.OrderID
        JOIN Product p ON od.ProductID = p.ProductID
        WHERE p.ShopID = ? 
          AND o.Status = 'Completed' 
          AND DATE(o.CompletedAt) = ?
    ";
    
    $stmtC = $conn->prepare($sqlChart);
    $stmtC->bind_param("is", $shopId, $date);
    $stmtC->execute();
    $rev = $stmtC->get_result()->fetch_assoc()['revenue'] ?? 0;
    $stmtC->close();

    $chartLabels[] = $displayDate;
    $chartData[]   = (float)$rev;
}

include '../../includes/header.php';
include '../../includes/navbar.php';
?>

<!-- Thư viện Chart.js -->
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

<style>
    :root {
        --primary-blue: #0ea5e9;
        --secondary-bg: #f1f5f9;
        --text-dark: #0f172a;
        --text-gray: #64748b;
    }

    body { background-color: var(--secondary-bg); font-family: system-ui, -apple-system, sans-serif; }

    .dashboard-container { max-width: 1200px; margin: 30px auto; padding: 0 20px; }

    /* Banner */
    .welcome-banner {
        background: white;
        padding: 25px;
        border-radius: 12px;
        margin-bottom: 25px;
        border-left: 5px solid var(--primary-blue);
        box-shadow: 0 2px 10px rgba(0,0,0,0.03);
        display: flex;
        justify-content: space-between;
        align-items: center;
    }
    .welcome-text h1 { margin: 0; font-size: 1.5rem; color: var(--text-dark); }
    .welcome-text p { margin: 5px 0 0; color: var(--text-gray); }
    .date-badge { background: #e0f2fe; color: #0284c7; padding: 8px 15px; border-radius: 20px; font-weight: 600; font-size: 0.9rem; }

    /* Cards Grid */
    .dashboard-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 20px; margin-bottom: 30px; }
    
    .dash-card {
        background: white; border-radius: 12px; padding: 20px;
        border: 1px solid #e2e8f0; text-decoration: none; color: inherit;
        transition: 0.2s; display: flex; flex-direction: column;
    }
    .dash-card:hover { transform: translateY(-3px); box-shadow: 0 10px 20px -5px rgba(0,0,0,0.1); border-color: var(--primary-blue); }
    
    .card-top { display: flex; justify-content: space-between; align-items: start; margin-bottom: 15px; }
    .card-icon { width: 45px; height: 45px; border-radius: 10px; display: flex; align-items: center; justify-content: center; font-size: 1.4rem; }
    .card-products .card-icon { background: #e0f2fe; color: #0284c7; }
    .card-orders .card-icon { background: #ffedd5; color: #ea580c; }
    .card-wallet .card-icon { background: #dcfce7; color: #16a34a; }
    .card-vouchers .card-icon { background: #f3e8ff; color: #9333ea; }
    
    .card-title { color: var(--text-gray); font-size: 0.9rem; font-weight: 600; }
    .card-value { font-size: 1.8rem; font-weight: 700; color: var(--text-dark); margin-top: 5px; }
    .card-link { font-size: 0.85rem; color: var(--primary-blue); font-weight: 600; margin-top: auto; }

    /* Chart Section */
    .chart-section {
        background: white; border-radius: 12px; padding: 25px;
        border: 1px solid #e2e8f0; box-shadow: 0 2px 10px rgba(0,0,0,0.03);
        margin-bottom: 30px;
    }
    .chart-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; }
    .chart-header h3 { margin: 0; color: var(--text-dark); font-size: 1.2rem; }

    /* Quick Actions */
    .quick-actions h3 { color: var(--text-dark); font-size: 1.2rem; margin-bottom: 15px; }
    .action-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(200px, 1fr)); gap: 15px; }
    .action-btn {
        background: white; padding: 15px; border-radius: 10px; border: 1px solid #e2e8f0;
        text-decoration: none; color: var(--text-dark); font-weight: 600;
        display: flex; align-items: center; gap: 10px; transition: 0.2s;
    }
    .action-btn:hover { background: #f8fafc; border-color: var(--primary-blue); }

    @media (max-width: 768px) {
        .dashboard-grid { grid-template-columns: 1fr; }
    }
</style>

<div class="dashboard-container">
    
    <!-- Banner -->
    <div class="welcome-banner">
        <div class="welcome-text">
            <h1>👋 Xin chào, Shop <?= htmlspecialchars($_SESSION['username']) ?>!</h1>
            <p>Đây là tổng quan tình hình kinh doanh của bạn hôm nay.</p>
        </div>
        <div class="date-badge">📅 <?= date('d/m/Y') ?></div>
    </div>

    <!-- 4 Cards Thống kê -->
    <div class="dashboard-grid">
        <a href="orders_manage.php?tab=Processing" class="dash-card card-orders">
            <div class="card-top">
                <div>
                    <div class="card-title">Đơn chờ xử lý</div>
                    <div class="card-value"><?= number_format($orderPendingCount) ?></div>
                </div>
                <div class="card-icon">⚡</div>
            </div>
            <div class="card-link">Xử lý ngay &rarr;</div>
        </a>

        <a href="wallet.php" class="dash-card card-wallet">
            <div class="card-top">
                <div>
                    <div class="card-title">Doanh thu khả dụng</div>
                    <div class="card-value"><?= number_format($walletBalance, 0, ',', '.') ?> <span style="font-size:1rem">đ</span></div>
                </div>
                <div class="card-icon">💰</div>
            </div>
            <div class="card-link">Xem ví & Rút tiền &rarr;</div>
        </a>

        <a href="products.php" class="dash-card card-products">
            <div class="card-top">
                <div>
                    <div class="card-title">Sản phẩm</div>
                    <div class="card-value"><?= number_format($prodCount) ?></div>
                </div>
                <div class="card-icon">📦</div>
            </div>
            <div class="card-link">Quản lý kho &rarr;</div>
        </a>

        <a href="vouchers.php" class="dash-card card-vouchers">
            <div class="card-top">
                <div>
                    <div class="card-title">Mã giảm giá</div>
                    <div class="card-value"><?= number_format($voucherCount) ?></div>
                </div>
                <div class="card-icon">🎟️</div>
            </div>
            <div class="card-link">Tạo khuyến mãi &rarr;</div>
        </a>
    </div>

    <!-- BIỂU ĐỒ DOANH THU (CHART) -->
    <div class="chart-section">
        <div class="chart-header">
            <h3>📈 Biểu đồ doanh thu (7 ngày gần nhất)</h3>
            <small style="color:var(--text-gray)">Đơn vị: VNĐ</small>
        </div>
        <div style="position: relative; height: 350px; width: 100%">
            <canvas id="revenueChart"></canvas>
        </div>
    </div>

    <!-- Quick Actions -->
    <div class="quick-actions">
        <h3>Thao tác nhanh</h3>
        <div class="action-grid">
            <a href="products.php?action=add" class="action-btn">
                <span style="font-size:1.2rem">➕</span> Đăng bán sản phẩm
            </a>
            <a href="orders_manage.php?tab=Processing" class="action-btn">
                <span style="font-size:1.2rem">🚚</span> Giao hàng loạt
            </a>
            <a href="orders_manage.php?tab=Dispute" class="action-btn" style="color:#ef4444; border-color:#fca5a5; background:#fef2f2;">
                <span style="font-size:1.2rem">⚠️</span> Giải quyết khiếu nại
            </a>
            <a href="../../logout.php" class="action-btn" style="color:#64748b;">
                <span style="font-size:1.2rem">🚪</span> Đăng xuất
            </a>
        </div>
    </div>

</div>

<!-- Script vẽ biểu đồ -->
<script>
    const ctx = document.getElementById('revenueChart').getContext('2d');
    
    // Dữ liệu từ PHP
    const labels = <?= json_encode($chartLabels) ?>;
    const data   = <?= json_encode($chartData) ?>;

    new Chart(ctx, {
        type: 'line', // Có thể đổi thành 'bar' nếu thích biểu đồ cột
        data: {
            labels: labels,
            datasets: [{
                label: 'Doanh thu thực nhận (Sau khi trừ phí)',
                data: data,
                borderColor: '#0ea5e9',
                backgroundColor: 'rgba(14, 165, 233, 0.1)',
                borderWidth: 3,
                pointBackgroundColor: '#fff',
                pointBorderColor: '#0ea5e9',
                pointRadius: 5,
                tension: 0.4, // Làm mềm đường cong
                fill: true
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: { display: false },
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
                    beginAtZero: true,
                    grid: { borderDash: [5, 5], color: '#f1f5f9' },
                    ticks: {
                        callback: function(value) {
                            return new Intl.NumberFormat('vi-VN', { notation: "compact" }).format(value) + 'đ'; 
                        }
                    }
                },
                x: {
                    grid: { display: false }
                }
            }
        }
    });
</script>

<?php include '../../includes/footer.php'; ?>