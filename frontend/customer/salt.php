<?php
// /HeThongChamSocCaKoi/frontend/customer/salt.php
require_once '../../includes/check_login.php';
session_start();
if (!isset($_SESSION['username'])) { header("Location: /HeThongChamSocCaKoi/frontend/auth/login.php"); exit; }
$page_title = "Tính muối";
$active_menu = 'salt';
include '../../includes/header.php';
include '../../includes/navbar.php';
?>
<link href="https://fonts.googleapis.com/css2?family=Roboto:wght@400;500;700&family=Material+Icons&display=swap" rel="stylesheet">
<link rel="stylesheet" href="/HeThongChamSocCaKoi/assets/css/customer/salt.css">

<div class="main-content">
  <div class="salt-grid">
    <!-- Cột trái -->
    <section class="salt-card">
      <div class="salt-card__header">
        <h3>🧂 Tính & lập kế hoạch châm muối</h3>
      </div>

      <div class="salt-row">
        <div class="salt-field">
          <label>Chọn hồ</label>
          <select id="pond-select"></select>
        </div>
        <div class="salt-field">
          <label>Tự mở bộ tính khi vào trang</label>
          <select id="auto-open">
            <option value="yes">Có</option>
            <option value="no">Không</option>
          </select>
        </div>
      </div>

      <div id="pond-brief" class="pond-brief" style="display:none;">
        <img id="pond-img" src="/HeThongChamSocCaKoi/assets/img/no-pond.jpg"
             alt="pond"
             onerror="this.onerror=null;this.src='/HeThongChamSocCaKoi/assets/img/no-pond.png';">
        <div>
          <div id="pond-name" class="pond-brief__name">Hồ</div>
          <div class="pond-brief__sub" id="pond-info">Thể tích: -, hệ thống: -</div>
        </div>
      </div>

      <div class="actions-center">
        <button id="btn-open-planner" class="btn btn-primary">
          <span class="material-icons">calculate</span> Mở bộ tính muối
        </button>
        <button id="btn-refresh-plans" class="btn btn-outline">
          <span class="material-icons">list_alt</span> Kế hoạch đang chạy
        </button>
      </div>

      <p class="hint">
        Lưu ý an toàn: hồ ổn định 0.1–0.2%; bảo vệ nitrite ≤ 0.3%; điều trị 0.3–0.5% (theo dõi sát, tăng dần).
        Cá con/cây thủy sinh nên ≤ 0.15%.
      </p>
    </section>

    <!-- Cột phải (toggle bằng body.show-plans) -->
    <section class="salt-card salt-right" id="salt-right-panel">
      <div class="salt-card__header">
        <h3>📋 Kế hoạch đang chạy</h3>
        <button id="btn-open-history" class="btn btn-outline" title="Lịch sử">
          <span class="material-icons">history</span>
        </button>
      </div>
      <div id="salt-plans-mini" class="plans-mini"></div>
    </section>
  </div>
</div>

