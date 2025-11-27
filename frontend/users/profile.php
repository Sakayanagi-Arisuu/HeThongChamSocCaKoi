<?php
session_start();
require_once '../../includes/db.php';

// 🔒 Kiểm tra đăng nhập (nếu chưa -> về trang login)
if (!isset($_SESSION['username'])) {
    header("Location: /HeThongChamSocCaKoi/frontend/auth/login_normal.php");
    exit;
}

$page_title = "Thông tin cá nhân";
include "../../includes/header.php";
include "../../includes/navbar.php";

// Lấy avatar hiện tại (Google hoặc local) từ session
$avatarUrl = $_SESSION['avatarurl'] ?? '/HeThongChamSocCaKoi/uploads/avatars/default.png';
?>

<link rel="stylesheet" href="/HeThongChamSocCaKoi/assets/css/users/profile.css">

<div id="profile-container" class="profile-box">
  <h2>Thông tin cá nhân</h2>
  <div class="avatar-section" style="text-align:center;">
    <img id="profile-avatar"
         class="avatar"
         alt="Avatar"
         src="<?= htmlspecialchars($avatarUrl) ?>">

    <form id="avatarForm" enctype="multipart/form-data">
      <input type="file" id="avatarInput" name="avatar" accept="image/*" style="display:none;">
      <button type="button" class="avatar-btn" id="avatarBtn">Đổi ảnh đại diện</button>
    </form>
  </div>

  <div id="profile-form"></div>
</div>

<!-- Modal đổi mật khẩu -->
<div id="password-modal">
  <div class="modal-content">
    <button class="close-btn" onclick="closePasswordModal()">&times;</button>
    <h3>Đổi mật khẩu</h3>
    <form id="passwordForm">
      <label>Mật khẩu hiện tại</label>
      <input type="password" name="current_password" required>

      <label>Mật khẩu mới</label>
      <input type="password" name="new_password" required>

      <label>Xác nhận mật khẩu mới</label>
      <input type="password" name="confirm_password" required>

      <button type="submit" class="btn">Xác nhận</button>
    </form>
  </div>
</div>

<script src="/HeThongChamSocCaKoi/assets/js/users/profile.js"></script>

<?php include "../../includes/footer.php"; ?>
