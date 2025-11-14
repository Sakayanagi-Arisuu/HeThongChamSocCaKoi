/* /HeThongChamSocCaKoi/assets/js/customer/salt.js
   Gộp page + planner
   - Đồng bộ mục tiêu 100% theo "Chế độ" + "Đối tượng nhạy cảm"
   - Tăng: hiển thị “Mục tiêu: tăng từ X lên Y”
   - Bằng nhau: thông báo đã đạt mục tiêu, ẩn nút Lưu
   - Giảm: liệt kê từng bước thay nước an toàn (≤30% / ≤25% nếu nhạy cảm) + gửi bước WaterChange khi lưu
   - Alert → Toast góc phải; Confirm: nút Đồng ý kiểu act-done & hover xanh
   - NEW: Modal chi tiết
     • Hiển thị muối là số nguyên
     • Chỉ hiển thị nút “Đánh dấu hoàn thành” cho bước chưa xong đầu tiên
     • Hoàn thành từng bước cập nhật realtime (không toast, không reload)
     • Xong hết thì tự đóng modal + toast
     • “Hoàn thành tất cả”: đổi tất cả bước → hoàn thành + toast + đóng modal
   ++ UPDATE (2025-11-12):
     • Khi bấm “Hoàn thành tất cả”: mark_done plan + mark_step_done TẤT CẢ bước (server) + refresh lịch sử.
     • Lịch sử: thêm lọc theo tên hồ; modal cố định kích thước, canh giữa.
     • Định dạng ngày: Lịch sử dd/mm/yyyy; Chi tiết dùng dd/mm/yyyy HH:mm:ss.
*/
(function () {
  // ===================== DOM (PAGE) =====================
  const ddlPond = document.getElementById('pond-select');
  const autoOpen = document.getElementById('auto-open');
  const btnOpenPlanner = document.getElementById('btn-open-planner');
  const btnRefreshPlans = document.getElementById('btn-refresh-plans');
  const btnOpenHistory = document.getElementById('btn-open-history');
  const mini = document.getElementById('salt-plans-mini');
  const brief = document.getElementById('pond-brief');
  const pondImg = document.getElementById('pond-img');
  const pondName = document.getElementById('pond-name');
  const pondInfo = document.getElementById('pond-info');

  const detailModal = document.getElementById('salt-detail-modal');
  const detailBody  = document.getElementById('salt-detail-body');
  const btnDoneAll  = document.getElementById('btn-done-all');

  const historyModal = document.getElementById('salt-history-modal');
  const historyList  = document.getElementById('salt-history-list');

  // ===================== DOM (PLANNER) =====================
  const plannerModal = document.getElementById('salt-planner-modal');
  const plannerBackdrop = plannerModal?.querySelector('.salt-modal__backdrop');
  const btnCalc = document.getElementById('btn-calc-salt');

  // Kết quả (modal thứ 2)
  const resultModal = document.getElementById('salt-result-modal');
  const resultBody  = document.getElementById('salt-result-body');
  const btnSavePlan2 = document.getElementById('btn-save-plan-2');

  // Form trong planner
  const selMode    = document.getElementById('plan-mode');
  const inpTarget  = document.getElementById('target-salinity');
  const inpCurrent = document.getElementById('current-salinity');
  const inpVolume  = document.getElementById('pond-volume');
  const selFragile = document.getElementById('fragile');
  const txtNote    = document.getElementById('plan-note');

  // ===================== Notify / Confirm / Toast =====================
  const mNotify = document.getElementById('notify-modal');
  const notifyTitle = document.getElementById('notify-title');
  const notifyMsg = document.getElementById('notify-message');
  const notifyActions = document.getElementById('notify-actions');

  let toastBox = null;
  function ensureToastBox(){
    if (!toastBox){
      toastBox = document.createElement('div');
      toastBox.id = 'salt-toast';
      document.body.appendChild(toastBox);
    }
  }
  function showToast(message, type='info', timeout=2600){
    ensureToastBox();
    const icons = { info:'info', success:'check_circle', error:'error' };
    const el = document.createElement('div');
    el.className = `toast toast-${type}`;
    el.innerHTML = `
      <span class="material-icons">${icons[type] || icons.info}</span>
      <div class="toast-msg">${message}</div>
      <button class="toast-x" aria-label="Đóng">×</button>`;
    toastBox.appendChild(el);
    requestAnimationFrame(()=> el.classList.add('show'));
    const close = ()=>{ el.classList.remove('show'); setTimeout(()=> el.remove(), 200); };
    el.querySelector('.toast-x').addEventListener('click', close);
    if (timeout>0) setTimeout(close, timeout);
  }

  function showAlert(message){ showToast(message, 'success'); }
  function showError(message){ showToast(message, 'error', 3600); }

  function showConfirm(message, onYes, title='Xác nhận'){
    if(!mNotify){ if(confirm(message)) onYes?.(); return; }
    notifyTitle.textContent = title;
    notifyMsg.innerHTML = message;
    notifyActions.innerHTML = `
      <button class="btn btn-outline" data-close="1">Hủy</button>
      <button class="btn btn-outline-gray btn-approve" id="notify-yes">Đồng ý</button>`;
    mNotify.classList.add('show');
    mNotify.querySelectorAll('[data-close]').forEach(b=>b.addEventListener('click',()=>mNotify.classList.remove('show'),{once:true}));
    document.getElementById('notify-yes')?.addEventListener('click',()=>{ mNotify.classList.remove('show'); onYes?.(); },{once:true});
  }
  window.showAlert = showAlert;
  window.showConfirm = showConfirm;

  // ===================== STATE =====================
  let ponds = [];
  window.ponds = ponds;
  window.selectedPond = null;

  // ===================== CONSTANTS (planner) =====================
  const LIMITS = {
    maintenance: { min: 0.10, max: 0.20 },
    anti_nitrite:{ min: 0.20, max: 0.30 },
    treatment:   { min: 0.30, max: 0.50 },
    intensive:   { min: 0.40, max: 0.50 }, // hospital/bare tank
    fragileMaxFry:    0.15,
    fragileMaxPlants: 0.10,
    fragileMaxBoth:   0.10,
    maxRamp:          1.00,  // ‰/ngày
    maxRampFragile:   0.50,  // ‰/ngày
    maxRampIntensive: 2.00   // ‰/ngày
  };
  const MODE_ALIASES = {
    main:'maintenance', stabilize:'maintenance',
    nitrite:'anti_nitrite',
    hospital:'intensive',
    treat:'treatment', treatment:'treatment'
  };
  const MAX_CONTINUOUS = 0.50; // mức tối đa cho kế hoạch liên tục

  // ===================== UTILS (dùng chung) =====================
  const clamp = (v, min, max) => Math.min(Math.max(v, min), max);
  const toNum = (v, def=0) => { const n = parseFloat(v); return Number.isFinite(n) ? n : def; };
  const fmtInt = v => Math.round(+v||0).toLocaleString('vi-VN');
  const fmtGram = g => `${Math.round(g).toLocaleString('vi-VN')} g`;
  const fmtPct = p => `${(+p).toFixed(2)}%`;
  const gramsForDeltaPercent = (dPct, volL) => Math.max(0, dPct) * 10 * volL; // 1% = 10 g/L
  const pad = n => n.toString().padStart(2,'0');
  const fmtView = ts => { const d=new Date(ts); return `${pad(d.getDate())}/${pad(d.getMonth()+1)}/${d.getFullYear()} ${pad(d.getHours())}:${pad(d.getMinutes())}:${pad(d.getSeconds())}`; };
  const fmtSql  = ts => { const d=new Date(ts); return `${d.getFullYear()}-${pad(d.getMonth()+1)}-${pad(d.getDate())} ${pad(d.getHours())}:${pad(d.getMinutes())}:${pad(d.getSeconds())}`; };
  // NEW: dd/mm/yyyy cho phần Lịch sử
  function fmtDateOnly(ts){
    if(!ts) return '-';
    const s = String(ts);
    const m = s.match(/(\d{4})[-/](\d{1,2})[-/](\d{1,2})/);
    if(m){ const y=+m[1], mo=+m[2], d=+m[3]; return `${pad(d)}/${pad(mo)}/${y}`; }
    try{ const d=new Date(s.replace(/-/g,'/')); if(!isNaN(d)) return `${pad(d.getDate())}/${pad(d.getMonth()+1)}/${d.getFullYear()}`; }catch{}
    return s;
  }

  function normMode(m){ return MODE_ALIASES[m] || m || 'maintenance'; }
  function modeMidpoint(m){
    const r = LIMITS[m] || LIMITS.maintenance;
    return +(((r.min + r.max)/2).toFixed(2));
  }
  function getFragileCap(f){
    return f==='fry' ? LIMITS.fragileMaxFry
         : f==='plants' ? LIMITS.fragileMaxPlants
         : f==='fry_plants' ? LIMITS.fragileMaxBoth
         : null;
  }
  function applyTargetFromSelectors(){
    const m   = normMode(selMode?.value);
    let tgt   = modeMidpoint(m);
    const cap = getFragileCap(selFragile?.value);
    if (cap != null) tgt = Math.min(tgt, cap);
    tgt = Math.min(tgt, MAX_CONTINUOUS);
    if (inpTarget) inpTarget.value = tgt.toFixed(2);
  }
  function clampTargetOnBlur(){
    if(!inpTarget) return;
    const cap = getFragileCap(selFragile?.value);
    const min = 0.10;
    const max = cap!=null ? Math.min(MAX_CONTINUOUS, cap) : MAX_CONTINUOUS;
    let v = parseFloat(inpTarget.value);
    if(!Number.isFinite(v)) v = modeMidpoint(normMode(selMode?.value));
    v = Math.max(min, Math.min(max, v));
    inpTarget.value = v.toFixed(2);
  }

  // ===================== PAGE INIT =====================
  (async function initPage(){
    const savedAuto = localStorage.getItem('autoOpenSalt');
    if(savedAuto) autoOpen.value = savedAuto;
    autoOpen.addEventListener('change', ()=> localStorage.setItem('autoOpenSalt', autoOpen.value));

    await loadPonds();
    bindPageUI();

    document.querySelectorAll('.salt-modal').forEach(mod=>{
      const backdrop = mod.querySelector('.salt-modal__backdrop');
      backdrop?.addEventListener('click', (e)=>{ if(e.target===backdrop || e.target.dataset.close==='1') mod.classList.remove('show'); });
      mod.querySelectorAll('[data-close]').forEach(b=>b.addEventListener('click',()=>mod.classList.remove('show')));
    });

    ['change','input'].forEach(ev=>{
      selMode   && selMode.addEventListener(ev, applyTargetFromSelectors);
      selFragile&& selFragile.addEventListener(ev, applyTargetFromSelectors);
    });
    inpTarget && inpTarget.addEventListener('blur', clampTargetOnBlur);
  })();

  async function loadPonds(){
    ddlPond.innerHTML='<option>Đang tải...</option>';
    try{
      const res  = await fetch('/HeThongChamSocCaKoi/backend/api/customer/ponds/list.php');
      const data = await res.json();
      if(!Array.isArray(data) || !data.length){ ddlPond.innerHTML='<option>(Chưa có hồ)</option>'; return; }
      ponds = data; window.ponds = ponds;

      const saved = localStorage.getItem('selectedPond');
      ddlPond.innerHTML = data.map(p=>`<option value="${p.PondID}">${p.PondName}</option>`).join('');
      if(saved && data.some(x=>String(x.PondID)===String(saved))) ddlPond.value = saved;
      onPondChange();

      const auto = localStorage.getItem('autoOpenSalt') || autoOpen.value;
      if(auto === 'yes' && window.openSaltPlanner && window.selectedPond){
        window.openSaltPlanner(window.selectedPond);
      }
    }catch{
      ddlPond.innerHTML='<option>(Lỗi tải danh sách hồ)</option>';
    }
  }

  function onPondChange(){
    const id = ddlPond.value;
    if(!id){ brief.style.display='none'; mini.innerHTML=''; return; }
    window.selectedPond = id;
    localStorage.setItem('selectedPond', id);
    const p = ponds.find(x=>String(x.PondID)===String(id));
    if(!p){ brief.style.display='none'; return; }

    brief.style.display='grid';
    pondImg.src = p.ImageURL || '/HeThongChamSocCaKoi/assets/img/no-pond.jpg';
    pondName.textContent = p.PondName;

    const liters = p.VolumeLiters ? +p.VolumeLiters : (+p.Volume || 0);
    const litersDisplay = liters>0 && liters<=200 ? (liters*1000) : liters;
    pondInfo.textContent = `Thể tích: ${(litersDisplay||0).toLocaleString('vi-VN')} L`;
  }

  function bindPageUI(){
    ddlPond.addEventListener('change', onPondChange);

    btnOpenPlanner.addEventListener('click', ()=> {
      if(!window.selectedPond){ showAlert('Vui lòng chọn hồ!'); return; }
      window.openSaltPlanner(window.selectedPond);
    });

    btnRefreshPlans.addEventListener('click', ()=>{
      document.body.classList.toggle('show-plans');
      if(document.body.classList.contains('show-plans')) refreshAllActivePlans();
    });

    btnOpenHistory.addEventListener('click', openHistory);

    // Done all
    btnDoneAll?.addEventListener('click', ()=>{
      const id = btnDoneAll.dataset.planId;
      if(!id) return;
      showConfirm('Đánh dấu hoàn thành toàn bộ kế hoạch này?', async ()=>{
        // 1) plan done
        await fetch(`/HeThongChamSocCaKoi/backend/api/customer/salt/mark_done.php?id=${id}`);
        // 2) mark all steps done on server
        try{
          const r2 = await fetch(`/HeThongChamSocCaKoi/backend/api/customer/salt/get_plan.php?id=${id}`);
          const d2 = await r2.json();
          const steps = Array.isArray(d2?.steps) ? d2.steps : [];
          for (const s of steps){
            if(!s.ExecutedAt){
              await fetch(`/HeThongChamSocCaKoi/backend/api/customer/salt/mark_step_done.php?step=${s.StepID}`).catch(()=>{});
            }
          }
        }catch{}

        // 3) update UI rows
        detailBody.querySelectorAll('.step-row').forEach(row=>{
          const sBadge = row.querySelector('.status, .badge-done');
          if(sBadge){ sBadge.className = 'badge-done'; sBadge.textContent = 'Hoàn thành'; }
          const actions = row.querySelector('.actions');
          if(actions) actions.innerHTML = '';
        });

        // 4) refresh lists/history
        refreshAllActivePlans();
        if (historyModal?.classList.contains('show')) {
          setTimeout(()=> openHistory(), 200);
        }

        showToast('Đã đánh dấu hoàn thành kế hoạch.', 'success');
        setTimeout(()=> detailModal.classList.remove('show'), 250);
      });
    });
  }

  // ===================== LIST ACTIVE (tất cả hồ) =====================
  async function refreshAllActivePlans(){
    let res = await fetch(`/HeThongChamSocCaKoi/backend/api/customer/salt/list_plans.php?status=active&limit=200`).catch(()=>null);
    if(!res || !res.ok){ res = await fetch(`/HeThongChamSocCaKoi/backend/api/customer/salt/list_plans.php`).catch(()=>null); }
    const data = res ? await res.json() : [];

    if(!Array.isArray(data) || !data.length){
      mini.innerHTML = '<div class="hint">Chưa có kế hoạch nào.</div>';
      return;
    }
    mini.innerHTML = data.map((p)=> {
      const steps=(p.Steps||[]).slice(0,2).map((s)=>`<div class="step"><b>Bước ${s.Index||s.StepIndex}:</b> +${fmtInt(s.AddGrams||s.ExpectedSaltGrams||0)} g → ${(s.EstSalinity||s.ExpectedPercentAfter||'-')}%</div>`).join('');
      const more=(p.Steps||[]).length>2?'…':'';
      return `
        <div class="plan-mini">
          <div class="plan-mini__head">
            <h4>Kế hoạch #${p.PlanID}</h4> <span class="status">${p.Status}</span>
          </div>
          <div class="plan-mini__body">
            Hồ: ${p.PondName}<br>Mục tiêu: ${p.TargetSalinity}%<br>${steps}${more}
          </div>
          <div class="plan-mini__actions">
            <button class="btn btn-xs" data-open="${p.PlanID}">Chi tiết</button>
            <button class="btn btn-xs btn-danger" data-cancel="${p.PlanID}">Hủy</button>
          </div>
        </div>`;
    }).join('');

    mini.querySelectorAll('[data-open]').forEach(b=>b.addEventListener('click', e=> openPlanDetail(e.target.dataset.open)));
    mini.querySelectorAll('[data-cancel]').forEach(b=>b.addEventListener('click', e=>{
      const id = e.target.dataset.cancel;
      showConfirm('Hủy kế hoạch này?', async ()=>{
        const res = await fetch(`/HeThongChamSocCaKoi/backend/api/customer/salt/cancel_plan.php?id=${id}`);
        const d = await res.json();
        showToast(d.message||d.error||'Đã cập nhật', 'success');
        refreshAllActivePlans();
      });
    }));
  }
  window.refreshAllActivePlans = refreshAllActivePlans;

  // ===================== DETAIL MODAL =====================
  async function openPlanDetail(id, readOnly=false){
    detailModal.classList.add('show');
    detailBody.innerHTML='<div class="hint">Đang tải...</div>';
    const res = await fetch(`/HeThongChamSocCaKoi/backend/api/customer/salt/get_plan.php?id=${id}`);
    const data = await res.json();
    if(!data.success){ detailBody.innerHTML=`<div class='hint'>${data.error}</div>`; return; }
    const p=data.plan, steps=data.steps || [];

    // Xác định bước chưa hoàn thành đầu tiên
    const firstIncompleteIdx = steps.findIndex(s => !s.ExecutedAt);

    const rows = steps.map(s=>{
      const done = !!s.ExecutedAt;
      const gramsInt = fmtInt(s.ExpectedSaltGrams||0); // số nguyên
      const actionText = (s.WaterChangeLiters && +s.WaterChangeLiters>0)
        ? `Thay ${fmtInt(s.WaterChangeLiters)} L nước`
        : `Châm ${gramsInt} g muối`;
      const allowAct = (!done && !readOnly && (s.StepIndex === (firstIncompleteIdx+1)));
      return `
        <div class="step-row" data-step="${s.StepID}" data-index="${s.StepIndex}">
          <div>
            <b>Bước ${s.StepIndex}</b>
            <div class="${done?'badge-done':'status'}">${done ? 'Hoàn thành' : 'Chưa thực hiện'}</div>
          </div>
          <div>
            <div>${fmtView(s.ScheduledAt||p.StartAt||Date.now())} • ${actionText} → ${(s.ExpectedPercentAfter??'-')}%</div>
          </div>
          <div class="actions">
            ${allowAct ? `<button class="btn btn-xs btn-outline-gray act-done">Đánh dấu hoàn thành</button>` : ''}
          </div>
        </div>`;
    }).join('');

    btnDoneAll.dataset.planId = p.PlanID;
    btnDoneAll.classList.toggle('hidden', !!readOnly);

    detailBody.innerHTML = `
      <div class="result-box">
        <div class="result-head">📋 Kế hoạch #${p.PlanID} — ${p.PondName}</div>
        <div class="grid-2">
          <div>Bắt đầu:</div><div>${fmtView(p.StartAt||p.StartDate||Date.now())}</div>
          <div>Trạng thái:</div><div>${p.Status}</div>
          <div>Mục tiêu:</div><div>${p.TargetPercent}%</div>
          <div>Ghi chú:</div><div>${p.Note||'-'}</div>
        </div>
        <hr style="margin:10px 0">
        ${rows || '<div class="hint">Chưa có bước nào.</div>'}
      </div>`;

    // Bắt sự kiện một lần cho toàn modal (rebind mỗi khi mở)
    detailBody.onclick = async (e)=>{
      const btn = e.target.closest('.act-done');
      if(!btn) return;
      const row = e.target.closest('.step-row');
      const stepId = +row.dataset.step;
      const curIndex = +row.dataset.index;

      // Gọi API đánh dấu hoàn thành bước
      await fetch(`/HeThongChamSocCaKoi/backend/api/customer/salt/mark_step_done.php?step=${stepId}`);

      // Cập nhật UI bước hiện tại
      const badge = row.querySelector('.status, .badge-done');
      badge.className = 'badge-done';
      badge.textContent = 'Hoàn thành';
      row.querySelector('.actions').innerHTML = '';

      // Bật nút cho bước kế tiếp (nếu có)
      const nextRow = detailBody.querySelector(`.step-row[data-index="${curIndex+1}"]`);
      if(nextRow){
        const nextBadgeIsDone = nextRow.querySelector('.badge-done');
        if(!nextBadgeIsDone){
          const actions = nextRow.querySelector('.actions');
          if(actions) actions.innerHTML = `<button class="btn btn-xs btn-outline-gray act-done">Đánh dấu hoàn thành</button>`;
        }
      }

      // Nếu không còn nút act-done nào => đã xong tất cả → đóng + toast
      if(!detailBody.querySelector('.act-done')){
        refreshAllActivePlans();
        showToast('Đã đánh dấu hoàn thành kế hoạch.', 'success');
        setTimeout(()=> detailModal.classList.remove('show'), 250);
      }
    };
  }
  window.openPlanDetail = openPlanDetail;

// ===================== HISTORY MODAL =====================
async function openHistory(){
  historyModal.classList.add('show');

  // Khung cố định + header (không đổi lại sau này)
  historyList.innerHTML = `
    <div class="history-head">
      <div class="search-wrap">
        <input id="hist-q" placeholder="Tìm theo hồ / ID / trạng thái...">
        <select id="hist-pond-filter"><option value="">Tất cả hồ</option></select>
      </div>
    </div>
    <div id="hist-grid" class="history-grid"></div>
  `;

  // Cố định kích thước & canh giữa modal lịch sử
  const content = historyModal.querySelector('.salt-modal__content');
  if(content){
    content.style.width     = 'min(760px, 92vw)';
    content.style.maxHeight = '88vh';
    content.style.minHeight = '480px';
    content.style.margin    = '0 auto';
  }

  // Lấy dữ liệu
  let res = await fetch(`/HeThongChamSocCaKoi/backend/api/customer/salt/list_plans.php?status=history&limit=400`).catch(()=>null);
  const data = res ? await res.json() : [];

  const q        = document.getElementById('hist-q');
  const pondSel  = document.getElementById('hist-pond-filter');
  const grid     = document.getElementById('hist-grid');

  // Đổ option tên hồ 1 lần
  try{
    const pondNames = Array.from(new Set((data||[]).map(p=>p.PondName).filter(Boolean)))
      .sort((a,b)=>a.localeCompare(b,'vi'));
    pondSel.innerHTML = `<option value="">Tất cả hồ</option>` + pondNames.map(n=>`<option value="${n}">${n}</option>`).join('');
  }catch{}

  // Render chỉ phần grid (KHÔNG đụng vào header -> không mất chữ đang gõ)
  function renderGrid(arr){
    if(!Array.isArray(arr) || !arr.length){
      grid.innerHTML = `<div class="hint">Không có kế hoạch phù hợp bộ lọc.</div>`;
      return;
    }
    grid.innerHTML = arr.map(p=>`
      <div class="history-card">
        <div class="history-row">
          <div class="id">#${p.PlanID}</div>
          <div class="status-pill ${p.Status}">${p.Status}</div>
        </div>
        <div class="title">${p.PondName||'-'}</div>
        <div class="meta">Mục tiêu: ${p.TargetSalinity}% • Bắt đầu: ${fmtDateOnly(p.StartDate)}</div>
        <div class="actions">
          <button class="btn btn-xs" data-view="${p.PlanID}">Xem chi tiết</button>
          <button class="btn btn-xs btn-danger" data-del="${p.PlanID}">Xóa</button>
        </div>
      </div>
    `).join('');
  }

  function applyFilters(){
    const t = (q.value||'').toLowerCase();
    const pond = (pondSel.value||'').toLowerCase();
    const filtered = (data||[]).filter(p=>{
      const matchText = String(p.PlanID).includes(t)
        || (p.PondName||'').toLowerCase().includes(t)
        || (p.Status||'').toLowerCase().includes(t);
      const matchPond = pond ? (p.PondName||'').toLowerCase().includes(pond) : true;
      return matchText && matchPond;
    });
    renderGrid(filtered);
  }

  // Lần đầu
  renderGrid(data);

  // Lắng nghe thay đổi để chỉ cập nhật grid
  q.addEventListener('input', applyFilters);
  pondSel.addEventListener('change', applyFilters);

  // Event delegation cho nút trong grid
  grid.addEventListener('click', (e)=>{
    const viewBtn = e.target.closest('[data-view]');
    const delBtn  = e.target.closest('[data-del]');
    if(viewBtn){
      openPlanDetail(viewBtn.dataset.view, true);
      return;
    }
    if(delBtn){
      const id = delBtn.dataset.del;
      showConfirm('Xóa vĩnh viễn kế hoạch này khỏi lịch sử?', async ()=>{
        const r = await fetch(`/HeThongChamSocCaKoi/backend/api/customer/salt/delete_plan.php?id=${id}`, { method:'POST' });
        const d = await r.json(); showToast(d.message||d.error||'Đã xóa', 'success');
        openHistory(); // reload lại lịch sử
      });
    }
  });
}


  // ===================== PLANNER LOGIC =====================
  function openPlannerModal(){ if(!plannerModal) return; plannerModal.classList.add('show'); document.addEventListener('keydown', escClose); }
  function closePlannerModal(){ if(!plannerModal) return; plannerModal.classList.remove('show'); document.removeEventListener('keydown', escClose); }
  function escClose(e){
    if(e.key==='Escape'){
      closePlannerModal();
      resultModal?.classList.remove('show');
      mNotify?.classList.remove('show');
    }
  }
  plannerBackdrop?.addEventListener('click', (e)=>{ if(e.target.dataset.close==='1' || e.target===plannerBackdrop) closePlannerModal(); });
  plannerModal?.querySelectorAll('[data-close]').forEach(btn=>btn.addEventListener('click', closePlannerModal));

  function recommendRampAndInterval(deltaPercent, isFragile, mode){
    let ramp = isFragile ? 0.4 : 0.8; // ‰/ngày
    let interval = isFragile ? 24 : 12;
    if (mode==='intensive' && !isFragile){
      if (deltaPercent >= 0.30){ ramp = 2.0; interval = 12; } else { ramp = 1.5; interval = 8; }
    } else {
      if (deltaPercent < 0.10){ ramp = isFragile ? 0.3 : 0.5; interval = isFragile ? 24 : 12; }
      else if (deltaPercent > 0.30){ ramp = isFragile ? 0.4 : 1.0; interval = isFragile ? 24 : 12; }
    }
    const cap = (mode==='intensive' && !isFragile) ? LIMITS.maxRampIntensive : (isFragile ? LIMITS.maxRampFragile : LIMITS.maxRamp);
    return { rampPermil:+Math.min(ramp,cap).toFixed(2), intervalHours:interval };
  }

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

  function buildWaterChangeSteps(current, target, volume, intervalHours, isFragile){
    const stepCap = isFragile ? 0.25 : 0.30;
    const steps = [];
    let S = current;
    const start = Date.now();
    let i = 1, guard = 0;

    while (S - target > 1e-6 && guard++ < 20) {
      const rNeeded = 1 - (target / S);
      const r = Math.min(stepCap, rNeeded);
      const liters = Math.round(r * volume);
      const after = +(S * (1 - r)).toFixed(3);

      const dt = new Date(start + (i-1)*intervalHours*3600*1000);
      steps.push({
        StepIndex: i,
        ScheduledAt: fmtSql(dt),
        ViewAt: fmtView(dt),
        WaterChangeLiters: liters,
        Fraction: r,
        ExpectedPercentAfter: after
      });

      S = after;
      i++;
    }
    return steps;
  }

  function buildPlan(){
    if (!selMode || !inpTarget || !inpCurrent || !inpVolume || !selFragile){
      return { ok:false, html:`<div class="result-box"><div class="result-head">⚠️ Thiếu phần tử trong modal.</div></div>` };
    }
    const mode = normMode(selMode.value);
    let target = toNum(inpTarget.value, NaN);
    let current = toNum(inpCurrent.value, 0);
    const volume = Math.max(0, Math.round(toNum(inpVolume.value, 0)));
    const fragile = selFragile.value;
    const isFragile = fragile!=='none';

    if (!Number.isFinite(target) || target <= 0) return { ok:false, html:`<div class="result-box"><div class="result-head">⚠️ Vui lòng nhập nồng độ mục tiêu hợp lệ.</div></div>` };
    if (volume <= 0) return { ok:false, html:`<div class="result-box"><div class="result-head">⚠️ Vui lòng nhập thể tích hồ (L).</div></div>` };

    const modeWarning=[];
    const cap = getFragileCap(fragile);
    if (cap!=null && target>cap){ modeWarning.push(`Đối tượng nhạy cảm: hạ mục tiêu xuống ${fmtPct(cap)}.`); target=cap; }
    if (target>MAX_CONTINUOUS){ modeWarning.push(`Giới hạn an toàn: hạ mục tiêu xuống ${fmtPct(MAX_CONTINUOUS)}.`); target=MAX_CONTINUOUS; }
    inpTarget.value = target.toFixed(2);

    if (Math.abs(target - current) < 1e-6){
      const html = `
        <div class="result-box">
          <div class="result-head">🎯 Mục tiêu đã đạt: ${fmtPct(current)}. Không cần lập kế hoạch.</div>
          <div class="hint">Bạn có thể đóng hộp thoại này hoặc điều chỉnh mục tiêu/chế độ để tạo kế hoạch mới.</div>
        </div>`;
      return { ok:false, html };
    }

    const rec = recommendRampAndInterval(Math.max(0, target - current), isFragile, mode);
    let rampPermil = rec.rampPermil;
    let intervalHours = rec.intervalHours;

    const range = LIMITS[mode]||null;
    if (range){
      if(target<range.min) modeWarning.push(`Mục tiêu (${fmtPct(target)}) thấp hơn khuyến nghị (${fmtPct(range.min)}–${fmtPct(range.max)}).`);
      if(target>range.max) modeWarning.push(`Mục tiêu (${fmtPct(target)}) cao hơn khuyến nghị (${fmtPct(range.min)}–${fmtPct(range.max)}).`);
    }

    if (current>target){
      const stepsReduce = buildWaterChangeSteps(current, target, volume, intervalHours, isFragile);
      const totalLiters = stepsReduce.reduce((s,x)=>s+(x.WaterChangeLiters||0),0);
      const tip = stepsReduce.length>=2
        ? `Nên chia ${stepsReduce.length} lần thay và kiểm tra lại salinity giữa các lần.`
        : `Thay một lần và kiểm tra lại sau 1–2 giờ.`;

      const table = stepsReduce.map(s=>`
        <tr>
          <td>Bước ${s.StepIndex}</td>
          <td>${s.ViewAt}</td>
          <td>~${(s.Fraction*100).toFixed(0)}%</td>
          <td class="num">${fmtInt(s.WaterChangeLiters)} L</td>
          <td>${fmtPct(s.ExpectedPercentAfter)}</td>
        </tr>`).join('');

      const html = `
        <div class="result-box">
          <div class="result-head">🎯 Mục tiêu: giảm từ ${fmtPct(current)} xuống ${fmtPct(target)}</div>
          <div class="grid-2">
            <div>Thể tích hồ:</div><div>${volume.toLocaleString('vi-VN')} L</div>
            <div>Khoảng cách giữa các bước:</div><div>${intervalHours} giờ</div>
            <div>Tổng nước cần thay ước tính:</div><div class="num">${fmtInt(totalLiters)} L</div>
            <div>Số bước:</div><div>${stepsReduce.length} bước</div>
          </div>
          <div style="overflow:auto; margin-top:8px">
            <table class="table">
              <thead><tr><th>Bước</th><th>Lịch</th><th>Mức thay</th><th>Lượng nước</th><th>Ước tính sal</th></tr></thead>
              <tbody>${table || `<tr><td colspan="5" style="padding:8px">Không có bước nào.</td></tr>`}</tbody>
            </table>
          </div>
          <div class="hint" style="margin-top:6px">${tip}</div>
        </div>`;

      return {
        ok:true,
        reduce:true,
        stepsReduce,
        html,
        summary:{ mode, target:+target.toFixed(2), current:+current.toFixed(2), volume, rampPermil:+rampPermil.toFixed(2), intervalHours, fragile, note: txtNote?.value?.trim()||'' }
      };
    }

    const stepPercent = rampPermil * 0.1 * (intervalHours/24);
    const steps=[];
    let sal = current, remain = Math.max(0, target-current);
    const totalGrams = gramsForDeltaPercent(remain, volume);
    const startTime = Date.now();
    let i=1;
    while(remain>1e-6){
      const d = Math.min(stepPercent, remain);
      sal = +(sal + d);
      const grams = gramsForDeltaPercent(d, volume);
      const dt = new Date(startTime+(i-1)*intervalHours*3600*1000);
      steps.push({
        StepIndex: i,
        ScheduledAt: fmtSql(dt),
        ViewAt:      fmtView(dt),
        DeltaPercent: +(d.toFixed(4)),
        ExpectedSaltGrams: Math.round(grams),
        ExpectedPercentAfter: +(sal.toFixed(3))
      });
      remain-=d; i++; if(i>365) break;
    }

    const table = steps.map(s=>`
      <tr>
        <td>Bước ${s.StepIndex}</td>
        <td>${s.ViewAt}</td>
        <td>+${(s.DeltaPercent*10).toFixed(1)}‰ (${fmtPct(s.DeltaPercent)})</td>
        <td class="num">${fmtGram(s.ExpectedSaltGrams)}</td>
        <td>${fmtPct(s.ExpectedPercentAfter)}</td>
      </tr>`).join('');

    const warningsHtml = modeWarning.length ? `<div class="hint" style="margin-top:6px">${modeWarning.map(x=>'• '+x).join('<br>')}</div>` : '';

    const html = `
      <div class="result-box">
        <div class="result-head">🎯 Mục tiêu: tăng từ ${fmtPct(current)} lên ${fmtPct(target)}</div>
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
      ok:true, reduce:false, html, steps,
      summary:{ mode, target:+target.toFixed(2), current:+current.toFixed(2), volume,
        rampPermil:+rampPermil.toFixed(2), intervalHours, fragile, note: txtNote?.value?.trim()||'' },
      totals:{ totalGrams:Math.round(totalGrams), days:steps.length },
      stepPercent
    };
  }

  // ======== RESULT FLOW ========
  btnCalc?.addEventListener('click', ()=>{
    if(!resultModal) return;
    resultModal.classList.add('show');
    btnSavePlan2?.classList.add('hidden');
    btnSavePlan2?.setAttribute('disabled','disabled');
    resultBody.innerHTML = `<div class="calculating"><div class="spinner"></div><div class="hint">Đang tính toán...</div></div>`;
    setTimeout(()=>{
      const plan = buildPlan();
      resultBody.innerHTML = plan.html;
      if(plan.ok){
        btnSavePlan2?.classList.remove('hidden');
        btnSavePlan2?.removeAttribute('disabled');
      }else{
        btnSavePlan2?.classList.add('hidden');
        btnSavePlan2?.setAttribute('disabled','disabled');
      }
    }, 2000);
  });

  btnSavePlan2?.addEventListener('click', async ()=>{
    const plan = buildPlan();
    if(!plan.ok){ resultBody.innerHTML = plan.html; btnSavePlan2.classList.add('hidden'); return; }
    const pondId = (window.selectedPond || null);
    if(!pondId){ showAlert('Vui lòng chọn hồ trước!'); return; }

    const stepsForPayload = plan.reduce
      ? (plan.stepsReduce || []).map(s => ({
          StepIndex: s.StepIndex ?? s.Index ?? 1,
          ScheduledAt: s.ScheduledAt || null,
          DeltaPercent: s.DeltaPercent ?? 0,
          ExpectedSaltGrams: s.ExpectedSaltGrams ?? 0,
          ExpectedPercentAfter: s.ExpectedPercentAfter ?? null,
          WaterChangeLiters: s.WaterChangeLiters ?? 0,
        }))
      : (plan.steps || []).map(s => ({
          StepIndex: s.StepIndex,
          ScheduledAt: s.ScheduledAt,
          DeltaPercent: s.DeltaPercent,
          ExpectedSaltGrams: s.ExpectedSaltGrams,
          ExpectedPercentAfter: s.ExpectedPercentAfter,
        }));

    const stepPercentForPayload =
      ((plan.stepPercent ?? (plan.summary.rampPermil * 0.1 * (plan.summary.intervalHours / 24))) || 0);

    const payload = {
      PondID: pondId,
      Mode: (plan.summary.mode === 'maintenance' ? 'main'
          : (plan.summary.mode === 'treatment' || plan.summary.mode === 'intensive' ? 'hospital' : 'main')),
      Purpose: (plan.summary.mode === 'maintenance' ? 'stabilize'
              : plan.summary.mode === 'anti_nitrite' ? 'nitrite' : 'treat'),
      HasFry: (plan.summary.fragile === 'fry' || plan.summary.fragile === 'fry_plants') ? 1 : 0,
      HasPlants: (plan.summary.fragile === 'plants' || plan.summary.fragile === 'fry_plants') ? 1 : 0,
      VolumeLiters: plan.summary.volume,
      StartPercent: plan.summary.current,
      TargetPercent: plan.summary.target,
      StepPercent: +stepPercentForPayload.toFixed(4),
      IntervalHours: plan.summary.intervalHours,
      Note: plan.summary.note,
      ReduceByWaterChange: plan.reduce ? 1 : 0,
      Steps: stepsForPayload,
      WaterChange: plan.reduce
          ? {
              Fraction: Math.max(0, 1 - (plan.summary.target / plan.summary.current)),
              Liters: stepsForPayload.reduce((s, x) => s + (x.WaterChangeLiters || 0), 0),
            }
          : null,
    };

    try{
      const res = await fetch('/HeThongChamSocCaKoi/backend/api/customer/salt/create_plan.php', {
        method:'POST', headers:{'Content-Type':'application/json'}, body:JSON.stringify(payload)
      });
      const data = await res.json();
      if(!data || !data.success){ showError('Không thể lưu kế hoạch: ' + (data?.error || 'Lỗi không xác định')); return; }
      showToast('Đã lưu kế hoạch châm muối.', 'success');
      resultModal.classList.remove('show');
      plannerModal.classList.remove('show');
      document.body.classList.add('show-plans');
      if (typeof window.refreshAllActivePlans === 'function') setTimeout(()=>window.refreshAllActivePlans(), 120);
    }catch(e){
      showError('Lỗi kết nối máy chủ khi lưu kế hoạch.');
    }
  });

  // (BỘ HÀM TRÙNG – GIỮ NGUYÊN NHƯ BẢN GỐC)
  function openPlannerModal(){ if(!plannerModal) return; plannerModal.classList.add('show'); document.addEventListener('keydown', escClose); }
  function closePlannerModal(){ if(!plannerModal) return; plannerModal.classList.remove('show'); document.removeEventListener('keydown', escClose); }
  function escClose(e){
    if(e.key==='Escape'){
      closePlannerModal();
      resultModal?.classList.remove('show');
      mNotify?.classList.remove('show');
    }
  }
  plannerBackdrop?.addEventListener('click', (e)=>{ if(e.target.dataset.close==='1' || e.target===plannerBackdrop) closePlannerModal(); });
  plannerModal?.querySelectorAll('[data-close]').forEach(btn=>btn.addEventListener('click', closePlannerModal));

  async function openSaltPlanner(pondId){
    try{
      let volume = 0, p=null;
      if (Array.isArray(window.ponds) && window.ponds.length) {
        p = window.ponds.find(x => String(x.PondID) === String(pondId));
      } else {
        const res = await fetch('/HeThongChamSocCaKoi/backend/api/customer/ponds/list.php');
        const arr = await res.json();
        p = Array.isArray(arr) ? arr.find(x => String(x.PondID) === String(pondId)) : null;
      }
      if(p) volume = (p.VolumeLiters ? Math.round(+p.VolumeLiters) : ((+p.Volume>0 && +p.Volume<=200) ? Math.round(+p.Volume*1000) : Math.round(+p.Volume||0)));
      if (volume>0) inpVolume.value = Math.round(volume);

      const latest = await fetchLatestSalinity(pondId);
      inpCurrent.value = (+latest || 0).toFixed(2);
    }catch{}
    txtNote && (txtNote.value = '');
    applyTargetFromSelectors();
    openPlannerModal();
  }
  window.openSaltPlanner = openSaltPlanner;

  // (BỘ HÀM TRÙNG – LẦN 2, GIỮ Y NGUYÊN)
  function openPlannerModal(){ if(!plannerModal) return; plannerModal.classList.add('show'); document.addEventListener('keydown', escClose); }
  function closePlannerModal(){ if(!plannerModal) return; plannerModal.classList.remove('show'); document.removeEventListener('keydown', escClose); }
  function escClose(e){
    if(e.key==='Escape'){
      closePlannerModal();
      resultModal?.classList.remove('show');
      mNotify?.classList.remove('show');
    }
  }
  plannerBackdrop?.addEventListener('click', (e)=>{ if(e.target.dataset.close==='1' || e.target===plannerBackdrop) closePlannerModal(); });
  plannerModal?.querySelectorAll('[data-close]').forEach(btn=>btn.addEventListener('click', closePlannerModal));
})();
