<?php
session_start();

// Kiểm tra đăng nhập
if (!isset($_SESSION['username'])) {
    header("Location: /HeThongChamSocCaKoi/frontend/auth/login_normal.php");
    exit;
}

$page_title = "Koi Care System";
include '../../includes/header.php';
include '../../includes/navbar.php';

$role = $_SESSION['role'] ?? 'guest';
?>

<link rel="stylesheet" href="/HeThongChamSocCaKoi/assets/css/dashboards/dashboard.css">

<div class="section">
    <div class="hero-section">
        <div class="hero-text">
            <div class="hero-label">KOI CARE SYSTEM</div>
            <div class="hero-title">
                Xin chào, <span><?= htmlspecialchars($_SESSION['username']) ?></span> 👋
            </div>
            <div class="hero-desc">Chào mừng bạn đến hệ thống chăm sóc hồ cá thông minh tại nhà</div>
            <div class="hero-btn-group">
                <a href="#features" class="hero-btn">KHÁM PHÁ</a>
                <a href="/HeThongChamSocCaKoi/frontend/customer/ponds.php" class="hero-btn hero-btn-outline">QUẢN LÝ HỒ</a>
            </div>
        </div>
        <div class="hero-img">
            <img src="../../assets/images/koi_hero.jpg" alt="Koi Care System">
        </div>
    </div>
</div>

<div class="section services-section" id="features">
    <div class="services-title">Tính năng nổi bật</div>
    <div class="service-cards">
        <div class="service-card">
            <span class="service-icon">🐟</span>
            <h3>QUẢN LÝ CÁ KOI</h3>
            <p>Thêm, xem và theo dõi tình trạng sức khỏe của từng cá trong hồ.</p>
        </div>
        <div class="service-card">
            <span class="service-icon">💧</span>
            <h3>THÔNG SỐ NƯỚC</h3>
            <p>Ghi nhận và phân tích thông số nước: pH, nhiệt độ, Amoniac, Nitrat.</p>
        </div>
        <div class="service-card">
            <span class="service-icon">🍽️</span>
            <h3>LỊCH CHO ĂN</h3>
            <p>Tạo lịch cho ăn tự động, quản lý loại thức ăn và lượng thức ăn cho từng cá.</p>
        </div>
        <div class="service-card">
            <span class="service-icon">🧂</span>
            <h3>TÍNH TOÁN LƯỢNG MUỐI</h3>
            <p>Tự động tính toán lượng muối cần thiết cho hồ dựa trên thể tích và tình trạng nước.</p>
        </div>
        <div class="service-card">
            <span class="service-icon">📰</span>
            <h3>TIN TỨC & KIẾN THỨC</h3>
            <p>Cập nhật tin tức mới nhất và các bài viết hữu ích về chăm sóc cá Koi.</p>
        </div>
        <div class="service-card">
            <span class="service-icon">🤖</span>
            <h3>AI PHÂN TÍCH</h3>
            <p>Hệ thống AI giúp nhận diện và phân tích sức khỏe của cá qua hình ảnh.</p>
        </div>
    </div>
</div>

<?php include '../../includes/footer.php'; ?>
