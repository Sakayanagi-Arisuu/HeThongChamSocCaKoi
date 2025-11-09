// /HeThongChamSocCaKoi/assets/js/customer/salt_plan.js
(function () {
  // ====== DOM ======
  const modal = document.getElementById('salt-planner-modal');
  const backdrop = modal?.querySelector('.salt-modal__backdrop');
  const btnCalc = document.getElementById('btn-calc-salt');
  const btnSaveLegacy = document.getElementById('btn-save-plan'); // giữ để tương thích
  const resultModal = document.getElementById('salt-result-modal');
  const resultBody = document.getElementById('salt-result-body');
  const btnSavePlan2 = document.getElementById('btn-save-plan-2');

  const selMode = document.getElementById('plan-mode');
  const inpTarget = document.getElementById('target-salinity');
  const inpCurrent = document.getElementById('current-salinity');
  const inpVolume = document.getElementById('pond-volume');
  const selFragile = document.getElementById('fragile');
  const inpRamp = document.getElementById('ramp-permil');
  const inpInterval = document.getElementById('interval-hours');
  const txtNote = document.getElementById('plan-note');
  const previewLegacy = document.getElementById('salt-preview'); // không dùng nữa

  // ====== Notify Modal (thay alert/confirm) ======
  const mNotify = document.getElementById('notify-modal');
  const notifyTitle = document.getElementById('notify-title');
  const notifyMsg = document.getElementById('notify-message');
  const notifyActions = document.getElementById('notify-actions');

  function showAlert(message, title='Thông báo'){
    if(!mNotify) return alert(message);
    notifyTitle.textContent = title;
    notifyMsg.innerHTML = message;
    notifyActions.innerHTML = `<button class="btn btn-primary" data-close="1">OK</button>`;
    mNotify.classList.add('show');
    mNotify.querySelectorAll('[data-close]').forEach(b=>b.addEventListener('click',()=>mNotify.classList.remove('show'), {once:true}));
  }
  function showConfirm(message, onYes, title='Xác nhận'){
    if(!mNotify) { if(confirm(message)) onYes?.(); return; }
    notifyTitle.textContent = title;
    notifyMsg.innerHTML = message;
    notifyActions.innerHTML = `
      <button class="btn btn-outline" data-close="1">Hủy</button>
      <button class="btn btn-danger" id="notify-yes">Đồng ý</button>`;
    mNotify.classList.add('show');
    mNotify.querySelectorAll('[data-close]').forEach(b=>b.addEventListener('click',()=>mNotify.classList.remove('show'), {once:true}));
    const yes = document.getElementById('notify-yes');
    yes?.addEventListener('click', ()=>{ mNotify.classList.remove('show'); onYes?.(); }, {once:true});
  }

  // ====== Constants (điều chỉnh theo nghiên cứu) ======
  // Tham khảo UF/IFAS: 0.1–0.3% thường dùng; KoiClub San Diego: có cây → không vượt 0.1%; điều trị có thể 0.3% (xem citations trong câu trả lời). 
  const LIMITS = {
    maintenance: { min: 0.10, max: 0.20 },      // %
    anti_nitrite:{ min: 0.20, max: 0.30 },
    treatment:   { min: 0.30, max: 0.50 },
    intensive:   { min: 0.30, max: 0.50 },      // "điều trị nâng" (đẩy nhanh)
    fragileMaxFry:    0.15,                     // cá con
    fragileMaxPlants: 0.10,                     // có cây (khuyến nghị không vượt 0.1%)
    fragileMaxBoth:   0.10,
    maxRamp:          1.00,     // ‰/ngày (thường)
    maxRampFragile:   0.50,     // ‰/ngày (nhạy cảm)
    // chuyên sâu: cho phép hơn trong giới hạn an toàn (chỉ khi không nhạy cảm)
    maxRampIntensive: 2.00      // ‰/ngày ≈ +0.2% mỗi ngày
  };

  // ====== Utils ======
  const clamp = (v, min, max) => Math.min(Math.max(v, min), max);
  const toNum = (v, def=0) => { const n = parseFloat(v); return Number.isFinite(n) ? n : def; };
  const fmtGram = g => `${Math.round(g).toLocaleString('vi-VN')} g`;
  const fmtPct = p => `${(+p).toFixed(2)}%`;
  const gramsForDeltaPercent = (dPct, volL) => Math.max(0, dPct) * 10 * volL; // 1% = 10 g/L
  const fractionToReduce = (S0, S1) => (S0<=0 || S1>=S0) ? 0 : clamp(1 - (S1/S0), 0, 1);

  // dd/mm/yyyy HH:mm:ss
  function fmtDateTime(ts){
    const d = (ts instanceof Date) ? ts : new Date(ts);
    const pad = n => n.toString().padStart(2,'0');
    return `${pad(d.getDate())}/${pad(d.getMonth()+1)}/${d.getFullYear()} ${pad(d.getHours())}:${pad(d.getMinutes())}:${pad(d.getSeconds())}`;
  }

  function labelMode(mode) {
    switch(mode){
      case 'maintenance': return 'Duy trì';
      case 'anti_nitrite': return 'Bảo vệ nitrite';
      case 'treatment': return 'Điều trị';
      case 'intensive': return 'Điều trị nâng';
      default: return 'Tùy chỉnh';
    }
  }

  // ====== Modal controls ======
  function openModal(){ if(!modal) return; modal.classList.add('show'); document.addEventListener('keydown', escClose); }
  function closeModal(){ if(!modal) return; modal.classList.remove('show'); document.removeEventListener('keydown', escClose); }
  function escClose(e){ if(e.key==='Escape') { closeModal(); resultModal?.classList.remove('show'); mNotify?.classList.remove('show'); } }

  backdrop?.addEventListener('click', (e) => {
    if (e.target.dataset.close === '1' || e.target === backdrop) closeModal();
  });
  modal?.querySelectorAll('[data-close]').forEach(btn => btn.addEventListener('click', closeModal));

  // ====== Prefill theo Mode ======
  selMode?.addEventListener('change', () => {
    if (!selMode || !inpTarget) return;
    const mode = selMode.value;
    if (mode === 'custom') return;

    const r = LIMITS[mode] || LIMITS.maintenance;
    const mid = ((r.min + r.max) / 2);
    inpTarget.value = mid.toFixed(2);

    // "Điều trị nâng" → gợi ý ga mạnh hơn
    if (mode === 'intensive'){
      inpInterval.value = 8;         // 0.05% mỗi 8h hoặc 0.1% mỗi 12h
      inpRamp.value = (1.50).toFixed(2); // 1.5‰/ngày (≈ 0.05%/8h)
    }
  });

  // realtime target khi đổi "đối tượng nhạy cảm"
  selFragile?.addEventListener('change', ()=>{
    const f = selFragile.value;
    const cap = (f==='fry') ? LIMITS.fragileMaxFry
              : (f==='plants') ? LIMITS.fragileMaxPlants
              : (f==='fry_plants') ? LIMITS.fragileMaxBoth
              : null;
    if(cap){
      const t = toNum(inpTarget.value, 0);
      if(!t || t>cap){ inpTarget.value = cap.toFixed(2); }
    }
  });

  // ====== Gợi ý ramp/interval ======
  function recommendRampAndInterval(deltaPercent, isFragile, mode){
    // mặc định
    let ramp = isFragile ? 0.4 : 0.8;   // ‰/ngày
    let interval = isFragile ? 24 : 12; // giờ

    if (mode === 'intensive' && !isFragile){
      // hai chiến lược: 0.05%/8h (1.5‰/ngày) hoặc 0.1%/12h (2.0‰/ngày)
      // nếu Δ% >= 0.30 → chọn 0.1%/12h cho nhanh hơn
      if (deltaPercent >= 0.30){ ramp = 2.0; interval = 12; }
      else { ramp = 1.5; interval = 8; }
    } else {
      if (deltaPercent < 0.10){ ramp = isFragile ? 0.3 : 0.5; interval = isFragile ? 24 : 12; }
      else if (deltaPercent > 0.30){ ramp = isFragile ? 0.4 : 1.0; interval = isFragile ? 24 : 12; }
    }

    const cap = mode === 'intensive' && !isFragile ? LIMITS.maxRampIntensive : (isFragile ? LIMITS.maxRampFragile : LIMITS.maxRamp);
    return { rampPermil: +Math.min(ramp, cap).toFixed(2), intervalHours: interval };
  }

  // lấy salinity gần nhất theo PondID
  async function fetchLatestSalinity(pondId){
    try{
      const res = await fetch('/HeThongChamSocCaKoi/backend/api/customer/water_params/list.php');
      const arr = await res.json();
      const list = Array.isArray(arr) ? arr : (Array.isArray(arr?.items) ? arr.items : []);
      const row = list.find(x => String(x.PondID) === String(pondId));
      const salt = parseFloat(row?.Salt ?? row?.salinity ?? row?.Salinity ?? 0);
      return Number.isFinite(salt) ? salt : 0;
    }catch{ return 0; }
  }

  // ====== Core tính plan ======
  function buildPlan() {
    // Guard thiếu DOM
    if (!selMode || !inpTarget || !inpCurrent || !inpVolume || !selFragile || !inpRamp || !inpInterval || !txtNote){
      return { ok:false, html:`<div class="result-box"><div class="result-head">⚠️ Thiếu phần tử trong modal. Vui lòng dùng file salt_modal_planner.php mới.</div></div>` };
    }

    const mode = selMode.value;
    let target = toNum(inpTarget.value, NaN); // %
    let current = toNum(inpCurrent.value, 0); // %
    const volume = Math.max(0, Math.round(toNum(inpVolume.value, 0))); // L
    const fragile = selFragile.value; // none/fry/plants/fry_plants
    let rampPermil = toNum(inpRamp.value, NaN); // ‰/ngày
    let intervalHours = Math.max(1, Math.round(toNum(inpInterval.value, 0))); // 0 => gợi ý

    if (!Number.isFinite(target) || target <= 0) {
      return { ok:false, html:`<div class="result-box"><div class="result-head">⚠️ Vui lòng nhập nồng độ mục tiêu hợp lệ.</div></div>` };
    }
    if (volume <= 0) {
      return { ok:false, html:`<div class="result-box"><div class="result-head">⚠️ Vui lòng nhập thể tích hồ (L).</div></div>` };
    }

    const isFragile = fragile !== 'none';
    const modeWarning = [];

    // áp trần mục tiêu cho nhạy cảm
    if (isFragile){
      const cap = fragile==='fry' ? LIMITS.fragileMaxFry
               : fragile==='plants' ? LIMITS.fragileMaxPlants
               : LIMITS.fragileMaxBoth;
      if (target > cap){ modeWarning.push(`Đối tượng nhạy cảm: tự động hạ mục tiêu xuống ${fmtPct(cap)}.`); target = cap; inpTarget.value = target.toFixed(2); }
      if (mode === 'intensive'){ modeWarning.push(`Đã giảm cường độ vì có đối tượng nhạy cảm.`); }
    }

    const totalDelta = Math.max(0, target - current);
    if (!Number.isFinite(rampPermil) || rampPermil <= 0 || intervalHours <= 0){
      const rec = recommendRampAndInterval(totalDelta, isFragile, mode);
      rampPermil = rec.rampPermil; inpRamp.value = rampPermil.toFixed(2);
      intervalHours = rec.intervalHours; inpInterval.value = intervalHours;
    }

    // giới hạn ramp theo nhóm
    const rampCap = (mode === 'intensive' && !isFragile) ? LIMITS.maxRampIntensive : (isFragile ? LIMITS.maxRampFragile : LIMITS.maxRamp);
    if (rampPermil > rampCap) {
      modeWarning.push(`Giảm tốc độ tăng mỗi ngày xuống ${rampCap.toFixed(2)}‰/ngày để an toàn.`);
      rampPermil = rampCap; inpRamp.value = rampPermil.toFixed(2);
    }

    const range = LIMITS[mode] || null;
    if (range) {
      if (target < range.min) modeWarning.push(`Mục tiêu (${fmtPct(target)}) thấp hơn khuyến nghị "${labelMode(mode)}" (${fmtPct(range.min)}–${fmtPct(range.max)}).`);
      if (target > range.max) modeWarning.push(`Mục tiêu (${fmtPct(target)}) cao hơn khuyến nghị "${labelMode(mode)}" (${fmtPct(range.min)}–${fmtPct(range.max)}).`);
    }

    // cần giảm muối → đề xuất thay nước
    if (current > target) {
      const frac = fractionToReduce(current, target);
      const percent = (frac * 100);
      const liters = Math.round(frac * volume);
      const tip = (percent > 35)
        ? `Nên chia 2–3 lần thay (25–30%) và kiểm tra lại salinity.`
        : `Có thể thay một lần, kiểm tra lại sau 1–2 giờ.`;
      const html = `
        <div class="result-box">
          <div class="result-head">🎯 Mục tiêu: giảm từ ${fmtPct(current)} xuống ${fmtPct(target)}</div>
          <div class="grid-2">
            <div>Cần thay:</div><div class="num">${percent.toFixed(0)}% (~${liters.toLocaleString('vi-VN')} L)</div>
            <div>Thể tích hồ:</div><div>${volume.toLocaleString('vi-VN')} L</div>
            <div>Khoảng cách giữa các bước:</div><div>${intervalHours} giờ</div>
          </div>
          <div class="hint" style="margin-top:6px">${tip}</div>
        </div>`;
      return { ok:true, reduce:true, frac, liters, html,
        summary: { mode, target, current, volume, rampPermil, intervalHours, fragile, note: txtNote.value.trim() } };
    }

    // Δ% mỗi bước = ramp(‰/ngày)*0.1*(interval/24)
    const stepPercent = rampPermil * 0.1 * (intervalHours / 24);
    const steps = [];
    let sal = current, remain = Math.max(0, target - current);
    const totalGrams = gramsForDeltaPercent(remain, volume);
    const startTime = Date.now();
    let i = 1;
    while (remain > 1e-6) {
      const d = Math.min(stepPercent, remain);
      sal = +(sal + d);
      const grams = gramsForDeltaPercent(d, volume);
      const scheduledAt = new Date(startTime + (i-1)*intervalHours*3600*1000);
      steps.push({
        StepIndex: i,
        ScheduledAt: fmtDateTime(scheduledAt),
        DeltaPercent: +(d.toFixed(4)),
        ExpectedSaltGrams: Math.round(grams),
        ExpectedPercentAfter: +(sal.toFixed(3))
      });
      remain -= d; i++; if (i > 365) break;
    }

    const table = steps.map(s => `
      <tr>
        <td>Bước ${s.StepIndex}</td>
        <td>${s.ScheduledAt}</td>
        <td>+${(s.DeltaPercent*10).toFixed(1)}‰ (${fmtPct(s.DeltaPercent)})</td>
        <td class="num">${fmtGram(s.ExpectedSaltGrams)}</td>
        <td>${fmtPct(s.ExpectedPercentAfter)}</td>
      </tr>
    `).join('');

    const warningsHtml = (modeWarning.length
      ? `<div class="hint" style="margin-top:6px">${modeWarning.map(x => `• ${x}`).join('<br>')}</div>`
      : '');

    const html = `
      <div class="result-box">
        <div class="result-head">🎯 Mục tiêu: ${fmtPct(target)} • Hiện tại: ${fmtPct(current)}</div>
        <div class="grid-2">
          <div>Thể tích hồ:</div><div>${volume.toLocaleString('vi-VN')} L</div>
          <div>Tăng mỗi ngày:</div><div>${rampPermil.toFixed(2)}‰/ngày (${fmtPct(rampPermil*0.1)}/ngày)</div>
          <div>Khoảng cách bước:</div><div>${intervalHours} giờ</div>
          <div>Tổng muối cần:</div><div class="num">${fmtGram(totalGrams)} (~${(totalGrams/1000).toFixed(2)} kg)</div>
          <div>Số bước:</div><div>${steps.length} bước</div>
        </div>
        ${warningsHtml}
        <div style="overflow:auto; margin-top:8px">
          <table class="table">
            <thead><tr><th>Bước</th><th>Lịch</th><th>Mức tăng</th><th>Muối cần</th><th>Ước tính sal</th></tr></thead>
            <tbody>${table || `<tr><td colspan="5" style="padding:8px">Không có bước nào.</td></tr>`}</tbody>
          </table>
        </div>
      </div>`;

    return {
      ok: true, reduce: false, html, steps,
      summary: { mode, target:+target.toFixed(2), current:+current.toFixed(2), volume,
        rampPermil:+rampPermil.toFixed(2), intervalHours, fragile, note: txtNote.value.trim() },
      totals: { totalGrams: Math.round(totalGrams), days: steps.length },
      stepPercent
    };
  }

  // ====== Events ======
  // 1) Bỏ preview cũ; tính xong → mở modal kết quả (xoay 2s)
  btnSaveLegacy?.classList.add('hidden');
  btnCalc?.addEventListener('click', () => {
    if(!resultModal) return;
    resultBody.innerHTML = `<div style="text-align:center"><div class="spinner"></div><div class="hint">Đang tính toán...</div></div>`;
    resultModal.classList.add('show');
    setTimeout(()=>{
      const plan = buildPlan();
      resultBody.innerHTML = plan.html;
      // bật nút save nếu hợp lệ
      btnSavePlan2?.classList.toggle('hidden', !plan.ok);
    }, 2000);
  });

  // 2) Lưu kế hoạch (từ modal kết quả)
  btnSavePlan2?.addEventListener('click', async () => {
    const plan = buildPlan();
    if (!plan.ok) { resultBody.innerHTML = plan.html; btnSavePlan2.classList.add('hidden'); return; }
    const pondId = (window.selectedPond || null);
    if (!pondId) { showAlert('Vui lòng chọn hồ trước!'); return; }

    const payload = {
      PondID: pondId,
      Mode: (plan.summary.mode === 'maintenance' ? 'main' : (plan.summary.mode === 'treatment' ? 'hospital' : (plan.summary.mode==='intensive' ? 'hospital' : 'main'))),
      Purpose: (plan.summary.mode === 'maintenance' ? 'stabilize' : plan.summary.mode === 'anti_nitrite' ? 'nitrite' : 'treat'),
      HasFry: plan.summary.fragile === 'fry' || plan.summary.fragile === 'fry_plants' ? 1 : 0,
      HasPlants: plan.summary.fragile === 'plants' || plan.summary.fragile === 'fry_plants' ? 1 : 0,
      VolumeLiters: plan.summary.volume,
      StartPercent: plan.summary.current,
      TargetPercent: plan.summary.target,
      StepPercent: +((plan.stepPercent ?? (plan.summary.rampPermil*0.1*(plan.summary.intervalHours/24)))).toFixed(4),
      IntervalHours: plan.summary.intervalHours,
      Note: plan.summary.note,
      ReduceByWaterChange: plan.reduce ? 1 : 0,
      Steps: plan.reduce ? [] : plan.steps,
      WaterChange: plan.reduce ? { Fraction: plan.frac, Liters: plan.liters } : null
    };

    try {
      const res = await fetch('/HeThongChamSocCaKoi/backend/api/customer/salt/create_plan.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(payload)
      });
      const data = await res.json();
      if (!data || !data.success) {
        showAlert('Không thể lưu kế hoạch: ' + (data?.error || 'Lỗi không xác định'));
        return;
      }
      showAlert('Đã lưu kế hoạch châm muối.');
      resultModal.classList.remove('show');
      closeModal();
      // Mở cột phải & làm mới danh sách "tất cả hồ"
      document.body.classList.add('show-plans');
      if (typeof window.refreshAllActivePlans === 'function') {
        setTimeout(() => window.refreshAllActivePlans(), 120);
      } else if (typeof window.refreshMiniPlans === 'function') {
        setTimeout(() => window.refreshMiniPlans(), 120); // fallback
      }
    } catch (e) {
      showAlert('Lỗi kết nối máy chủ khi lưu kế hoạch.');
    }
  });

  // ====== Public API ======
  // helper: parse thể tích (ưu tiên Liters nếu có; nếu không, đoán m3<->L)
  function normalizeVolumeLiters(p){
    if (p.VolumeLiters) return Math.round(+p.VolumeLiters);
    const v = +p.Volume || 0;
    // nếu người dùng nhập m³ (ví dụ 10) → chuyển 10,000 L; giả thiết: < 200 coi là m³
    if (v > 0 && v <= 200) return Math.round(v*1000);
    return Math.round(v); // giả định đã là L
  }

  async function openSaltPlanner(pondId) {
    try {
      if (!inpVolume || !inpCurrent || !inpTarget || !inpRamp || !inpInterval) {
        showAlert('Thiếu phần tử trong modal. Vui lòng dùng file salt_modal_planner.php mới.');
        return;
      }

      // Volume
      let volume = 0, p=null;
      if (Array.isArray(window.ponds) && window.ponds.length) {
        p = window.ponds.find(x => String(x.PondID) === String(pondId));
      } else {
        const res = await fetch('/HeThongChamSocCaKoi/backend/api/customer/ponds/list.php');
        const arr = await res.json();
        p = Array.isArray(arr) ? arr.find(x => String(x.PondID) === String(pondId)) : null;
      }
      if (p) volume = normalizeVolumeLiters(p);
      if (volume > 0) inpVolume.value = Math.round(volume);

      // Current salinity
      const latest = await fetchLatestSalinity(pondId);
      inpCurrent.value = (+latest || 0).toFixed(2);
    } catch {}
    if (!inpTarget.value)  inpTarget.value  = '0.15';
    if (!inpRamp.value)    inpRamp.value    = LIMITS.maxRamp.toFixed(2);
    if (!inpInterval.value) inpInterval.value = 24;
    if (txtNote) txtNote.value = '';
    if (previewLegacy) previewLegacy.innerHTML = '';
    if (btnSaveLegacy) btnSaveLegacy.classList.add('hidden');
    openModal();
  }

  window.openSaltPlanner = openSaltPlanner;

})();
