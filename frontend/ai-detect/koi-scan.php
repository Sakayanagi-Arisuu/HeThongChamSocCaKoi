<?php
$response = null;
$json = null;
$error = null;

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    if (!isset($_FILES['image']) || $_FILES['image']['error'] !== UPLOAD_ERR_OK) {
        $error = "Vui lòng chọn một ảnh hợp lệ.";
    } else {
        $cfile = new CURLFile(
            $_FILES['image']['tmp_name'],
            $_FILES['image']['type'],
            $_FILES['image']['name']
        );

        // URL tới detect.php (giữ như bạn đang xài)
        $ch = curl_init("http://localhost/HeThongChamSocCaKoi/backend/api/ai/detect.php");
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, ['image' => $cfile]);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 30);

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
    <title>Nhận diện bệnh cá Koi</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <!-- Font -->
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    
    <!-- Material Icons -->
    <link href="https://fonts.googleapis.com/icon?family=Material+Icons" rel="stylesheet">

    <!-- CSS -->
    <link rel="stylesheet" href="/HeThongChamSocCaKoi/assets/css/ai-detect/koi-scan.css?v=<?php echo time(); ?>">
</head>
<body>
<div class="page-wrapper">
    <div class="card fade-in">
        
        <!-- LEFT -->
        <div>
            <div class="card-left-header">
                <span class="pill">
                    <span class="pill-dot"></span>
                    KOI CARE · AI SCAN
                </span>
            </div>

            <h1>Gợi ý dấu hiệu nghi ngờ bệnh trên cá Koi</h1>
            <p class="subtitle">
                Tải ảnh cá Koi của bạn lên, hệ thống sẽ phân tích và đánh dấu vùng nghi ngờ bệnh trực tiếp trên ảnh.
            </p>

            <?php if ($error): ?>
                <div class="alert alert-error fade-in">
                    <span class="alert-icon">⚠️</span>
                    <span><?= htmlspecialchars($error) ?></span>
                </div>
            <?php endif; ?>

            <form id="scan-form" action="" method="POST" enctype="multipart/form-data">
                <label for="image-input" class="upload-area" id="upload-area">
                    <div class="upload-icon">📷</div>
                    <div class="upload-title">Chọn ảnh cá Koi để phân tích</div>
                    <div class="upload-subtitle">Hỗ trợ JPG, PNG • Nên dùng ảnh rõ, đủ sáng</div>
                    <div class="filename" id="file-name">Chưa có ảnh nào được chọn</div>
                </label>

                <input type="file" name="image" id="image-input" accept="image/*" required>

                <div class="preview-wrapper" id="preview-wrapper" style="display:none;">
                    <div class="preview-label">Ảnh gốc bạn đã chọn:</div>
                    <div class="preview-image-container">
                        <img id="preview-image" src="" alt="Ảnh cá Koi gốc">
                    </div>
                </div>

                <div class="actions-row">
                    <button type="submit" class="btn-primary" id="submit-btn">
                        <span class="btn-primary-spinner" id="btn-spinner" style="display:none;"></span>
                        <span id="btn-text">Nhận diện bệnh</span>
                    </button>
                    <span class="hint-text">Thời gian phân tích có thể mất vài giây tùy kích thước ảnh.</span>
                </div>
            </form>

            <div style="margin-top:16px;">
                <span class="badge-soft">
                    <span class="badge-dot"></span>
                    Mô hình YOLO · Phiên bản demo
                </span>
            </div>
        </div>

        <!-- RIGHT -->
        <div class="result-wrapper">
            <div class="result-inner">

                <div class="result-header">
                    <div class="result-title">Kết quả phân tích</div>
                    <div class="status-pill">
                        <?php if (!$json && !$error): ?>
                            Chưa có lần nào quét
                        <?php elseif ($error): ?>
                            Lỗi khi phân tích
                        <?php elseif ($json && !empty($json['detections'])): ?>
                            Phát hiện <?= count($json['detections']); ?> vùng nghi ngờ
                        <?php else: ?>
                            Không phát hiện bất thường
                        <?php endif; ?>
                    </div>
                </div>

                <div class="result-content">
                    <?php if (!$json && !$error): ?>

                        <div class="empty-state">
                            <div class="empty-state-icon">🐠</div>
                            Tải một bức ảnh cá Koi lên để bắt đầu. Kết quả sẽ hiển thị tại đây cùng với hình ảnh đã được đánh dấu vùng nghi ngờ.
                        </div>

                    <?php elseif ($json && empty($json['detections'])): ?>

                        <div class="result-ok fade-in">
                            <div class="result-ok-icon">✔</div>
                            Không phát hiện bệnh nào rõ ràng — cá có vẻ khỏe mạnh! 🎉
                        </div>

                    <?php elseif ($json && !empty($json['detections'])): ?>

                        <div class="result-danger fade-in">
                            <div class="result-danger-icon">!</div>
                            Đã phát hiện một số vùng cá có dấu hiệu bất thường, bạn nên kiểm tra kỹ hơn.
                        </div>

                        <ul class="detection-list fade-in">
                            <?php foreach ($json['detections'] as $det): ?>
                                <li class="detection-item">
                                    <div>
                                        <div class="detection-name">
                                            <?= htmlspecialchars($det['class_name']) ?>
                                        </div>
                                        <div class="detection-meta">
                                            Độ tin cậy:
                                            <?= round($det['confidence'] * 100, 1) ?>%
                                        </div>

                                        <?php 
                                            $desc = htmlspecialchars($det['description']);
                                            $parts = explode("→ Khuyên:", $desc);
                                        ?>

                                        <div class="detection-description">
                                            <?= $parts[0] ?>
                                        </div>

                                        <!-- Nút mở rộng -->
                                        <div class="detail-toggle">Xem chi tiết</div>

                                        <!-- Accordion nội dung -->
                                        <div class="detail-content">
                                            <?php if (!empty($parts[1])): ?>
                                                <div><strong>Khuyên:</strong> <?= trim($parts[1]) ?></div>
                                                <br>
                                            <?php endif; ?>

                                            <div><strong>Lưu ý:</strong> Kết quả AI chỉ mang tính gợi ý và có thể không chính xác tuyệt đối.</div>
                                            <div>Bạn nên kiểm tra cá kỹ hơn hoặc tham khảo người có kinh nghiệm khi cần.</div>
                                        </div>
                                    </div>
                                </li>
                            <?php endforeach; ?>
                        </ul>

                    <?php endif; ?>
                </div>


                <?php if ($json && !empty($json['annotated_image'])): ?>
                    <div class="result-image-wrapper fade-in">
                        <img src="data:image/jpg;base64,<?= $json['annotated_image'] ?>" alt="Ảnh sau khi nhận diện">
                    </div>
                <?php endif; ?>

            </div>
        </div>
    </div>
</div>

<script src="/HeThongChamSocCaKoi/assets/js/ai-detect/koi-scan.js?v=<?php echo time(); ?>"></script>
</body>
</html>
