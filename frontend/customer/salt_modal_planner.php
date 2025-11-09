<?php /* /HeThongChamSocCaKoi/frontend/customer/salt_modal_planner.php */ ?>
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
        <label>
          Tăng mỗi ngày (‰/ngày)
          <input id="ramp-permil" type="number" step="0.01" min="0.1" placeholder="0.80">
          <span class="small-hint">Để trống để hệ thống gợi ý</span>
        </label>
        <label>
          Khoảng cách mỗi bước (giờ)
          <input id="interval-hours" type="number" step="1" min="1" placeholder="12">
          <span class="small-hint">Để trống để hệ thống gợi ý</span>
        </label>
        <label style="grid-column:1/-1">
          Ghi chú
          <textarea id="plan-note" rows="2" placeholder="Ghi chú thêm..."></textarea>
        </label>
      </div>

      <div style="margin-top:10px; display:flex; gap:8px; flex-wrap:wrap">
        <button id="btn-calc-salt" class="btn btn-primary">
          <span class="material-icons">calculate</span> Tính lượng muối
        </button>
        <button id="btn-save-plan" class="btn btn-success hidden">
          <span class="material-icons">save</span> Lưu kế hoạch
        </button>
      </div>

      <div id="salt-preview" style="margin-top:10px"></div>
    </div>
  </div>
</div>
