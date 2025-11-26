// D:\Xampp\htdocs\HeThongChamSocCaKoi\assets\js\shop\vouchers.js
// Quản lý mã giảm giá cho Admin + Shop
// Backend khớp với:
//   - backend/api/shop/vouchers/list.php
//   - backend/api/shop/vouchers/create.php
//   - backend/api/shop/vouchers/update.php
//   - backend/api/shop/vouchers/delete.php
//   - backend/api/shop/vouchers/toggle_status.php

const VOUCHER_API_BASE = "/HeThongChamSocCaKoi/backend/api/shop/vouchers";

const voucherState = {
  page: 1,
  perPage: 10,
  status: "all", // all | active | inactive
  scope: "all", // all | system | shop
  search: "",
  sort: "CreatedAt|DESC" // CreatedAt|DESC, StartDate|ASC, EndDate|ASC, Code|ASC, Usage|DESC
};

let voucherCache = {};       // {VoucherID: row}
let currentMode = "create";  // create | edit

const currentRole = window.currentRole || window.role || "Customer";
const currentUserId = Number(window.currentUserId || 0);


/* =============== Toast fallback (nếu chưa có) =============== */
function voucherToast(msg, type = "success") {
  if (typeof window.toast === "function") {
    window.toast(msg, type);
    return;
  }
  let stack = document.getElementById("toast-stack");
  if (!stack) {
    stack = document.createElement("div");
    stack.id = "toast-stack";
    stack.className = "toast-stack";
    document.body.appendChild(stack);
  }
  const item = document.createElement("div");
  item.className = `toast ${type}`;
  const icon = type === "success" ? "✅" : type === "error" ? "❌" : "⚠️";
  item.innerHTML = `<span class="toast-icon">${icon}</span><span>${msg}</span>`;
  stack.appendChild(item);
  setTimeout(() => item.classList.add("hide"), 2600);
  setTimeout(() => item.remove(), 3200);
}

/* =================== Helpers chung =================== */
function debounce(fn, wait) {
  let t;
  return (...args) => {
    clearTimeout(t);
    t = setTimeout(() => fn(...args), wait);
  };
}

function escapeHtml(s) {
  return String(s || "").replace(/[&<>"']/g, (m) => ({
    "&": "&amp;",
    "<": "&lt;",
    ">": "&gt;",
    '"': "&quot;",
    "'": "&#039;"
  }[m]));
}

function formatCurrency(v) {
  return Number(v || 0).toLocaleString("vi-VN");
}

/**
 * Lọc ghi chú, bỏ các dòng system như [Tên hiển thị], [Mô tả],
 * đồng thời loại bỏ dòng trùng lặp. Trả về ghi chú "thật" của user.
 */
function extractUserNote(noteStr) {
  if (!noteStr) return "";
  const lines = String(noteStr)
    .split(/\r?\n/)
    .map((l) => l.trim())
    .filter(Boolean);

  const cleaned = lines
    .filter(
      (line) =>
        !line.startsWith("[Tên hiển thị]") &&
        !line.startsWith("[Mô tả]")
    )
    .filter((line, idx, arr) => arr.indexOf(line) === idx);

  return cleaned.join("\n");
}

function toInputDateTime(v) {
  if (!v) return "";
  if (v instanceof Date) {
    const pad = (n) => (n < 10 ? "0" + n : "" + n);
    return (
      v.getFullYear() + "-" +
      pad(v.getMonth() + 1) + "-" +
      pad(v.getDate()) + "T" +
      pad(v.getHours()) + ":" +
      pad(v.getMinutes())
    );
  }
  const s = String(v).replace(" ", "T");
  const [d, t = "00:00"] = s.split("T");
  const hhmm = t.slice(0, 5);
  return `${d}T${hhmm}`;
}

// datetime-local -> "YYYY-MM-DD HH:MM:SS"
function normalizeDateTimeInput(v) {
  if (!v) return "";
  const s = String(v);
  if (s.includes("T")) {
    let [d, t] = s.split("T");
    if (!t) t = "00:00";
    if (t.length === 5) t += ":00";
    return `${d} ${t}`;
  }
  return s;
}

