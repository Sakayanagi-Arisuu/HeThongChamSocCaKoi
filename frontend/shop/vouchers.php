<?php
// D:\Xampp\htdocs\HeThongChamSocCaKoi\frontend\shop\vouchers.php
require_once '../../includes/check_login.php';

// Chặn truy cập nếu không phải Admin hoặc Shop
$role = $_SESSION['role'] ?? 'Customer';
if (!in_array($role, ['Admin', 'Shop'], true)) {
    http_response_code(403);
    echo "❌ Bạn không có quyền truy cập trang này.";
    exit;
}

$page_title = "Quản lý mã giảm giá - KoiCare Shop";
include "../../includes/header.php";
include "../../includes/navbar.php";
?>
<link rel="stylesheet" href="/HeThongChamSocCaKoi/assets/css/shop/vouchers.css">

<div class="shop-admin-page vouchers-page">
  <div class="shop-admin-inner">

    <!-- Header -->
    <header class="shop-admin-header">
      <div class="header-left">
        <h1 class="page-title">
          <span class="page-title-icon">🏷️</span>
          <span>Quản lý mã giảm giá</span>
        </h1>
        <p class="page-subtitle">
          Tạo, theo dõi và tối ưu các mã giảm giá để tăng đơn hàng trên KoiCare Shop.
        </p>
        <p class="page-subtitle-secondary">
          <?php if ($role === 'Admin'): ?>
            Bạn đang đăng nhập với quyền <strong>Admin</strong> – có thể tạo mã áp dụng toàn bộ hệ thống.
          <?php else: ?>
            Bạn đang đăng nhập với quyền <strong>Shop</strong> – quản lý mã giảm giá riêng cho shop của bạn,
            đồng thời xem được các mã <strong>hệ thống</strong> do Admin tạo.
          <?php endif; ?>
        </p>
      </div>
      <div class="header-right">
        <div class="header-stat">
          <span class="stat-label">Tổng mã</span>
          <span class="stat-value" id="stat-total-vouchers">—</span>
        </div>
        <div class="header-stat">
          <span class="stat-label">Đang hoạt động</span>
          <span class="stat-value muted" id="stat-active-vouchers">—</span>
        </div>
        <?php if (in_array($role, ['Admin', 'Shop'])): ?>
          <button type="button" class="btn primary" onclick="openVoucherForm('create')">
            <span class="btn-icon">＋</span>
            <span>Tạo mã giảm giá</span>
          </button>
        <?php endif; ?>
      </div>
    </header>

    <!-- Layout 2 cột: bộ lọc bên trái, danh sách bên phải -->
    <section class="shop-admin-body">
      <!-- Sidebar filter -->
      <aside class="admin-filters">
        <h3>Bộ lọc nhanh</h3>

        <button type="button" class="filter-pill is-active" data-filter="all">
          Tất cả mã
        </button>
        <button type="button" class="filter-pill" data-filter="active">
          Đang hoạt động
        </button>
        <button type="button" class="filter-pill" data-filter="inactive">
          Ngừng hoạt động
        </button>

        <div class="filter-divider"></div>

        <h4 class="filter-subtitle">Phạm vi</h4>
        <button type="button" class="filter-pill small is-scope-active" data-scope="all">
          Tất cả
        </button>
        <button type="button" class="filter-pill small" data-scope="system">
          Mã hệ thống
        </button>
        <button type="button" class="filter-pill small" data-scope="shop">
          Mã của shop
        </button>

        <div class="filter-divider"></div>
        <p class="filter-hint">
          Bạn có thể tìm theo mã hoặc ghi chú, kết hợp với trạng thái &amp; phạm vi
          để lọc danh sách voucher chính xác hơn.
        </p>
      </aside>

      <!-- Main -->
      <main class="admin-main">
        <div id="vouchers-panel" class="vouchers-panel">
          <!-- Toolbar -->
          <div class="vouchers-toolbar">
            <div class="toolbar-search">
              <label class="toolbar-field">
                <span class="field-label">Tìm kiếm</span>
                <input type="text" id="search-input"
                       placeholder="Nhập mã voucher, ghi chú...">
              </label>

              <label class="toolbar-field">
                <span class="field-label">Trạng thái</span>
                <select id="status-filter">
                  <option value="">Tất cả</option>
                  <option value="active">Đang hoạt động</option>
                  <option value="inactive">Ngừng hoạt động</option>
                </select>
              </label>

              <label class="toolbar-field">
                <span class="field-label">Phạm vi</span>
                <select id="scope-filter">
                  <option value="">Tất cả</option>
                  <option value="system">Mã hệ thống</option>
                  <option value="shop">Mã shop</option>
                </select>
              </label>

              <label class="toolbar-field">
                <span class="field-label">Sắp xếp</span>
                <select id="sort-select">
                  <option value="CreatedAt|DESC">Mới tạo nhất</option>
                  <option value="StartDate|ASC">Ngày bắt đầu tăng dần</option>
                  <option value="EndDate|ASC">Ngày hết hạn gần nhất</option>
                  <option value="Code|ASC">Mã A-Z</option>
                  <option value="Usage|DESC">Lượt dùng nhiều</option>
                </select>
              </label>
            </div>

            <div class="toolbar-extra">
              <span class="toolbar-result" id="toolbar-result">Đang tải dữ liệu...</span>
            </div>
          </div>

          <!-- Danh sách voucher -->
          <div class="vouchers-list-wrapper">
            <table class="vouchers-table">
              <thead>
                <tr>
                  <th>Mã</th>
                  <th>Phạm vi</th>
                  <th>Hình thức</th>
                  <th>Giá trị</th>
                  <th class="text-right">Đơn tối thiểu</th>
                  <th>Hiệu lực</th>
                  <th>Lượt dùng</th>
                  <th>Trạng thái</th>
                  <th style="width:160px;">Hành động</th>
                </tr>
              </thead>
              <tbody id="voucher-rows">
                <!-- JS render -->
              </tbody>
            </table>

            <div class="empty-state" id="voucher-empty" style="display:none;">
              <div class="empty-icon">🏷️</div>
              <div class="empty-text-main">Chưa có mã giảm giá nào.</div>
              <div class="empty-text-sub">
                Hãy tạo mã giảm giá đầu tiên để thu hút khách hàng và đẩy mạnh doanh số.
              </div>
              <button type="button" class="btn primary" onclick="openVoucherForm('create')">
                <span class="btn-icon">＋</span>
                <span>Tạo mã giảm giá</span>
              </button>
            </div>
          </div>

          <!-- Pagination -->
          <div class="pagination">
            <button id="prev-page" class="btn ghost small">«</button>
            <span id="page-info">Trang 1 / 1</span>
            <button id="next-page" class="btn ghost small">»</button>
          </div>
        </div>
      </main>
    </section>
  </div>
