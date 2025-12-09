<?php
session_start();
$active_menu = 'ai-detect';
require_once '../../includes/db.php';

if (!isset($_SESSION['username'])) {
    header("Location: /HeThongChamSocCaKoi/frontend/auth/login.php");
    exit;
}

$page_title = "Quản Lý Cá Koi";
include '../../includes/navbar.php';

// Lưu trang trước khi vào AI (chỉ khi GET)
if ($_SERVER["REQUEST_METHOD"] === "GET") {
    $_SESSION['prev_ai_page'] = $_SERVER['HTTP_REFERER'] ?? '/HeThongChamSocCaKoi/frontend/dashboards/dashboard.php';
}

// --- LIÊN KẾT MODULE: Lấy thông tin cá nếu có ID ---
$fishInfo = null;
$fid = null;
if (isset($_GET['fish_id'])) {
    $fid = intval($_GET['fish_id']);
    // Query lấy thông tin cơ bản
    $stmt = $conn->prepare("SELECT FishID, Name, ImageURL, HealthStatus FROM KoiFish WHERE FishID = ?");
    $stmt->bind_param("i", $fid);
    $stmt->execute();
    $fishInfo = $stmt->get_result()->fetch_assoc();
}

// KHÔNG CẦN CHẠY LOGIC PHP POST NỮA, VÌ ĐÃ CHUYỂN SANG AJAX
// Chỉ khởi tạo biến để giao diện rơi vào trạng thái "Chờ dữ liệu" ban đầu
$response = null;
$json = null;
$error = null;
$uploadedImageBase64 = null;
$detectedDiseases = [];
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>KOI HEALTH CHECK - AI SCAN</title>

    <link href="https://fonts.googleapis.com/css2?family=Nunito:wght@400;600;700;800&display=swap" rel="stylesheet">
    <link href="https://fonts.googleapis.com/icon?family=Material+Icons+Round" rel="stylesheet">
    <link rel="stylesheet" href="/HeThongChamSocCaKoi/assets/css/ai-detect/health-check.css">
</head>

<body>

<!-- Nút quay lại (dựa vào SESSION prev_ai_page) -->
<a href="<?= $_SESSION['prev_ai_page'] ?? '/HeThongChamSocCaKoi/frontend/dashboards/dashboard.php' ?>"
   class="back-button" title="Quay lại">
    <span class="material-icons-round">arrow_back</span> Quay lại
</a>

<!-- Nút chọn cá để lưu hồ sơ -->
<button id="btn-select-fish" title="Chọn cá để lưu hồ sơ">
    <span class="material-icons-round">pets</span> Chọn Cá
</button>