// Hiển thị dd/mm/yyyy HH:MM
function formatDateTimeDisplay(str) {
  if (!str) return "—";
  const s = String(str).replace(" ", "T");
  const d = new Date(s);
  if (isNaN(d.getTime())) return str;

  const pad = (n) => (n < 10 ? "0" + n : "" + n);
  const day = pad(d.getDate());
  const month = pad(d.getMonth() + 1);
  const year = d.getFullYear();
  const hour = pad(d.getHours());
  const minute = pad(d.getMinutes());

  return `${day}/${month}/${year} ${hour}:${minute}`;
}

/* =================== Khởi tạo =================== */
document.addEventListener("DOMContentLoaded", () => {
  bindTopToolbar();
  bindSidebarFilters();
  bindTableActions();
  bindFormModal();
  autoInitFormDefaults();

  // Đồng bộ UI filter lần đầu
  syncSidebarStatus(voucherState.status);
  syncSidebarScope(voucherState.scope);

  loadVouchers();
});

/* =================== Toolbar phía trên =================== */
function bindTopToolbar() {
  const searchInput = document.getElementById("search-input");
  const statusFilter = document.getElementById("status-filter");
  const scopeFilter = document.getElementById("scope-filter");
  const sortSelect = document.getElementById("sort-select");
  const prevBtn = document.getElementById("prev-page");
  const nextBtn = document.getElementById("next-page");

  if (searchInput) {
    searchInput.addEventListener(
      "input",
      debounce((e) => {
        voucherState.search = e.target.value.trim();
        voucherState.page = 1;
        loadVouchers();
      }, 400)
    );
  }

  if (statusFilter) {
    // Set mặc định theo state
    statusFilter.value = voucherState.status === "all" ? "" : voucherState.status;

    statusFilter.addEventListener("change", (e) => {
      const v = e.target.value || "all";
      voucherState.status = v;
      syncSidebarStatus(v);
      voucherState.page = 1;
      loadVouchers();
    });
  }

  if (scopeFilter) {
    // Cho cả Admin & Shop chọn phạm vi, backend tự giới hạn cho Shop
    scopeFilter.value = voucherState.scope === "all" ? "" : voucherState.scope;

    scopeFilter.addEventListener("change", (e) => {
      const v = e.target.value || "all";
      voucherState.scope = v;
      syncSidebarScope(v);
      voucherState.page = 1;
      loadVouchers();
    });
  }

  if (sortSelect) {
    if (voucherState.sort) {
      sortSelect.value = voucherState.sort;
    } else {
      voucherState.sort = sortSelect.value || "CreatedAt|DESC";
    }

    sortSelect.addEventListener("change", () => {
      voucherState.sort = sortSelect.value || "CreatedAt|DESC";
      voucherState.page = 1;
      loadVouchers();
    });
  }

  if (prevBtn) {
    prevBtn.addEventListener("click", () => {
      if (voucherState.page > 1) {
        voucherState.page--;
        loadVouchers();
      }
    });
  }

  if (nextBtn) {
    nextBtn.addEventListener("click", () => {
      voucherState.page++;
      loadVouchers();
    });
  }
}

/* =================== Sidebar filter (pill) =================== */
function bindSidebarFilters() {
  const container = document.querySelector(".admin-filters");
  if (!container) return;

  const statusPills = container.querySelectorAll(".filter-pill[data-filter]");
  const scopePills = container.querySelectorAll(".filter-pill[data-scope]");

  // Status pills
  statusPills.forEach((pill) => {
    pill.addEventListener("click", () => {
      const status = pill.dataset.filter || "all";
      voucherState.status = status === "all" ? "all" : status;

      syncSidebarStatus(voucherState.status);

      const statusSelect = document.getElementById("status-filter");
      if (statusSelect) {
        statusSelect.value = status === "all" ? "" : status;
      }

      voucherState.page = 1;
      loadVouchers();
    });
  });

  // Scope pills
  scopePills.forEach((pill) => {
    pill.addEventListener("click", () => {
      const scope = pill.dataset.scope || "all";
      voucherState.scope = scope === "all" ? "all" : scope;

      syncSidebarScope(voucherState.scope);

      const scopeSelect = document.getElementById("scope-filter");
      if (scopeSelect) {
        scopeSelect.value = scope === "all" ? "" : scope;
      }

      voucherState.page = 1;
      loadVouchers();
    });
  });

  // Dọn class cũ is-scope-active (để tránh 2 nút cùng sáng)
  scopePills.forEach((p) => p.classList.remove("is-scope-active"));
}

