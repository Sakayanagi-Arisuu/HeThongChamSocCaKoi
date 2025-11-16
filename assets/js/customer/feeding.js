// ==========================================
// FILE: /assets/js/customer/feeding.js
// MODULE: Feeding Calculation (full UX, V2 + Manual Pro)
// YÊU CẦU: jQuery 3.7+ phải được load trước file này
// ==========================================

$(function () {
  // ----- API paths -----
  const apiBase = "/HeThongChamSocCaKoi/backend/api/customer/feeding/";
  const pondApi = "/HeThongChamSocCaKoi/backend/api/customer/ponds/";

  // ----- LocalStorage keys -----
  const SKEY = { autoOpen: "feeding:autoOpen", lastPond: "feeding:lastPondId" };

  // ----- State -----
  let ponds = [];
  let selectedPond = "";
  let context = null;       // fish_count, avg_weight, water_temp, protein_pct (từ get_feeding_context.php)
  let calcResult = null;    // kết quả AI/manual -> preview + lưu
  let activePlans = [];     // kế hoạch đang chạy
  let historyPlans = [];    // done / cancelled
  let viewingPlanId = null;
  let rightOpen = true;     // trạng thái cột phải

  // =============== Helpers ===============

  function qs(id) { return document.querySelector(id); }

  // format "YYYY-MM-DD" -> "dd/mm/yyyy"
  function formatDateDMY(value) {
    if (!value) return "";
    const s = String(value).trim();
    if (!s) return "";
    const datePart = s.split(" ")[0]; // bỏ phần giờ nếu có
    const parts = datePart.split("-");
    if (parts.length !== 3) return s; // nếu không phải dạng YYYY-MM-DD thì giữ nguyên
    const [y, m, d] = parts;
    const dd = d.padStart(2, "0");
    const mm = m.padStart(2, "0");
    return `${dd}/${mm}/${y}`;
  }

  // format "YYYY-MM-DD HH:MM:SS" -> "dd/mm/yyyy HH:MM"
  function formatDateTimeDMY(value) {
    if (!value) return "";
    const s = String(value).trim();
    if (!s) return "";
    const [datePart, timePartRaw] = s.split(" ");
    const base = formatDateDMY(datePart);
    if (!timePartRaw) return base;
    const hhmm = timePartRaw.slice(0, 5); // HH:MM
    return `${base} ${hhmm}`;
  }

  function pushToast(msg, type = "info", timeout = 3000) {
    let wrap = document.getElementById("feed-toast");
    if (!wrap) {
      wrap = document.createElement("div");
      wrap.id = "feed-toast";
      Object.assign(wrap.style, {
        position: "fixed",
        top: "16px",
        right: "16px",
        zIndex: 12000,
        display: "flex",
        flexDirection: "column",
        gap: "10px"
      });
      document.body.appendChild(wrap);
    }
    const div = document.createElement("div");
    div.className = "toast " + (
      type === "success" ? "toast-success" :
      type === "error"   ? "toast-error"   :
                           "toast-info"
    );
    Object.assign(div.style, {
      pointerEvents: "auto",
      display: "flex",
      alignItems: "center",
      gap: "10px",
      background: "#fff",
      border: "1px solid var(--line)",
      borderLeft: "4px solid " + (
        type === "success" ? "var(--green)" :
        type === "error"   ? "var(--red)"   :
                             "var(--blue)"
      ),
      borderRadius: "12px",
      padding: "10px 12px",
      minWidth: "260px",
      maxWidth: "420px",
      boxShadow: "0 8px 24px rgba(0,0,0,.18)",
      transform: "translateY(-8px)",
      opacity: "0",
      transition: "all .25s ease"
    });
    div.innerHTML = `
      <span class="material-icons">${
        type === "success" ? "check_circle" :
        type === "error"   ? "error"        :
                             "info"
      }</span>
      <div class="toast-msg">${msg}</div>
      <button class="toast-x" title="Đóng">×</button>`;
    wrap.appendChild(div);
    requestAnimationFrame(() => {
      div.style.transform = "translateY(0)";
      div.style.opacity = "1";
    });
    const close = () => {
      div.style.opacity = "0";
      div.style.transform = "translateY(-8px)";
      setTimeout(() => div.remove(), 200);
    };
    div.querySelector(".toast-x").onclick = close;
    if (timeout) setTimeout(close, timeout);
  }

  function openModal(sel) {
    const el = qs(sel);
    if (el) {
      el.classList.add("show");
      el.style.display = "flex";
    }
  }

  function closeModal(sel) {
    const el = qs(sel);
    if (el) {
      el.classList.remove("show");
      el.style.display = "none";
    }
  }

  document.addEventListener("click", (e) => {
    const t = e.target;
    if (t.matches("[data-close]")) {
      const m = t.closest(".feed-modal");
      if (m) closeModal("#" + m.id);
    }
    if (t.classList.contains("feed-modal__backdrop")) {
      const m = t.closest(".feed-modal");
      if (m) closeModal("#" + m.id);
    }
  });

  function showConfirm(title, message, onOk) {
    const area = qs("#notify-actions");
    qs("#notify-title").textContent   = title   || "Xác nhận";
    qs("#notify-message").innerHTML   = message || "-";
    area.innerHTML = "";
    const cancelBtn = document.createElement("button");
    cancelBtn.className = "btn btn-outline";
    cancelBtn.textContent = "Hủy";
    cancelBtn.setAttribute("data-close","1");
    const okBtn = document.createElement("button");
    okBtn.className = "btn btn-approve";
    okBtn.textContent = "Đồng ý";
    okBtn.onclick = () => {
      closeModal("#notify-modal");
      onOk && onOk();
    };
    area.appendChild(cancelBtn);
    area.appendChild(okBtn);
    openModal("#notify-modal");
  }

  function bindPersistedSelect(id, key, def="no") {
    const sel = qs(id);
    sel.value = localStorage.getItem(key) || def;
    sel.addEventListener("change", () => localStorage.setItem(key, sel.value));
  }

  function setLastPond(id) { localStorage.setItem(SKEY.lastPond, id || ""); }
  function getLastPond()   { return localStorage.getItem(SKEY.lastPond) || ""; }

  // =============== Load ponds & context ===============

  function extractPonds(res) {
    if (Array.isArray(res)) return res;
    if (res && res.success && Array.isArray(res.items)) return res.items;
    return null;
  }

  function loadPonds() {
    $.get(pondApi + "list.php")
      .done(function (res) {
        const items = extractPonds(res);
        if (!items) {
          pushToast("Không thể tải danh sách hồ cá", "error");
          return;
        }
        ponds = items;
        const sel = qs("#pond-select");
        sel.innerHTML = `<option value="">-- Chọn hồ --</option>` +
          ponds.map(p => `<option value="${p.PondID}">${p.PondName}</option>`).join("");
        const lp = getLastPond();
        if (lp) {
          sel.value = lp;
          if (sel.value) {
            selectedPond = lp;
            afterSelectPond();
          }
        }
      })
      .fail(() => pushToast("Lỗi kết nối API hồ cá", "error"));
  }

  function afterSelectPond() {
    if (!selectedPond) return;
    $.get(apiBase + "get_feeding_context.php", { pond_id: selectedPond }, function (res) {
      if (!res.success) {
        pushToast(res.error || "Lỗi khi tải dữ liệu hồ", "error");
        return;
      }
      context = res.item || {};

      // Hiện phần brief hồ
      $("#pond-brief").css("display","grid");
      const pond = ponds.find(p => String(p.PondID) === String(selectedPond));
      $("#pond-name").text(pond ? pond.PondName : "Hồ");

      // Thông tin cho người dùng thấy luôn dữ liệu mà AI dùng
      const fishCount  = (context.fish_count != null) ? context.fish_count : "-";
      const avgWeight  = (context.avg_weight != null && context.avg_weight !== 0)
                           ? context.avg_weight + " kg/cá"
                           : "-";
      const waterTemp  = (context.water_temp != null)
                           ? context.water_temp + "°C"
                           : "-";
      $("#pond-info").text(`Số cá: ${fishCount} • TB: ${avgWeight} • Nhiệt độ: ${waterTemp}`);

      // Ảnh hồ
      const img = (pond && (pond.ImageURL || pond.ImagePath || pond.Image || pond.image_url))
        || "/HeThongChamSocCaKoi/assets/img/no-pond.jpg";
      $("#pond-img").attr("src", img).attr("alt", pond ? pond.PondName : "pond");

      // Prefill vào input (dù đã ẩn, vẫn để đó cho dễ debug / fallback)
      $("#feed-objective").val("growth");
      $("#protein-pct").val(context.protein_pct ?? 35);
      $("#water-temp").val(context.water_temp ?? "");
      $("#avg-weight").val(context.avg_weight ?? "");
      $("#fish-count").val(context.fish_count ?? "");
    });
  }

  // =============== Plans ===============

  function statusPill(s) {
    const color =
      s === "active" ? "var(--green)" :
      s === "done"   ? "var(--blue)"  :
                       "var(--red)";
    return `<span class="status" style="background:#eef5ff;border:1px solid var(--line);color:${color};">${s}</span>`;
  }

  function loadPlans(renderMini = true) {
    $.get(apiBase + "list_plans.php", function (res) {
      if (!res.success) return;
      const all = res.items || [];
      activePlans  = all.filter(p => p.Status === "active");
      historyPlans = all.filter(p => p.Status !== "active");
      if (renderMini) renderMiniPlans();
    });
  }

  function renderMiniPlans() {
    const wrap = qs("#feed-plans-mini");
    if (!activePlans.length) {
      wrap.innerHTML = `<i>Chưa có kế hoạch đang chạy.</i>`;
      return;
    }
    wrap.innerHTML = activePlans.map(p => `
      <div class="plan-mini">
        <div class="plan-mini__head">
          <h4>${p.PondName || "Hồ"} • ${p.Objective}</h4>
          ${statusPill(p.Status)}
        </div>
        <div class="plan-mini__body">
          <div><b>Tổng:</b> ${p.DailyFeedGrams} g/ngày</div>
        </div>
        <div class="plan-mini__actions">
          <button class="btn btn-outline-gray btn-xs act-plan-detail" data-id="${p.PlanID}">
            <span class="material-icons">visibility</span> Chi tiết
          </button>
          <button class="btn btn-approve btn-xs act-plan-done" data-id="${p.PlanID}">
            <span class="material-icons">check_circle</span> Hoàn tất
          </button>
          <button class="btn btn-danger btn-xs act-plan-cancel" data-id="${p.PlanID}">
            <span class="material-icons">cancel</span> Hủy
          </button>
        </div>
      </div>
    `).join("");
  }

  // readOnly = true khi mở từ lịch sử (chỉ xem, không cho sửa)
  function openPlanDetail(planId, readOnly = false) {
    viewingPlanId = planId;
    $("#feed-detail-body").html(`<div class="hint">Đang tải chi tiết...</div>`);
    openModal("#feed-detail-modal");

    $.get(apiBase + "get_plan.php", { plan_id: planId }, function (res) {
      if (!res.success) {
        pushToast(res.error || "Không tải được kế hoạch", "error");
        return;
      }

      const plan   = res.plan;
      const events = res.events || [];
      const isReadOnly = readOnly || plan.Status !== "active";

      // Ẩn nút "Đánh dấu hoàn thành tất cả" nếu plan không phải active
      if (isReadOnly) {
        $("#btn-done-all").hide();
      } else {
        $("#btn-done-all").show();
      }

      const meta = `
        <div class="result-box">
          <div class="result-head">Kế hoạch: ${plan.Objective} • ${statusPill(plan.Status)}</div>
          <div class="grid-2">
            <div>🌡️ Nhiệt độ: <b>${plan.WaterTemp ?? "-"}</b> °C</div>
            <div>🍽️ Tổng/ngày: <b>${plan.DailyFeedGrams}</b> g</div>
          </div>
        </div>`;

      const obsMap = {
        normal: "Bình thường",
        fast:   "Ăn rất nhanh",
        slow:   "Ăn chậm",
        skip:   "Bỏ cữ / ăn rất ít"
      };

      const rows = events.map(e => {
        const obs  = e.Observation || "";
        const leftChecked = e.LeftoverFlag == 1 ? "checked" : "";
        const obsLabel = obsMap[obs] || "";
        const timeStr = formatDateTimeDMY(e.ScheduledAt); // dd/mm/yyyy HH:MM

        if (isReadOnly) {
          // Chế độ chỉ xem cho lịch sử
          return `
            <tr>
              <td>${e.FeedIndex}</td>
              <td>${timeStr}</td>
              <td class="num">${e.AmountExpected}</td>
              <td class="actual-cell" style="text-align:center">
                ${e.AmountGiven != null ? e.AmountGiven : "-"}
              </td>
              <td>${obsLabel || "-"}</td>
              <td>${e.LeftoverFlag == 1 ? "Có" : "Không"}</td>
              <td></td>
            </tr>`;
        }

        // Chế độ bình thường (cho phép chỉnh)
        return `
          <tr>
            <td>${e.FeedIndex}</td>
            <td>${timeStr}</td>
            <td class="num">${e.AmountExpected}</td>
            <td class="actual-cell" style="text-align:center">
              <input type="number" class="amountGiven" data-id="${e.EventID}"
                     value="${e.AmountGiven ?? ""}" placeholder="g">
            </td>
            <td>
              <select class="obsSelect" data-id="${e.EventID}">
                <option value="">-- Chọn --</option>
                <option value="normal" ${obs === "normal" ? "selected" : ""}>Bình thường</option>
                <option value="fast"   ${obs === "fast"   ? "selected" : ""}>Ăn rất nhanh</option>
                <option value="slow"   ${obs === "slow"   ? "selected" : ""}>Ăn chậm</option>
                <option value="skip"   ${obs === "skip"   ? "selected" : ""}>Bỏ cữ / ăn rất ít</option>
              </select>
            </td>
            <td>
              <label class="leftover-flag-label">
                <input type="checkbox" class="leftoverFlag" data-id="${e.EventID}" ${leftChecked}>
                Dư cám
              </label>
            </td>
            <td>
              <button class="btn btn-primary btn-xs act-save-event" data-id="${e.EventID}">
                ${e.ExecutedAt ? "✅" : "Lưu"}
              </button>
            </td>
          </tr>`;
      }).join("");

      const table = `
        <table class="event-table" style="margin-top:10px">
          <tr>
            <th>Cữ</th>
            <th style="text-align:center">Thời gian</th>
            <th>Đề xuất (g)</th>
            <th style="text-align:center">Thực tế (g)</th>
            <th>Tình trạng ăn</th>
            <th>Dư cám?</th>
            <th></th>
          </tr>
          ${rows}
        </table>`;

      $("#feed-detail-body").html(meta + table);

      // Chuẩn lại style nút đã lưu (icon xanh lá, không nền) cho plan đang chạy
      if (!isReadOnly) {
        $("#feed-detail-body .act-save-event").each(function () {
          if ($(this).text().trim() === "✅") {
            this.style.background = "transparent";
            this.style.border = "none";
            this.style.color = "var(--green)";
          }
        });
      }
    });
  }

  // =============== Planner / Manual Pro helpers ===============

  function updateManualSourceUI() {
    const source = $("#manual-source").val() || "percent";
    const label  = $("#manual-input-label");
    const hint   = $("#manual-input-hint");

    if (source === "percent") {
      label.text("% tỷ lệ cho ăn (/ngày)");
      hint.text("Ví dụ 1.5–2.5% trọng lượng/ngày cho koi khoẻ. Hệ thống sẽ clamp trong khoảng an toàn 0–3%.");
    } else if (source === "per_fish") {
      label.text("Gram / con / ngày");
      hint.text("Ví dụ 1–3 g cho mỗi con mỗi ngày, tuỳ kích thước. Hệ thống sẽ tự đổi sang % trọng lượng.");
    } else {
      label.text("Tổng gram/ngày cho cả hồ");
      hint.text("Ví dụ 250 g/ngày cho toàn bộ đàn. Hệ thống sẽ tự tính % so với tổng trọng lượng.");
    }
  }

  function getManualMealsPreset(count, preset) {
    const even = Array(count).fill(100 / count);
    if (preset === "even") return even;

    if (count === 3) {
      if (preset === "grow")  return [40, 30, 30];
      if (preset === "color") return [35, 25, 40];
    }
    return even;
  }

  function validateManualMeals() {
    const container = $("#manual-meals-config");
    let sum = 0;
    const ratios = [];
    $(".manual-meal-ratio").each(function () {
      const v = parseFloat(this.value || "0");
      const safe = isNaN(v) ? 0 : v;
      ratios.push(safe);
      sum += safe;
    });
    container.data("customRatios", ratios);
    const warn = $("#manual-meals-warning");
    if (!warn.length) return;
    if (!ratios.length) {
      warn.text("");
      return;
    }
    if (Math.abs(sum - 100) > 0.5) {
      warn.text(`Tổng hiện tại ${sum.toFixed(1)}%. Khi tính toán hệ thống sẽ tự chuẩn hóa về 100%.`);
      warn.css("color", "#b33");
    } else {
      warn.text(`Tổng ≈ ${sum.toFixed(1)}%.`);
      warn.css("color", "#777");
    }
  }

  function renderManualMeals() {
    const count   = parseInt($("#manual-meals-count").val() || "3", 10);
    const preset  = $("#manual-meals-preset").val() || "grow";
    const container = $("#manual-meals-config");
    const labels  = ["Sáng", "Trưa", "Chiều", "Tối"];
    const defaultTimes = ["08:00", "13:00", "17:00", "21:00"];

    let ratios;
    const saved = container.data("customRatios");
    if (preset === "custom" && Array.isArray(saved) && saved.length === count) {
      ratios = saved.slice();
    } else {
      ratios = getManualMealsPreset(count, preset);
    }

    let html = '<div>Chia khẩu phần theo từng cữ (tổng ≈ 100%):</div>';
    html += '<div style="margin-top:4px;display:grid;grid-template-columns:1fr 1fr;gap:6px;">';

    for (let i = 0; i < count; i++) {
      const label = labels[i] || `Cữ ${i + 1}`;
      const time  = defaultTimes[i] || "08:00";
      const ratio = ratios[i] != null ? ratios[i] : (100 / count);
      html += `
        <div class="feed-field" style="margin:0;">
          <label>${label}</label>
          <div style="display:flex;gap:6px;align-items:center;">
            <input type="time" class="manual-meal-time" data-idx="${i}" value="${time}" style="flex:0 0 90px;">
            <input type="number" class="manual-meal-ratio" data-idx="${i}" value="${ratio.toFixed ? ratio.toFixed(1) : ratio}" step="0.1" style="flex:1;">
            <span>%</span>
          </div>
        </div>`;
    }
    html += '</div><div id="manual-meals-warning" style="margin-top:4px;"></div>';

    container.off("input", ".manual-meal-ratio");
    container.html(html);
    container.on("input", ".manual-meal-ratio", validateManualMeals);
    validateManualMeals();
  }

  // =============== Planner / Calculate ===============

  function openPlanner() {
    if (!selectedPond) {
      pushToast("Hãy chọn hồ trước!", "error");
      return;
    }
    openModal("#feed-planner-modal");
  }

  function renderCalcResult(r) {
    const asNum = (v) => {
      const n = Number(v);
      return isNaN(n) ? null : n;
    };

    const mode      = r.mode || "ai";
    const provider  = r.provider || (mode === "manual" ? "user-manual" : "gemini");
    // cached có thể là true/false, 1/0, "1"/"0" → chuẩn hoá lại
    const cached    = (r.cached === true || r.cached === 1 || r.cached === "1");

    const finalRate     = asNum(r.feed_rate_pct)          ?? 0;
    const finalDaily    = asNum(r.daily_feed_g)           ?? 0;

    const baselineRate  = asNum(r.baseline_rate_pct)      ?? finalRate;
    const baselineDaily = asNum(r.baseline_daily_feed_g)  ?? finalDaily;

    const learningRate  = asNum(r.learning_rate_pct)      ?? baselineRate;
    const learningDaily = asNum(r.learning_daily_feed_g)  ?? baselineDaily;
    const learningDelta = asNum(r.learning_delta_pct)     ?? 0;
    const learningSource= r.learning_source || "none";

    const grams  = finalDaily || 0;

    // ==== Meals / split ====
    let splitArr = Array.isArray(r.split) && r.split.length ? r.split.slice() : [0.4, 0.3, 0.3];
    let parts = [];
    const defaultLabels = ["Sáng","Trưa","Chiều","Tối"];
    const defaultTimes  = ["08:00","13:00","17:00","21:00"];

    if (Array.isArray(r.manual_meals) && r.manual_meals.length && mode === "manual") {
      const meals = r.manual_meals;
      // nếu split cùng length thì dùng, else chuẩn hoá từ ratio trong manual_meals
      if (!splitArr || splitArr.length !== meals.length) {
        const ratios = meals.map(m => {
          const v = parseFloat(m.ratio);
          return isNaN(v) ? 0 : v;
        });
        let sum = ratios.reduce((a,b) => a + b, 0);
        if (sum <= 0) sum = 1;
        splitArr = ratios.map(v => v / sum);
      }
      parts = meals.map((m, idx) => ({
        label: m.label || defaultLabels[idx] || ("Cữ " + (idx + 1)),
        time:  m.time  || defaultTimes[idx] || "08:00",
        pct:   splitArr[idx] ?? (1 / meals.length)
      }));
    } else {
      // AI / fallback: 3 cữ mặc định
      parts = splitArr.map((p, idx) => ({
        label: defaultLabels[idx] || ("Cữ " + (idx + 1)),
        time:  defaultTimes[idx]  || "08:00",
        pct:   p
      }));
    }

    // Bảng kế hoạch
    const tbl = parts.map((p, i) =>
      `<tr>
        <td>${i + 1} (${p.label})</td>
        <td style="text-align:center">${p.time}</td>
        <td style="text-align:center">${(grams * p.pct).toFixed(1)}</td>
      </tr>`
    ).join("");

    // Meta: BCS + nước
    const bodyState    = r.body_state || "";
    const waterQuality = r.water_quality || "";
    const waterTemp    = (typeof r.water_temp !== "undefined" && r.water_temp !== null)
                           ? r.water_temp
                           : null;
    const groups       = r.groups || {};
    const thin         = groups.thin   || 0;
    const normal       = groups.normal || 0;
    const fat          = groups.fat    || 0;

    let metaSecondRow = "";
    const hasBodyOrWater = bodyState || waterQuality || waterTemp !== null;
    if (hasBodyOrWater) {
      const tempStr = waterTemp !== null ? (waterTemp + "°C") : "-";
      const bcsStr  = bodyState || "-";
      const wqStr   = waterQuality || "-";
      metaSecondRow = `
        <div class="feed-meta" style="margin-top:6px;">
          <div>⚖️ Thể trạng đàn cá: <b>${bcsStr}</b> (gầy: ${thin}, bình thường: ${normal}, béo: ${fat})</div>
          <div>🌊 Nước: <b>${wqStr}</b>${tempStr !== "-" ? " • " + tempStr : ""}</div>
        </div>
      `;
    }

    // Nhãn mode
    let modeLabel = "AI (hybrid)";
    if (mode === "manual") modeLabel = "Manual Pro (tự định nghĩa)";
    else if (mode === "ai-fallback") modeLabel = "AI fallback (rule nội bộ)";

    // helper để căn thẳng cột số bên phải
    const buildCompareVal = (rate, daily, extraHtml = "") => `
      <span class="feed-compare__val"
            style="display:inline-flex;justify-content:flex-end;align-items:center;gap:6px;min-width:220px;">
        <span>${rate.toFixed(2)}% • ${daily.toFixed(1)} g/ngày</span>
        ${extraHtml}
      </span>
    `;

    // So sánh Baseline / Learning / Final
    let compareHtml = "";
    if (baselineRate !== null && baselineDaily !== null) {
      compareHtml += `
        <div class="feed-compare">
          <div class="feed-compare__row">
            <span>Tham chiếu (rule nội bộ)</span>
            ${buildCompareVal(baselineRate, baselineDaily)}
          </div>
      `;
      const hasLearning = learningSource !== "none" && learningRate !== null && learningDaily !== null && mode === "ai";
      if (hasLearning) {
        const deltaBadge = (!isNaN(learningDelta) && learningDelta !== 0)
          ? `<span class="insight-tag" style="margin-left:4px;">
               ${learningDelta > 0 ? "↑ +" : "↓ "}${learningDelta.toFixed(1)}%
             </span>`
          : "";
        compareHtml += `
          <div class="feed-compare__row">
            <span>Điều chỉnh từ lịch sử</span>
            ${buildCompareVal(learningRate, learningDaily, deltaBadge)}
          </div>
        `;
      }
      compareHtml += `
          <div class="feed-compare__row">
            <span>Kết quả áp dụng</span>
            ${buildCompareVal(finalRate, finalDaily)}
          </div>
        </div>
      `;
    }

    // Box AI Learning (nếu backend trả insight) – text thân thiện cho người dùng
    let insightBlock = "";
    if (r.insight && typeof r.insight === "object" && mode === "ai") {
      const ins = r.insight;
      const ratioPct = (ins.AvgRatio != null) ? (Number(ins.AvgRatio) * 100).toFixed(1) : null;
      const growth   = (ins.GrowthPct != null) ? Number(ins.GrowthPct).toFixed(1) : null;
      const deltaRaw = (ins.SuggestedDeltaPct != null) ? Number(ins.SuggestedDeltaPct) : null;

      let inner = "";
      if (ins.FromDate && ins.ToDate) {
        const fromLabel = formatDateDMY(ins.FromDate);
        const toLabel   = formatDateDMY(ins.ToDate);
        inner += `<div>Khoảng thời gian AI xem xét: <b>${fromLabel}</b> → <b>${toLabel}</b> (${ins.Days || "-"} ngày, ${ins.Samples || "-"} cữ ăn được ghi nhận)</div>`;
      }
      if (ratioPct) {
        inner += `<div>Trung bình lượng cho ăn thực tế so với đề xuất ≈ <b>${ratioPct}%</b></div>`;
      }
      if (growth !== null) {
        inner += `<div>Tăng trưởng ước tính của đàn cá ≈ <b>${growth}%</b></div>`;
      }

      if (deltaRaw !== null && !isNaN(deltaRaw) && deltaRaw !== 0) {
        const dir    = deltaRaw > 0 ? "tăng" : "giảm";
        const arrow  = deltaRaw > 0 ? "↑" : "↓";
        const absPct = Math.abs(deltaRaw).toFixed(1);
        inner += `
          <div>AI gợi ý ${dir} nhẹ khoảng <b>${absPct}%</b> so với mức tham chiếu
            <span class="insight-tag" style="margin-left:4px;">${arrow} ${deltaRaw > 0 ? "+" : "-"}${absPct}%</span>
          </div>`;
      }

      // Chỉ chèn AdviceText khi là cảnh báo "overfeed_no_growth"
      if (ins.WarningCode === "overfeed_no_growth" && ins.AdviceText) {
        inner += `<div style="margin-top:4px;">${ins.AdviceText}</div>`;
      }

      insightBlock = `
        <div class="insight-box">
          <div class="insight-box__head">
            <span class="material-icons">analytics</span>
            <span>Gợi ý điều chỉnh từ lịch sử cho ăn gần đây</span>
          </div>
          <div class="insight-box__body">
            ${inner}
          </div>
        </div>
      `;
    }

    // Cảnh báo + nút "Tính lại (bỏ cache)"
    // Chỉ hiện khi có cảnh báo từ AI HOẶC kết quả đang dùng cache
    let warningBlock = "";
    if ((r.ai_warning || cached) && mode === "ai") {
      const raw = r.ai_warning || "";
      const warnSafe = String(raw).replace(/[<>&]/g, function (s) {
        return { "<": "&lt;", ">": "&gt;", "&": "&amp;" }[s];
      });
      const msg = warnSafe || "Kết quả được lấy từ cache trong 5 phút để tránh dao động do AI.";
      warningBlock = `
        <div class="hint" style="color:#b33;margin-top:8px">
          ⚠ ${msg}
          ${cached ? ' <span class="insight-tag">Cache</span>' : ''}
        </div>
        <div style="margin-top:10px;text-align:center">
          <button id="btn-recalc-no-cache" class="btn btn-outline">
            <span class="material-icons" style="vertical-align:middle">refresh</span>
            Tính lại (bỏ cache)
          </button>
        </div>
      `;
    }

    const recText = r.recommendation || "";

    const html = `
      <div class="result-box">
        <div class="result-head">
          <span>Kết quả tính toán</span>
          <span style="float:right">
            <span class="mode-pill-tag" data-mode="${mode}">${modeLabel}</span>
            ${cached && mode === "ai" ? '<span class="insight-tag" style="margin-left:6px;">Cache</span>' : ''}
          </span>
        </div>
        <div class="feed-meta">
          <div>🔢 Tỷ lệ ăn: <span class="num">${finalRate.toFixed(2)} % trọng lượng/ngày</span></div>
          <div>🍽️ Tổng/ngày: <span class="num">${finalDaily.toFixed(1)} g</span></div>
        </div>
        ${metaSecondRow}
        ${compareHtml}
        <table style="margin-top:10px;">
          <tr>
            <th>Cữ</th>
            <th style="text-align:center">Khung giờ</th>
            <th style="text-align:center">Lượng (g)</th>
          </tr>
          ${tbl}
        </table>
        ${recText ? `<div class="hint" style="margin-top:8px">${recText}</div>` : ""}
      </div>
      ${insightBlock}
      ${warningBlock}
    `;

    $("#feed-result-body").html(html);
  }

  // cho phép truyền forceRefresh để ép backend xóa cache
  function calculateFeeding(forceRefresh = false) {
    if (!selectedPond) {
      pushToast("Chưa chọn hồ!", "error");
      return;
    }
    const mode       = $('input[name="calc-mode"]:checked').val() || "ai";

    const manualSource = $("#manual-source").val() || "percent";
    const manualValue  = parseFloat($("#manual-value").val() || "0");

    // Dữ liệu cá: ƯU TIÊN lấy từ context (tự động), fallback về ô input (nếu có)
    const ctxFishCount = (context && context.fish_count != null) ? Number(context.fish_count) : null;
    const ctxAvgWeight = (context && context.avg_weight != null) ? Number(context.avg_weight) : null;

    const fishCount = ctxFishCount ?? parseInt($("#fish-count").val() || "0", 10);
    const avgWeight = ctxAvgWeight ?? parseFloat($("#avg-weight").val() || "0");

    const payload = {
      pond_id: Number(selectedPond),
      objective:  $("#feed-objective").val(),
      protein_pct: parseFloat($("#protein-pct").val() || "35"),
      water_temp: parseFloat($("#water-temp").val() || "0"),
      avg_weight: avgWeight,
      fish_count: fishCount,
      note: $("#feed-note").val() || "",
      mode: mode,
    };

    if (mode === "manual") {
      if (!manualValue || isNaN(manualValue) || manualValue <= 0) {
        pushToast("Hãy nhập giá trị khẩu phần cho chế độ Manual Pro.", "error");
        return;
      }
      payload.manual_source = manualSource;
      payload.manual_value  = manualValue;

      const meals = [];
      $(".manual-meal-time").each(function () {
        const idx = Number($(this).data("idx"));
        const time = this.value || "";
        const ratioInput = $(`.manual-meal-ratio[data-idx='${idx}']`)[0];
        const rVal = ratioInput ? parseFloat(ratioInput.value || "0") : 0;
        const label = $(this).closest(".feed-field").find("label").first().text() || `Cữ ${idx + 1}`;
        meals.push({
          index: idx + 1,
          label: label,
          time: time,
          ratio: isNaN(rVal) ? 0 : rVal
        });
      });
      if (meals.length) {
        payload.manual_meals = meals;
      }
    }

    if (forceRefresh) {
      payload.force_refresh = 1; // user bấm Tính lại (bỏ cache)
    }

    // Nếu hồ chưa có dữ liệu cá trong KoiFish → báo cho user biết phải nhập trước
    if (!payload.fish_count || !payload.avg_weight) {
      pushToast(
        "Hồ này chưa có đủ dữ liệu cá (số lượng / trọng lượng). Hãy vào mục Quản lý cá để nhập danh sách Koi trước khi tính!",
        "error"
      );
      return;
    }

    $("#feed-result-body").html(`
      <div style="text-align:center">
        <div class="spinner"></div>
        <div class="hint">Đang tính toán${mode==="ai" ? " bằng AI" : " (Manual Pro)"}...</div>
      </div>`);
    // Đang tính toán thì ẩn nút lưu kế hoạch
    $("#btn-save-plan").hide();
    openModal("#feed-result-modal");

    $.ajax({
      url: apiBase + "feeding_advisor.php",
      method: "POST",
      contentType: "application/json",
      data: JSON.stringify(payload),
      success: function (res) {
        if (!res.success) {
          pushToast(res.error || "Tính toán thất bại", "error");
          $("#feed-result-body").html(`<div class="hint">Không tính được kế hoạch, vui lòng thử lại sau.</div>`);
          $("#btn-save-plan").hide();
          return;
        }
        calcResult = Object.assign({}, res, {
          pond_id:      payload.pond_id,
          objective:    payload.objective,
          protein_pct:  payload.protein_pct,
          water_temp:   payload.water_temp,
          avg_weight:   payload.avg_weight,
          fish_count:   payload.fish_count,
          note:         payload.note,
          mode:         payload.mode
        });
        renderCalcResult(calcResult);
        // Có kết quả rồi mới cho lưu
        $("#btn-save-plan").show();
      },
      error: function () {
        pushToast("Lỗi kết nối máy chủ", "error");
        $("#feed-result-body").html(`<div class="hint">Không kết nối được tới máy chủ.</div>`);
        $("#btn-save-plan").hide();
      }
    });
  }

  function savePlan() {
    if (!calcResult) {
      pushToast("Chưa có dữ liệu kế hoạch để lưu", "error");
      return;
    }
    $.ajax({
      url: apiBase + "create_plan.php",
      method: "POST",
      contentType: "application/json",
      data: JSON.stringify(calcResult),
      success: function (res) {
        if (!res.success) {
          pushToast(res.error || "Không thể lưu kế hoạch", "error");
          return;
        }
        closeModal("#feed-result-modal");
        closeModal("#feed-planner-modal");
        pushToast("Đã lưu kế hoạch cho ăn.", "success");
        loadPlans(true);
        openPlanDetail(res.plan_id);
      }
    });
  }

  // =============== History & bulk ===============

  function openHistory() {
    openModal("#feed-history-modal");
    const box = $("#feed-history-list");
    box.html(`<div class="hint">Đang tải lịch sử...</div>`);
    $.get(apiBase + "list_plans.php", function (res) {
      if (!res.success) {
        box.html(`<div class="hint">Không tải được lịch sử</div>`);
        return;
      }
      const all       = res.items || [];
      const done      = all.filter(p => p.Status === "done");
      const cancelled = all.filter(p => p.Status === "cancelled");
      const renderList = (arr) => arr.map(p => `
        <div class="history-card">
          <div class="history-row" style="display:flex;justify-content:space-between">
            <span class="id">#${p.PlanID}</span>${statusPill(p.Status)}
          </div>
          <div class="title">${p.PondName || "Hồ"} • ${p.Objective}</div>
          <div class="meta">Tổng/ngày: <b>${p.DailyFeedGrams}</b> g</div>
          <div class="actions">
            <button class="btn btn-outline-gray btn-xs act-plan-detail" data-id="${p.PlanID}">
              <span class="material-icons">visibility</span> Xem chi tiết
            </button>
          </div>
        </div>`).join("") || `<i>Trống</i>`;
      box.html(`
        <div class="history-grid" style="display:grid;grid-template-columns:1fr 1fr;gap:12px">
          <div><h4>Đã hoàn tất</h4>${renderList(done)}</div>
          <div><h4>Đã hủy</h4>${renderList(cancelled)}</div>
        </div>`);
    });
  }

  function markPlanDone(planId) {
    $.post(apiBase + "mark_done.php", { plan_id: planId }, function (res) {
      if (!res.success) {
        pushToast(res.error || "Không thể đánh dấu hoàn tất", "error");
        return;
      }
      pushToast("Kế hoạch đã hoàn tất.", "success");
      loadPlans(true);
      if ($("#feed-detail-modal").css("display") !== "none") {
        closeModal("#feed-detail-modal");
      }
    });
  }

  function cancelPlan(planId) {
    $.post(apiBase + "cancel_plan.php", { plan_id: planId }, function (res) {
      if (!res.success) {
        pushToast(res.error || "Không thể hủy", "error");
        return;
      }
      pushToast("Đã hủy kế hoạch.", "success");
      loadPlans(true);
      if ($("#feed-detail-modal").css("display") !== "none") {
        closeModal("#feed-detail-modal");
      }
    });
  }

  function saveEventRow(eventId) {
    const given    = Number($(`.amountGiven[data-id='${eventId}']`).val() || 0);
    const obs      = $(`.obsSelect[data-id='${eventId}']`).val() || "";
    const leftover = $(`.leftoverFlag[data-id='${eventId}']`).is(":checked") ? 1 : 0;

    $.ajax({
      url: apiBase + "update_event.php",
      method: "POST",
      contentType: "application/json",
      data: JSON.stringify({
        event_id: eventId,
        amount_given: given,
        observation: obs,
        leftover_flag: leftover
      }),
      success: function (res) {
        if (!res.success) {
          pushToast(res.error || "Cập nhật thất bại", "error");
          return;
        }

        const btn = document.querySelector(`.act-save-event[data-id='${eventId}']`);
        if (btn) {
          btn.textContent = "✅";
          btn.classList.remove("btn-primary");
          btn.style.background = "transparent";
          btn.style.border = "none";
          btn.style.color = "var(--green)";
        }

        if (res.all_done) {
          // Đây là cữ cuối cùng trong ngày → plan đã được đánh dấu done + AI learn
          pushToast("Đã lưu toàn bộ cữ ăn. Kế hoạch được đánh dấu hoàn thành & AI đang học lại.", "success");
          loadPlans(true);
          closeModal("#feed-detail-modal");
        } else {
          pushToast("Đã cập nhật cữ ăn.", "success");
        }
      }
    });
  }

  // =============== Bind UI ===============

  bindPersistedSelect("#auto-open", SKEY.autoOpen, "no");

  $("#pond-select").on("change", function () {
    selectedPond = $(this).val() || "";
    setLastPond(selectedPond);
    if (selectedPond) afterSelectPond();
  });

  // Toggle cột phải khi bấm "Kế hoạch đang chạy"
  $("#btn-refresh-plans").on("click", function () {
    rightOpen = !rightOpen;
    $("#feed-right-panel").toggle(rightOpen);
    if (rightOpen) loadPlans(true);
  });

  $("#btn-open-planner").on("click", openPlanner);
  $("#btn-open-history").on("click", openHistory);

  $("#btn-calc-feed").on("click", function () {
    calculateFeeding(false);
  });
  $("#btn-save-plan").on("click", savePlan);

  // Hiện/ẩn panel Manual Pro khi đổi chế độ
  $(document).on("change", 'input[name="calc-mode"]', function () {
    const mode = $('input[name="calc-mode"]:checked').val() || "ai";
    const showManual = mode === "manual";
    $("#manual-rate-wrap").toggleClass("hidden", !showManual);
    if (showManual) {
      updateManualSourceUI();
      renderManualMeals();
    }
  });

  // Manual Pro chọn nguồn & preset
  $(document).on("change", "#manual-source", updateManualSourceUI);
  $(document).on("change", "#manual-meals-count, #manual-meals-preset", renderManualMeals);

  // “Hoàn thành tất cả” – confirm rồi gọi API
  $("#btn-done-all").on("click", function () {
    if (!viewingPlanId) {
      pushToast("Chưa chọn kế hoạch", "error");
      return;
    }
    showConfirm("Xác nhận", "Đánh dấu hoàn thành kế hoạch này?", () => markPlanDone(viewingPlanId));
  });

  // Delegated actions
  $(document).on("click", ".act-plan-detail", function () {
    const id = $(this).data("id");
    const inHistory = $(this).closest("#feed-history-modal").length > 0;

    // Nếu bấm từ modal lịch sử thì đóng modal lịch sử trước để modal chi tiết nổi lên trên
    if (inHistory) {
      closeModal("#feed-history-modal");
    }
    openPlanDetail(id, inHistory);
  });

  $(document).on("click", ".act-plan-done", function () {
    const id = $(this).data("id");
    showConfirm("Xác nhận", "Đánh dấu hoàn tất kế hoạch này?", () => markPlanDone(id));
  });

  $(document).on("click", ".act-plan-cancel", function () {
    const id = $(this).data("id");
    showConfirm("Xác nhận", "Hủy kế hoạch này?", () => cancelPlan(id));
  });

  $(document).on("click", ".act-save-event", function () {
    saveEventRow($(this).data("id"));
  });

  // Nút "Tính lại (bỏ cache)" khi AI lỗi / cache
  $(document).on("click", "#btn-recalc-no-cache", function () {
    $("#feed-result-body").html(`
      <div style="text-align:center">
        <div class="spinner"></div>
        <div class="hint">Đang tính lại (bỏ cache)...</div>
      </div>
    `);
    calculateFeeding(true);
  });

  // ====== Ẩn 2 Ô NHẬP SỐ CÁ / TRỌNG LƯỢNG (PHƯƠNG ÁN B) ======
  const $avgLabel  = $("#avg-weight").closest("label");
  const $countLabel = $("#fish-count").closest("label");
  $avgLabel.hide();
  $countLabel.hide();

  const autoInfoHtml = `
    <div id="auto-fish-note"
         style="grid-column:1/-1;margin-top:4px;font-size:13px;color:#777;">
      📊 Số cá và trọng lượng trung bình đang được lấy tự động từ hồ (dựa trên danh sách cá Koi).
      Nếu hồ chưa có cá hoặc chưa nhập cân nặng, bộ tính sẽ báo thiếu dữ liệu.
    </div>`;
  const $formGrid = $(".form-grid").first();
  if ($formGrid.length) {
    $formGrid.append(autoInfoHtml);
  }

  // =============== Init ===============

  loadPonds();
  loadPlans(true);

  // Khởi tạo UI Manual Pro (để nếu user switch sang manual là có sẵn)
  updateManualSourceUI();
  renderManualMeals();

  const shouldAuto = (localStorage.getItem(SKEY.autoOpen) || "no") === "yes";
  if (shouldAuto) {
    const waitPond = setInterval(() => {
      const val = $("#pond-select").val();
      if (val) {
        selectedPond = val;
        clearInterval(waitPond);
        afterSelectPond();
        setTimeout(openPlanner, 300);
      }
    }, 200);
    setTimeout(() => {
      if (!$("#pond-select").val()) {
        pushToast("Hãy chọn hồ để mở bộ tính", "info");
      }
    }, 1500);
  }

  // Auto refresh mini plans mỗi 60s
  setInterval(() => {
    if (rightOpen) loadPlans(true);
  }, 60000);
});
