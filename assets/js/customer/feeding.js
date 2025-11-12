// File: /HeThongChamSocCaKoi/assets/js/customer/feeding.js
document.addEventListener("DOMContentLoaded", () => {
  // ========== DOM Elements ==========
  const pondSelect = document.getElementById("pond-select");
  const btnPlanner = document.getElementById("btn-open-planner");
  const plansMini = document.getElementById("feed-plans-mini");
  const resultModal = document.getElementById("feed-result-modal");
  const resultBody = document.getElementById("feed-result-body");
  const saveBtn = document.getElementById("btn-save-plan");
  const calcBtn = document.getElementById("btn-calc-feed");
  const plannerModal = document.getElementById("feed-planner-modal");
  const detailModal = document.getElementById("feed-detail-modal");
  const detailBody = document.getElementById("feed-detail-body");
  const notifyModal = document.getElementById("notify-modal");
  const notifyTitle = document.getElementById("notify-title");
  const notifyMsg = document.getElementById("notify-message");
  const btnHistory = document.getElementById("btn-open-history");
  const historyModal = document.getElementById("feed-history-modal");
  const historyList = document.getElementById("feed-history-list");

  let lastFeedResult = null;
  let ponds = [];

  // ========== Toast ==========
  function showToast(msg, type = "info") {
    const toast = document.createElement("div");
    toast.className = `toast toast-${type}`;
    toast.innerHTML = `<span class="material-icons">${type === "error" ? "error" : type === "success" ? "check_circle" : "info"}</span>
      <div class="toast-msg">${msg}</div>`;
    document.body.appendChild(toast);
    setTimeout(() => toast.classList.add("show"), 50);
    setTimeout(() => {
      toast.classList.remove("show");
      setTimeout(() => toast.remove(), 300);
    }, 3000);
  }

  // ========== Notify modal ==========
  function showNotify(title, msg) {
    notifyTitle.textContent = title;
    notifyMsg.textContent = msg;
    notifyModal.classList.add("show");
  }
  document.querySelectorAll("[data-close]").forEach(btn => {
    btn.addEventListener("click", e => e.target.closest(".feed-modal").classList.remove("show"));
  });

  // ========== Load ponds ==========
  async function loadPonds() {
    pondSelect.innerHTML = "<option>Đang tải...</option>";
    try {
      const res = await fetch("/HeThongChamSocCaKoi/backend/api/customer/ponds/list.php");
      const data = await res.json();
      if (!Array.isArray(data) || !data.length) {
        pondSelect.innerHTML = "<option>(Chưa có hồ)</option>";
        return;
      }
      ponds = data;
      pondSelect.innerHTML = data.map(p => `<option value="${p.PondID}">${p.PondName}</option>`).join("");
      updatePondBrief(data[0]);
      loadPlans(data[0].PondID);
    } catch {
      pondSelect.innerHTML = "<option>(Lỗi tải hồ)</option>";
    }
  }

  // ========== Pond brief ==========
  function updatePondBrief(p) {
    const brief = document.getElementById("pond-brief");
    const pondImg = document.getElementById("pond-img");
    const pondName = document.getElementById("pond-name");
    const pondInfo = document.getElementById("pond-info");
    if (!brief) return;
    brief.style.display = "grid";
    pondImg.src = p.ImageURL || "/HeThongChamSocCaKoi/assets/img/no-pond.jpg";
    pondName.textContent = p.PondName;
    const liters = p.VolumeLiters ? +p.VolumeLiters : (+p.Volume || 0);
    pondInfo.textContent = `Thể tích: ${liters.toLocaleString("vi-VN")} L`;
  }

  pondSelect.addEventListener("change", () => {
    const p = ponds.find(x => String(x.PondID) === String(pondSelect.value));
    if (p) updatePondBrief(p);
    if (p) loadPlans(p.PondID);
  });

  // ========== Load plans ==========
  async function loadPlans(pondId) {
    plansMini.innerHTML = `<div class="hint">Đang tải kế hoạch...</div>`;
    try {
      const res = await fetch(`/HeThongChamSocCaKoi/backend/api/customer/feeding/list_plans.php?pondId=${pondId}`);
      const data = await res.json();
      if (!data.success || !data.plans.length) {
        plansMini.innerHTML = `<div class="hint">Chưa có kế hoạch nào.</div>`;
        return;
      }
      plansMini.innerHTML = data.plans
        .map(
          p => `
          <div class="plan-mini">
            <div class="plan-mini__head">
              <h4>#${p.PlanID} • ${p.Objective}</h4>
              <span class="status">${p.Status}</span>
            </div>
            <div class="plan-mini__body">
              Tổng: ${p.DailyFeedGrams.toFixed(0)} g/ngày<br>
              Protein: ${p.ProteinPct}% | ${p.WaterTemp}°C
            </div>
            <div class="plan-mini__actions">
              <button class="btn btn-outline-gray btn-xs" data-plan="${p.PlanID}">Chi tiết</button>
            </div>
          </div>`
        )
        .join("");
      plansMini.querySelectorAll("[data-plan]").forEach(btn => {
        btn.addEventListener("click", () => loadPlanDetail(btn.dataset.plan));
      });
    } catch (err) {
      plansMini.innerHTML = `<p style="color:red;text-align:center">${err.message}</p>`;
    }
  }

  // ========== Mở planner ==========
  btnPlanner.addEventListener("click", () => plannerModal.classList.add("show"));

  // ========== Gọi AI tính toán ==========
  calcBtn.addEventListener("click", async () => {
    const pondId = pondSelect.value;
    if (!pondId) return showNotify("Lỗi", "Vui lòng chọn hồ.");

    const objective = document.getElementById("feed-objective").value;
    const protein = parseFloat(document.getElementById("protein-pct").value || 35);
    const temp = parseFloat(document.getElementById("water-temp").value || 26);
    const weight = parseFloat(document.getElementById("avg-weight").value || 0.3);
    const count = parseInt(document.getElementById("fish-count").value || 10);
    const note = document.getElementById("feed-note").value.trim();

    resultBody.innerHTML = `
      <div class="calculating">
        <div class="spinner"></div>
        <div class="hint">AI (ChatGPT) đang tính toán lượng thức ăn...</div>
      </div>`;
    resultModal.classList.add("show");

    try {
      const res = await fetch("/HeThongChamSocCaKoi/backend/api/customer/feeding/ai_calculate.php", {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify({ pondId, objective, protein, temp, weight, count, note })
      });
      const data = await res.json();
      if (!data.success) throw new Error(data.error || "Lỗi AI tính toán.");
      lastFeedResult = data.result;
      renderResult(data.result);
    } catch (err) {
      resultBody.innerHTML = `<p style="color:red;text-align:center">${err.message}</p>`;
    }
  });

  // ========== Hiển thị kết quả ==========
  function renderResult(result) {
    const { feedRate, totalFeed, meals } = result;
    resultBody.innerHTML = `
      <div class="result-box">
        <div class="result-head">Kết quả tính toán</div>
        <div class="grid-2">
          <div>Tỷ lệ/ngày: <b>${feedRate}%</b></div>
          <div>Tổng/ngày: <b>${totalFeed.toFixed(0)} g</b></div>
        </div>
        <table>
          <thead><tr><th>Cữ</th><th>Giờ</th><th>Lượng (g)</th></tr></thead>
          <tbody>
            ${meals.map((m, i) => `<tr><td>${i + 1}</td><td>${m.time}</td><td>${m.amount.toFixed(0)}</td></tr>`).join("")}
          </tbody>
        </table>
      </div>`;
  }

  // ========== Lưu kế hoạch ==========
  saveBtn.addEventListener("click", async () => {
    if (!lastFeedResult) return showNotify("Lỗi", "Không có dữ liệu để lưu.");
    const pondId = pondSelect.value;
    saveBtn.disabled = true;
    try {
      const res = await fetch("/HeThongChamSocCaKoi/backend/api/customer/feeding/save_plan.php", {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify({ plan: { ...lastFeedResult, pondId } })
      });
      const data = await res.json();
      if (!data.success) throw new Error(data.error);
      showToast("✅ Kế hoạch đã lưu thành công!", "success");
      resultModal.classList.remove("show");
      loadPlans(pondId);
    } catch (err) {
      showNotify("Lỗi", err.message);
    } finally {
      saveBtn.disabled = false;
    }
  });

  // ========== Chi tiết kế hoạch ==========
  async function loadPlanDetail(planId) {
    detailBody.innerHTML = `<div class="hint">Đang tải...</div>`;
    detailModal.classList.add("show");
    const res = await fetch(`/HeThongChamSocCaKoi/backend/api/customer/feeding/plan_detail.php?planId=${planId}`);
    const data = await res.json();
    if (!data.success) return showNotify("Lỗi", data.error);

    const { plan, events } = data;
    detailBody.innerHTML = `
      <div class="result-head">Kế hoạch ${plan.Objective}</div>
      <div class="hint">Tổng lượng: ${plan.DailyFeedGrams.toFixed(0)} g/ngày</div>
      <div class="step-list">
        ${events.map(e => `
          <div class="step-row ${e.ExecutedAt ? "done" : ""}" data-event="${e.EventID}">
            <div>${e.ScheduledAt.substring(11, 16)}</div>
            <div>${e.AmountExpected.toFixed(0)} g</div>
            <button class="btn btn-outline-gray btn-xs mark-done" ${e.ExecutedAt ? "disabled" : ""}>
              ${e.ExecutedAt ? "✔ Đã cho ăn" : "Đánh dấu hoàn thành"}
            </button>
          </div>`).join("")}
      </div>`;
  }

  // ========== Lịch sử ==========
  btnHistory.addEventListener("click", async () => {
    const pondId = pondSelect.value || 0;
    historyModal.classList.add("show");
    historyList.innerHTML = `<div class="hint">Đang tải lịch sử...</div>`;
    try {
      const res = await fetch(`/HeThongChamSocCaKoi/backend/api/customer/feeding/history.php?pondId=${pondId}`);
      const data = await res.json();
      if (!data.success || !data.plans.length) {
        historyList.innerHTML = `<div class="hint">Không có kế hoạch nào.</div>`;
        return;
      }
      historyList.innerHTML = data.plans.map(p => `
        <div class="history-item">
          <div class="history-head"><b>${p.PondName}</b> — ${p.Objective}</div>
          <div class="history-body">
            <div><b>Tổng:</b> ${p.DailyFeedGrams.toFixed(0)} g/ngày</div>
            <div><b>Protein:</b> ${p.ProteinPct}% | ${p.WaterTemp}°C</div>
            <div><b>Số cá:</b> ${p.FishCount} × ${p.AvgWeight}kg</div>
            <div><b>Bắt đầu:</b> ${p.CreatedAt.substring(0,10)} | <b>Kết thúc:</b> ${p.EndAt ? p.EndAt.substring(0,10) : '-'}</div>
          </div>
          <div class="history-actions">
            <button class="btn btn-outline-gray btn-xs" data-plan="${p.PlanID}">
              <span class="material-icons">visibility</span> Xem chi tiết
            </button>
          </div>
        </div>
      `).join("");
      historyList.querySelectorAll("[data-plan]").forEach(btn => {
        btn.addEventListener("click", () => {
          historyModal.classList.remove("show");
          loadPlanDetail(btn.dataset.plan);
        });
      });
    } catch (err) {
      historyList.innerHTML = `<p style="color:red;text-align:center">${err.message}</p>`;
    }
  });

  // Init
  loadPonds();
});