function syncSidebarStatus(status) {
  const pills = document.querySelectorAll(".admin-filters .filter-pill[data-filter]");
  pills.forEach((p) => {
    const v = p.dataset.filter || "all";
    if ((status === "all" && v === "all") || (status !== "all" && v === status)) {
      p.classList.add("is-active");
    } else {
      p.classList.remove("is-active");
    }
  });
}

function syncSidebarScope(scope) {
  const pills = document.querySelectorAll(".admin-filters .filter-pill[data-scope]");
  pills.forEach((p) => {
    const v = p.dataset.scope || "all";
    const isActive =
      (scope === "all" && v === "all") || (scope !== "all" && v === scope);
    if (isActive) {
      p.classList.add("is-active");
      p.classList.remove("is-scope-active");
    } else {
      p.classList.remove("is-active", "is-scope-active");
    }
  });
}

/* =================== Load danh sách voucher =================== */
async function loadVouchers() {
  const tbody = document.getElementById("voucher-rows");
  const emptyState = document.getElementById("voucher-empty");
  const toolbarResult = document.getElementById("toolbar-result");

  if (tbody) {
    tbody.innerHTML =
      '<tr><td colspan="9" style="padding:10px;text-align:center;">Đang tải dữ liệu...</td></tr>';
  }
  if (emptyState) emptyState.style.display = "none";
  if (toolbarResult) toolbarResult.textContent = "Đang tải dữ liệu...";

  const params = new URLSearchParams();
  params.set("page", voucherState.page);
  params.set("per_page", voucherState.perPage);

  if (voucherState.status !== "all") {
    params.set("status", voucherState.status);
  }
  if (voucherState.scope !== "all") {
    params.set("scope", voucherState.scope);
  }
  if (voucherState.search) {
    params.set("search", voucherState.search);
  }
  if (voucherState.sort) {
    params.set("sort", voucherState.sort);
  }

  try {
    const res = await fetch(`${VOUCHER_API_BASE}/list.php?${params.toString()}`, {
      credentials: "include"
    });
    const data = await res.json();

    if (!data.success) {
      voucherToast(data.error || "Không tải được danh sách voucher", "error");
      if (tbody) {
        tbody.innerHTML =
          '<tr><td colspan="9" style="padding:10px;text-align:center;">Lỗi tải dữ liệu.</td></tr>';
      }
      if (toolbarResult) toolbarResult.textContent = "Lỗi tải dữ liệu.";
      return;
    }

    const items = data.items || [];
    voucherCache = {};
    items.forEach((v) => {
      if (v.VoucherID != null) {
        voucherCache[v.VoucherID] = v;
      }
    });

    renderVoucherTable(items, data);
    updateStats(data);
    updateToolbarResult(data, items.length);
  } catch (err) {
    console.error(err);
    voucherToast("Lỗi kết nối máy chủ.", "error");
    if (tbody) {
      tbody.innerHTML =
        '<tr><td colspan="9" style="padding:10px;text-align:center;">Không thể kết nối máy chủ.</td></tr>';
    }
    if (toolbarResult) toolbarResult.textContent = "Không thể kết nối máy chủ.";
  }
}

