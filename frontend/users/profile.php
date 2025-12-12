<?php
// frontend/users/profile.php
require_once '../../includes/header.php';

// Kiểm tra đăng nhập
if ($userId <= 0) {
    header("Location: /HeThongChamSocCaKoi/frontend/auth/login.php");
    exit;
}

// Lấy thông tin chi tiết User
$stmt = $conn->prepare("SELECT * FROM Users WHERE UserID = ?");
$stmt->bind_param("i", $userId);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();
$stmt->close();

// Tạo URL Avatar mặc định nếu không có
$avatar = $user['AvatarURL'] ? $user['AvatarURL'] : "https://ui-avatars.com/api/?name=" . urlencode($user['FullName']) . "&background=0ea5e9&color=fff&size=256";
$coverUrl = $user['CoverURL'];
$hasCover = !empty($coverUrl);
?>

<link rel="stylesheet" href="/HeThongChamSocCaKoi/assets/css/users/profile.css">

<!-- Fake Header (Giống Preview) -->
<!-- <div style="background: #fff; padding: 15px 40px; border-bottom: 1px solid #e2e8f0; display:flex; justify-content:space-between; align-items:center;">
    <div style="font-weight:900; color:var(--color-primary); font-size: 20px;">KOI CARE</div>
    <div style="font-size:14px; color:var(--color-text-muted);">Trang chủ / Cài đặt hồ sơ</div>
</div> -->

