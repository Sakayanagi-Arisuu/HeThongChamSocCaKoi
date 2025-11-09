// /HeThongChamSocCaKoi/assets/js/customer/salt_plan.js
(function () {
  // ====== DOM ======
  const modal = document.getElementById('salt-planner-modal');
  const backdrop = modal?.querySelector('.salt-modal__backdrop');
  const btnCalc = document.getElementById('btn-calc-salt');
  const btnSave = document.getElementById('btn-save-plan');

  const selMode = document.getElementById('plan-mode');
  const inpTarget = document.getElementById('target-salinity');
  const inpCurrent = document.getElementById('current-salinity');
  const inpVolume = document.getElementById('pond-volume');
  const selFragile = document.getElementById('fragile');
  const inpRamp = document.getElementById('ramp-permil');
  const inpInterval = document.getElementById('interval-hours');
  const txtNote = document.getElementById('plan-note');
  const preview = document.getElementById('salt-preview');

  // ====== Constants ======
  const LIMITS = {
    maintenance: { min: 0.10, max: 0.20 },     // %
    anti_nitrite:{ min: 0.20, max: 0.30 },
    treatment:   { min: 0.30, max: 0.50 },
    fragileMax:  0.15,
    maxRamp:     1.00,     // ‰/ngày
    maxRampFragile: 0.50,  // ‰/ngày
  };

  // ====== Utils ======
  const clamp = (v, min, max) => Math.min(Math.max(v, min), max);
  const toNum = (v, def=0) => { const n = parseFloat(v); return Number.isFinite(n) ? n : def; };
  const fmtGram = g => `${Math.round(g).toLocaleString('vi-VN')} g`;
  const fmtPct = p => `${(+p).toFixed(2)}%`;
  const toast = (m)=> (window.showToast ? window.showToast(m) : alert(m));

  // 1% = 10 g/L
  const gramsForDeltaPercent = (dPct, volL) => Math.max(0, dPct) * 10 * volL;
  const fractionToReduce = (S0, S1) => (S0<=0 || S1>=S0) ? 0 : clamp(1 - (S1/S0), 0, 1);

  // ====== Modal controls ======
  function openModal(){ if(!modal) return; modal.classList.add('show'); document.addEventListener('keydown', escClose); }
  function closeModal(){ if(!modal) return; modal.classList.remove('show'); document.removeEventListener('keydown', escClose); }
  function escClose(e){ if(e.key==='Escape') closeModal(); }

  backdrop?.addEventListener('click', (e) => {
    if (e.target.dataset.close === '1' || e.target === backdrop) closeModal();
  });
  modal?.querySelectorAll('[data-close]').forEach(btn => btn.addEventListener('click', closeModal));

  // ====== Prefill theo Mode ======
  selMode?.addEventListener('change', () => {
    if (!selMode || !inpTarget) return;
    const mode = selMode.value;
    if (mode === 'custom') return;
    const r = LIMITS[mode];
    if (!r) return;
    const mid = ((r.min + r.max) / 2);
    inpTarget.value = mid.toFixed(2);
  });

  // ====== Gợi ý ramp/interval ======
  function recommendRampAndInterval(deltaPercent, isFragile){
    let ramp = isFragile ? 0.4 : 0.8;   // ‰/ngày
    let interval = isFragile ? 24 : 12; // giờ
    if (deltaPercent < 0.10){ ramp = isFragile ? 0.3 : 0.5; interval = isFragile ? 24 : 12; }
    else if (deltaPercent > 0.30){ ramp = isFragile ? 0.4 : 1.0; interval = isFragile ? 24 : 12; }
    const cap = isFragile ? LIMITS.maxRampFragile : LIMITS.maxRamp;
    return { rampPermil: +Math.min(ramp, cap).toFixed(2), intervalHours: interval };
  }

  // Lấy salinity gần nhất theo PondID từ water_params/list.php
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
    if (!selMode || !inpTarget || !inpCurrent || !inpVolume || !selFragile || !inpRamp || !inpInterval || !txtNote || !preview){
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

    const totalDelta = Math.max(0, target - current);
    if (!Number.isFinite(rampPermil) || rampPermil <= 0 || intervalHours <= 0){
      const rec = recommendRampAndInterval(totalDelta, isFragile);
      rampPermil = rec.rampPermil; inpRamp.value = rampPermil.toFixed(2);
      intervalHours = rec.intervalHours; inpInterval.value = intervalHours;
    }

    const rampCap = isFragile ? LIMITS.maxRampFragile : LIMITS.maxRamp;
    if (rampPermil > rampCap) {
      modeWarning.push(`Giảm tốc độ tăng mỗi ngày xuống ${rampCap.toFixed(2)}‰/ngày để an toàn.`);
      rampPermil = rampCap; inpRamp.value = rampPermil.toFixed(2);
    }

    const range = LIMITS[mode] || null;
    if (range) {
      if (target < range.min) modeWarning.push(`Mục tiêu (${fmtPct(target)}) thấp hơn khuyến nghị "${labelMode(mode)}" (${fmtPct(range.min)}–${fmtPct(range.max)}).`);
      if (target > range.max) modeWarning.push(`Mục tiêu (${fmtPct(target)}) cao hơn khuyến nghị "${labelMode(mode)}" (${fmtPct(range.min)}–${fmtPct(range.max)}).`);
    }
    if (isFragile && target > LIMITS.fragileMax) {
      modeWarning.push(`Đối tượng nhạy cảm: tự động hạ mục tiêu xuống ${fmtPct(LIMITS.fragileMax)}.`);
      target = LIMITS.fragileMax; inpTarget.value = target.toFixed(2);
    }

    // Trường hợp cần giảm muối (đề xuất thay nước)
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
        ScheduledAt: scheduledAt.toISOString().slice(0,19).replace('T',' '),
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

    const warningsHtml = modeWarning.length
      ? `<div class="hint" style="margin-top:6px">${modeWarning.map(x => `• ${x}`).join('<br>')}</div>` : '';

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

  function labelMode(mode) {
    switch(mode){
      case 'maintenance': return 'Duy trì';
      case 'anti_nitrite': return 'Bảo vệ nitrite';
      case 'treatment': return 'Điều trị';
      default: return 'Tùy chỉnh';
    }
  }

  // ====== Events ======
  btnSave?.classList.add('hidden');
  btnCalc?.addEventListener('click', () => {
    const plan = buildPlan();
    if (preview) preview.innerHTML = plan.html;
    if (btnSave) btnSave.classList.toggle('hidden', !plan.ok);
  });

  btnSave?.addEventListener('click', async () => {
    const plan = buildPlan();
    if (!plan.ok) { if (preview) preview.innerHTML = plan.html; btnSave.classList.add('hidden'); return; }
    const pondId = (window.selectedPond || null);
    if (!pondId) { toast('Vui lòng chọn hồ trước!'); return; }

    const payload = {
      PondID: pondId,
      Mode: (plan.summary.mode === 'maintenance' ? 'main' : (plan.summary.mode === 'treatment' ? 'hospital' : 'main')),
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
        toast('Không thể lưu kế hoạch: ' + (data?.error || 'Lỗi không xác định'));
        return;
      }
      toast('Đã lưu kế hoạch châm muối.');
      closeModal();
      if (typeof window.refreshMiniPlans === 'function') {
        setTimeout(() => window.refreshMiniPlans(), 120);
      }
    } catch (e) {
      toast('Lỗi kết nối máy chủ khi lưu kế hoạch.');
    }
  });

  // ====== Public API ======
  async function openSaltPlanner(pondId) {
    try {
      // Guard thiếu input
      if (!inpVolume || !inpCurrent || !inpTarget || !inpRamp || !inpInterval) {
        alert('Thiếu phần tử trong modal. Vui lòng dùng file salt_modal_planner.php mới.');
        return;
      }

      // Volume
      let volume = 0;
      if (Array.isArray(window.ponds) && window.ponds.length) {
        const p = window.ponds.find(x => String(x.PondID) === String(pondId));
        if (p && p.Volume) volume = +p.Volume;
      } else {
        const res = await fetch('/HeThongChamSocCaKoi/backend/api/customer/ponds/list.php');
        const arr = await res.json();
        const p = Array.isArray(arr) ? arr.find(x => String(x.PondID) === String(pondId)) : null;
        if (p && p.Volume) volume = +p.Volume;
      }
      if (volume > 0) inpVolume.value = Math.round(volume);

      // Current salinity
      const latest = await fetchLatestSalinity(pondId);
      inpCurrent.value = (+latest || 0).toFixed(2);
    } catch {}
    if (!inpTarget.value)  inpTarget.value  = '0.15';
    if (!inpRamp.value)    inpRamp.value    = LIMITS.maxRamp.toFixed(2);
    if (!inpInterval.value) inpInterval.value = 24;
    if (txtNote) txtNote.value = '';
    if (preview) preview.innerHTML = '';
    if (btnSave) btnSave.classList.add('hidden');
    openModal();
  }

  window.openSaltPlanner = openSaltPlanner;
})();
