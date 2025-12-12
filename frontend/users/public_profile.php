<?php
// frontend/users/public_profile.php
require_once '../../includes/header.php';

// Đảm bảo biến $userId được xác định (trường hợp header không khởi tạo hoặc user chưa đăng nhập)
$currentUserId = isset($userId) ? intval($userId) : 0;

// Xác định UserID cần xem (từ GET param hoặc lấy chính user đang login)
$viewUserId = isset($_GET['id']) ? intval($_GET['id']) : ($currentUserId > 0 ? $currentUserId : 0);

if ($viewUserId === 0) {
    echo "<div class='container-main mx-auto p-10 text-center'>Không tìm thấy người dùng. <a href='/HeThongChamSocCaKoi/index.php' class='text-blue-500'>Về trang chủ</a></div>";
    exit;
}

// Lấy thông tin User
$stmt = $conn->prepare("SELECT FullName, Username, AvatarURL, CoverURL, Bio, Title, Role, Email, CreatedAt FROM Users WHERE UserID = ?");
$stmt->bind_param("i", $viewUserId);
$stmt->execute();
$userProfile = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$userProfile) {
    echo "<div class='container-main mx-auto p-10 text-center'>Người dùng không tồn tại.</div>";
    exit;
}

// Avatar & Cover
$avatar = $userProfile['AvatarURL'] ? $userProfile['AvatarURL'] : "https://ui-avatars.com/api/?name=" . urlencode($userProfile['FullName']) . "&background=0ea5e9&color=fff&size=256";
$coverUrl = $userProfile['CoverURL'];
$hasCover = !empty($coverUrl);

// Stats logic
$stmt = $conn->prepare("SELECT COUNT(*) as cnt FROM KoiFish k JOIN Pond p ON k.PondID = p.PondID WHERE p.UserID = ?");
$stmt->bind_param("i", $viewUserId);
$stmt->execute();
$fishCount = $stmt->get_result()->fetch_assoc()['cnt'];
$stmt->close();

$stmt = $conn->prepare("SELECT COUNT(*) as cnt FROM Pond WHERE UserID = ?");
$stmt->bind_param("i", $viewUserId);
$stmt->execute();
$pondCount = $stmt->get_result()->fetch_assoc()['cnt'];
$stmt->close();

$stmt = $conn->prepare("SELECT COUNT(*) as cnt FROM CommunityFollow WHERE FollowingID = ?");
$stmt->bind_param("i", $viewUserId);
$stmt->execute();
$followCount = $stmt->get_result()->fetch_assoc()['cnt'];
$stmt->close();

$isFollowing = false;
if ($currentUserId > 0 && $currentUserId !== $viewUserId) {
    $stmt = $conn->prepare("SELECT 1 FROM CommunityFollow WHERE FollowerID = ? AND FollowingID = ?");
    $stmt->bind_param("ii", $currentUserId, $viewUserId);
    $stmt->execute();
    if ($stmt->get_result()->num_rows > 0) $isFollowing = true;
    $stmt->close();
}