<div class="container">

    <!-- LEFT SIDE -->
    <div class="panel-left">

        <div class="brand">
            <span class="material-icons-round" style="color:var(--primary)">medical_services</span>
            KOI DOCTOR AI
        </div>

        <!-- HIỂN THỊ CONTEXT CÁ NẾU CÓ -->
        <div class="fish-context-card" id="fish-context-card" style="display: <?= $fishInfo ? 'flex' : 'none' ?>;">
            <img
                src="<?= isset($fishInfo['ImageURL']) && $fishInfo['ImageURL'] ? htmlspecialchars($fishInfo['ImageURL']) : 'https://placehold.co/100' ?>"
                onerror="this.src='https://placehold.co/100';"
                class="fish-avatar"
                id="fish-avatar"
            >
            <div>
                <div style="font-size:0.8rem; color:#64748b; font-weight:700; text-transform:uppercase">
                    Đang khám cho:
                </div>
                <div style="font-size:1.1rem; font-weight:800; color:#0f172a"
                     id="fish-name-display">
                    <?= htmlspecialchars($fishInfo['Name'] ?? 'Chưa chọn') ?>
                </div>
                <input type="hidden" id="current-fish-id" value="<?= $fishInfo['FishID'] ?? '' ?>">
            </div>
        </div>

        <h1>Kiểm tra sức khỏe</h1>
        <p class="subtitle">
            Tải ảnh cá Koi, hệ thống sẽ phân tích vùng nghi ngờ bệnh và đưa ra tư vấn
        </p>

        <form id="scanForm" method="POST" enctype="multipart/form-data"
              style="display:flex;flex-direction:column;height:100%;">
            <label for="image-input"
                   class="upload-area"
                   id="drop-zone">

                <span class="material-icons-round upload-icon">add_a_photo</span>

                <div class="upload-text">
                    Chọn hoặc kéo thả ảnh vào đây
                    <span class="material-icons-round help-icon"
                          title="Gợi ý chụp ảnh:
                        - Chụp rõ toàn thân cá (chỗ nghi ngờ bệnh)
                        - Không để mặt nước chói sáng
                        - Không quá gần hoặc quá mờ
                        - Nên chụp trong ánh sáng tốt để AI phân tích chính xác hơn">
                        help_outline
                    </span>
                </div>

                <div class="upload-sub">Hỗ trợ JPG, PNG (Tối đa 10MB)</div>
            </label>

            <!-- File input (AJAX sẽ bắt sự kiện submit, không dùng POST PHP) -->
            <input type="file" name="image" id="image-input" accept="image/*">

            <div class="preview-container" id="preview-box">
                <div class="change-img-btn" onclick="document.getElementById('image-input').click()">
                    <span class="material-icons-round" style="font-size:16px;">refresh</span> Đổi ảnh
                </div>
                <img id="preview-img" src="" alt="Preview">
            </div>

            <!-- PHP error hiện tại sẽ luôn rỗng, lỗi runtime sẽ do JS hiển thị bằng modal -->
            <?php if ($error): ?>
                <div class="alert-box error" style="display:flex;">
                    <span class="material-icons-round">error</span>
                    <?= htmlspecialchars($error) ?>
                </div>
            <?php endif; ?>

            <div class="tips-widget" id="tips-box">
                <div class="tips-title">
                    <span class="material-icons-round" style="color:#f59e0b">lightbulb</span>
                    Mẹo chụp ảnh chuẩn AI
                </div>
                <div class="tip-item">
                    <span class="material-icons-round tip-icon">check_circle</span>
                    Chụp rõ toàn thân cá (vùng nghi ngờ)
                </div>
                <div class="tip-item">
                    <span class="material-icons-round tip-icon">check_circle</span>
                    Tránh ánh sáng phản chiếu mặt nước
                </div>
                <div class="tip-item">
                    <span class="material-icons-round tip-icon">check_circle</span>
                    Đảm bảo cá nằm trọn trong khung hình
                </div>
            </div>

            <!-- Nút submit sẽ được enable khi chọn ảnh (JS) -->
            <button type="submit" class="btn-analyze" id="submit-btn" disabled style="margin-top: auto;">
                <div class="spinner" id="loading-spinner" style="display:none;"></div>
                <span id="btn-text">Phân tích ngay</span>
                <span class="material-icons-round" id="btn-icon">analytics</span>
            </button>
        </form>

    </div>

    <!-- RIGHT SIDE RESULT (dùng layout từ file 1, nhưng dữ liệu thực tế sẽ được JS/ AJAX cập nhật) -->
    <div class="panel-right">

        <div class="result-header">
            <h3>Kết quả phân tích</h3>

            <span id="status-badge"
                  class="status-badge <?= $json ? (!empty($json['detections']) ? 'status-danger' : 'status-safe') : 'status-empty' ?>">

                <?php
                if (!$json && !$error) echo 'Chờ dữ liệu';
                elseif ($error) echo 'Lỗi';
                elseif (!empty($json['detections'])) echo 'Phát hiện bất thường';
                else echo 'Cá khỏe mạnh';
                ?>
            </span>
        </div>

        <div class="result-content">
            <div id="skeleton-loading" style="display:none;"></div>
             <div id="result-section"></div>

                <div id="empty-state" class="empty-state">
                    <div class="material-icons-round empty-icon">image_search</div>
                    <p>Hãy tải ảnh lên để bắt đầu phân tích sức khỏe cá</p>
                </div>

                <!-- WIDGET: Các bệnh thường gặp -->
                <div id="disease-widget" style="margin-top:40px; padding:20px; background:white; border-radius:12px; border:1px solid #e2e8f0; box-shadow:0 2px 6px rgba(0,0,0,0.04);">

                    <p style="
                        font-weight:700;
                        font-size:0.95rem;
                        margin-bottom:15px;
                        display:flex;
                        align-items:center;
                        gap:8px;
                        color:#334155;
                    ">
                        <span class="material-icons-round" style="color:#3b82f6; font-size:18px;">health_and_safety</span>
                        Các bệnh thường gặp ở cá Koi
                    </p>

                    <div class="disease-grid">
                        <div class="disease-card">
                            <span class="material-icons-round disease-icon" style="color:#ef4444;">coronavirus</span>
                            <div class="disease-name">Nấm</div>
                            <div class="disease-note">Thường gặp khi nước lạnh &amp; dơ</div>
                        </div>

                        <div class="disease-card">
                            <span class="material-icons-round disease-icon" style="color:#f59e0b;">pest_control</span>
                            <div class="disease-name">Ký sinh trùng</div>
                            <div class="disease-note">Cá cọ mình, bơi bất thường</div>
                        </div>

                        <div class="disease-card">
                            <span class="material-icons-round disease-icon" style="color:#3b82f6;">water_damage</span>
                            <div class="disease-name">Xuất huyết</div>
                            <div class="disease-note">Đỏ vây, đỏ thân, stress nước</div>
                        </div>

                        <div class="disease-card">
                            <span class="material-icons-round disease-icon" style="color:#10b981;">healing</span>
                            <div class="disease-name">Thối vây</div>
                            <div class="disease-note">Vi khuẩn tấn công mô vây</div>
                        </div>
                    </div>
                </div>
        </div>
    </div>

