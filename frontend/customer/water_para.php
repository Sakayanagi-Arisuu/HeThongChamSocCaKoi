<?php
require_once '../../includes/check_login.php';
session_start();
if (!isset($_SESSION['username'])) {
  header("Location: /HeThongChamSocCaKoi/frontend/auth/login.php"); exit;
}
$page_title = "Thông số nước";
include '../../includes/header.php';
$active_menu = 'water';
include '../../includes/navbar.php';
?>
<!-- Fonts -->
<link href="https://fonts.googleapis.com/css2?family=Roboto:wght@400;500;700&family=Material+Icons&display=swap" rel="stylesheet">
<!-- Styles -->
<link rel="stylesheet" href="/HeThongChamSocCaKoi/assets/css/customer/water_para.css">

<div class="main-content">
  <!-- Khu vực render -->
  <div id="water-table"></div>

  <!-- Mẹo cho hồ Koi (cố định trong layout, không che navbar) -->
  <aside id="koi-tips" aria-label="Mẹo cho hồ Koi">
    <div class="tips-header"><span class="material-icons">emoji_objects</span> <span><strong>Mẹo cho hồ Koi</strong></span></div>
    <ul>
      <li>pH: 7.0 – 7.5</li>
      <li>Nhiệt độ: 20 – 28°C </li>
      <li>NH₃/NH₄⁺ (Ammonia): ≤ 0.02 mg/L </li>
      <li>NO₂⁻ (Nitrite): ≤ 0.02 mg/L </li>
      <li>NO₃⁻ (Nitrate): ≤ 50 mg/L </li>
      <li>Oxy hòa tan: ≥ 6 mg/L </li>
      <li>CO₂: &lt; 15 mg/L </li>
      <li>Muối: ≤ 0.5%</li>
      <li>Độ cứng GH: 8 – 12 °dGH </li>
      <li>Độ kiềm KH: 5 – 8 °dKH </li>
    </ul>

  </aside>
</div>

<!-- Modal chọn hồ (dạng card) -->
<div id="pond-select-modal" role="dialog" aria-modal="true">
  <div class="pond-select-content">
    <button id="pond-modal-close" class="close-btn" aria-label="Đóng">×</button>
    <h3>Chọn hồ để xem thông số</h3>
    <div id="pond-card-list"></div>
  </div>
</div>

<!-- Modal form thêm/sửa -->
<div id="water-form-modal" role="dialog" aria-modal="true">
  <div class="water-form-content">
    <button class="close-btn" onclick="closeWaterForm()" aria-label="Đóng">×</button>
    <h3 id="water-form-title">Thêm thông số</h3>
    <form id="water-form" class="form-grid">
      <!-- các name trùng backend -->
      <input type="hidden" name="ParameterID">
      <!-- Cột trái -->
      <label>pH:<input name="pH" type="number" step="0.1"></label>
      <label>Nhiệt độ (°C):<input name="Temperature" type="number" step="0.1"></label>

      <label>Ammonia (mg/L):<input name="Ammonia" type="number" step="0.01"></label>
      <label>Nitrite (mg/L):<input name="Nitrite" type="number" step="0.001"></label>

      <label>Nitrate (mg/L):<input name="Nitrate" type="number" step="0.1"></label>
      <label>Phosphate (mg/L):<input name="Phosphate" type="number" step="0.1"></label>

      <label>Độ cứng (GH/KH):<input name="Hardness" type="number" step="0.1"></label>
      <label>Muối (%):<input name="Salt" type="number" step="0.001"></label>

      <label>Oxy hòa tan (mg/L):<input name="Oxygen" type="number" step="0.1"></label>
      <label>CO₂ (mg/L):<input name="CO2" type="number" step="0.1"></label>

      <label>CH (°dKH):<input name="CH" type="number" step="0.1"></label>
      <label>GH (°dGH):<input name="GH" type="number" step="0.1"></label>

      <label style="grid-column:span 2;">Ghi chú:<textarea name="Note" rows="2"></textarea></label>

      <label style="grid-column:span 2;">Thời điểm ghi:
        <input name="RecordedAt" type="datetime-local">
      </label>

      <button type="submit">Lưu</button>
    </form>
  </div>
</div>

<!-- Scripts -->
<script src="/HeThongChamSocCaKoi/assets/js/customer/water_para.js"></script>
<?php include '../../includes/footer.php'; ?>