<!-- Modal tính muối (đầu vào) -->
<div id="salt-planner-modal" class="salt-modal">
  <div class="salt-modal__backdrop" data-close="1"></div>
  <div class="salt-modal__content">
    <div class="salt-modal__header">
      <h3>Bộ tính & lập kế hoạch châm muối</h3>
      <button class="modal-close" data-close="1">×</button>
    </div>
    <div class="salt-modal__body">
      <div class="form-grid">
        <label>
          Chế độ
          <select id="plan-mode">
            <option value="maintenance">Duy trì</option>
            <option value="anti_nitrite">Bảo vệ nitrite</option>
            <option value="treatment">Điều trị</option>
            <option value="intensive">Điều trị nâng cao</option>
            <option value="custom">Tùy chỉnh</option>
          </select>
        </label>
        <label>
          Mục tiêu (%)
          <input id="target-salinity" type="number" step="0.01" min="0" placeholder="0.15">
        </label>
        <label>
          Hiện tại (%)
          <input id="current-salinity" type="number" step="0.01" min="0" placeholder="0.00">
        </label>
        <label>
          Thể tích hồ (L)
          <input id="pond-volume" type="number" step="1" min="0" placeholder="1000">
        </label>
        <label>
          Đối tượng nhạy cảm
          <select id="fragile">
            <option value="none">Không</option>
            <option value="fry">Cá con</option>
            <option value="plants">Cây thủy sinh</option>
            <option value="fry_plants">Cả hai</option>
          </select>
        </label>
        <label style="grid-column:1/-1">
          Ghi chú
          <textarea id="plan-note" rows="2" placeholder="Ghi chú thêm..."></textarea>
        </label>
      </div>

      <div class="actions-center">
        <button id="btn-calc-salt" class="btn btn-primary">
          <span class="material-icons">calculate</span> Tính lượng muối
        </button>
      </div>

      <div id="salt-preview" style="margin-top:10px"></div>
    </div>
  </div>
</div>

<!-- Modal KẾT QUẢ kế hoạch (hiển thị sau 2s spinner) -->
<div id="salt-result-modal" class="salt-modal">
  <div class="salt-modal__backdrop" data-close="1"></div>
  <div class="salt-modal__content">
    <div class="salt-modal__header">
      <h3>Kế hoạch châm muối</h3>
      <button class="modal-close" data-close="1">×</button>
    </div>
    <div class="salt-modal__body">
      <div id="salt-result-body">
        <div style="text-align:center">
          <div class="spinner"></div>
          <div class="hint">Đang tính toán...</div>
        </div>
      </div>
    </div>
    <div class="salt-modal__footer salt-modal__footer--single">
      <button id="btn-save-plan-2" class="btn btn-success">
        <span class="material-icons">save</span> Lưu kế hoạch
      </button>
    </div>
  </div>
</div>

<!-- Modal chi tiết kế hoạch -->
<div id="salt-detail-modal" class="salt-modal">
  <div class="salt-modal__backdrop" data-close="1"></div>
  <div class="salt-modal__content">
    <div class="salt-modal__header">
      <h3>Chi tiết kế hoạch châm muối</h3>
      <button class="modal-close" data-close="1">×</button>
    </div>
    <div class="salt-modal__body" id="salt-detail-body">
      <div class="hint">Đang tải chi tiết...</div>
    </div>
    <div class="salt-modal__footer salt-modal__footer--single">
      <button id="btn-done-all" class="btn btn-outline-gray">Đánh dấu hoàn thành tất cả</button>
    </div>
  </div>
</div>

<!-- Modal lịch sử -->
<div id="salt-history-modal" class="salt-modal">
  <div class="salt-modal__backdrop" data-close="1"></div>
  <div class="salt-modal__content">
    <div class="salt-modal__header">
      <h3>Lịch sử kế hoạch muối</h3>
      <button class="modal-close" data-close="1">×</button>
    </div>
    <div class="salt-modal__body" id="salt-history-list">
      <div class="hint">Đang tải lịch sử...</div>
    </div>
  </div>
</div>

<!-- Modal thông báo/confirm dùng chung -->
<div id="notify-modal" class="salt-modal alert-modal">
  <div class="salt-modal__backdrop" data-close="1"></div>
  <div class="salt-modal__content">
    <div class="salt-modal__header">
      <h3 id="notify-title">Thông báo</h3>
      <button class="modal-close" data-close="1">×</button>
    </div>
    <div class="salt-modal__body" id="notify-message">-</div>
    <div class="salt-modal__footer" id="notify-actions">
      <button class="btn btn-outline" data-close="1">Đóng</button>
    </div>
  </div>
</div>

<!-- JS (tách file) -->
<script src="/HeThongChamSocCaKoi/assets/js/customer/salt.js"></script>
<?php include '../../includes/footer.php'; ?>
