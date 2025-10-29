<?php
require_once '../../includes/check_login.php';

session_start();
if (!isset($_SESSION['username'])) { header("Location: /HeThongChamSocCaKoi/frontend/auth/login.php"); exit; }
$page_title = "Thông số nước";
include '../../includes/header.php';
$active_menu = 'water';
include '../../includes/navbar.php';
?>
<link rel="stylesheet" href="/HeThongChamSocCaKoi/assets/css/customer/water.css">
<link href="https://fonts.googleapis.com/icon?family=Material+Icons" rel="stylesheet">

<div class="main-content">
  <div class="left-content">
    <div id="water-table"></div>
  </div>
  <div class="right-content">
    <div class="category-box">
      <h3>Mẹo nhanh</h3>
      <ul class="category-list">
        <li>pH tối ưu: 7.0–7.5</li>
        <li>Nhiệt độ: 20–28°C</li>
        <li>NH₃/NH₄⁺: càng thấp càng tốt</li>
        <li>NO₃⁻: &lt; 50 mg/L</li>
      </ul>
    </div>
  </div>
</div>

<!-- Modal -->
<div id="water-form-modal">
  <div class="water-form-content">
    <button onclick="closeWaterForm()" class="close-btn">&times;</button>
    <h3 id="water-form-title"></h3>
    <form id="water-form">
      <input type="hidden" name="ParameterID">
      <label>Thuộc hồ:
        <select name="PondID" id="water-pond-select" required></select>
      </label>
      <label>pH: <input name="pH" type="number" step="0.1"></label>
      <label>Nhiệt độ (°C): <input name="Temperature" type="number" step="0.1"></label>
      <label>Ammonia (mg/L): <input name="Ammonia" type="number" step="0.01"></label>
      <label>Nitrate (mg/L): <input name="Nitrate" type="number" step="0.1"></label>
      <label>Thời điểm ghi: <input name="RecordedAt" type="datetime-local"></label>
      <button type="submit" id="water-form-submit">Lưu</button>
    </form>
  </div>
</div>

<script src="/HeThongChamSocCaKoi/assets/js/customer/water.js"></script>
<?php include '../includes/footer.php'; ?>
