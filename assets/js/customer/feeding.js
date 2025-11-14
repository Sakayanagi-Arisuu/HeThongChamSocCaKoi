// ==========================================
// FILE: /assets/js/customer/feeding.js
// MODULE: Feeding Calculation (full UX, V2 - auto context from hồ)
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

      // Ảnh hồ (ưu tiên các field khác nhau, fallback ảnh mặc định)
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

  function openPlanDetail(planId) {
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
      const meta = `
        <div class="result-box">
          <div class="result-head">Kế hoạch: ${plan.Objective} • ${statusPill(plan.Status)}</div>
          <div class="grid-2">
            <div>🌡️ Nhiệt độ: <b>${plan.WaterTemp ?? "-"}</b> °C</div>
            <div>🍽️ Tổng/ngày: <b>${plan.DailyFeedGrams}</b> g</div>
          </div>
        </div>`;
      const rows = events.map(e => `
        <tr>
          <td>${e.FeedIndex}</td>
          <td>${e.ScheduledAt}</td>
          <td class="num">${e.AmountExpected}</td>
          <td>
            <input type="number" class="amountGiven" data-id="${e.EventID}"
                   value="${e.AmountGiven ?? ""}" placeholder="g">
          </td>
          <td>
            <input type="text" class="obsNote" data-id="${e.EventID}"
                   value="${e.Observation ?? ""}" placeholder="Ghi chú">
          </td>
          <td>
            <button class="btn btn-primary btn-xs act-save-event" data-id="${e.EventID}">
              ${e.ExecutedAt ? "✅" : "Lưu"}
            </button>
          </td>
        </tr>`).join("");
      const table = `
        <table class="event-table" style="margin-top:10px">
          <tr>
            <th>Cữ</th>
            <th>Giờ</th>
            <th>Đề xuất (g)</th>
            <th>Thực tế (g)</th>
            <th>Ghi chú</th>
            <th></th>
          </tr>
          ${rows}
        </table>`;
      $("#feed-detail-body").html(meta + table);
    });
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
    const grams = r.daily_feed_g;
    const split = r.split || [0.4, 0.3, 0.3];
    const parts = [
      { label: "Sáng",  pct: split[0], time: "08:00" },
      { label: "Trưa",  pct: split[1], time: "13:00" },
      { label: "Chiều", pct: split[2], time: "17:00" },
    ];
    const tbl = parts.map((p, i) =>
      `<tr>
        <td>${i + 1} (${p.label})</td>
        <td>${p.time}</td>
        <td class="num">${(grams * p.pct).toFixed(1)}</td>
      </tr>`
    ).join("");
    $("#feed-result-body").html(`
      <div class="result-box">
        <div class="result-head">Kết quả tính toán</div>
        <div class="grid-2">
          <div>🔢 Tỷ lệ ăn: <span class="num">${r.feed_rate_pct} % trọng lượng/ngày</span></div>
          <div>🍽️ Tổng/ngày: <span class="num">${grams} g</span></div>
        </div>
        <table>
          <tr><th>Cữ</th><th>Khung giờ</th><th>Lượng (g)</th></tr>
          ${tbl}
        </table>
        <div class="hint" style="margin-top:8px">${r.recommendation || ""}</div>
      </div>`);
    if (r.ai_warning) {
      const warnSafe = String(r.ai_warning).replace(/[<>&]/g, s => ({ '<':'&lt;','>':'&gt;','&':'&amp;' }[s]));
      $("#feed-result-body").append(
        `<div class="hint" style="color:#b33;margin-top:8px">
           ⚠ ${warnSafe}
         </div>
         <div style="margin-top:12px;text-align:center">
           <button id="btn-recalc-no-cache" class="btn btn-outline">
             <span class="material-icons" style="vertical-align:middle">refresh</span>
             Tính lại (bỏ cache)
           </button>
         </div>`
      );
    }
  }

  // cho phép truyền forceRefresh để ép backend xóa cache
  function calculateFeeding(forceRefresh = false) {
    if (!selectedPond) {
      pushToast("Chưa chọn hồ!", "error");
      return;
    }
    const mode       = $('input[name="calc-mode"]:checked').val() || "ai";
    const manualRate = parseFloat($("#manual-rate").val() || "0");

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

    if (mode === "manual" && manualRate > 0) {
      payload.manual_rate_pct = manualRate;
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
        <div class="hint">Đang tính toán${mode==="ai" ? " bằng AI" : " (chế độ thủ công)"}...</div>
      </div>`);
    openModal("#feed-result-modal");

    $.ajax({
      url: apiBase + "feeding_advisor.php",
      method: "POST",
      contentType: "application/json",
      data: JSON.stringify(payload),
      success: function (res) {
        if (!res.success) {
          pushToast(res.error || "Tính toán thất bại", "error");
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
      },
      error: function () {
        pushToast("Lỗi kết nối máy chủ", "error");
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
    const given = Number($(`.amountGiven[data-id='${eventId}']`).val() || 0);
    const note  = $(`.obsNote[data-id='${eventId}']`).val() || "";
    $.ajax({
      url: apiBase + "update_event.php",
      method: "POST",
      contentType: "application/json",
      data: JSON.stringify({ event_id: eventId, amount_given: given, observation: note }),
      success: function (res) {
        if (!res.success) {
          pushToast(res.error || "Cập nhật thất bại", "error");
          return;
        }
        pushToast("Đã cập nhật cữ ăn.", "success");
        const btn = document.querySelector(`.act-save-event[data-id='${eventId}']`);
        if (btn) btn.textContent = "✅";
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

  // Hiện/ẩn input % thủ công khi đổi chế độ
  $(document).on("change", 'input[name="calc-mode"]', function () {
    const mode = $('input[name="calc-mode"]:checked').val() || "ai";
    $("#manual-rate-wrap").toggleClass("hidden", mode !== "manual");
  });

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
    openPlanDetail($(this).data("id"));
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

  // Nút "Tính lại (bỏ cache)" khi AI lỗi / fallback
  $(document).on("click", "#btn-recalc-no-cache", function () {
    $("#feed-result-body").html(`
      <div style="text-align:center">
        <div class="spinner"></div>
        <div class="hint">Đang tính lại (bỏ cache)...</div>
      </div>
    `);
    calculateFeeding(true);
  });

  // ====== ẨN 2 Ô NHẬP SỐ CÁ / TRỌNG LƯỢNG (PHƯƠNG ÁN B) ======
  // -> dữ liệu được lấy tự động từ get_feeding_context.php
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

  // Auto open planner nếu người dùng chọn "Có"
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