</div>

<!-- Modal tạo / sửa voucher -->
<div id="voucher-form-modal" class="voucher-modal" style="display:none;">
  <div class="modal-content voucher-modal-content">
    <button class="close-btn" onclick="closeVoucherForm()">&times;</button>
    <h3 id="voucher-form-title">Tạo mã giảm giá</h3>

    <form id="voucher-form">
      <input type="hidden" name="VoucherID" id="voucher-id">

      <div class="voucher-form-grid">
        <!-- Cột trái -->
        <div class="voucher-form-col">
          <div class="form-group">
            <label for="voucher-code">Mã giảm giá <span class="required">*</span></label>
            <input type="text" id="voucher-code" name="Code" required
                   placeholder="VD: KOI2025, SALE10..." maxlength="50">
            <small class="hint">
              Nên dùng chữ in hoa, không dấu, không khoảng trắng.
            </small>
          </div>

          <div class="form-group">
            <label for="voucher-discount-type">Hình thức giảm <span class="required">*</span></label>
            <select id="voucher-discount-type" name="DiscountType" required>
              <option value="percent">Theo % đơn hàng</option>
              <option value="fixed">Số tiền cố định</option>
            </select>
          </div>

          <div class="form-group">
            <label for="voucher-discount-value">Giá trị giảm <span class="required">*</span></label>
            <div class="input-with-suffix">
              <input type="number" step="0.01" min="0" id="voucher-discount-value" name="DiscountValue" required>
              <span class="suffix" id="suffix-unit">%</span>
            </div>
            <small class="hint">
              Nếu theo %, nhập 10 = 10%. Nếu theo số tiền, nhập số VNĐ (VD: 50000).
            </small>
          </div>

          <div class="form-group" id="group-max-discount">
            <label for="voucher-max-discount">Giảm tối đa (VNĐ)</label>
            <input type="number" step="0.01" min="0" id="voucher-max-discount" name="MaxDiscountAmount">
            <small class="hint">
              Chỉ áp dụng cho mã theo %. Để trống nếu không giới hạn.
            </small>
          </div>

          <div class="form-group">
            <label for="voucher-min-order">Đơn tối thiểu (VNĐ)</label>
            <input type="number" step="0.01" min="0" id="voucher-min-order" name="MinOrderAmount" value="0">
          </div>
        </div>

        <!-- Cột phải -->
        <div class="voucher-form-col">
          <div class="form-group">
            <label>Phạm vi áp dụng</label>
            <?php if ($role === 'Shop'): ?>
              <!-- Shop chỉ tạo được mã của chính shop -->
              <input type="hidden" id="voucher-scope" name="Scope" value="shop">
              <div class="badge badge-scope">Mã của shop bạn</div>
            <?php else: ?>
              <!-- Admin có thể tạo mã hệ thống hoặc mã shop (sau này có thể mở rộng chọn shop cụ thể) -->
              <select id="voucher-scope" name="Scope">
                <option value="system">Mã hệ thống (áp dụng toàn sàn)</option>
                <option value="shop">Mã của shop hiện tại</option>
              </select>
              <small class="hint">
                Mã hệ thống dùng được cho tất cả đơn hàng, mã shop chỉ áp dụng cho đơn của shop tương ứng.
              </small>
            <?php endif; ?>
          </div>

          <div class="form-group">
            <label>Thời gian hiệu lực <span class="required">*</span></label>
            <div class="form-row-2">
              <div>
                <small>Từ</small>
                <input type="datetime-local" id="voucher-start" name="StartDate" required>
              </div>
              <div>
                <small>Đến</small>
                <input type="datetime-local" id="voucher-end" name="EndDate" required>
              </div>
            </div>
            <small class="hint">
              Thời gian sẽ hiển thị cho người dùng theo định dạng
              <strong>dd/mm/yyyy HH:MM</strong>.
            </small>
          </div>

          <div class="form-group form-row-2">
            <div>
              <label for="voucher-usage-total">Giới hạn tổng lượt dùng</label>
              <input type="number" min="0" id="voucher-usage-total" name="UsageLimitTotal" placeholder="VD: 100">
              <small class="hint">Để trống = không giới hạn.</small>
            </div>
            <div>
              <label for="voucher-usage-user">Giới hạn / người</label>
              <input type="number" min="0" id="voucher-usage-user" name="UsageLimitPerUser" placeholder="VD: 1">
              <small class="hint">Để trống = không giới hạn.</small>
            </div>
          </div>

          <div class="form-group">
            <label for="voucher-status">Trạng thái</label>
            <select id="voucher-status" name="Status">
              <option value="active">Đang hoạt động</option>
              <option value="inactive">Ngừng hoạt động</option>
            </select>
          </div>

          <div class="form-group">
            <label for="voucher-note">Ghi chú nội bộ</label>
            <textarea id="voucher-note" name="Note" rows="3"
                      placeholder="VD: Mã mừng khai trương, chỉ áp dụng cho sản phẩm thức ăn..."></textarea>
          </div>
        </div>
      </div>

      <div class="voucher-form-footer">
        <button type="button" class="btn ghost" onclick="closeVoucherForm()">Hủy</button>
        <button type="submit" id="voucher-form-submit" class="btn primary">
          <span class="btn-icon">💾</span>
          <span>Lưu mã giảm giá</span>
        </button>
      </div>
    </form>
  </div>
</div>

<!-- Toast -->
<div id="toast-stack" class="toast-stack"></div>

<script>
  window.currentRole   = "<?= htmlspecialchars($role, ENT_QUOTES) ?>";
  window.currentUserId = <?= (int)($_SESSION['userid'] ?? $_SESSION['user_id'] ?? 0) ?>;
</script>
<script src="/HeThongChamSocCaKoi/assets/js/shop/vouchers.js"></script>

<?php include "../../includes/footer.php"; ?>