</div>

<!-- Biến global cho JS (AJAX sẽ cập nhật) -->
<script>
    window.detectedDiseases = <?= json_encode($detectedDiseases) ?>;
    window.analysisResult = {};
</script>
<script src="/HeThongChamSocCaKoi/assets/js/ai-detect/health-check.js"></script>

<!-- Gemini Overlay -->
<div id="gemini-overlay" class="gemini-overlay">
    <div class="gemini-loading-box">
        <div class="glow-icon">✨</div>
        <p class="loading-title">Đang lập phác đồ điều trị...</p>

        <div class="typing-dots-3">
            <div></div><div></div><div></div>
        </div>
    </div>
</div>

<!-- Custom Modal Overlay -->
<div id="custom-modal-overlay" class="custom-modal-overlay"
     onclick="if(event.target.id === 'custom-modal-overlay') closeModal('custom-modal-overlay')">
    <div class="custom-modal-box">
        <div id="modal-icon-bg" class="modal-icon-wrapper error">
            <span id="modal-icon" class="material-icons-round">error</span>
        </div>
        <div id="modal-title" class="modal-title">Lỗi!</div>
        <div id="modal-message" class="modal-message">Nội dung thông báo tùy chỉnh.</div>
        <div id="modal-actions" class="modal-actions">
            <!-- Buttons được render bởi JS -->
        </div>
    </div>
</div>

<!-- Select Fish Modal -->
<div id="select-fish-modal" class="custom-modal-overlay"
     onclick="if(event.target.id === 'select-fish-modal') closeModal('select-fish-modal')">
    <div class="custom-modal-box" style="max-width: 500px; text-align: left; padding: 25px;">
        <h3 class="modal-title" style="text-align:center; border-bottom: 1px solid #e2e8f0; padding-bottom: 15px; margin-bottom: 20px;">
            <span class="material-icons-round" style="vertical-align: middle;">pets</span> Chọn Cá Koi để khám
        </h3>
        <p class="modal-message" style="margin-bottom: 15px; color:var(--text-main);">
            Chọn cá để lưu kết quả phân tích vào hồ sơ bệnh án của cá đó.
        </p>
        <div id="fish-list-container"
             style="max-height: 300px; overflow-y: auto; display: flex; flex-direction: column; gap: 10px;">
            <!-- Fish options loaded by JS -->
        </div>
        <div class="modal-actions" style="margin-top: 20px;">
            <button onclick="closeModal('select-fish-modal')" class="btn-secondary">Hủy bỏ</button>
        </div>
    </div>
</div>

<style>
    /* Style for Select Fish Modal options */
    .fish-option {
        display: flex;
        align-items: center;
        gap: 15px;
        padding: 10px 15px;
        border-radius: 10px;
        background: #f8fafc;
        border: 1px solid #e2e8f0;
        cursor: pointer;
        transition: all 0.2s;
    }
    .fish-option:hover {
        background: #e0f2fe;
        border-color: var(--primary);
    }
    .fish-option .check-icon {
        margin-left: auto;
    }
</style>

</body>
</html>