/* =================== Render bảng =================== */
function renderVoucherTable(items, meta) {
  const tbody = document.getElementById("voucher-rows");
  const emptyState = document.getElementById("voucher-empty");
  const pageInfo = document.getElementById("page-info");
  const prevBtn = document.getElementById("prev-page");
  const nextBtn = document.getElementById("next-page");

  if (!tbody) return;

  if (!items.length) {
    tbody.innerHTML =
      '<tr><td colspan="9" style="padding:10px;text-align:center;">Không có dữ liệu phù hợp.</td></tr>';
    if (emptyState) emptyState.style.display = "block";
  } else {
    if (emptyState) emptyState.style.display = "none";

    tbody.innerHTML = items
      .map((v) => {
        const id = v.VoucherID;
        const code = escapeHtml(v.Code);
        const name = v.Name ? escapeHtml(v.Name) : "";

        // Dùng extractUserNote để lấy ghi chú "thật" từ Note system
        const rawUserNote = extractUserNote(v.Note);
        const noteEscaped = rawUserNote ? escapeHtml(rawUserNote) : "";
        const noteInline = noteEscaped ? noteEscaped.replace(/\n/g, " · ") : "";

        const scopeText = v.Scope === "system" ? "Mã hệ thống" : "Mã shop";
        const shopName = v.ShopName ? escapeHtml(v.ShopName) : "";

        const discountText = buildDiscountLabel(v);
        const minOrderText = formatCurrency(v.MinOrderAmount || 0) + " đ";
        const timeText =
          formatDateTimeDisplay(v.StartDate) +
          " – " +
          formatDateTimeDisplay(v.EndDate);
        const usageText = buildUsageLabel(v);
        const status = v.Status || "inactive";

        const statusBadge =
          status === "active"
            ? '<span class="badge badge-active">Đang hoạt động</span>'
            : '<span class="badge badge-inactive">Ngừng</span>';

        const canEdit =
          v.CanEdit === 1 ||
          v.CanEdit === "1" ||
          v.CanEdit === true;

        let actionsHtml = "";
        if (!canEdit) {
          actionsHtml =
            '<span class="small text-muted">Mã hệ thống (chỉ xem)</span>';
        } else {
          actionsHtml = `
            <button type="button" class="btn-link" data-action="edit" data-id="${id}">Sửa</button>
            <button type="button" class="btn-link" data-action="toggle" data-id="${id}">
              ${status === "active" ? "Tắt" : "Bật"}
            </button>
            <button type="button" class="btn-link danger" data-action="delete" data-id="${id}">
              Xoá
            </button>
          `;
        }

        return `
          <tr data-id="${id}">
            <td colspan="9">
              <article class="voucher-card">
                <div class="voucher-card-header">
                  <div class="voucher-card-left">
                    <div class="voucher-card-title-row">
                      <span class="voucher-code">${code}</span>
                      <span class="badge badge-scope">${scopeText}</span>
                      ${
                        v.Scope === "shop" && shopName
                          ? `<span class="badge badge-shop">${shopName}</span>`
                          : ""
                      }
                    </div>
                    ${
                      noteInline || name
                        ? `<div class="small text-muted voucher-meta ellipsis" title="${noteInline || name}">
                             ${noteInline || name}
                           </div>`
                        : ""
                    }
                  </div>
                  <div class="voucher-card-right">
                    ${statusBadge}
                  </div>
                </div>

                <div class="voucher-card-body">
                  <div class="voucher-card-col">
                    <div class="cell-label">Hình thức</div>
                    <div class="cell-value">${
                      v.DiscountType === "percent"
                        ? "% đơn hàng"
                        : "Số tiền cố định"
                    }</div>
                  </div>

                  <div class="voucher-card-col">
                    <div class="cell-label">Giá trị</div>
                    <div class="cell-value">${discountText}</div>
                  </div>

                  <div class="voucher-card-col">
                    <div class="cell-label">Đơn tối thiểu</div>
                    <div class="cell-value">${minOrderText}</div>
                  </div>

                  <div class="voucher-card-col">
                    <div class="cell-label">Hiệu lực</div>
                    <div class="cell-value cell-value-muted">${timeText}</div>
                  </div>

                  <div class="voucher-card-col">
                    <div class="cell-label">Lượt dùng</div>
                    <div class="cell-value">${usageText}</div>
                  </div>
                </div>

                <div class="voucher-card-footer">
                  <div class="voucher-card-note">
                    ${
                      noteInline
                        ? `<span class="cell-label">Ghi chú</span>
                           <span class="cell-value-muted">${noteInline}</span>`
                        : ""
                    }
                  </div>
                  <div class="voucher-card-actions">
                    ${actionsHtml}
                  </div>
                </div>
              </article>
            </td>
          </tr>
        `;
      })
      .join("");
  }

  // Cập nhật thông tin trang + disable nút prev/next
  if (pageInfo && meta) {
    const total = meta.total || 0;
    let page = meta.page || voucherState.page;
    const perPage = meta.per_page || voucherState.perPage;
    const totalPages = Math.max(1, Math.ceil(total / perPage));

    if (page > totalPages) page = totalPages;
    voucherState.page = page;

    pageInfo.textContent = `Trang ${page} / ${totalPages}`;

    if (prevBtn) prevBtn.disabled = page <= 1;
    if (nextBtn) nextBtn.disabled = page >= totalPages;
  }
}


