<?php
session_start();
if (!isset($_SESSION['username'])) {
  header("Location: /HeThongChamSocCaKoi/frontend/auth/login.php");
  exit;
}

require_once '../../includes/db.php';
require_once '../../includes/check_login.php';
$username = $_SESSION['username'];
$st = $conn->prepare("SELECT Role FROM Users WHERE Username=?");
$st->bind_param("s", $username);
$st->execute();
$u = $st->get_result()->fetch_assoc();
if (!$u || $u['Role'] !== 'Admin') {
  echo "<script>alert('Bạn không có quyền truy cập trang này!'); window.location.href='/HeThongChamSocCaKoi/frontend/dashboards/dashboard.php';</script>";
  exit;
}

$page_title = "Quản lý người dùng";
include '../../includes/header.php';
?>

<link rel="stylesheet" href="/HeThongChamSocCaKoi/assets/css/admin/users_management.css">

<div class="main-content">
  <div style="flex:2;">
    <h2>Quản lý người dùng</h2>
    <p class="text-muted">Xem, lọc, vô hiệu hóa hoặc kích hoạt tài khoản người dùng.</p>
    <div id="users-table"></div>
  </div>

  <div class="sidebar-right">
    <div class="info-card">
      <h3>Hướng dẫn nhanh</h3>
      <ul>
        <li><b>Active</b>: tài khoản có thể đăng nhập và hoạt động.</li>
        <li><b>Disabled</b>: tài khoản bị vô hiệu hóa, không thể đăng nhập.</li>
        <li>Admin có thể bật/tắt, tìm kiếm, sắp xếp và lọc người dùng.</li>
        <li>Trạng thái hoạt động hiển thị theo thời gian <i>LastSeen</i>.</li>
      </ul>
    </div>
  </div>
</div>

<script src="/HeThongChamSocCaKoi/assets/js/admin/users_management.js"></script>

<?php include '../../includes/footer.php'; ?>
