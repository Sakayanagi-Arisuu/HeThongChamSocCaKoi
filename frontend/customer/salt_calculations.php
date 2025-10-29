<?php
require_once '../../includes/check_login.php';

session_start();
if (!isset($_SESSION['username'])) {
  header("Location: /HeThongChamSocCaKoi/frontend/auth/login.php");
  exit;
}
$page_title = "Tính toán lượng muối";
include '../../includes/header.php';
include '../../includes/navbar.php';
?>
<link rel="stylesheet" href="/HeThongChamSocCaKoi/assets/css/customer/salt_calculation.css">
<link href="https://fonts.googleapis.com/icon?family=Material+Icons" rel="stylesheet">

<div class="main-content">
  <div style="flex:2;">
    <div id="salt-table"></div>
  </div>
  <div class="sidebar-right">
    <!-- sidebar optional -->
  </div>
</div>

<!-- Popup Form -->
<div id="salt-form-modal">
  <div class="koi-form-content">
    <button onclick="closeSaltForm()" class="close-btn">&times;</button>
    <h3 id="salt-form-title"></h3>
    <form id="salt-form" enctype="multipart/form-data">
      <input type="hidden" name="SaltID">

      <label>Chọn hồ:
        <select name="PondID" id="salt-pond-select" required></select>
      </label>

      <label>Lượng muối cần (kg):
        <input name="SaltRequired" type="number" step="0.01" min="0" placeholder="VD: 2.5">
      </label>

      <label>Ghi chú:
        <textarea name="Note" placeholder="Ghi chú..."></textarea>
      </label>

      <button type="submit" id="salt-form-submit">Lưu</button>
    </form>
  </div>
</div>

<script src="/HeThongChamSocCaKoi/assets/js/customer/salt_calculations.js"></script>
<?php include '../../includes/footer.php'; ?>