function buildDiscountLabel(v) {
  const type = (v.DiscountType || "").toLowerCase();
  const val = parseFloat(v.DiscountValue || 0);
  if (!val) return "—";
  if (type === "percent") {
    let txt = (Math.round(val * 100) / 100).toString().replace(/\.0+$/, "");
    let max = "";
    if (v.MaxDiscountAmount != null && v.MaxDiscountAmount > 0) {
      max =
        " (tối đa " +
        formatCurrency(v.MaxDiscountAmount || 0) +
        " đ)";
    }
    return `${txt}%${max}`;
  } else {
    return formatCurrency(val) + " đ";
  }
}

function buildUsageLabel(v) {
  const used = v.UsedCount != null ? v.UsedCount : 0;
  const limitTotal = v.UsageLimitTotal;
  const limitUser = v.UsageLimitPerUser;

  const parts = [];
  if (limitTotal) {
    parts.push(`Tổng: ${used}/${limitTotal}`);
  } else {
    parts.push(`Đã dùng: ${used}`);
  }

  if (limitUser) {
    parts.push(`Tối đa / người: ${limitUser}`);
  }

  return parts.join(" • ") || "—";
}

/* =================== Stats + toolbar text =================== */
function updateStats(meta) {
  const totalEl = document.getElementById("stat-total-vouchers");
  const activeEl = document.getElementById("stat-active-vouchers");
  if (!meta) return;

  let total = 0;
  let active = 0;

  // Nếu là Shop, ưu tiên dùng thống kê riêng của shop
  if (
    currentRole === "Shop" &&
    typeof meta.shop_total === "number" &&
    meta.shop_total >= 0
  ) {
    total = meta.shop_total || 0;
    active = meta.shop_active || 0;
  } else {
    total = meta.total || 0;
    if (Array.isArray(meta.items)) {
      active = meta.items.filter((v) => v.Status === "active").length;
    }
  }

  if (totalEl) totalEl.textContent = total;
  if (activeEl) activeEl.textContent = active;
}

function updateToolbarResult(meta, renderedCount) {
  const el = document.getElementById("toolbar-result");
  if (!el || !meta) return;

  const total = meta.total || 0;
  const page = meta.page || voucherState.page;
  const perPage = meta.per_page || voucherState.perPage;

  if (!renderedCount) {
    el.textContent = "Không tìm thấy mã giảm giá phù hợp với bộ lọc hiện tại.";
    return;
  }

  const startIndex = total === 0 ? 0 : (page - 1) * perPage + 1;
  const endIndex = total === 0 ? 0 : startIndex + renderedCount - 1;

  let text = `Hiển thị ${startIndex}-${endIndex} / tổng ${total} mã`;

  if (voucherState.status === "active") {
    text += " • Lọc: Đang hoạt động";
  } else if (voucherState.status === "inactive") {
    text += " • Lọc: Ngừng hoạt động";
  }

  if (voucherState.scope === "system") {
    text += " • Phạm vi: Mã hệ thống";
  } else if (voucherState.scope === "shop") {
    text += " • Phạm vi: Mã shop";
  }

  el.textContent = text;
}

/* =================== Hành động trên bảng =================== */
function bindTableActions() {
  const tbody = document.getElementById("voucher-rows");
  if (!tbody) return;

  tbody.addEventListener("click", (e) => {
    const btn = e.target.closest("button[data-action]");
    if (!btn) return;

    const id = parseInt(btn.dataset.id, 10);
    const action = btn.dataset.action;

    if (!id || !action) return;

    if (action === "edit") {
      const v = voucherCache[id];
      openVoucherForm("edit", v);
    } else if (action === "toggle") {
      toggleVoucherStatus(id);
    } else if (action === "delete") {
      deleteVoucher(id);
    }
  });
}

