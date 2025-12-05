<?php
session_start();
require_once '../../includes/db.php';

$response = null;
$json = null;
$error = null;

if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_FILES['image'])) {
    if ($_FILES['image']['error'] !== UPLOAD_ERR_OK) {
        $error = "Vui lòng chọn một ảnh hợp lệ.";
    } else {
        $cfile = new CURLFile(
            $_FILES['image']['tmp_name'],
            $_FILES['image']['type'],
            $_FILES['image']['name']
        );

        $ch = curl_init("http://localhost/HeThongChamSocCaKoi/backend/api/ai/detect.php");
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

// Không cần expose API key ra frontend nữa
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>KOI HEALTH CHECK - AI SCAN</title>
    
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Nunito:wght@400;600;700;800&display=swap" rel="stylesheet">
    
    <!-- Material Icons -->
    <link href="https://fonts.googleapis.com/icon?family=Material+Icons+Round" rel="stylesheet">

    <link rel="stylesheet" href="/HeThongChamSocCaKoi/assets/css/ai-detect/health-check.css">
</head>
<body>

<div class="container">
    <!-- TRÁI: UPLOAD -->
    <div class="panel-left">
        <div class="brand">
            <span class="material-icons-round" style="color:var(--primary)">water_drop</span>
            KOI CARE AI
        </div>

        <h1>Kiểm tra sức khỏe cá</h1>
        <p class="subtitle">Tải ảnh cá Koi lên để phân tích bệnh và nhận tư vấn từ AI</p>

        <form id="scanForm" method="POST" enctype="multipart/form-data" style="display: flex; flex-direction: column; height: 100%;">
            <label for="image-input" class="upload-area" id="drop-zone">
                <span class="material-icons-round upload-icon">add_a_photo</span>
                <div class="upload-text">Chọn hoặc kéo thả ảnh</div>
                <div class="upload-sub">Hỗ trợ JPG, PNG • Tối đa 10MB</div>
            </label>
            <input type="file" name="image" id="image-input" accept="image/*" required>

            <div class="preview-container" id="preview-box">
                <div class="change-img-btn" onclick="document.getElementById('image-input').click()">
                    <span class="material-icons-round" style="font-size: 16px;">refresh</span>
                    Đổi ảnh
                </div>
                <img id="preview-img" src="" alt="Preview">
            </div>

            <?php if ($error): ?>
            <div class="alert-box error">
                <span class="material-icons-round">error</span>
                <?= htmlspecialchars($error) ?>
            </div>
            <?php endif; ?>

            <button type="submit" class="btn-analyze" id="submit-btn">
                <div class="spinner" id="loading-spinner" style="display:none;"></div>
                <span id="btn-text">Phân tích ngay</span>
                <span class="material-icons-round" id="btn-icon">analytics</span>
            </button>
        </form>
    </div>

    <!-- PHẢI: KẾT QUẢ -->
    <div class="panel-right">
        <div class="result-header">
            <h3>Kết quả phân tích</h3>
            <span id="status-badge" class="status-badge <?= $json ? (!empty($json['detections']) ? 'status-danger' : 'status-safe') : 'status-empty' ?>">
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
                <p>Tải ảnh cá Koi lên để bắt đầu phân tích sức khỏe</p>
            </div>
            <?php endif; ?>

            <?php if ($json): ?>
            <div id="result-section">
                <?php if (empty($json['detections'])): ?>
                    <div class="success-box">
                        <span class="material-icons-round">check_circle</span>
                        <div>
                            <strong>Không phát hiện bệnh rõ ràng</strong>
                            <p>Cá có vẻ khỏe mạnh! Tiếp tục theo dõi và chăm sóc đều đặn.</p>
                        </div>
                    </div>
                <?php else: ?>
                    <p class="warning-text">
                        <span class="material-icons-round">warning</span>
                        Phát hiện <strong><?= count($json['detections']) ?></strong> dấu hiệu nghi ngờ:
                    </p>

                    <?php 
                    $detectedDiseases = [];
                    foreach ($json['detections'] as $det): 
                        $detectedDiseases[] = $det['class_name'];
                        
                        // Parse description để tách phần chính và khuyên
                        $description = $det['description'] ?? 'Không có mô tả';
                        $parts = explode("→ Khuyên:", $description);
                    ?>
                    <div class="detection-card">
                        <div class="det-title">
                            <?= htmlspecialchars($det['class_name']) ?>
                            <span class="det-conf"><?= round($det['confidence'] * 100, 1) ?>%</span>
                        </div>
                        <div class="det-desc"><?= htmlspecialchars($parts[0]) ?></div>
                        
                        <!-- Nút mở rộng -->
                        <div class="detail-toggle" onclick="toggleDetail(this)">
                            <span class="material-icons-round" style="font-size: 18px; vertical-align: middle;">expand_more</span>
                            Xem chi tiết
                        </div>
                        
                        <!-- Accordion nội dung -->
                        <div class="detail-content">
                            <?php if (!empty($parts[1])): ?>
                                <div style="margin-bottom: 12px;">
                                    <strong style="color: #059669;">💡 Khuyên nghị:</strong><br>
                                    <?= htmlspecialchars(trim($parts[1])) ?>
                                </div>
                            <?php endif; ?>
                            
                            <div style="padding: 12px; background: #fef3c7; border-left: 3px solid #f59e0b; border-radius: 6px;">
                                <strong style="color: #92400e;">⚠️ Lưu ý quan trọng:</strong><br>
                                <div style="margin-top: 6px; font-size: 0.9rem; color: #78350f;">
                                    • Kết quả AI chỉ mang tính gợi ý và có thể không chính xác tuyệt đối.<br>
                                    • Bạn nên kiểm tra cá kỹ hơn hoặc tham khảo người có kinh nghiệm khi cần.<br>
                                    • Nếu tình trạng nghiêm trọng, vui lòng liên hệ bác sĩ thú y chuyên về cá Koi.
                                </div>
                            </div>
                        </div>
                    </div>
                    <?php endforeach; ?>

                    <!-- ẢNH ĐÁNH DẤU -->
                    <?php if (!empty($json['annotated_image'])): ?>
                    <div class="result-img-section">
                        <p class="img-label">Vùng bệnh được đánh dấu:</p>
                        <div class="result-img-box">
                            <img src="data:image/jpg;base64,<?= $json['annotated_image'] ?>" alt="Detected Disease">
                        </div>
                    </div>
                    <?php endif; ?>

                    <!-- PHẦN TÍCH HỢP GEMINI API -->
                    <div class="gemini-section">
                        <button id="btn-get-advice" class="btn-gemini" onclick="getGeminiAdvice()">
                            <span class="material-icons-round">auto_awesome</span>
                            Lập phác đồ điều trị với Gemini AI
                        </button>
                        
                        <div id="gemini-advice-box" class="gemini-result-box"></div>

                        <!-- Chatbot -->
                        <div class="chat-container">
                            <div class="chat-header">
                                <span class="material-icons-round">smart_toy</span>
                                Trợ lý ảo Koi Doctor (AI)
                            </div>
                            <div class="chat-messages" id="chat-messages">
                                <div class="msg msg-ai">Chào bạn! Tôi là trợ lý AI. Dựa trên kết quả phân tích, bạn cần hỗ trợ gì thêm không?</div>
                            </div>
                            <div class="chat-input-area">
                                <input type="text" id="chat-input" class="chat-input" placeholder="Hỏi thêm (vd: Bệnh này lây không?)..." onkeypress="handleEnter(event)">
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
    // Diseases detected by YOLO model
    const detectedDiseases = <?= json_encode($detectedDiseases ?? []) ?>;
</script>
<script src="/HeThongChamSocCaKoi/assets/js/ai-detect/health-check.js"></script>

</body>
</html>
