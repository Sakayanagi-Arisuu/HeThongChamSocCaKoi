<?php
require_once '../../includes/check_login.php';

session_start();
if (!isset($_SESSION['username'])) {
  header("Location: /HeThongChamSocCaKoi/frontend/auth/login.php");
  exit;
}
$page_title = "Lịch cho ăn";
include '../../includes/header.php';
include '../../includes/navbar.php';
?>
<link rel="stylesheet" href="/HeThongChamSocCaKoi/assets/css/customer/feeding_schedules.css">
<link href="https://fonts.googleapis.com/icon?family=Material+Icons" rel="stylesheet">

<div class="main-content">
  <div style="flex:2;">
    <div id="feeds-table"></div>
  </div>
  <div class="sidebar-right">
    <!-- sidebar optional -->
  </div>
</div>

<!-- Popup Form -->
<div id="feed-form-modal">
  <div class="koi-form-content">
    <button onclick="closeFeedForm()" class="close-btn">&times;</button>
    <h3 id="feed-form-title"></h3>
    <form id="feed-form" enctype="multipart/form-data">
      <input type="hidden" name="FeedID">

      <label>Con cá:
        <select name="FishID" id="feed-fish-select" required></select>
      </label>

      <label>Thời gian cho ăn:
        <input name="FeedTime" type="datetime-local" required>
      </label>

      <label>Loại thức ăn:
        <input name="FoodType" type="text" placeholder="Tên thức ăn...">
      </label>

      <label>Lượng (g):
        <input name="Amount" type="number" step="0.1" min="0">
      </label>

      <button type="submit" id="feed-form-submit">Lưu</button>
    </form>
  </div>
</div>

<script src="/HeThongChamSocCaKoi/assets/js/customer/feeding_schedules.js"></script>
<?php include '../../includes/footer.php'; ?>
