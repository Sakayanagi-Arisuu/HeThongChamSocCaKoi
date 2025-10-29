<?php
require_once '../../includes/check_login.php';

session_start();
if (!isset($_SESSION['username'])) {
    header("Location: /HeThongChamSocCaKoi/frontend/auth/login.php");
    exit;
}
$page_title = "Danh sách hồ cá Koi";
include '../../includes/header.php';
include '../../includes/navbar.php';
?>
<link rel="stylesheet" href="/HeThongChamSocCaKoi/assets/css/customer/pond.css">
<link href="https://fonts.googleapis.com/icon?family=Material+Icons" rel="stylesheet">

<div class="main-content">
  <div style="flex:2;">
    <div id="ponds-table"></div>
  </div>
  <div class="sidebar-right">
    <!-- <?php include '../../includes/category.php'; ?> -->
  </div>
</div>

<!-- Popup Form -->
<div id="pond-form-modal">
  <div class="pond-form-content">
    <button onclick="closePondForm()" class="close-btn">&times;</button>
    <h3 id="pond-form-title"></h3>
    <form id="pond-form" enctype="multipart/form-data">
      <input type="hidden" name="PondID">
      <input type="hidden" name="CurrentImageURL">
      <!-- Đổi sang CreatedAt để đồng bộ với DB -->
      <input type="hidden" name="CreatedAt">

      <label>Tên hồ:
        <input name="PondName" required>
      </label>

      <label>Thể tích (m³):
        <input name="Volume" type="number" step="0.1">
      </label>

      <label>Độ sâu (m):
        <input name="Depth" type="number" step="0.1">
      </label>

      <label>Loại hồ:
        <input name="Type">
      </label>

      <!-- Chỉ hiển thị ngày tạo -->
      <div style="margin:6px 0;">
        <div>Ngày tạo: <span id="pond-created-label">—</span></div>
      </div>

      <label>Ghi chú:
        <textarea name="Notes"></textarea>
      </label>

      <div style="margin:8px 0;">
        <div>Ảnh hiện tại: <span id="pond-current-image-label">—</span></div>
        <label>Chọn ảnh mới: <input type="file" name="ImageFile" accept="image/*"></label>
      </div>

      <button type="submit" id="pond-form-submit">Lưu</button>
    </form>
  </div>
</div>

<script src="/HeThongChamSocCaKoi/assets/js/customer/pond.js"></script>
<?php include '../../includes/footer.php'; ?>
