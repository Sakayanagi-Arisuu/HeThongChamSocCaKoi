<?php
session_start();
$active_menu = 'ai-detect';
require_once '../../includes/db.php';


// ⭐ Lưu trang trước khi vào AI (chỉ khi GET)
if ($_SERVER["REQUEST_METHOD"] === "GET") {
    $_SESSION['prev_ai_page'] = $_SERVER['HTTP_REFERER'] 
        ?? '/HeThongChamSocCaKoi/frontend/dashboards/dashboard.php';
}


$response = null;
$json = null;
$error = null;
$uploadedImageBase64 = null;


if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_FILES['image'])) {
    if ($_FILES['image']['error'] !== UPLOAD_ERR_OK) {
        $error = "Vui lòng chọn một ảnh hợp lệ.";
    } else {

        // Lưu ảnh gốc để hiển thị nếu cá khỏe
        $uploadedImageBase64 = base64_encode(file_get_contents($_FILES['image']['tmp_name']));

        $cfile = new CURLFile(
            $_FILES['image']['tmp_name'],
            $_FILES['image']['type'],
            $_FILES['image']['name']
        );

        $ch = curl_init("http://localhost:8080/HeThongChamSocCaKoi/backend/api/ai/detect.php");
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, ['image' => $cfile]);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 60);

        $response = curl_exec($ch);

        if ($response === false) {
            $error = "Không kết nối được tới AI server: " . curl_error($ch);
        } else {
            $json = json_decode($response, true);
            if ($json === null) {
                $error = "Phản hồi từ AI không hợp lệ.";
            }
        }

        curl_close($ch);
    }
}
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

<!-- ⭐ NÚT QUAY LẠI — dùng SESSION để không bị lỗi POST -->
<a href="<?= $_SESSION['prev_ai_page'] ?? '/HeThongChamSocCaKoi/frontend/dashboards/dashboard.php' ?>" 
   class="back-button" title="Quay lại">
    <span class="material-icons-round">arrow_back</span>
</a>