async function toggleVoucherStatus(id, desiredStatus = null) {
  if (!desiredStatus && !confirm("Bạn chắc chắn muốn bật/tắt voucher này?")) {
    return;
  }

  const payload = { VoucherID: id };
  if (desiredStatus) payload.Status = desiredStatus;

  try {
    const res = await fetch(`${VOUCHER_API_BASE}/toggle_status.php`, {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      credentials: "include",
      body: JSON.stringify(payload)
    });
    const data = await res.json();
    if (!data.success) {
      voucherToast(data.error || "Không cập nhật được trạng thái.", "error");
      return;
    }
    voucherToast("Đã cập nhật trạng thái mã giảm giá.", "success");
    loadVouchers();
  } catch (err) {
    console.error(err);
    voucherToast("Lỗi kết nối máy chủ.", "error");
  }
}

async function deleteVoucher(id) {
  if (!confirm("Bạn chắc chắn muốn xoá voucher này?")) return;

  try {
    const res = await fetch(`${VOUCHER_API_BASE}/delete.php`, {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      credentials: "include",
      body: JSON.stringify({ VoucherID: id })
    });
    const data = await res.json();
    if (!data.success) {
      voucherToast(data.error || "Không xoá được voucher.", "error");
      return;
    }
    voucherToast("Đã xoá voucher.", "success");
    loadVouchers();
  } catch (err) {
    console.error(err);
    voucherToast("Lỗi kết nối máy chủ.", "error");
  }
}

/* =================== Modal + form =================== */

function bindFormModal() {
  const modal = document.getElementById("voucher-form-modal");
  const form = document.getElementById("voucher-form");
  if (!modal || !form) return;

  form.addEventListener("submit", onVoucherFormSubmit);

  modal.addEventListener("click", (e) => {
    if (e.target === modal) {
      closeVoucherForm();
    }
  });

  const typeSelect = document.getElementById("voucher-discount-type");
  if (typeSelect) {
    typeSelect.addEventListener("change", () => {
      const unit = document.getElementById("suffix-unit");
      const groupMax = document.getElementById("group-max-discount");
      if (typeSelect.value === "percent") {
        if (unit) unit.textContent = "%";
        if (groupMax) groupMax.style.display = "";
      } else {
        if (unit) unit.textContent = "đ";
        if (groupMax) groupMax.style.display = "none";
      }
    });
  }
}

// dùng trong onload để set mặc định thời gian form tạo
function autoInitFormDefaults() {
  const startInput = document.getElementById("voucher-start");
  const endInput = document.getElementById("voucher-end");
  if (startInput && !startInput.value) {
    const now = new Date();
    startInput.value = toInputDateTime(now);
  }
  if (endInput && !endInput.value) {
    const now = new Date();
    const oneWeek = new Date(now.getTime() + 7 * 86400000);
    endInput.value = toInputDateTime(oneWeek);
  }
}

/* ====== Các hàm global để HTML gọi ====== */
window.openVoucherForm = function (mode, voucherObj) {
  const modal = document.getElementById("voucher-form-modal");
  const titleEl = document.getElementById("voucher-form-title");
  const form = document.getElementById("voucher-form");
  if (!modal || !form || !titleEl) return;

  form.reset();
  currentMode = mode === "edit" ? "edit" : "create";

  const idInput = document.getElementById("voucher-id");
  if (idInput) idInput.value = "";

  form.dataset.originalStatus = "active";

  if (currentMode === "create") {
    titleEl.textContent = "Tạo mã giảm giá";
    const startInput = document.getElementById("voucher-start");
    const endInput = document.getElementById("voucher-end");
    if (startInput && !startInput.value) {
      const now = new Date();
      startInput.value = toInputDateTime(now);
    }
    if (endInput && !endInput.value) {
      const now = new Date();
      const week = new Date(now.getTime() + 7 * 86400000);
      endInput.value = toInputDateTime(week);
    }

    const statusSelect = document.getElementById("voucher-status");
    if (statusSelect) statusSelect.value = "active";

    const typeSelect = document.getElementById("voucher-discount-type");
    if (typeSelect) typeSelect.value = "percent";
    const unit = document.getElementById("suffix-unit");
    if (unit) unit.textContent = "%";
    const groupMax = document.getElementById("group-max-discount");
    if (groupMax) groupMax.style.display = "";

  } else if (voucherObj && typeof voucherObj === "object") {
    titleEl.textContent = "Sửa mã giảm giá";
    fillFormWithVoucher(voucherObj);
  }

  modal.style.display = "flex";
  document.body.style.overflow = "hidden";
};