<div class="container-main" style="padding-top: 40px;">
    <div class="profile-layout">
        
        <!-- LEFT: SIDEBAR INFO -->
        <div class="sidebar-card card">
            <div class="avatar-section">
                <div class="avatar-wrapper" onclick="document.getElementById('avatarInput').click()">
                    <img src="<?= htmlspecialchars($avatar) ?>" id="previewAvatar" class="avatar-img">
                    <div class="avatar-edit-icon"><i class="fas fa-camera"></i></div>
                </div>
                
                <h2 class="sidebar-name"><?= htmlspecialchars($user['FullName']) ?></h2>
                <span class="sidebar-role"><?= htmlspecialchars($user['Role']) ?></span>
            </div>

            <hr style="border: 0; border-top: 1px solid #e2e8f0; margin: 25px 0;">

            <ul class="menu-list">
                <li class="menu-item"><a href="#" class="menu-link active"><i class="fas fa-user-cog"></i> Cài đặt chung</a></li>
                <li class="menu-item"><a href="#" onclick="openPasswordModal()" class="menu-link"><i class="fas fa-lock"></i> Đổi mật khẩu</a></li>
                <li class="menu-item">
                    <a href="/HeThongChamSocCaKoi/frontend/users/public_profile.php?id=<?= $userId ?>" class="menu-link" style="color: var(--color-primary);">
                        <i class="fas fa-external-link-alt"></i> Xem trang công khai
                    </a>
                </li>
                <li class="menu-item"><a href="/HeThongChamSocCaKoi/backend/api/auth/logout.php" class="menu-link" style="color: #ef4444;"><i class="fas fa-sign-out-alt"></i> Đăng xuất</a></li>
            </ul>
        </div>

        <!-- RIGHT: MAIN FORM -->
        <div class="content-card card">
            <div class="content-header">
                <h3 class="content-title">Chỉnh sửa hồ sơ</h3>
            </div>

            <form id="profileForm" enctype="multipart/form-data">
                <!-- Hidden File Inputs -->
                <input type="file" name="avatar" id="avatarInput" accept="image/*" style="display: none;">
                <input type="file" name="cover" id="coverInput" accept="image/*" style="display: none;">

                <!-- SECTION 1: PUBLIC PROFILE SETTINGS -->
                <div class="form-section-title"><i class="far fa-eye"></i> Hiển thị công khai</div>
                <div style="margin-bottom: 10px; font-size: 13px; color: var(--color-text-muted);">Thông tin này sẽ xuất hiện trên trang cá nhân của bạn để cộng đồng nhìn thấy.</div>

                <div class="form-group full-width" style="margin-bottom: 25px;">
                    <label class="form-label">Ảnh bìa (Cover Photo)</label>
                    <div class="cover-upload-container" onclick="document.getElementById('coverInput').click()">
                        <!-- Ảnh bìa Preview (Img tag) -->
                        <img src="<?= $hasCover ? htmlspecialchars($coverUrl) : '' ?>" 
                             id="previewCover" 
                             class="cover-preview" 
                             style="display: <?= $hasCover ? 'block' : 'none' ?>;">
                        
                        <!-- Placeholder (Div gradient) -->
                        <div class="cover-preview" 
                             id="coverPlaceholder" 
                             style="background: linear-gradient(135deg, var(--color-primary-dark), var(--color-primary), #6366f1); display: <?= $hasCover ? 'none' : 'block' ?>;">
                        </div>
                        
                        <div class="cover-upload-btn">
                            <i class="fas fa-cloud-upload-alt" style="font-size: 32px; margin-bottom: 10px;"></i>
                            <span style="font-weight: 600;">Nhấn để thay đổi ảnh bìa</span>
                        </div>
                    </div>
                </div>

                <div class="form-grid">
                    <div class="form-group">
                        <label class="form-label">Tên hiển thị</label>
                        <input type="text" class="form-control" name="display_name" value="<?= htmlspecialchars($user['FullName']) ?>" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Danh hiệu / Tagline</label>
                        <input type="text" class="form-control" name="title" placeholder="VD: Koi Master, Người mới..." value="<?= htmlspecialchars($user['Title'] ?? '') ?>">
                    </div>
                    <div class="form-group full-width">
                        <label class="form-label">Giới thiệu bản thân (Bio)</label>
                        <textarea class="form-control" name="bio" placeholder="Chia sẻ một chút về kinh nghiệm nuôi cá của bạn..."><?= htmlspecialchars($user['Bio'] ?? '') ?></textarea>
                    </div>
                </div>

                <!-- SECTION 2: PRIVATE INFO -->
                <div class="form-section-title" style="margin-top: 40px;"><i class="far fa-id-card"></i> Thông tin cá nhân (Bảo mật)</div>
                
                <div class="form-grid">
                    <div class="form-group">
                        <label class="form-label">Email <i class="fas fa-lock" style="font-size:10px; color:#94a3b8;"></i></label>
                        <input type="email" class="form-control" value="<?= htmlspecialchars($user['Email']) ?>" readonly style="background: #f1f5f9; cursor: not-allowed;">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Số điện thoại</label>
                        <input type="tel" class="form-control" name="phone" value="<?= htmlspecialchars($user['Phone'] ?? '') ?>">
                    </div>
                    <div class="form-group full-width">
                        <label class="form-label">Địa chỉ</label>
                        <input type="text" class="form-control" name="address" value="<?= htmlspecialchars($user['Address'] ?? '') ?>">
                    </div>
                </div>

                <!-- ACTIONS -->
                <div class="btn-action-group">
                    <button type="button" class="btn btn-secondary" onclick="location.reload()">Hủy bỏ</button>
                    <button type="submit" id="saveProfileBtn" class="btn btn-primary">
                        <span id="btnSpinner" class="hidden"><i class="fas fa-spinner fa-spin"></i></span>
                        <i class="fas fa-save"></i> Lưu thay đổi
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- PASSWORD MODAL -->
<div id="password-modal" class="modal">
    <div class="modal-content">
        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:20px;">
            <h3 class="content-title" style="font-size:18px;">Đổi mật khẩu</h3>
            <button onclick="closePasswordModal()" style="background:none; border:none; font-size:20px; cursor:pointer;">&times;</button>
        </div>
        <form id="passwordForm">
            <div class="form-group" style="margin-bottom:15px;">
                <label class="form-label">Mật khẩu hiện tại</label>
                <input type="password" name="old_password" class="form-control" required>
            </div>
            <div class="form-group" style="margin-bottom:15px;">
                <label class="form-label">Mật khẩu mới</label>
                <input type="password" name="new_password" class="form-control" required minlength="6">
            </div>
            <div class="form-group" style="margin-bottom:20px;">
                <label class="form-label">Xác nhận mật khẩu mới</label>
                <input type="password" name="confirm_password" class="form-control" required minlength="6">
            </div>
            <button type="submit" class="btn btn-primary" style="width:100%;"><i class="fas fa-lock"></i> Xác nhận</button>
        </form>
    </div>
</div>

<script src="/HeThongChamSocCaKoi/assets/js/users/profile.js"></script>
<?php require_once '../../includes/footer.php'; ?>