let selectedPond = null;

/* ========= Khởi động ========= */
document.addEventListener("DOMContentLoaded", () => {
  openPondSelectModal();
  document.getElementById("water-form").onsubmit = submitWaterForm;
  document.getElementById("pond-modal-close").onclick = () => {
    closePondSelectModal();
    if (!selectedPond) renderEmptyState();
  };
});

/* ========= Modal chọn hồ ========= */
async function openPondSelectModal() {
  const modal = document.getElementById("pond-select-modal");
  const list = document.getElementById("pond-card-list");
  modal.style.display = "flex";
  list.innerHTML = "<p>Đang tải hồ...</p>";
  try {
    const res = await fetch(
      "/HeThongChamSocCaKoi/backend/api/customer/ponds/list.php"
    );
    const ponds = await res.json();
    if (ponds.error) throw new Error(ponds.error);
    if (!ponds.length) {
      list.innerHTML = "<p>Chưa có hồ nào.</p>";
      return;
    }
    list.innerHTML = ponds
      .map(
        (p) => `
      <div class="pond-card-select" onclick="selectPond(${p.PondID}, '${escapeHtml(
          p.PondName
        )}')">
        <img src="${
          p.ImageURL || "/HeThongChamSocCaKoi/assets/img/no-pond.jpg"
        }" alt="">
        <h4>${escapeHtml(p.PondName)}</h4>
      </div>`
      )
      .join("");
  } catch (e) {
    list.innerHTML = `<p>Lỗi tải dữ liệu: ${e.message}</p>`;
  }
}
function selectPond(id, name) {
  selectedPond = id;
  localStorage.setItem("selectedPond", id);
  closePondSelectModal();
  loadWaterTable();
}
function closePondSelectModal() {
  document.getElementById("pond-select-modal").style.display = "none";
}

/* ========= Form thêm/sửa ========= */
function openWaterForm(mode, rec = {}) {
  const modal = document.getElementById("water-form-modal");
  const form = document.getElementById("water-form");
  modal.style.display = "flex";
  form.reset();
  form.mode = mode;
  document.getElementById("water-form-title").innerText =
    mode === "add" ? "Thêm thông số" : "Cập nhật thông số";

  if (mode === "edit") {
    Object.keys(rec).forEach(
      (k) => form.elements[k] && (form.elements[k].value = rec[k])
    );
    if (rec.RecordedAt && rec.RecordedAt.indexOf(" ") > 0) {
      form.elements["RecordedAt"].value = rec.RecordedAt.replace(" ", "T").slice(
        0,
        16
      );
    }
    form.elements["ParameterID"].value = rec.ParameterID || "";
  }
}
function closeWaterForm() {
  document.getElementById("water-form-modal").style.display = "none";
}
async function submitWaterForm(e) {
  e.preventDefault();
  if (!selectedPond) return alert("Vui lòng chọn hồ trước!");
  const form = e.target;
  const fd = new FormData(form);
  fd.append("PondID", selectedPond);

  const url =
    form.mode === "edit"
      ? "/HeThongChamSocCaKoi/backend/api/customer/water_params/edit.php"
      : "/HeThongChamSocCaKoi/backend/api/customer/water_params/add.php";

  try {
    const res = await fetch(url, { method: "POST", body: fd });
    const data = await res.json();
    if (data.success) {
      closeWaterForm();
      loadWaterTable();
    } else alert(data.error || "Có lỗi xảy ra!");
  } catch (err) {
    alert("Lỗi: " + err.message);
  }
}

/* ========= Tải & render dữ liệu ========= */
async function loadWaterTable() {
  const container = document.getElementById("water-table");
  if (!selectedPond) return renderEmptyState();

  try {
    const res = await fetch(
      `/HeThongChamSocCaKoi/backend/api/customer/water_params/list.php?pond=${selectedPond}`
    );
    let data = await res.json();
    if (data.error) throw new Error(data.error);
    if (Array.isArray(data)) {
      data = data.filter((r) => String(r.PondID) === String(selectedPond));
    }

    // Header giữ nút đúng vị trí
    let html = `
      <div class="table-header">
        <h2>Thông số nước</h2>
        <div class="table-actions">
          <button class="add-link" onclick="openWaterForm('add')">+ Ghi thông số</button>
          <button class="switch-btn" onclick="openPondSelectModal()">🔁 Đổi hồ</button>
        </div>
      </div>`;

    if (!data.length) {
      container.innerHTML =
        html + emptyBlock("Bạn chưa nhập thông số nước cho hồ này.");
      return;
    }

    html += `<div class="water-grid">`;
    data.forEach((r, idx) => {
      const alert = checkAlert(r);
      const lines = renderParamGrid(r);
      html += `
      <div class="water-card ${alert.level}" style="animation-delay:${idx * 80}ms">
        <div class="pond-actions">
          <button class="action-btn action-edit" onclick='openWaterForm("edit", ${JSON.stringify(
            r
          )})'><span class="material-icons">edit</span></button>
          <button class="action-btn action-delete" onclick="if(confirm('Xoá bản ghi này?')) window.location.href='/HeThongChamSocCaKoi/backend/api/customer/water_params/delete.php?id=${
            r.ParameterID
          }'"><span class="material-icons">delete</span></button>
        </div>
        <h3>${escapeHtml(r.PondName || "Hồ cá")} <small>${
        r.RecordedAt ? r.RecordedAt.slice(0, 16) : ""
      }</small></h3>
        ${lines}
        ${alert.msg ? `<div class="alert-box">${alert.msg}</div>` : ""}
      </div>`;
    });
    html += `</div>`;
    container.innerHTML = html;

    // ========== Hiệu ứng xuất hiện và fix hover bị nuốt ==========
    const cards = document.querySelectorAll(".water-card");

    // Mượt xuất hiện
    requestAnimationFrame(() => {
      cards.forEach((el) => (el.style.opacity = 1));
    });

    // Sau khi animation fadeSlideUp kết thúc (~0.3s), tắt animation để hover hoạt động
    setTimeout(() => {
      cards.forEach((el) => el.style.animation = "none");
    }, 300);
    // =============================================================

  } catch (e) {
    container.innerHTML = `<p style="color:#d32f2f">Lỗi: ${e.message}</p>`;
  }
}