window.closeVoucherForm = function () {
  const modal = document.getElementById("voucher-form-modal");
  if (!modal) return;
  modal.style.display = "none";
  document.body.style.overflow = "";
};

function fillFormWithVoucher(v) {
  const form = document.getElementById("voucher-form");
  if (!form) return;

  const setVal = (id, value) => {
    const el = document.getElementById(id);
    if (el) el.value = value != null ? String(value) : "";
  };

  setVal("voucher-id", v.VoucherID);
  setVal("voucher-code", v.Code || "");
  setVal("voucher-discount-type", v.DiscountType || "percent");
  setVal("voucher-discount-value", v.DiscountValue || "");
  setVal(
    "voucher-max-discount",
    v.MaxDiscountAmount != null ? v.MaxDiscountAmount : ""
  );
  setVal(
    "voucher-min-order",
    v.MinOrderAmount != null ? v.MinOrderAmount : ""
  );
  setVal("voucher-start", toInputDateTime(v.StartDate));
  setVal("voucher-end", toInputDateTime(v.EndDate));
  setVal(
    "voucher-usage-total",
    v.UsageLimitTotal != null ? v.UsageLimitTotal : ""
  );
  setVal(
    "voucher-usage-user",
    v.UsageLimitPerUser != null ? v.UsageLimitPerUser : ""
  );

  // Chỉ đổ ghi chú "thật" của user, bỏ [Tên hiển thị], [Mô tả]
  setVal("voucher-note", extractUserNote(v.Note) || "");

  const statusSelect = document.getElementById("voucher-status");
  if (statusSelect) {
    statusSelect.value = v.Status || "active";
  }

  form.dataset.originalStatus = v.Status || "active";

  const typeSelect = document.getElementById("voucher-discount-type");
  const unit = document.getElementById("suffix-unit");
  const groupMax = document.getElementById("group-max-discount");
  if (typeSelect && unit && groupMax) {
    if ((v.DiscountType || "").toLowerCase() === "fixed") {
      typeSelect.value = "fixed";
      unit.textContent = "đ";
      groupMax.style.display = "none";
    } else {
      typeSelect.value = "percent";
      unit.textContent = "%";
      groupMax.style.display = "";
    }
  }

  // Scope: với Shop => cố định "shop"
  const scopeEl = document.getElementById("voucher-scope");
  if (scopeEl) {
    if (currentRole === "Shop") {
      scopeEl.value = "shop";
    } else {
      scopeEl.value = v.Scope || "system";
    }
  }
}

/* =================== Submit form create / edit =================== */
async function onVoucherFormSubmit(e) {
  e.preventDefault();
  const form = e.target;
  const submitBtn = document.getElementById("voucher-form-submit");

  const payload = buildPayloadFromForm(form);
  if (!payload) return;

  const isEdit = currentMode === "edit" && payload.VoucherID > 0;
  const url = isEdit
    ? `${VOUCHER_API_BASE}/update.php`
    : `${VOUCHER_API_BASE}/create.php`;

  const newStatusEl = document.getElementById("voucher-status");
  const newStatus = newStatusEl ? newStatusEl.value : "active";
  const originalStatus = form.dataset.originalStatus || "active";

  try {
    if (submitBtn) {
      submitBtn.disabled = true;
      submitBtn.dataset.originalText = submitBtn.textContent;
      submitBtn.textContent = isEdit ? "Đang cập nhật..." : "Đang tạo...";
    }

    const res = await fetch(url, {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      credentials: "include",
      body: JSON.stringify(payload)
    });
    const data = await res.json();

    if (!data.success) {
      voucherToast(data.error || "Lưu voucher thất bại.", "error");
      return;
    }

    // Nếu tạo mới & chọn trạng thái khác active => gọi toggle_status
    if (!isEdit && newStatus === "inactive" && data.voucher_id) {
      await toggleVoucherStatus(data.voucher_id, "inactive");
    }

    // Nếu sửa & status thay đổi => gọi toggle_status với Status rõ ràng
    if (isEdit && newStatus !== originalStatus && payload.VoucherID) {
      await toggleVoucherStatus(payload.VoucherID, newStatus);
    }

    voucherToast(
      data.message ||
        (isEdit ? "Cập nhật voucher thành công." : "Tạo voucher thành công."),
      "success"
    );
    closeVoucherForm();
    loadVouchers();
  } catch (err) {
    console.error(err);
    voucherToast("Lỗi kết nối máy chủ.", "error");
  } finally {
    if (submitBtn) {
      submitBtn.disabled = false;
      if (submitBtn.dataset.originalText) {
        submitBtn.textContent = submitBtn.dataset.originalText;
        delete submitBtn.dataset.originalText;
      }
    }
  }
}

