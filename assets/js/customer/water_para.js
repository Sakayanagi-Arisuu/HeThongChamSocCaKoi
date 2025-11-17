let selectedPond = null;

/* ========= Chuẩn & ngưỡng phân loại =========
   good: chuẩn lý tưởng
   warn: cần theo dõi
   bad : nguy hiểm
*/
const bands = {
  pH:        { good:[7.0,7.5], warn:[6.8,7.8], bad:[6.5,8.0] },            // <6.8/>7.5→warn, <6.5/>8.0→bad
  Temperature:{ good:[20,28],   warn:[18,30],  bad:[16,32] },               // °C
  Ammonia:   { good:[0,0.02],   warn:[0.02,0.1], bad:[0.1,Infinity] },      // mg/L
  Nitrite:   { good:[0,0.02],   warn:[0.02,0.05],bad:[0.05,Infinity] },     // mg/L
  Nitrate:   { good:[0,50],     warn:[50,100],  bad:[100,Infinity] },       // mg/L
  Oxygen:    { good:[6,Infinity], warn:[5,6],  bad:[-Infinity,5] },         // mg/L (>=6 good)
  CO2:       { good:[-Infinity,15], warn:[15,25], bad:[25,Infinity] },      // mg/L (<=15 good)
  Salt:      { good:[0,0.5],    warn:[0.5,0.7], bad:[0.7,Infinity] },       // %
  GH:        { good:[8,12],     warn:[6,14],   bad:[-Infinity,6,14,Infinity] }, // 2 biên ngoài good→warn, ngoài warn→bad
  KH:        { good:[5,8],      warn:[4,10],   bad:[-Infinity,4,10,Infinity] }
};

// --------- helpers cho phân loại ----------
function classOf(name, raw) {
  if (raw === null || raw === undefined || raw === '') return '';
  const v = parseFloat(raw); if (isNaN(v)) return '';
  const b = bands[name];
  if (!b) return '';
  // 2 biên (min-max)
  if (b.bad.length === 2) {
    // good trong [gmin,gmax]
    if (v >= b.good[0] && v <= b.good[1]) return 'good';
    // warn: trong [wmin,wmax] nhưng ngoài good
    if (v >= b.warn[0] && v <= b.warn[1]) return 'warn';
    // còn lại: bad
    return 'bad';
  }
  // 4 biên (dạng “kẹp ngoài” cho GH/KH)
  // good trong [gmin,gmax]
  if (v >= b.good[0] && v <= b.good[1]) return 'good';
  // warn nếu trong [wmin,wmax] nhưng ngoài good
  if (v >= b.warn[0] && v <= b.warn[1]) return 'warn';
  // ngoài warn => bad
  return 'bad';
}

function overallStatus(r){
  const states = [
    classOf('pH', r.pH),
    classOf('Temperature', r.Temperature),
    classOf('Ammonia', r.Ammonia),
    classOf('Nitrite', r.Nitrite),
    classOf('Nitrate', r.Nitrate),
    classOf('Oxygen', r.Oxygen),
    classOf('CO2', r.CO2),
    classOf('Salt', r.Salt),
    classOf('GH', r.Hardness || r.GH),
    classOf('KH', r.CH || r.KH)
  ];
  if (states.includes('bad'))  return {level:'bad',  msg:'⚠️ Thông số vượt giới hạn! Cần xử lý khẩn.'};
  if (states.includes('warn')) return {level:'warn', msg:'⚠️ Một số thông số cần theo dõi.'};
  return {level:'good', msg:''};
}

/* ========= Khởi động ========= */
document.addEventListener("DOMContentLoaded", () => {
  openPondSelectModal();
  document.getElementById("water-form").onsubmit = submitWaterForm;
  document.getElementById("pond-modal-close").onclick = () => {
    closePondSelectModal();
    if (!selectedPond) renderEmptyState();
  };

  // Overlay loader kiểu trang cart
  const loaderHTML = `
    <div id="ai-global-loading">
      <div class="ai-spinner-container">
        <div class="ai-spinner"></div>
        <div class="ai-logo-text">Koi<span>Care</span></div>
        <div class="ai-analyzing">Đang phân tích dữ liệu...</div>
      </div>
    </div>`;
  document.body.insertAdjacentHTML("beforeend", loaderHTML);
});