/* ========= Render grid thông số ========= */
function renderParamGrid(r) {
  const ph = cls(r.pH, 7, 7.5, false);
  const temp = cls(r.Temperature, 20, 28, false);
  const nh3 = cls(r.Ammonia, 0, 0.1, true);
  const no2 = cls(r.Nitrite, 0, 0.05, true);
  const no3 = cls(r.Nitrate, 0, 50, true);
  const oxy = cls(r.Oxygen, 6, 999, false);

  return `
  <div class="param-grid">
    <p class="param ${ph}"><b>pH:</b> ${fmt(r.pH)}</p>
    <p class="param ${oxy}"><b>Oxygen:</b> ${fmt(r.Oxygen)} mg/L</p>

    <p class="param ${temp}"><b>Temperature:</b> ${fmt(r.Temperature)} °C</p>
    <p class="param ${no2}"><b>Nitrite:</b> ${fmt(r.Nitrite)} mg/L</p>

    <p class="param ${no3}"><b>Nitrate:</b> ${fmt(r.Nitrate)} mg/L</p>
    <p class="param ${cls(r.Phosphate, 0, 0.5, true)}"><b>Phosphate:</b> ${fmt(r.Phosphate)} mg/L</p>

    <p class="param ${cls(r.CH, 5, 8, false)}"><b>KH (°dKH):</b> ${fmt(r.CH)}</p>
    <p class="param ${cls(r.Hardness, 8, 12, false)}"><b>GH (°dGH):</b> ${fmt(r.Hardness || r.GH)}</p>

    <p class="param ${cls(r.CO2, 0, 15, true)}"><b>CO₂:</b> ${fmt(r.CO2)} mg/L</p>
    <p class="param ${cls(r.Salt, 0, 0.5, true)}"><b>Salt:</b> ${fmt(r.Salt)} %</p>

    <p class="param"><b>Ghi chú:</b> ${fmt(r.Note)}</p>
  </div>`;
}


/* ========= Empty state ========= */
function renderEmptyState() {
  const container = document.getElementById("water-table");
  container.innerHTML = `
    <div class="empty-wrap">
      ${emptySVG()}
      <h3>Vui lòng chọn hồ để xem</h3>
      <button class="switch-btn" onclick="openPondSelectModal()">Chọn hồ</button>
    </div>
  `;
}
function emptyBlock(msg) {
  return `
    <div class="empty-wrap">
      ${emptySVG()}
      <p>${msg || "Chưa có dữ liệu cho hồ này"}</p>
      <div>
        <button class="add-link" onclick="openWaterForm('add')">+ Ghi thông số</button>
        <button class="switch-btn" onclick="openPondSelectModal()">🔁 Đổi hồ</button>
      </div>
    </div>
  `;
}
function emptySVG() {
  return `
  <svg width="160" height="120" viewBox="0 0 640 480" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
    <rect x="20" y="60" width="600" height="280" rx="24" fill="#f5f7fb" stroke="#dfe3ea"/>
    <circle cx="180" cy="200" r="56" fill="#e6f4ff"/>
    <circle cx="300" cy="210" r="36" fill="#e6f4ff"/>
    <circle cx="380" cy="190" r="44" fill="#e6f4ff"/>
    <rect x="240" y="260" width="240" height="24" rx="12" fill="#e9edf3"/>
  </svg>`;
}

/* ========= Helpers ========= */
function cls(value, min, max, onlyMax = false) {
  if (value === null || value === undefined || value === "") return "";
  const v = parseFloat(value);
  if (Number.isNaN(v)) return "";
  if (onlyMax) {
    if (v > max) return "bad";
    if (v > max * 0.8) return "warn";
    return "good";
  } else {
    if (v < min || v > max) return "bad";
    if (v < min * 0.97 || v > max * 1.03) return "warn";
    return "good";
  }
}
function checkAlert(r) {
  const arr = [r.pH, r.Temperature, r.Ammonia, r.Nitrite, r.Nitrate, r.Oxygen].map(
    (x) => parseFloat(x)
  );
  const bad = arr.some((v) => !isNaN(v) && (v > 80 || v < 4));
  return bad
    ? { level: "bad", msg: "⚠️ Thông số vượt giới hạn! Cần xử lý khẩn." }
    : { level: "good", msg: "" };
}
function fmt(v) {
  return v === null || v === undefined || v === "" ? "-" : v;
}
function escapeHtml(s) {
  return String(s).replace(
    /[&<>"']/g,
    (c) =>
      ({
        "&": "&amp;",
        "<": "&lt;",
        ">": "&gt;",
        '"': "&quot;",
        "'": "&#39;",
      }[c])
  );
}