function buildPayloadFromForm(form) {
  const get = (id) => {
    const el = document.getElementById(id);
    return el ? el.value : "";
  };

  const voucherId = parseInt(get("voucher-id"), 10) || 0;
  const code = get("voucher-code").trim().toUpperCase();
  const discType = get("voucher-discount-type") || "percent";
  const discValueStr = get("voucher-discount-value").trim();
  const maxDiscStr = get("voucher-max-discount").trim();
  const minOrderStr = get("voucher-min-order").trim();
  const start = normalizeDateTimeInput(get("voucher-start"));
  const end = normalizeDateTimeInput(get("voucher-end"));
  const limitTotalStr = get("voucher-usage-total").trim();
  const limitUserStr = get("voucher-usage-user").trim();
  const note = get("voucher-note").trim();
  const status = get("voucher-status") || "active";

  let scope = "shop";
  const scopeEl = document.getElementById("voucher-scope");
  if (scopeEl) {
    scope = scopeEl.value || "shop";
  }

  if (!code) {
    voucherToast("Mã voucher không được để trống.", "error");
    return null;
  }

  const discValue = parseFloat(discValueStr);
  if (!discValueStr || isNaN(discValue) || discValue <= 0) {
    voucherToast("Giá trị giảm phải lớn hơn 0.", "error");
    return null;
  }

  if (discType === "percent" && discValue > 100) {
    voucherToast("Giảm theo % không được lớn hơn 100%.", "error");
    return null;
  }

  if (!start || !end) {
    voucherToast("Vui lòng chọn thời gian hiệu lực.", "error");
    return null;
  }

  const startDateObj = new Date(start.replace(" ", "T"));
  const endDateObj = new Date(end.replace(" ", "T"));
  if (isNaN(startDateObj.getTime()) || isNaN(endDateObj.getTime())) {
    voucherToast("Thời gian hiệu lực không hợp lệ.", "error");
    return null;
  }
  if (startDateObj >= endDateObj) {
    voucherToast("Thời gian kết thúc phải sau thời gian bắt đầu.", "error");
    return null;
  }

  const payload = {
    Code: code,
    // Backend đang yêu cầu Name & Description, mình dùng code + note làm mặc định.
    Name: code,
    Description: note,
    DiscountType: discType,
    DiscountValue: discValue,
    MaxDiscountAmount: maxDiscStr === "" ? "" : maxDiscStr,
    MinOrderAmount: minOrderStr === "" ? "0" : minOrderStr,
    StartDate: start,
    EndDate: end,
    UsageLimitTotal: limitTotalStr === "" ? "" : limitTotalStr,
    UsageLimitPerUser: limitUserStr === "" ? "" : limitUserStr,
    Note: note
  };

  if (currentRole === "Shop") {
    payload.Scope = "shop";
    payload.ShopID = currentUserId; // backend cũng tự lấy theo session
  } else {
    payload.Scope = scope || "system";
    if (payload.Scope === "shop") {
      payload.ShopID = currentUserId || "";
    }
  }

  if (voucherId > 0) {
    payload.VoucherID = voucherId;
  }

  // status không dùng trong create/update backend, nhưng ta trả về để form biết
  payload.Status = status;

  return payload;
}