/* ========= Modal chọn hồ ========= */
async function openPondSelectModal() {
  const modal = document.getElementById("pond-select-modal");
  const list = document.getElementById("pond-card-list");
  modal.style.display = "flex";
  list.innerHTML = "<p>Đang tải hồ...</p>";
  try {
    const res = await fetch("/HeThongChamSocCaKoi/backend/api/customer/ponds/list.php");
    const ponds = await res.json();
    if (ponds.error) throw new Error(ponds.error);
    if (!ponds.length) { list.innerHTML = "<p>Chưa có hồ nào.</p>"; return; }
    list.innerHTML = ponds.map(p => `
      <div class="pond-card-select" onclick="selectPond(${p.PondID}, '${escapeHtml(p.PondName)}')">
        <img src="${p.ImageURL || "/HeThongChamSocCaKoi/assets/img/no-pond.jpg"}" alt="">
        <h4>${escapeHtml(p.PondName)}</h4>
      </div>`).join("");
  } catch (e) { list.innerHTML = `<p>Lỗi tải dữ liệu: ${e.message}</p>`; }
}
function selectPond(id) {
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
    Object.keys(rec).forEach(k => form.elements[k] && (form.elements[k].value = rec[k]));
    if (rec.RecordedAt && rec.RecordedAt.indexOf(" ") > 0) {
      form.elements["RecordedAt"].value = rec.RecordedAt.replace(" ", "T").slice(0, 16);
    }
    form.elements["ParameterID"].value = rec.ParameterID || "";
  } else {
    // mặc định thời điểm ghi = thời gian hiện tại (local)
    const recordedInput = form.elements["RecordedAt"];
    if (recordedInput) {
      const now = new Date();
      const tzOffset = now.getTimezoneOffset() * 60000;
      const localISO = new Date(now - tzOffset).toISOString().slice(0, 16);
      recordedInput.value = localISO;
    }
  }
}
function closeWaterForm() {
  document.getElementById("water-form-modal").style.display = "none";
}

/* ========= Gửi form ========= */
async function submitWaterForm(e) {
  e.preventDefault();
  if (!selectedPond) return alert("Vui lòng chọn hồ trước!");
  const form = e.target;
  const fd = new FormData(form);
  fd.append("PondID", selectedPond);

  // Giới hạn tự nhiên (rộng, khả thi về vật lý)
  const limits = {
    pH: [0, 14],
    Temperature: [-50, 150],
    Ammonia: [0, 1000],
    Nitrite: [0, 1000],
    Nitrate: [0, 10000],
    Oxygen: [0, 100],
    CO2: [0, 10000],
    Salt: [0, 40],
    GH: [0, 100],
    CH: [0, 100] // KH (°dKH)
  };

  for (const [key, value] of fd.entries()) {
    if (!Object.prototype.hasOwnProperty.call(limits, key)) continue;
    if (value === '' || value === null || value === undefined) continue;
    const num = parseFloat(value);
    if (isNaN(num)) continue;
    const [min, max] = limits[key];
    if (num < min || num > max) {
      alert(`Giá trị "${key}" phải nằm trong khoảng ${min} đến ${max}. (Bạn nhập: ${value})`);
      return;
    }
  }

  const url = form.mode === "edit"
    ? "/HeThongChamSocCaKoi/backend/api/customer/water_params/edit.php"
    : "/HeThongChamSocCaKoi/backend/api/customer/water_params/add.php";

  try {
    const res = await fetch(url, { method: "POST", body: fd });
    const data = await res.json();
    if (data.success) { closeWaterForm(); loadWaterTable(); }
    else alert(data.error || "Có lỗi xảy ra!");
  } catch (err) { alert("Lỗi: " + err.message); }
}

/* ========= Tải dữ liệu ========= */
async function loadWaterTable() {
  const container = document.getElementById("water-table");
  if (!selectedPond) return renderEmptyState();

  try {
    const res = await fetch(`/HeThongChamSocCaKoi/backend/api/customer/water_params/list.php?pond=${selectedPond}`);
    let data = await res.json();
    if (data.error) throw new Error(data.error);
    if (Array.isArray(data)) data = data.filter(r => String(r.PondID) === String(selectedPond));

    let html = `
      <div class="table-header">
        <h2>Thông số nước</h2>
        <div class="table-actions">
          <button class="add-link" onclick="openWaterForm('add')">+ Ghi thông số</button>
          <button class="switch-btn" onclick="openPondSelectModal()">🔁 Đổi hồ</button>
        </div>
      </div>`;

    if (!data.length) { container.innerHTML = html + emptyBlock("Bạn chưa nhập thông số nước cho hồ này."); return; }

    html += `<div class="water-grid">`;
    data.forEach((r, idx) => {
      const overall = overallStatus(r);
      const lines = renderParamGrid(r);
      html += `
      <div class="water-card ${overall.level}" style="animation-delay:${idx * 80}ms">
        <div class="pond-actions">
          <button class="action-btn action-edit" onclick='openWaterForm("edit", ${JSON.stringify(r)})'><span class="material-icons">edit</span></button>
          <button class="action-btn action-delete" onclick="if(confirm('Xoá bản ghi này?')) window.location.href='/HeThongChamSocCaKoi/backend/api/customer/water_params/delete.php?id=${r.ParameterID}'"><span class="material-icons">delete</span></button>
        </div>
        <h3>${escapeHtml(r.PondName || "Hồ cá")} <small>${r.RecordedAt ? r.RecordedAt.slice(0, 16) : ""}</small></h3>
        ${lines}
        ${overall.msg ? `<div class="alert-box">${overall.msg}</div>` : ""}
      </div>`;
    });
    html += `</div>`;
    container.innerHTML = html;
  } catch (e) {
    container.innerHTML = `<p style="color:#d32f2f">Lỗi: ${e.message}</p>`;
  }
}

