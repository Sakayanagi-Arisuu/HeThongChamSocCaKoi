// /HeThongChamSocCaKoi/assets/js/customer/salt_page.js
(function(){
  const ddlPond = document.getElementById('pond-select');
  const autoOpen = document.getElementById('auto-open');
  const btnOpenPlanner = document.getElementById('btn-open-planner');
  const btnRefreshPlans = document.getElementById('btn-refresh-plans');
  const btnOpenHistory = document.getElementById('btn-open-history');
  const rightPanel = document.getElementById('salt-right-panel');
  const mini = document.getElementById('salt-plans-mini');
  const brief = document.getElementById('pond-brief');
  const pondImg = document.getElementById('pond-img');
  const pondName = document.getElementById('pond-name');
  const pondInfo = document.getElementById('pond-info');

  window.ponds = [];

  (async function init(){
    loadAutoOpen();
    await loadPonds();
    bindUI();
  })();

  function loadAutoOpen(){
    const saved = localStorage.getItem('autoOpenSalt');
    if(saved) autoOpen.value = saved;
  }
  autoOpen.addEventListener('change', ()=> localStorage.setItem('autoOpenSalt', autoOpen.value));

  async function loadPonds(){
    ddlPond.innerHTML='<option>Đang tải...</option>';
    const res = await fetch('/HeThongChamSocCaKoi/backend/api/customer/ponds/list.php');
    const data = await res.json();
    if(!Array.isArray(data) || !data.length){ ddlPond.innerHTML='<option>(Chưa có hồ)</option>'; return; }
    window.ponds = data;
    const saved = localStorage.getItem('selectedPond');
    ddlPond.innerHTML=data.map(p=>`<option value="${p.PondID}">${p.PondName}</option>`).join('');
    if(saved && data.some(x=>x.PondID==saved)) ddlPond.value=saved;
    onPondChange();
    if(autoOpen.value==='yes' && window.openSaltPlanner && window.selectedPond){
      window.openSaltPlanner(window.selectedPond);
    }
  }

  function onPondChange(){
    const id=ddlPond.value;
    if(!id){ brief.style.display='none'; mini.innerHTML=''; return; }
    window.selectedPond=id;
    localStorage.setItem('selectedPond',id);
    const p=window.ponds.find(x=>x.PondID==id);
    if(p){
      brief.style.display='grid';
      pondImg.src=p.ImageURL || '/HeThongChamSocCaKoi/assets/img/no-pond.jpg';
      pondName.textContent=p.PondName;
      pondInfo.textContent=`Thể tích: ${(p.Volume||0).toLocaleString('vi-VN')} L`;
    }
  }

  function bindUI(){
    ddlPond.addEventListener('change', onPondChange);
    btnOpenPlanner.addEventListener('click', ()=>{
      if(!window.selectedPond){ alert('Vui lòng chọn hồ!'); return; }
      window.openSaltPlanner(window.selectedPond);
    });
    btnRefreshPlans.addEventListener('click', ()=>{
      document.body.classList.toggle('show-plans'); // toggle cột phải
      if(document.body.classList.contains('show-plans')) refreshMiniPlans();
    });
    btnOpenHistory.addEventListener('click', openHistory);

    // Footer action in detail modal
    document.getElementById('btn-done-all')?.addEventListener('click', markAllDoneInDetail);
  }

  // ====== Danh sách kế hoạch đang chạy (UI mới) ======
  async function refreshMiniPlans(){
    const res = await fetch(`/HeThongChamSocCaKoi/backend/api/customer/salt/list_plans.php?pond=${window.selectedPond}&status=active&limit=100`);
    const data = await res.json();
    if(!Array.isArray(data)||!data.length){
      mini.innerHTML='<div class="hint">Chưa có kế hoạch nào.</div>'; return;
    }
    mini.innerHTML=data.map((p)=> {
      const steps=(p.Steps||[]).slice(0,2).map((s)=>`<div class="step"><b>Bước ${s.Index}:</b> +${(s.AddGrams||0).toLocaleString('vi-VN')} g → ${(s.EstSalinity??'-')}%</div>`).join('');
      const more=(p.Steps||[]).length>2?'…':'';
      return `
        <div class="plan-mini">
          <div class="plan-mini__head">
            <h4>Kế hoạch #${p.PlanID}</h4>
            <span class="status">${p.Status}</span>
          </div>
          <div class="plan-mini__meta">
            <div><b>Hồ:</b> ${p.PondName}</div>
            <div><b>Mục tiêu:</b> ${p.TargetSalinity}%</div>
          </div>
          <div class="plan-mini__body">
            ${steps}${more}
          </div>
          <div class="plan-mini__actions">
            <button class="btn btn-xs btn-outline-gray" onclick="openPlanDetail(${p.PlanID})">Chi tiết</button>
            <button class="btn btn-xs btn-danger" onclick="cancelPlan(${p.PlanID})">Hủy</button>
          </div>
        </div>`;
    }).join('');
  }

  // ====== Chi tiết kế hoạch ======
  async function openPlanDetail(id){
    const modal=document.getElementById('salt-detail-modal');
    const body=document.getElementById('salt-detail-body');
    modal.classList.add('show');
    body.innerHTML='<div class="hint">Đang tải...</div>';
    const res=await fetch(`/HeThongChamSocCaKoi/backend/api/customer/salt/get_plan.php?id=${id}`);
    const data=await res.json();
    if(!data.success){ body.innerHTML=`<div class='hint'>${data.error}</div>`; return; }
    const p=data.plan, steps=data.steps||[];

    const rows = steps.map(s=>{
      const done = !!s.ExecutedAt;
      const actionText = (s.WaterChangeLiters && +s.WaterChangeLiters>0)
        ? `Thay ${(+s.WaterChangeLiters).toLocaleString('vi-VN')} L nước`
        : `Châm ${(s.ExpectedSaltGrams||0).toLocaleString('vi-VN')} g muối`;
      const statusBadge = done ? `<span class="badge-done">Hoàn thành</span>` : `<span class="status">Chưa xong</span>`;
      return `
        <div class="step-row" data-step="${s.StepID}">
          <div><b>Bước ${s.StepIndex}</b><div class="state">${statusBadge}</div></div>
          <div>
            <div>${s.ScheduledAt||''} • ${actionText} → ${(s.ExpectedPercentAfter??'-')}%</div>
          </div>
          <div>
            ${done ? '' : `<button class="btn btn-xs btn-outline-gray act-done">Đánh dấu hoàn thành</button>`}
          </div>
        </div>`;
    }).join('');

    body.innerHTML = `
      <div class="result-box">
        <div class="result-head">📋 Kế hoạch #${p.PlanID} — ${p.PondName}</div>
        <div class="grid-2">
          <div>Bắt đầu:</div><div>${p.StartAt||'-'}</div>
          <div>Trạng thái:</div><div>${p.Status}</div>
          <div>Mục tiêu:</div><div>${p.TargetPercent}%</div>
          <div>Ghi chú:</div><div>${p.Note||'-'}</div>
        </div>
        <hr style="margin:10px 0">
        ${rows || '<div class="hint">Chưa có bước nào.</div>'}
      </div>
    `;

    // Delegation cho nút "Đánh dấu hoàn thành"
    body.addEventListener('click', async (e)=>{
      const row = e.target.closest('.step-row'); if(!row) return;
      if(e.target.classList.contains('act-done')){
        const stepId = +row.dataset.step;
        await markStepDone(stepId);
        openPlanDetail(id); // reload
        refreshMiniPlans();
      }
    });

    // Lưu planId để dùng cho "Đánh dấu hoàn thành tất cả"
    modal.dataset.planId = String(id);
  }

  async function markStepDone(stepId){
    const r = await fetch(`/HeThongChamSocCaKoi/backend/api/customer/salt/mark_step_done.php?step=${stepId}`);
    const d = await r.json(); alert(d.message||d.error||'OK');
  }

  async function markAllDoneInDetail(){
    const modal=document.getElementById('salt-detail-modal');
    const body=document.getElementById('salt-detail-body');
    const id = +(modal.dataset.planId || 0);
    if(!id) return;
    const res=await fetch(`/HeThongChamSocCaKoi/backend/api/customer/salt/get_plan.php?id=${id}`);
    const data=await res.json();
    if(!data.success) return;

    const undone = (data.steps||[]).filter(s=>!s.ExecutedAt).map(s=>s.StepID);
    for(const stepId of undone){
      await fetch(`/HeThongChamSocCaKoi/backend/api/customer/salt/mark_step_done.php?step=${stepId}`);
    }
    alert('Đã đánh dấu hoàn thành tất cả bước.');
    openPlanDetail(id);
    refreshMiniPlans();
  }

  // ====== Lịch sử ======
  async function openHistory(){
    const modal=document.getElementById('salt-history-modal');
    const list=document.getElementById('salt-history-list');
    modal.classList.add('show');
    list.innerHTML='<div class="hint">Đang tải lịch sử...</div>';
    const res = await fetch(`/HeThongChamSocCaKoi/backend/api/customer/salt/list_plans.php?pond=${window.selectedPond}&status=history&limit=200`);
    const data = await res.json();
    if(!Array.isArray(data)||!data.length){
      list.innerHTML='<div class="hint">Chưa có kế hoạch hoàn tất/hủy.</div>';
    }else{
      list.innerHTML = `
        <table class="history-table">
          <thead><tr><th>#</th><th>Hồ</th><th>Trạng thái</th><th>Mục tiêu</th><th>Bắt đầu</th><th>Thao tác</th></tr></thead>
          <tbody>
          ${data.map(p => `
            <tr>
              <td>${p.PlanID}</td>
              <td>${p.PondName}</td>
              <td>${p.Status}</td>
              <td>${p.TargetSalinity}%</td>
              <td>${p.StartDate||'-'}</td>
              <td><button class="btn btn-xs btn-danger" onclick="deletePlan(${p.PlanID})" title="Xóa khỏi lịch sử">Xóa</button></td>
            </tr>`).join('')}
          </tbody>
        </table>`;
    }
    modal.querySelectorAll('[data-close]').forEach(b=>b.addEventListener('click',()=>modal.classList.remove('show')));
  }

  window.refreshMiniPlans = refreshMiniPlans;
  window.openPlanDetail = openPlanDetail;
  window.deletePlan = async function(id){
    if(!confirm('Xóa vĩnh viễn kế hoạch này khỏi lịch sử?')) return;
    const r = await fetch(`/HeThongChamSocCaKoi/backend/api/customer/salt/delete_plan.php?id=${id}`, { method:'POST' });
    const d = await r.json(); alert(d.message||d.error||'OK');
    openHistory();
  }
  window.cancelPlan = async function(id){
    if(!confirm('Hủy kế hoạch này?')) return;
    const res=await fetch(`/HeThongChamSocCaKoi/backend/api/customer/salt/cancel_plan.php?id=${id}`);
    const data=await res.json();
    alert(data.message||data.error);
    refreshMiniPlans();
  }
})();
