<?php
// File: /HeThongChamSocCaKoi/frontend/customer/salt.php
require_once '../../includes/check_login.php';
session_start();
if (!isset($_SESSION['username'])) {
  header("Location: /HeThongChamSocCaKoi/frontend/auth/login.php"); exit;
}
$page_title = "Tính muối";
$active_menu = 'salt';
include '../../includes/header.php';
include '../../includes/navbar.php';
?>
<link href="https://fonts.googleapis.com/css2?family=Roboto:wght@400;500;700&family=Material+Icons&display=swap" rel="stylesheet">
<link rel="stylesheet" href="/HeThongChamSocCaKoi/assets/css/customer/salt.css">

<div class="main-content">
  <div class="salt-grid">
    <!-- Cột trái -->
    <section class="salt-card">
      <div class="salt-card__header">
        <h3>🧂 Tính & lập kế hoạch châm muối</h3>
      </div>

      <div class="salt-row">
        <div class="salt-field">
          <label>Chọn hồ</label>
          <select id="pond-select"></select>
        </div>
        <div class="salt-field">
          <label>Tự mở bộ tính khi vào trang</label>
          <select id="auto-open">
            <option value="yes">Có</option>
            <option value="no">Không</option>
          </select>
        </div>
      </div>

      <div id="pond-brief" class="pond-brief" style="display:none;">
        <img id="pond-img"
             src="/HeThongChamSocCaKoi/assets/img/no-pond.jpg"
             alt="pond"
             onerror="this.onerror=null;this.src='/HeThongChamSocCaKoi/assets/img/no-pond.png';">
        <div>
          <div id="pond-name" class="pond-brief__name">Hồ</div>
          <div class="pond-brief__sub" id="pond-info">Thể tích: -, hệ thống: -</div>
        </div>
      </div>

      <div class="salt-actions">
        <button id="btn-open-planner" class="btn btn-primary">
          <span class="material-icons">calculate</span> Mở bộ tính muối
        </button>
        <button id="btn-refresh-plans" class="btn btn-outline">
          <span class="material-icons">list_alt</span> Kế hoạch đang chạy
        </button>
      </div>

      <p class="hint">
        Lưu ý an toàn: hồ ổn định 0.1–0.2%; bảo vệ nitrite ≤ 0.3%; điều trị 0.3–0.5% (theo dõi sát, tăng dần).
        Cá con/cây thủy sinh nên ≤ 0.15%.
      </p>
    </section>

    <!-- Cột phải (toggle bằng body.show-plans) -->
    <section class="salt-card salt-right" id="salt-right-panel">
      <div class="salt-card__header">
        <h3>📋 Kế hoạch đang chạy</h3>
        <!-- Nút lịch sử đặt ngay header để dễ thấy -->
        <button id="btn-open-history" class="btn btn-outline" title="Lịch sử">
          <span class="material-icons">history</span>
        </button>
      </div>
      <div id="salt-plans-mini" class="plans-mini"></div>
    </section>
  </div>
</div>

<!-- Modal tính muối -->
<?php include 'salt_modal_planner.php'; ?>

<!-- Modal chi tiết kế hoạch (đơn giản, mỗi bước + nút Đã thực hiện) -->
<div id="salt-detail-modal" class="salt-modal">
  <div class="salt-modal__backdrop" data-close="1"></div>
  <div class="salt-modal__content">
    <div class="salt-modal__header">
      <h3>Chi tiết kế hoạch châm muối</h3>
      <button class="modal-close" data-close="1">×</button>
    </div>
    <div class="salt-modal__body" id="salt-detail-body">
      <div class="hint">Đang tải chi tiết...</div>
    </div>
  </div>
</div>

<!-- Modal lịch sử (xem + xóa thôi, không mở chi tiết) -->
<div id="salt-history-modal" class="salt-modal">
  <div class="salt-modal__backdrop" data-close="1"></div>
  <div class="salt-modal__content">
    <div class="salt-modal__header">
      <h3>Lịch sử kế hoạch muối</h3>
      <button class="modal-close" data-close="1">×</button>
    </div>
    <div class="salt-modal__body" id="salt-history-list">
      <div class="hint">Đang tải lịch sử...</div>
    </div>
  </div>
</div>