<div class="container">

    <!-- LEFT SIDE -->
    <div class="panel-left">

        <div class="brand">
            <span class="material-icons-round" style="color:var(--primary)">water_drop</span>
            KOI CARE AI
        </div>

        <h1>Kiểm tra sức khỏe cá</h1>
        <p class="subtitle">Tải ảnh cá Koi, hệ thống sẽ phân tích vùng nghi ngờ bệnh và đưa ra tư vấn</p>

        <form id="scanForm" method="POST" enctype="multipart/form-data" style="display:flex;flex-direction:column;height:100%;">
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


            <input type="file" name="image" id="image-input" accept="image/*" required>

            <div class="preview-container" id="preview-box">
                <div class="change-img-btn" onclick="document.getElementById('image-input').click()">
                    <span class="material-icons-round" style="font-size:16px;">refresh</span> Đổi ảnh
                </div>
                <img id="preview-img" src="" alt="Preview">
            </div>

            <?php if ($error): ?>
            <div class="alert-box error">
                <span class="material-icons-round">error</span>
                <?= htmlspecialchars($error) ?>
            </div>
            <?php endif; ?>

            <div class="tips-widget" id="tips-box">
                <div class="tips-title">
                    <span class="material-icons-round" style="color:#f59e0b">lightbulb</span> 
                    Mẹo chụp ảnh chuẩn AI
                </div>
                <div class="tip-item"><span class="material-icons-round tip-icon">check_circle</span> Chụp rõ toàn thân cá (vùng nghi ngờ)</div>
                <div class="tip-item"><span class="material-icons-round tip-icon">check_circle</span> Tránh ánh sáng phản chiếu mặt nước</div>
                <div class="tip-item"><span class="material-icons-round tip-icon">check_circle</span> Đảm bảo cá nằm trọn trong khung hình</div>
            </div>


            <button type="submit" class="btn-analyze" id="submit-btn">
                <div class="spinner" id="loading-spinner" style="display:none;"></div>
                <span id="btn-text">Phân tích ngay</span>
                <span class="material-icons-round" id="btn-icon">analytics</span>
            </button>
        </form>

    </div>

    <!-- RIGHT SIDE RESULT -->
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

        <?php if (!$json && !$error): ?>
            <div id="empty-state" class="empty-state">
                <div class="material-icons-round empty-icon">image_search</div>
                <p>Hãy tải ảnh lên để bắt đầu phân tích sức khỏe cá</p>
            </div>

            <!-- ⭐ DISEASE WIDGET (NEW) -->
            <div style="margin-top:40px; padding:20px; background:white; border-radius:12px; border:1px solid #e2e8f0; box-shadow:0 2px 6px rgba(0,0,0,0.04);">
                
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
                        <div class="disease-note">Thường gặp khi nước lạnh & dơ</div>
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
        <?php endif; ?>


            <?php if ($json): ?>
            <div id="result-section">

                <!-- ⭐ CASE: FISH HEALTHY -->
                <?php if (empty($json['detections'])): ?>

                    <div class="success-box">
                        <span class="material-icons-round">check_circle</span>
                        <div>
                            <strong>Không phát hiện dấu hiệu bệnh</strong>
                            <p>Cá có vẻ khỏe mạnh! Hãy tiếp tục quan sát và duy trì chất lượng nước tốt.</p>
                        </div>
                    </div>

                    <!-- ⭐ THÊM CARD CHI TIẾT -->
                    <div class="detection-card" style="margin-top:16px;">
                        <div class="det-title">Đánh giá tổng quan</div>

                        <div class="det-desc">
                            AI không nhận thấy tổn thương hay bất thường trên thân, mắt, vây hoặc da cá trong ảnh.
                        </div>

                        <div class="detail-toggle" onclick="toggleDetail(this)">
                            <span class="material-icons-round">expand_more</span> Xem chi tiết
                        </div>

                        <div class="detail-content">
                            <div style="margin-bottom:12px;">
                                <strong style="color:#059669;">💡 Nên theo dõi thêm:</strong>
                                <ul style="margin-top:6px;margin-left:18px;font-size:0.92rem;">
                                    <li>Quan sát hành vi bơi: linh hoạt hay lờ đờ.</li>
                                    <li>Kiểm tra cá ăn uống bình thường không.</li>
                                    <li>Để ý da/vảy xem có xuất hiện đốm trắng hoặc đỏ.</li>
                                    <li>Duy trì pH, NO2, NH3 ổn định.</li>
                                </ul>
                            </div>

                            <div style="padding:12px;background:#fef3c7;border-left:3px solid #f59e0b;border-radius:6px;">
                                <strong style="color:#92400e;">⚠️ Lưu ý:</strong>
                                <div style="margin-top:6px;color:#78350f;">
                                    • Đây là phân tích hình ảnh, không thay thế quan sát thực tế.<br>
                                    • Nếu cá bỏ ăn, thở gấp hoặc cọ mình, hãy kiểm tra nước ngay.<br>
                                    • Nếu vẫn nghi ngờ, hãy liên hệ chuyên gia Koi.
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- ẢNH GỐC -->
                    <?php if ($uploadedImageBase64): ?>
                    <div class="result-img-section">
                        <p class="img-label">Ảnh đã tải lên:</p>
                        <div class="result-img-box">
                            <img src="data:image/jpg;base64,<?= $uploadedImageBase64 ?>" alt="Uploaded Image">
                        </div>
                    </div>
                    <?php endif; ?>


                <!-- ⭐ CASE: FISH HAS DISEASE -->
                <?php else: ?>

                    <p class="warning-text">
                        <span class="material-icons-round">warning</span>
                        Phát hiện <strong><?= count($json['detections']) ?></strong> dấu hiệu nghi ngờ:
                    </p>

                    <?php 
                    $detectedDiseases = [];
                    function getSeverity($conf) {
                    if ($conf >= 0.9) return [
                        "level" => "critical",
                        "color" => "#dc2626", // đỏ đậm
                        "icon"  => "dangerous",
                        "border" => "#b91c1c",
                    ];
                    if ($conf >= 0.7) return [
                        "level" => "high",
                        "color" => "#ef4444", // đỏ
                        "icon"  => "warning",
                        "border" => "#f43f5e",
                    ];
                    if ($conf >= 0.5) return [
                        "level" => "medium",
                        "color" => "#f97316", // cam
                        "icon"  => "report_problem",
                        "border" => "#fb923c",
                    ];
                    return [
                        "level" => "low",
                        "color" => "#ca8a04", // vàng đậm
                        "icon"  => "info",
                        "border" => "#eab308",
                    ];
                }
                    foreach ($json['detections'] as $det):

                        $sev = getSeverity($det['confidence']);
                        $color = $sev['color'];
                        $icon  = $sev['icon'];
                        $borderColor = $sev['border'];
                        $level = $sev['level'];

                        $detectedDiseases[] = $det['class_name'];
                        $description = $det['description'] ?? '';
                        $parts = explode("→ Khuyên:", $description);
                    ?>
                        <div class="detection-card <?= $level ?>" style="border-left: 6px solid <?= $borderColor ?>;">
                            <div class="det-title" style="color: <?= $color ?>;">
                                <span style="display:flex; align-items:center; gap:6px;">
                                    <span class="material-icons-round" style="font-size:20px; color:<?= $color ?>;">
                                        <?= $icon ?>
                                    </span>
                                    <?= htmlspecialchars($det['class_name']) ?>
                                </span>

                                <span class="det-conf">Độ tin cậy: <?= round($det['confidence'] * 100, 1) ?>%</span>
                            </div>
                            <!-- ⭐ Danger Meter -->
                            <div class="danger-meter">
                                <div class="danger-fill" 
                                    style="width: <?= round($det['confidence'] * 100) ?>%; 
                                        background: <?= $color ?>;">
                                </div>
                            </div>

                            <div class="det-desc"><?= htmlspecialchars($parts[0]) ?></div>

                            <div class="detail-toggle" onclick="toggleDetail(this)">
                                <span class="material-icons-round">expand_more</span> Xem chi tiết
                            </div>

                            <div class="detail-content">
                                <?php if (!empty($parts[1])): ?>
                                <div style="margin-bottom:12px;">
                                    <strong style="color:#059669;">💡 Khuyên nghị:</strong><br>
                                    <?= htmlspecialchars(trim($parts[1])) ?>
                                </div>
                                <?php endif; ?>

                                <div style="padding:12px;background:#fef3c7;border-left:3px solid #f59e0b;border-radius:6px;">
                                    <strong style="color:#92400e;">⚠️ Lưu ý quan trọng:</strong><br>
                                    <div style="margin-top:6px;">
                                        • Kết quả AI chỉ mang tính gợi ý và có thể không chính xác tuyệt đối.<br>
                                        • Bạn nên kiểm tra cá kỹ hơn hoặc tham khảo người có kinh nghiệm khi cần.<br>  
                                        • Nếu tình trạng nghiêm trọng, vui lòng liên hệ chuyên gia về cá Koi.
                                    </div>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>

                    <!-- ẢNH ĐÁNH DẤU -->
                    <div class="result-img-section">
                        <p class="img-label">Vùng bệnh được AI đánh dấu:</p>
                        <div class="result-img-box">
                            <img src="data:image/jpg;base64,<?= $json['annotated_image'] ?>" alt="Detected">
                        </div>
                    </div>

                    <!-- TÍCH HỢP GEMINI -->
                    <div class="gemini-section">
                        <button id="btn-get-advice" class="btn-gemini" onclick="getGeminiAdvice()">
                            <span class="material-icons-round">auto_awesome</span>
                            Lập phác đồ điều trị bằng AI
                        </button>
                        
                        <div id="gemini-advice-box" class="gemini-result-box"></div>

                        <div class="chat-container">
                            <div class="chat-header">
                                <span class="material-icons-round">smart_toy</span> Trợ lý AI
                            </div>
                            <div class="chat-messages" id="chat-messages">
                                <div class="msg msg-ai">Chào bạn! Tôi là trợ lý AI. Dựa trên kết quả phân tích, bạn cần hỗ trợ gì thêm không?</div>
                            </div>
                            <div class="chat-input-area">
                                <input id="chat-input" class="chat-input" placeholder="Hỏi thêm về bệnh...">
                                <button class="btn-send" onclick="sendChatMessage()">
                                    <span class="material-icons-round">send</span>
                                </button>
                            </div>
                        </div>
                    </div>

                <?php endif; ?>

            </div>
            <?php endif; ?>

        </div>
    </div>

</div>

<script>
const detectedDiseases = <?= json_encode($detectedDiseases ?? []) ?>;
</script>
<script src="/HeThongChamSocCaKoi/assets/js/ai-detect/health-check.js"></script>

<div id="gemini-overlay" class="gemini-overlay">
    <div class="gemini-loading-box">
        <div class="glow-icon">✨</div>
        <p class="loading-title">Đang lập phác đồ điều trị...</p>

        <div class="typing-dots-3">
            <div></div><div></div><div></div>
        </div>
    </div>
</div>

</body>
</html>