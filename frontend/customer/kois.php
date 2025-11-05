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
    <div id="kois-table"></div>
  </div>
  <div class="sidebar-right"></div>
</div>

<!-- Popup Form -->
<div id="koi-form-modal">
  <div class="koi-form-content">
    <button onclick="closeKoiForm()" class="close-btn">&times;</button>
    <h3 id="koi-form-title">Thêm cá Koi</h3>

    <form id="koi-form" enctype="multipart/form-data">
      <input type="hidden" name="FishID">
      <input type="hidden" name="CurrentImageURL">

      <label>Thuộc hồ:
        <select name="PondID" id="koi-pond-select" required></select>
      </label>

      <label>Tên cá:
        <input name="Name" required>
      </label>

      <label>Tuổi (năm):
        <input name="Age" type="number" min="0">
      </label>

      <label>Chiều dài (cm):
        <input name="Length" type="number" step="0.1" min="0">
      </label>

      <label>Cân nặng (kg):
        <input name="Weight" type="number" step="0.01" min="0">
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

      <label>Giống cá:
        <input name="Variety">
      </label>

      <label>Ngày vào hồ:
        <input name="PondSince" type="date">
      </label>

      <label>Nhà lai tạo:
        <input name="Breeder">
      </label>

      <label>Giá mua (₫):
        <input name="PurchasePrice" type="number" step="0.01">
      </label>

      <label>Tình trạng sức khỏe:
        <input name="HealthStatus">
      </label>

      <label>Ghi chú:
        <textarea name="Remarks" rows="3"></textarea>
      </label>

      <img id="koi-preview" alt="Xem trước ảnh">

      <label>Chọn ảnh mới:
        <input type="file" name="ImageFile" accept="image/*">
      </label>

      <button type="submit" id="koi-form-submit">Thêm</button>
    </form>
  </div>
</div>

<!-- Floating buttons -->
<a href="javascript:void(0)" onclick="openKoiForm('add')" class="add-koi-link" title="Thêm cá Koi">
  <span class="material-icons">add</span>
</a>

<div class="sort-container">
  <button class="sort-btn" id="sort-btn" title="Sắp xếp">
    <span class="material-icons">sort</span>
  </button>
  <div class="sort-menu" id="sort-menu">
    <button onclick="setSortMode('created')">Ngày tạo</button>
    <button onclick="setSortMode('age')">Tuổi cá</button>
    <button onclick="setSortMode('length')">Chiều dài</button>
    <button onclick="setSortMode('weight')">Cân nặng</button>
  </div>
</div>

<script src="/HeThongChamSocCaKoi/assets/js/customer/koi.js"></script>
<?php include '../../includes/footer.php'; ?>