<script src="/HeThongChamSocCaKoi/assets/js/customer/salt_plan.js"></script>
<script>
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
  let ponds = [];

  (async function init(){
    loadAutoOpen();
    await loadPonds();
    bindUI();
  })();

  function loadAutoOpen(){
    const saved = localStorage.getItem('autoOpenSalt');
    if(saved) autoOpen.value = saved;
  }
  autoOpen.addEventListener('change', ()=>{
    localStorage.setItem('autoOpenSalt', autoOpen.value);
  });

  async function loadPonds(){
    ddlPond.innerHTML='<option>Đang tải...</option>';
    const res = await fetch('/HeThongChamSocCaKoi/backend/api/customer/ponds/list.php');
    const data = await res.json();
    if(!Array.isArray(data) || !data.length){ ddlPond.innerHTML='<option>(Chưa có hồ)</option>'; return; }
    ponds=data;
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
    const p=ponds.find(x=>x.PondID==id);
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
  }

  // Danh sách kế hoạch đang chạy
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
            <b>Kế hoạch #${p.PlanID}</b> <span class="status">${p.Status}</span>
          </div>
          <div class="plan-mini__body">
            Hồ: ${p.PondName}<br>Mục tiêu: ${p.TargetSalinity}%<br>${steps}${more}
          </div>
          <div class="plan-mini__actions">
            <button class="btn btn-xs" onclick="openPlanDetail(${p.PlanID})">Chi tiết</button>
            <button class="btn btn-xs btn-danger" onclick="cancelPlan(${p.PlanID})">Hủy</button>
          </div>
        </div>`;
    }).join('');
  }

  // Modal chi tiết (rút gọn: mỗi bước + nút đã thực hiện)
  async function openPlanDetail(id){
    const modal=document.getElementById('salt-detail-modal');
    const body=document.getElementById('salt-detail-body');
    modal.classList.add('show');
    body.innerHTML='<div class="hint">Đang tải...</div>';
    const res=await fetch(`/HeThongChamSocCaKoi/backend/api/customer/salt/get_plan.php?id=${id}`);
    const data=await res.json();
    if(!data.success){ body.innerHTML=`<div class='hint'>${data.error}</div>`; return; }
    const p=data.plan, steps=data.steps;

    const rows = (steps||[]).map(s=>{
      const done = !!s.ExecutedAt;
      // Ưu tiên hiển thị thay nước nếu có, ngược lại hiển thị châm muối
      const actionText = (s.WaterChangeLiters && +s.WaterChangeLiters>0)
        ? `Thay ${(+s.WaterChangeLiters).toLocaleString('vi-VN')} L nước`
        : `Châm ${(s.ExpectedSaltGrams||0).toLocaleString('vi-VN')} g muối`;
      return `
        <div class="step-row" data-step="${s.StepID}">
          <div><b>Bước ${s.StepIndex}</b><div class="state">${done ? 'Đã thực hiện' : 'Chưa thực hiện'}</div></div>
          <div>
            <div>${s.ScheduledAt||''} • ${actionText} → ${(s.ExpectedPercentAfter??'-')}%</div>
          </div>
          <div>
            ${done ? '' : `<button class="btn btn-xs btn-success act-done">Đã thực hiện</button>`}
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
        <div style="margin-top:10px; display:flex; gap:8px; flex-wrap:wrap">
          <button class="btn btn-outline" data-close="1">Đóng</button>
        </div>
      </div>
    `;
    modal.querySelectorAll('[data-close]').forEach(b=>b.addEventListener('click',()=>modal.classList.remove('show')));

    // Chỉ còn thao tác "Đã thực hiện"
    body.addEventListener('click', async (e)=>{
      const row = e.target.closest('.step-row');
      if(!row) return;
      const stepId = +row.dataset.step;
      if(e.target.classList.contains('act-done')){
        await markStepDone(stepId);
        openPlanDetail(id); // reload
      }
    });
  }

  async function markStepDone(stepId){
    const r = await fetch(`/HeThongChamSocCaKoi/backend/api/customer/salt/mark_step_done.php?step=${stepId}`);
    const d = await r.json(); alert(d.message||d.error||'OK'); refreshMiniPlans();
  }

  // Lịch sử: chỉ xem + xóa (không mở chi tiết)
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
      list.innerHTML = data.map(p => `
        <div class="plan-mini">
          <div class="plan-mini__body">
            <b>#${p.PlanID}</b> — ${p.PondName} • ${p.Status}<br>
            Mục tiêu: ${p.TargetSalinity}% • Bắt đầu: ${p.StartDate||'-'}
          </div>
          <div class="plan-mini__actions">
            <button class="btn btn-xs btn-danger" onclick="deletePlan(${p.PlanID})" title="Xóa khỏi lịch sử">Xóa</button>
          </div>
        </div>`).join('');
    }
    modal.querySelectorAll('[data-close]').forEach(b=>b.addEventListener('click',()=>modal.classList.remove('show')));
  }

  async function deletePlan(id){
    if(!confirm('Xóa vĩnh viễn kế hoạch này khỏi lịch sử?')) return;
    const r = await fetch(`/HeThongChamSocCaKoi/backend/api/customer/salt/delete_plan.php?id=${id}`, { method:'POST' });
    const d = await r.json(); alert(d.message||d.error||'OK');
    openHistory(); // reload
  }

  async function cancelPlan(id){
    if(!confirm('Hủy kế hoạch này?')) return;
    const res=await fetch(`/HeThongChamSocCaKoi/backend/api/customer/salt/cancel_plan.php?id=${id}`);
    const data=await res.json();
    alert(data.message||data.error);
    refreshMiniPlans();
  }
</script>
<?php include '../../includes/footer.php'; ?>