/* ========= Render thông số + AI ========= */
function renderParamGrid(r) {
  const build = (label, key, value) => {
    const cls = classOf(key, value);
    const v = fmt(value);
    const showAI = cls === "warn" || cls === "bad";
    return `
      <p class="param ${cls}">
        <b>${label}:</b> <span>${v}</span>
        ${showAI ? `<span class="ai-hint" onclick="askAI('${label}', '${v}')">💡</span>` : ""}
      </p>`;
  };
  return `
  <div class="param-grid">
    ${build("pH","pH", r.pH)}
    ${build("Oxygen (mg/L)","Oxygen", r.Oxygen)}
    ${build("Temperature (°C)","Temperature", r.Temperature)}
    ${build("Ammonia (mg/L)","Ammonia", r.Ammonia)}
    ${build("Nitrite (mg/L)","Nitrite", r.Nitrite)}
    ${build("Nitrate (mg/L)","Nitrate", r.Nitrate)}
    ${build("CO₂ (mg/L)","CO2", r.CO2)}
    ${build("Salt (%)","Salt", r.Salt)}
    ${build("GH (°dGH)","GH", r.Hardness || r.GH)}
    ${build("KH (°dKH)","KH", r.CH || r.KH)}
    <p class="param"><b>Ghi chú:</b> <span>${fmt(r.Note)}</span></p>
  </div>`;
}

/* ========= AI GỢI Ý ========= */
async function askAI(paramName, value) {
  const aiOverlay = document.getElementById("ai-global-loading");
  aiOverlay.classList.add("show");

  const prompt = `Thông số ${paramName} = ${value} vượt chuẩn hồ cá Koi.
  Trả lời ngắn gọn 1–3 cách xử lý chính (ví dụ: thay nước 30%, tăng oxy, bổ sung vi sinh).`;

  try {
    const res = await fetch("/HeThongChamSocCaKoi/backend/api/ai/gemini.php", {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({ prompt }),
    });
    const data = await res.json();
    const reply = data.candidates?.[0]?.content?.parts?.[0]?.text || "AI chưa phản hồi. Vui lòng thử lại.";
    showAISuggestion(reply);
  } catch {
    showAISuggestion("⚠️ Lỗi kết nối đến AI.");
  } finally {
    aiOverlay.classList.remove("show");
  }
}

// popup giữa màn hình + đóng khi click ở bất kỳ đâu / ESC
function showAISuggestion(text) {
  // clear cũ
  document.querySelectorAll(".ai-popup, .ai-overlay").forEach(el => el.remove());

  const overlay = document.createElement("div");
  overlay.className = "ai-overlay";
  document.body.appendChild(overlay);

  const popup = document.createElement("div");
  popup.className = "ai-popup centered";
  popup.innerHTML = `<div class="ai-popup-content"><b>💡 Cách xử lý:</b><br>${text}</div>`;
  // set vị trí TRƯỚC khi append để tránh “nhảy”
  popup.style.top = "50%";
  popup.style.left = "50%";
  popup.style.transform = "translate(-50%, -50%)";
  document.body.appendChild(popup);

  const close = () => { popup.remove(); overlay.remove(); document.removeEventListener('keydown', onEsc); };
  const onEsc = (e) => { if (e.key === 'Escape') close(); };

  // click ở bất kỳ đâu để đóng
  overlay.addEventListener('click', close, { once: true });
  document.addEventListener('keydown', onEsc);
}

/* ========= Misc ========= */
function fmt(v){ return v===null||v===undefined||v===''?'-':v; }
function escapeHtml(s){ return String(s).replace(/[&<>"']/g, c => ({"&":"&amp;","<":"&lt;",">":"&gt;","\"":"&quot;","'":"&#39;"}[c])); }
function emptyBlock(msg){
  return `<div class="empty-wrap">
    <svg width="90" height="64" viewBox="0 0 24 24"><path fill="#cfd8dc" d="M5 20h14a2 2 0 0 0 2-2v-7h-4l-2-3H9L7 11H3v7a2 2 0 0 0 2 2"/></svg>
    <h3>${msg}</h3><p>Nhấn “+ Ghi thông số” để bắt đầu theo dõi.</p>
  </div>`;
}