// Featured Fish
$featuredFish = [];
$stmt = $conn->prepare("
    SELECT k.*, p.PondName 
    FROM KoiFish k 
    JOIN Pond p ON k.PondID = p.PondID 
    WHERE p.UserID = ? 
    ORDER BY k.FishID DESC LIMIT 4
");
$stmt->bind_param("i", $viewUserId);
$stmt->execute();
$resultKois = $stmt->get_result();
while($row = $resultKois->fetch_assoc()) {
    $featuredFish[] = $row;
}
$stmt->close();

?>

<link rel="stylesheet" href="/HeThongChamSocCaKoi/assets/css/users/profile.css">

<!-- VIEW: PUBLIC PROFILE -->
<div id="view-public">
    <!-- Cover Photo & Header -->
    <div class="profile-header">
        <div class="cover-photo" style="<?= $hasCover ? "background-image: url('".htmlspecialchars($coverUrl)."');" : "" ?>">
            <!-- CSS handles gradient fallback if no image, or styles overlay -->
        </div>
        
        <div class="container-main">
            <div class="profile-info-bar">
                <div class="profile-identity">
                    <img src="<?= htmlspecialchars($avatar) ?>" alt="Avatar" class="avatar-public">
                    <div class="profile-texts">
                        <h1 class="profile-name">
                            <?= htmlspecialchars($userProfile['FullName']) ?> 
                            <?php if($userProfile['Role'] == 'Admin' || $userProfile['Role'] == 'Shop'): ?>
                                <i class="fas fa-check-circle" style="color: #38bdf8; font-size: 0.7em; vertical-align: middle;" title="Đã xác minh"></i>
                            <?php endif; ?>
                        </h1>
                        <div class="profile-badge">
                            <i class="fas fa-crown" style="color: #fbbf24;"></i> <?= htmlspecialchars($userProfile['Title'] ?? 'Thành viên') ?>
                        </div>
                    </div>
                </div>
                
                <div class="profile-actions">
                    <?php if ($currentUserId === $viewUserId): ?>
                        <a href="/HeThongChamSocCaKoi/frontend/users/profile.php" class="btn btn-message" style="text-decoration: none;">
                            <i class="fas fa-user-cog"></i> Cài đặt
                        </a>
                    <?php else: ?>
                        <button class="btn btn-follow <?= $isFollowing ? 'following' : '' ?>">
                            <i class="fas <?= $isFollowing ? 'fa-check' : 'fa-user-plus' ?>"></i> <?= $isFollowing ? 'Đang theo dõi' : 'Theo dõi' ?>
                        </button>
                        <button class="btn btn-message">
                            <i class="fas fa-comment-dots"></i> Nhắn tin
                        </button>
                    <?php endif; ?>
                    <!-- Nút chia sẻ đã được kích hoạt hàm copyProfileLink -->
                    <button class="btn btn-message" title="Chia sẻ trang cá nhân này" onclick="copyProfileLink()">
                        <i class="fas fa-share-alt"></i>
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Main Content Container -->
    <div class="container-main">
        
        <!-- Stats -->
        <div class="stats-bar">
            <div class="stat-item">
                <span class="stat-value"><?= number_format($fishCount) ?></span>
                <span class="stat-label">Chú cá</span>
            </div>
            <div class="stat-item" style="border-left: 1px solid #e2e8f0; padding-left: 80px;">
                <span class="stat-value"><?= number_format($pondCount) ?></span>
                <span class="stat-label">Hồ Koi</span>
            </div>
            <div class="stat-item" style="border-left: 1px solid #e2e8f0; padding-left: 80px;">
                <span class="stat-value"><?= number_format($followCount) ?></span>
                <span class="stat-label">Người theo dõi</span>
            </div>
        </div>

        <!-- About -->
        <div class="about-box">
            <h3 class="section-title" style="margin-top:0;">Giới thiệu</h3>
            <p><?= nl2br(htmlspecialchars($userProfile['Bio'] ?? 'Thành viên này chưa viết giới thiệu.')) ?></p>
            
            <div style="margin-top: 25px; padding-top: 20px; border-top: 1px solid #e2e8f0; font-size: 14px; color: var(--color-text-muted);">
                <i class="fas fa-calendar-alt"></i> Tham gia: <?= date('d/m/Y', strtotime($userProfile['CreatedAt'])) ?>
            </div>
        </div>

        <!-- Collection Gallery -->
        <h3 class="section-title">Bộ sưu tập nổi bật</h3>
        
        <?php if (count($featuredFish) > 0): ?>
            <div class="gallery-grid">
                <?php foreach($featuredFish as $fish): ?>
                    <div class="fish-card" onclick="window.location.href='/HeThongChamSocCaKoi/frontend/customer/fish_details.php?id=<?= $fish['FishID'] ?>'">
                        <div class="fish-img-wrap">
                            <img src="<?= $fish['ImageURL'] ? $fish['ImageURL'] : 'https://placehold.co/400x300/e0f2fe/0ea5e9?text=Koi' ?>" class="fish-img" alt="<?= htmlspecialchars($fish['Name']) ?>">
                            <div class="fish-badge">
                                <i class="fas <?= $fish['Sex'] == 'Male' ? 'fa-mars' : ($fish['Sex'] == 'Female' ? 'fa-venus' : 'fa-question') ?>"></i> 
                                <?= $fish['Sex'] == 'Male' ? 'Đực' : ($fish['Sex'] == 'Female' ? 'Cái' : '?') ?>
                            </div>
                        </div>
                        <div class="fish-info">
                            <span class="fish-variety"><?= htmlspecialchars($fish['Variety']) ?></span>
                            <h4 class="fish-name"><?= htmlspecialchars($fish['Name']) ?></h4>
                            <div class="fish-meta">
                                <span><i class="fas fa-ruler-horizontal"></i> <?= $fish['Length'] ?? '?' ?> cm</span>
                                <span><i class="fas fa-weight-hanging"></i> <?= $fish['Weight'] ?? '?' ?> kg</span>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <div style="text-align:center; padding: 40px; color: var(--color-text-muted);">
                <i class="fas fa-fish" style="font-size: 40px; margin-bottom: 10px; opacity: 0.5;"></i>
                <p>Chưa có chú cá nào được chia sẻ.</p>
            </div>
        <?php endif; ?>
        
    </div>
</div>

<script>
function copyProfileLink() {
    const url = window.location.href;
    
    // API Clipboard hiện đại
    if (navigator.clipboard && window.isSecureContext) {
        navigator.clipboard.writeText(url).then(function() {
            alert('Đã sao chép liên kết trang cá nhân vào bộ nhớ tạm!\nBạn có thể gửi link này cho bạn bè.');
        }, function(err) {
            console.error('Không thể sao chép: ', err);
            alert('Lỗi khi sao chép liên kết. Vui lòng copy thủ công từ thanh địa chỉ.');
        });
    } else {
        // Fallback cho trình duyệt cũ hoặc non-secure context (http)
        let textArea = document.createElement("textarea");
        textArea.value = url;
        textArea.style.position = "fixed";
        textArea.style.left = "-9999px";
        document.body.appendChild(textArea);
        textArea.focus();
        textArea.select();
        try {
            document.execCommand('copy');
            alert('Đã sao chép liên kết trang cá nhân vào bộ nhớ tạm!\nBạn có thể gửi link này cho bạn bè.');
        } catch (err) {
            console.error('Fallback: Oops, unable to copy', err);
            alert('Lỗi khi sao chép liên kết. Vui lòng copy thủ công từ thanh địa chỉ.');
        }
        document.body.removeChild(textArea);
    }
}
</script>

<?php require_once '../../includes/footer.php'; ?>