<?php
require_once '../../includes/check_login.php';
session_start();

if (!isset($_SESSION['username'])) {
  header("Location: /HeThongChamSocCaKoi/frontend/auth/login.php");
  exit;
}
$page_title = "Danh sách cá Koi";
include '../../includes/header.php';
include '../../includes/navbar.php';
?>
<link rel="stylesheet" href="/HeThongChamSocCaKoi/assets/css/customer/koi.css">
<link href="https://fonts.googleapis.com/icon?family=Material+Icons" rel="stylesheet">

<div class="main-content">
  <div style="flex:2;">
    <!-- Vùng hiển thị card cá -->
    <div id="kois-table"></div>
  </div>
  <div class="sidebar-right"></div>
</div>

<!-- Nút thêm và sắp xếp -->
<a href="javascript:void(0)" onclick="openKoiForm('add')" class="add-koi-link" title="Thêm cá Koi">+</a>
<button class="sort-btn" id="sort-btn" title="Sắp xếp">
  <span class="material-icons">sort</span>
</button>

<!-- Popup Form -->
<div id="koi-form-modal">
  <div class="koi-form-content">
    <button onclick="closeKoiForm()" class="close-btn">&times;</button>
    <h3 id="koi-form-title"></h3>

    <form id="koi-form" enctype="multipart/form-data">
      <input type="hidden" name="FishID">
      <input type="hidden" name="CurrentImageURL">

      <label>Thuộc hồ:
        <select name="PondID" id="koi-pond-select" required></select>
      </label>

      <label>Tên cá:
        <input name="Name" required>
      </label>

      <label>Tuổi:
        <input name="Age" type="number" min="0">
      </label>

      <label>Chiều dài (cm):
        <input name="Length" type="number" step="0.1">
      </label>

      <label>Cân nặng (kg):
        <input name="Weight" type="number" step="0.01">
      </label>

      <label>Màu sắc:
        <input name="Color">
      </label>

      <label>Giới tính:
        <select name="Sex">
          <option value="">— Chọn —</option>
          <option value="Đực">Đực</option>
          <option value="Cái">Cái</option>
        </select>
      </label>

      <label>Tình trạng sức khỏe:
        <input name="HealthStatus">
      </label>

      <div style="margin:8px 0;">
        <div>Ảnh hiện tại: <span id="koi-current-image-label">—</span></div>
        <label>Chọn ảnh mới:
          <input type="file" name="ImageFile" accept="image/*">
        </label>
      </div>

      <button type="submit" id="koi-form-submit">Lưu</button>
    </form>
  </div>
</div>

<script src="/HeThongChamSocCaKoi/assets/js/customer/koi.js"></script>
<?php include '../../includes/footer.php'; ?>
