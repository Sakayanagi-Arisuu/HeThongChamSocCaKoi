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
    <!-- Danh sách hồ cá -->
    <div id="ponds-table"></div>
  </div>

  <div class="sidebar-right"></div>
</div>

<!-- Popup Form -->
<div id="pond-form-modal">
  <div class="pond-form-content">
    <button onclick="closePondForm()" class="close-btn">&times;</button>
    <h3 id="pond-form-title">Thêm hồ cá</h3>

    <form id="pond-form" enctype="multipart/form-data">
      <input type="hidden" name="PondID">
      <input type="hidden" name="CurrentImageURL">
      <input type="hidden" name="CreatedAt">

      <label>Tên hồ:
        <input name="PondName" required>
      </label>

      <label>Thể tích (m³):
        <input name="Volume" type="number" step="0.01" min="0">
      </label>

      <label>Độ sâu (m):
        <input name="Depth" type="number" step="0.1" min="0">
      </label>

      <label>Loại hồ:
        <input name="Type">
      </label>

      <label>Số lượng ống xả (Drain count):
        <input name="DrainCount" type="number" min="0">
      </label>

      <label>Số lượng hút mặt (Skimmer count):
        <input name="SkimmerCount" type="number" min="0">
      </label>

      <label>Công suất bơm (Pumping capacity - l/h):
        <input name="PumpingCapacity" type="number" step="0.01" min="0">
      </label>

      <label>Ghi chú:
        <textarea name="Notes"></textarea>
      </label>

      <!-- Xem trước ảnh -->
      <img id="pond-preview" alt="Xem trước ảnh">

      <label>Chọn ảnh mới:
        <input type="file" name="ImageFile" accept="image/*">
      </label>

      <button type="submit" id="pond-form-submit">Thêm</button>
    </form>
  </div>
</div>

<script src="/HeThongChamSocCaKoi/assets/js/customer/pond.js"></script>
<?php include '../../includes/footer.php'; ?>
