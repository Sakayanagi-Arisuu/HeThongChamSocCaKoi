/* /HeThongChamSocCaKoi/assets/js/customer/salt.js
   VERSION: V10.5 - FULL INTEGRITY (BASED ON V9.1 + V10 FEATURES)
   AUTHOR: KoiCare System Dev Team
*/

(function () {
  'use strict';

  // ===================== DOM ELEMENTS =====================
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
  const detailBody = document.getElementById('salt-detail-body');
  const btnDoneAll = document.getElementById('btn-done-all');

  const historyModal = document.getElementById('salt-history-modal');
  const historyList = document.getElementById('salt-history-list');

  // Planner elements
  const plannerModal = document.getElementById('salt-planner-modal');
  const btnCalc = document.getElementById('btn-calc-salt');
  const resultModal = document.getElementById('salt-result-modal');
  const resultBody = document.getElementById('salt-result-body');
  const btnSavePlan2 = document.getElementById('btn-save-plan-2');

  // Form inputs
  const selMode = document.getElementById('plan-mode');
  const inpTarget = document.getElementById('target-salinity');
  const inpCurrent = document.getElementById('current-salinity');
  const inpVolume = document.getElementById('pond-volume');
  const selFragile = document.getElementById('fragile');
  const txtNote = document.getElementById('plan-note');
  const inpSourceSalinity = document.getElementById('source-salinity');
  const sourceWaterField = document.querySelector('.source-water-field');

  // Measurement modal elements (sẽ được tạo động)
  let measureModal = null;
  let measureStepId = null;

  // ===================== SAFETY CONSTANTS (UPGRADED) =====================
  const SAFETY_LIMITS = {
    MAX_ABSOLUTE: 0.7,
    WARNING_THRESHOLD: 0.3,
    
    // [NEW V10] Giới hạn an toàn mới
    HIGH_SALINITY_WARN: 0.6, // > 0.6% -> Cảnh báo cam (Mức điều trị cao)
    LETHAL_LIMIT: 0.9,       // > 0.9% -> Cấp cứu (Ngưỡng chết)
    INPUT_CAP: 5.0,          // > 5.0% -> Chặn (Dữ liệu rác)

    MAX_DELTA_PER_STEP: 0.2,
    FRY_SAFE_MAX: 0.15,
    PLANTS_SAFE_MAX: 0.10,
    BOTH_SAFE_MAX: 0.10,
    MAINTENANCE: { min: 0.10, max: 0.20, ideal: 0.15 },
    ANTI_NITRITE: { min: 0.20, max: 0.30, ideal: 0.25 },
    TREATMENT: { min: 0.30, max: 0.50, ideal: 0.40 },
    INTENSIVE: { min: 0.40, max: 0.50, ideal: 0.45 },
    MAX_RAMP_NORMAL: 1.00,
    MAX_RAMP_FRAGILE: 0.50,
    MAX_RAMP_INTENSIVE: 2.00,
    MAX_WATER_CHANGE_NORMAL: 0.30,
    MAX_WATER_CHANGE_FRAGILE: 0.25
  };

  const MODE_ALIASES = {
    main: 'maintenance',
    stabilize: 'maintenance',
    nitrite: 'anti_nitrite',
    hospital: 'intensive',
    treat: 'treatment',
    treatment: 'treatment',
    intensive: 'intensive'
  };

  // ===================== STATE =====================
  let ponds = [];
  let selectedPond = null;
  let currentCalculation = null;

  // ===================== NOTIFICATION SYSTEM =====================
  class NotificationSystem {
    constructor() {
      this.container = this.initContainer();
      this.activeToasts = new Set();
    }

    initContainer() {
      let container = document.getElementById('salt-toast');
      if (!container) {
        container = document.createElement('div');
        container.id = 'salt-toast';
        document.body.appendChild(container);
      }
      return container;
    }

    show(message, type = 'info', duration = 3000) {
      // Remove existing toasts of same type to avoid duplication
      this.activeToasts.forEach(toast => {
        if (toast.getAttribute('data-type') === type && toast.querySelector('.toast-msg').textContent === message) {
          this.removeToast(toast);
        }
      });

      const toast = document.createElement('div');
      toast.className = `toast toast-${type}`;
      toast.setAttribute('data-type', type);
      
      const icons = {
        info: 'info',
        success: 'check_circle',
        warning: 'warning',
        danger: 'error'
      };

      toast.innerHTML = `
        <span class="material-icons">${icons[type]}</span>
        <div class="toast-msg">${message}</div>
        <button class="toast-x">&times;</button>
      `;

      this.container.appendChild(toast);
      this.activeToasts.add(toast);

      // Close button
      toast.querySelector('.toast-x').addEventListener('click', () => {
        this.removeToast(toast);
      });

      // Auto remove
      if (duration > 0) {
        setTimeout(() => this.removeToast(toast), duration);
      }

      return toast;
    }

    removeToast(toast) {
      if (!toast.parentNode) return;
      
      toast.style.opacity = '0';
      toast.style.transform = 'translateX(100%)';
      setTimeout(() => {
        if (toast.parentNode === this.container) {
          this.container.removeChild(toast);
        }
        this.activeToasts.delete(toast);
      }, 300);
    }

    showError(message) {
      return this.show(message, 'danger', 5000);
    }

    showSuccess(message) {
      return this.show(message, 'success', 3000);
    }

    showWarning(message) {
      return this.show(message, 'warning', 4000);
    }
  }

  const notify = new NotificationSystem();

  // ===================== [NEW V10] CUSTOM CONFIRM HELPER =====================
  function showCustomConfirm(message, title, onConfirm) {
      if (window.showConfirm) {
          window.showConfirm(message, onConfirm, title);
      } else {
          // Fallback nếu chưa có hàm global
          if(confirm(message.replace(/<[^>]*>?/gm, ''))) onConfirm();
      }
  }

  // ===================== UTILITY FUNCTIONS =====================
  const utils = {
    clamp: (v, min, max) => Math.min(Math.max(v, min), max),
    
    toNum: (v, def = 0) => {
      const n = parseFloat(v);
      return Number.isFinite(n) ? n : def;
    },
    
    fmtInt: v => Math.round(+v || 0).toLocaleString('vi-VN'),
    
    fmtGram: g => `${Math.round(g).toLocaleString('vi-VN')} g`,
    
    fmtPct: p => `${(+p).toFixed(2)}%`,
    
    gramsForDeltaPercent: (dPct, volL) => Math.max(0, dPct) * 10 * volL,
    
    pad: n => n.toString().padStart(2, '0'),
    
    fmtView: ts => {
      if (!ts) return '-';
      const d = new Date(ts);
      return `${utils.pad(d.getDate())}/${utils.pad(d.getMonth() + 1)}/${d.getFullYear()} ${utils.pad(d.getHours())}:${utils.pad(d.getMinutes())}`;
    },
    
    fmtSql: ts => {
      const d = new Date(ts);
      return `${d.getFullYear()}-${utils.pad(d.getMonth() + 1)}-${utils.pad(d.getDate())} ${utils.pad(d.getHours())}:${utils.pad(d.getMinutes())}:${utils.pad(d.getSeconds())}`;
    },
    
    normMode: m => MODE_ALIASES[m] || m || 'maintenance',
    
    modeMidpoint: m => {
      const modeKey = m.toUpperCase();
      const range = SAFETY_LIMITS[modeKey] || SAFETY_LIMITS.MAINTENANCE;
      return range.ideal || ((range.min + range.max) / 2);
    },
    
    getFragileCap: f => {
      return f === 'fry' ? SAFETY_LIMITS.FRY_SAFE_MAX
           : f === 'plants' ? SAFETY_LIMITS.PLANTS_SAFE_MAX
           : f === 'fry_plants' ? SAFETY_LIMITS.BOTH_SAFE_MAX
           : null;
    }
  };

  // ===================== SECURE API FUNCTIONS =====================
  class SecureAPI {
    static async request(endpoint, options = {}) {
        try {
            // Xử lý Content-Type tự động
            const headers = {
                ...options.headers
            };
            
            // Nếu body là object và không phải FormData, gửi JSON
            if (options.body && typeof options.body === 'object' && !(options.body instanceof FormData)) {
                options.body = JSON.stringify(options.body);
                headers['Content-Type'] = 'application/json';
            }
            
            const response = await fetch(endpoint, {
                ...options,
                headers
            });

            // Kiểm tra nếu response không phải JSON
            const contentType = response.headers.get('content-type');
            if (!contentType || !contentType.includes('application/json')) {
                const text = await response.text();
                console.error('API returned non-JSON:', text.substring(0, 200));
                throw new Error('Server returned invalid JSON');
            }
            
            const data = await response.json();
            
            if (!response.ok || !data.success) {
                throw new Error(data.error || 'Request failed');
            }
            
            return data;
        } catch (error) {
            console.error('API Error at', endpoint, ':', error);
            throw new Error('Không thể kết nối đến máy chủ. Vui lòng thử lại.');
        }
    }

    static async markPlanDone(id) {
        const data = await this.request(`/HeThongChamSocCaKoi/backend/api/customer/salt/mark_done.php?id=${id}`);
        return data;
    }

    static async markStepDone(stepId, measured = null, note = '') {
        const data = await this.request('/HeThongChamSocCaKoi/backend/api/customer/salt/mark_step_done.php', {
            method: 'POST',
            body: { step: stepId, measured, note }
        });
        return data;
    }

    static async cancelPlan(id) {
        const data = await this.request(`/HeThongChamSocCaKoi/backend/api/customer/salt/cancel_plan.php?id=${id}`);
        return data;
    }

    static async deletePlan(id) {
        const data = await this.request(`/HeThongChamSocCaKoi/backend/api/customer/salt/delete_plan.php?id=${id}`);
        return data;
    }

    static async getPlan(id) {
        const data = await this.request(`/HeThongChamSocCaKoi/backend/api/customer/salt/get_plan.php?id=${id}`);
        return data.data;
    }

    static async listPlans(status = 'active', limit = 200) {
        const data = await this.request(`/HeThongChamSocCaKoi/backend/api/customer/salt/list_plans.php?status=${status}&limit=${limit}`);
        return data.data;
    }

    static async createPlan(planData) {
        const data = await this.request('/HeThongChamSocCaKoi/backend/api/customer/salt/create_plan.php', {
            method: 'POST',
            body: planData
        });
        return data;
    }
  }

  // ===================== MEASUREMENT MODAL SYSTEM =====================
  function createMeasurementModal() {
    if (measureModal) return measureModal;
    
    const modalHTML = `
      <div id="salt-measure-modal" class="salt-modal">
        <div class="salt-modal__backdrop" data-close="1"></div>
        <div class="salt-modal__container" style="max-width:400px">
          <div class="salt-modal__header">
            <h3>Cập nhật kết quả đo</h3>
            <button class="salt-modal__close" data-close="1">&times;</button>
          </div>
          <div class="salt-modal__body">
            <div class="form-group">
              <label>Độ mặn đo được sau khi châm (%)</label>
              <input type="number" id="measure-value" step="0.01" min="0" max="10" placeholder="0.00" style="text-align:center;font-size:16px">
              <div class="hint">Để trống nếu không đo</div>
            </div>
            <div class="form-group">
              <label>Ghi chú (tùy chọn)</label>
              <textarea id="measure-note" rows="3" placeholder="Ghi chú về bước này..."></textarea>
            </div>
          </div>
          <div class="salt-modal__footer">
            <button class="btn btn-outline-gray" data-close="1">Hủy</button>
            <button class="btn btn-primary" id="measure-confirm-btn">Xác nhận hoàn thành</button>
          </div>
        </div>
      </div>
    `;
    
    document.body.insertAdjacentHTML('beforeend', modalHTML);
    measureModal = document.getElementById('salt-measure-modal');
    
    // Setup modal close handlers
    measureModal.querySelector('.salt-modal__backdrop').addEventListener('click', (e) => {
      if (e.target === measureModal.querySelector('.salt-modal__backdrop')) {
        closeMeasurementModal();
      }
    });
    
    measureModal.querySelectorAll('[data-close="1"]').forEach(btn => {
      btn.addEventListener('click', closeMeasurementModal);
    });
    
    // Confirm button handler
    document.getElementById('measure-confirm-btn').addEventListener('click', async () => {
      await confirmMeasurement();
    });
    
    return measureModal;
  }
  
  function openMeasurementModal(stepId, expectedPercent) {
    measureStepId = stepId;
    const modal = createMeasurementModal();
    
    // Set expected value as placeholder
    const measureInput = document.getElementById('measure-value');
    if (expectedPercent) {
      measureInput.placeholder = expectedPercent.toFixed(2);
    }
    measureInput.value = '';
    document.getElementById('measure-note').value = '';
    
    modal.classList.add('show');
    setTimeout(() => measureInput.focus(), 100);
  }
  
  function closeMeasurementModal() {
    if (measureModal) {
      measureModal.classList.remove('show');
      measureStepId = null;
    }
  }
  
  async function confirmMeasurement() {
    if (!measureStepId) return;
    
    const measureInput = document.getElementById('measure-value');
    const noteInput = document.getElementById('measure-note');
    
    const measured = measureInput.value.trim() ? parseFloat(measureInput.value) : null;
    const note = noteInput.value.trim();
    
    // Validation
    if (measured !== null && (measured < 0 || measured > 10)) {
      notify.showError('Độ mặn phải từ 0% đến 10%');
      measureInput.focus();
      return;
    }
    
    try {
      const confirmBtn = document.getElementById('measure-confirm-btn');
      const originalText = confirmBtn.innerHTML;
      confirmBtn.disabled = true;
      confirmBtn.innerHTML = '<span class="spinner-sm"></span> Đang xử lý...';
      
      await SecureAPI.markStepDone(measureStepId, measured, note);
      
      notify.showSuccess('Đã cập nhật kết quả đo');
      closeMeasurementModal();
      
      // Refresh plan detail
      const planId = detailBody.querySelector('.result-head')?.textContent?.match(/#(\d+)/)?.[1];
      if (planId) {
        await openPlanDetail(planId);
      }
      
    } catch (error) {
      console.error('Error confirming measurement:', error);
      notify.showError('Không thể cập nhật kết quả đo');
    } finally {
      const confirmBtn = document.getElementById('measure-confirm-btn');
      if (confirmBtn) {
        confirmBtn.disabled = false;
        confirmBtn.textContent = 'Xác nhận hoàn thành';
      }
    }
  }

  // ===================== VALIDATION SYSTEM =====================
  class ValidationSystem {
    static validateInputs(inputs) {
      const errors = [];
      const warnings = [];

      // [NEW V10] Sanity Check - Chặn rác (> 5%)
      if (inputs.current > SAFETY_LIMITS.INPUT_CAP) {
          errors.push(`Độ mặn hiện tại ${inputs.current}% là quá cao (Max ${SAFETY_LIMITS.INPUT_CAP}%).`);
      }
      if (inputs.target > SAFETY_LIMITS.INPUT_CAP) {
          errors.push(`Mục tiêu ${inputs.target}% là phi thực tế (Max ${SAFETY_LIMITS.INPUT_CAP}%).`);
      }

      // Target safety limit
      if (inputs.target > SAFETY_LIMITS.MAX_ABSOLUTE) {
        errors.push(`Mục tiêu không được vượt quá ${SAFETY_LIMITS.MAX_ABSOLUTE}%`);
      }

      // Fragile objects
      const cap = utils.getFragileCap(inputs.fragile);
      if (cap !== null && inputs.target > cap) {
        warnings.push(`Đối tượng nhạy cảm: nên giảm mục tiêu xuống ${cap}%`);
      }

      // Source water validation (only for reduction)
      if (inputs.target < inputs.current) {
          if (inputs.sourceSalinity >= inputs.current) {
             errors.push('Độ mặn nước nguồn không thể cao hơn độ mặn hiện tại khi muốn giảm.');
          }
          // [V10] Chặn lỗi chia cho 0
          if (Math.abs(inputs.current - inputs.sourceSalinity) < 0.01) {
             errors.push('Độ mặn nước hồ và nước nguồn quá gần nhau, không thể thay nước hiệu quả.');
          }
      }

      // Volume validation
      if (inputs.volume <= 0) {
        errors.push('Thể tích hồ phải lớn hơn 0');
      }

      return {
        valid: errors.length === 0,
        errors,
        warnings,
        riskLevel: errors.length > 0 ? 'danger' : warnings.length > 0 ? 'warning' : 'safe'
      };
    }
  }

  // ===================== PAGE INITIALIZATION =====================
  async function initPage() {
    try {
      // Load saved settings
      const savedAuto = localStorage.getItem('autoOpenSalt');
      if (savedAuto) autoOpen.value = savedAuto;
      
      autoOpen.addEventListener('change', () => {
        localStorage.setItem('autoOpenSalt', autoOpen.value);
      });

      // Load ponds
      await loadPonds();
      
      // Bind UI events
      bindPageUI();

      // Setup modal close handlers
      setupModalHandlers();

      // Setup form validation
      setupFormValidation();

      // Create measurement modal
      createMeasurementModal();

      // Auto-open planner if configured
      const auto = localStorage.getItem('autoOpenSalt') || autoOpen.value;
      if (auto === 'yes' && selectedPond) {
        setTimeout(() => openSaltPlanner(selectedPond), 500);
      }

      // Refresh active plans on load
      refreshAllActivePlans();

    } catch (error) {
      console.error('Initialization error:', error);
      notify.showError('Không thể khởi tạo trang. Vui lòng tải lại.');
    }
  }

  function setupModalHandlers() {
    document.querySelectorAll('.salt-modal').forEach(mod => {
      const backdrop = mod.querySelector('.salt-modal__backdrop');
      backdrop?.addEventListener('click', (e) => {
        if (e.target === backdrop || e.target.dataset.close === '1') {
          mod.classList.remove('show');
        }
      });
      
      mod.querySelectorAll('[data-close]').forEach(b => {
        b.addEventListener('click', () => mod.classList.remove('show'));
      });
    });

    // Escape key to close modals
    document.addEventListener('keydown', (e) => {
      if (e.key === 'Escape') {
        document.querySelectorAll('.salt-modal.show').forEach(modal => {
          modal.classList.remove('show');
        });
      }
    });
  }

  function setupFormValidation() {
    // Mode and target changes
    selMode?.addEventListener('change', updateTargetFromMode);
    selFragile?.addEventListener('change', updateTargetFromMode);
    
    // Target validation
    inpTarget?.addEventListener('blur', validateTarget);
    
    // Source salinity visibility
    inpTarget?.addEventListener('input', toggleSourceWaterField);
    inpCurrent?.addEventListener('input', toggleSourceWaterField);
    
    // Source water validation
    inpSourceSalinity?.addEventListener('blur', validateSourceWater);
  }

  function updateTargetFromMode() {
    if (!selMode || !inpTarget) return;
    
    const mode = utils.normMode(selMode.value);
    let target = utils.modeMidpoint(mode);
    
    const cap = utils.getFragileCap(selFragile?.value);
    if (cap != null) target = Math.min(target, cap);
    
    target = utils.clamp(target, 0.10, SAFETY_LIMITS.MAX_ABSOLUTE);
    inpTarget.value = target.toFixed(2);
    
    // Update source water field visibility
    toggleSourceWaterField();
  }

  function validateTarget() {
    if (!inpTarget) return;
    
    let value = parseFloat(inpTarget.value);
    if (isNaN(value)) {
      updateTargetFromMode();
      return;
    }
    
    const cap = utils.getFragileCap(selFragile?.value);
    const max = cap != null ? Math.min(SAFETY_LIMITS.MAX_ABSOLUTE, cap) : SAFETY_LIMITS.MAX_ABSOLUTE;
    
    value = utils.clamp(value, 0.10, max);
    inpTarget.value = value.toFixed(2);
    
    // Show warning if close to limit
    if (value >= SAFETY_LIMITS.MAX_ABSOLUTE * 0.9) {
      notify.showWarning(`Mục tiêu gần ngưỡng an toàn tối đa (${SAFETY_LIMITS.MAX_ABSOLUTE}%)`);
    }
  }

  function toggleSourceWaterField() {
    if (!inpTarget || !inpCurrent || !sourceWaterField) return;
    
    const target = parseFloat(inpTarget.value) || 0;
    const current = parseFloat(inpCurrent.value) || 0;
    
    // Only show source water field when reducing salinity (water change needed)
    if (target < current) {
      sourceWaterField.classList.remove('hidden');
    } else {
      sourceWaterField.classList.add('hidden');
      inpSourceSalinity.value = '0';
    }
  }

  function validateSourceWater() {
    if (!inpSourceSalinity || !inpCurrent) return;
    
    const source = parseFloat(inpSourceSalinity.value) || 0;
    const current = parseFloat(inpCurrent.value) || 0;
    
    if (source > current) {
      notify.showError('Nước nguồn không thể mặn hơn nước hiện tại');
      inpSourceSalinity.value = '0';
    }
  }

  // ===================== POND MANAGEMENT =====================
  async function loadPonds() {
    ddlPond.innerHTML = '<option>Đang tải...</option>';
    
    try {
      const res = await fetch('/HeThongChamSocCaKoi/backend/api/customer/ponds/list.php');
      const data = await res.json();
      
      if (!Array.isArray(data) || !data.length) {
        ddlPond.innerHTML = '<option>(Chưa có hồ)</option>';
        return;
      }
      
      ponds = data;

      const saved = localStorage.getItem('selectedPond');
      ddlPond.innerHTML = data.map(p => 
        `<option value="${p.PondID}">${p.PondName}</option>`
      ).join('');
      
      if (saved && data.some(x => String(x.PondID) === String(saved))) {
        ddlPond.value = saved;
      }
      
      onPondChange();
    } catch (error) {
      console.error('Failed to load ponds:', error);
      ddlPond.innerHTML = '<option>(Lỗi tải danh sách hồ)</option>';
      notify.showError('Không thể tải danh sách hồ');
    }
  }

  function onPondChange() {
    const id = ddlPond.value;
    if (!id) { 
      brief.style.display = 'none'; 
      mini.innerHTML = ''; 
      return; 
    }
    
    selectedPond = id;
    localStorage.setItem('selectedPond', id);
    
    const p = ponds.find(x => String(x.PondID) === String(id));
    if (!p) { 
      brief.style.display = 'none'; 
      return; 
    }

    brief.style.display = 'grid';
    pondImg.src = p.ImageURL || '/HeThongChamSocCaKoi/assets/images/no-pond.jpg';
    pondImg.onerror = () => {
      pondImg.src = '/HeThongChamSocCaKoi/assets/images/no-pond.jpg';
    };
    pondName.textContent = p.PondName;

    const liters = p.VolumeLiters ? +p.VolumeLiters : (+p.Volume || 0);
    const litersDisplay = liters > 0 && liters <= 200 ? (liters * 1000) : liters;
    pondInfo.textContent = `Thể tích: ${(litersDisplay||0).toLocaleString('vi-VN')} L`;
  }

  // ===================== UI BINDINGS =====================
  function bindPageUI() {
    ddlPond.addEventListener('change', onPondChange);

    btnOpenPlanner.addEventListener('click', () => {
      if (!selectedPond) {
        notify.showWarning('Vui lòng chọn hồ cá trước khi lập kế hoạch');
        return;
      }
      openSaltPlanner(selectedPond);
    });

    btnRefreshPlans.addEventListener('click', () => {
      // Toggle visibility of plans panel
      document.body.classList.toggle('hide-plans');
      if (!document.body.classList.contains('hide-plans')) {
        refreshAllActivePlans();
      }
    });

    btnOpenHistory.addEventListener('click', openHistory);

    // Done all button
    btnDoneAll?.addEventListener('click', handleCompleteAll);
  }

  // ===================== ACTIVE PLANS MANAGEMENT =====================
  async function refreshAllActivePlans() {
    try {
      const data = await SecureAPI.listPlans('active', 200);
      
      if (!Array.isArray(data) || !data.length) {
        mini.innerHTML = '<div class="hint text-center">Chưa có kế hoạch nào đang chạy</div>';
        return;
      }
      
      // [FIX] Khôi phục lại nút "Xong" (btn-success) đã có ở V9.2
      mini.innerHTML = data.map(p => {
        const steps = (p.Steps || []).slice(0, 2).map(s => 
          `<div class="step"><b>Bước ${s.Index || s.StepIndex}:</b> +${utils.fmtInt(s.AddGrams || s.ExpectedSaltGrams || 0)} g → ${(s.EstSalinity || s.ExpectedPercentAfter || '-')}%</div>`
        ).join('');
        
        const more = (p.Steps || []).length > 2 ? '…' : '';
        
        return `
          <div class="plan-mini">
            <div class="plan-mini__head">
              <h4>Kế hoạch #${p.PlanID}</h4>
              <span class="status ${p.Status}">${p.Status}</span>
            </div>
            <div class="plan-mini__body">
              Hồ: ${p.PondName}<br>
              Mục tiêu: ${p.TargetSalinity}%<br>
              ${steps}${more}
            </div>
            <div class="plan-mini__actions">
              <button class="btn btn-xs" data-open="${p.PlanID}">Chi tiết</button>
              <button class="btn btn-xs btn-success" data-done="${p.PlanID}">Xong</button>
              <button class="btn btn-xs btn-danger" data-cancel="${p.PlanID}">Hủy</button>
            </div>
          </div>`;
      }).join('');

      // Bind event listeners
      mini.querySelectorAll('[data-open]').forEach(b => {
        b.addEventListener('click', e => openPlanDetail(e.target.dataset.open));
      });
      
      // [FIX] Listener cho nút Xong
      mini.querySelectorAll('[data-done]').forEach(b => {
        b.addEventListener('click', e => handleMarkPlanDone(e.target.dataset.done));
      });
      
      mini.querySelectorAll('[data-cancel]').forEach(b => {
        b.addEventListener('click', e => handleCancelPlan(e.target.dataset.cancel));
      });
      
    } catch (error) {
      console.error('Error loading active plans:', error);
      mini.innerHTML = '<div class="hint text-center text-danger">Không thể tải dữ liệu</div>';
    }
  }

  // ===================== PLAN DETAIL MANAGEMENT =====================
  async function openPlanDetail(id, readOnly = false) {
    // [FIX] Đóng Modal Lịch sử nếu đang mở để tránh bị che
    if (historyModal?.classList.contains('show')) {
      historyModal.classList.remove('show');
    }

    detailModal.classList.add('show');
    detailBody.innerHTML = '<div class="hint text-center">Đang tải...</div>';
    
    try {
      const data = await SecureAPI.getPlan(id);
      
      const p = data.plan;
      const steps = data.steps || [];
      
      // Find first incomplete step
      const firstIncompleteIdx = steps.findIndex(s => !s.ExecutedAt);
      
      const rows = steps.map(s => {
        const done = !!s.ExecutedAt;
        const gramsInt = utils.fmtInt(s.ExpectedSaltGrams || 0);
        const actionText = (s.WaterChangeLiters && +s.WaterChangeLiters > 0)
          ? `Thay ${utils.fmtInt(s.WaterChangeLiters)} L nước`
          : `Châm ${gramsInt} g muối`;
        
        const allowAct = (!done && !readOnly && (s.StepIndex === (firstIncompleteIdx + 1)));
        
        return `
          <div class="step-row" data-step="${s.StepID}" data-index="${s.StepIndex}">
            <div>
              <b>Bước ${s.StepIndex}</b>
              <div class="${done ? 'badge-done' : 'status'}">
                ${done ? 'Hoàn thành' : 'Chưa thực hiện'}
              </div>
            </div>
            <div>
              <div>${utils.fmtView(s.ScheduledAt || p.StartAt || Date.now())} • ${actionText} → ${(s.ExpectedPercentAfter ?? '-')}%</div>
              ${s.Note ? `<div class="step-note"><small>${s.Note}</small></div>` : ''}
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
            <div>Bắt đầu:</div><div>${utils.fmtView(p.StartAt || p.StartDate || Date.now())}</div>
            <div>Trạng thái:</div><div>${p.Status}</div>
            <div>Mục tiêu:</div><div>${p.TargetPercent}%</div>
            <div>Nước nguồn:</div><div>${p.SourceWaterSalinity || '0'}%</div>
            <div>Ghi chú:</div><div>${p.Note || '-'}</div>
          </div>
          <hr style="margin:10px 0">
          ${rows || '<div class="hint">Chưa có bước nào.</div>'}
        </div>`;

      // FIXED: Remove old event listeners and add new one
      const oldListener = detailBody.getAttribute('data-listener');
      if (oldListener === 'true') {
        detailBody.replaceWith(detailBody.cloneNode(true));
      }
      
      const newDetailBody = document.getElementById('salt-detail-body');
      newDetailBody.setAttribute('data-listener', 'true');
      
      // Event delegation for step completion - FIXED VERSION
      newDetailBody.addEventListener('click', async (e) => {
        const btn = e.target.closest('.act-done');
        if (!btn) return;
        
        const row = e.target.closest('.step-row');
        const stepId = +row.dataset.step;
        const expectedPercent = parseFloat(row.querySelector('div:nth-child(2) div')?.textContent?.match(/→ ([\d.]+)%/)?.[1]) || null;
        
        // Open measurement modal instead of directly marking done
        openMeasurementModal(stepId, expectedPercent);
      });
      
    } catch (error) {
      console.error('Error loading plan detail:', error);
      detailBody.innerHTML = `<div class='hint text-center text-danger'>Lỗi tải dữ liệu</div>`;
    }
  }

  // [FIX] Handle Mark Plan Done (Nút Xong ngoài trang chủ)
  async function handleMarkPlanDone(id) {
    showCustomConfirm(
        `<div>Bạn có chắc chắn muốn đánh dấu toàn bộ kế hoạch này là <strong>ĐÃ HOÀN THÀNH</strong>?</div>
         <ul style="text-align:left; margin-top:10px; font-size:13px; color:#666; padding-left:20px;">
            <li>Tất cả các bước chưa thực hiện sẽ được đánh dấu là "Đã xong".</li>
            <li>Độ mặn của hồ sẽ được cập nhật ngay lập tức lên mức mục tiêu trong hồ sơ nước.</li>
         </ul>`,
        "Xác nhận hoàn tất",
        async () => {
            try {
              await SecureAPI.markPlanDone(id);
              notify.showSuccess('Đã hoàn thành kế hoạch và cập nhật độ mặn!');
              refreshAllActivePlans();
            } catch (error) {
              console.error('Error completing plan:', error);
              notify.showError('Không thể hoàn thành kế hoạch');
            }
        }
    );
  }

  async function handleCompleteAll() {
    const id = btnDoneAll.dataset.planId;
    if (!id) return;
    
    // [NEW V10] Use Custom Modal for Done All
    showCustomConfirm(
        `<div>Bạn có chắc chắn muốn đánh dấu toàn bộ kế hoạch này là <strong>ĐÃ HOÀN THÀNH</strong>?</div>
         <ul style="text-align:left; margin-top:10px; font-size:13px; color:#666; padding-left:20px;">
            <li>Tất cả các bước chưa thực hiện sẽ được đánh dấu là "Đã xong".</li>
            <li>Độ mặn của hồ sẽ được cập nhật ngay lập tức lên mức mục tiêu trong hồ sơ nước.</li>
         </ul>`,
        "Xác nhận hoàn tất",
        async () => {
            try {
              btnDoneAll.disabled = true;
              btnDoneAll.innerHTML = '<span class="spinner-sm"></span> Đang xử lý...';
              
              await SecureAPI.markPlanDone(id);
              
              notify.showSuccess('Đã hoàn thành kế hoạch và cập nhật độ mặn!');
              
              // Refresh UI
              refreshAllActivePlans();
              setTimeout(() => {
                detailModal.classList.remove('show');
                if (historyModal?.classList.contains('show')) {
                  openHistory();
                }
              }, 500);
              
            } catch (error) {
              console.error('Error completing plan:', error);
              notify.showError('Không thể hoàn thành kế hoạch');
            } finally {
              btnDoneAll.disabled = false;
              btnDoneAll.textContent = 'Đánh dấu hoàn tất toàn bộ';
            }
        }
    );
  }

  async function handleCancelPlan(id) {
    showCustomConfirm('Bạn có chắc chắn muốn hủy kế hoạch này?', 'Hủy kế hoạch', async () => {
        try {
          await SecureAPI.cancelPlan(id);
          notify.showSuccess('Đã hủy kế hoạch');
          refreshAllActivePlans();
        } catch (error) {
          console.error('Error cancelling plan:', error);
          notify.showError('Không thể hủy kế hoạch');
        }
    });
  }

  // ===================== HISTORY MANAGEMENT =====================
  async function openHistory() {
    historyModal.classList.add('show');
    
    historyList.innerHTML = `
      <div class="history-head">
        <div class="search-wrap">
          <input id="hist-q" placeholder="Tìm theo hồ / ID / trạng thái...">
          <select id="hist-pond-filter"><option value="">Tất cả hồ</option></select>
        </div>
      </div>
      <div id="hist-grid" class="history-grid"></div>
    `;
    
    try {
      const data = await SecureAPI.listPlans('history', 400);
      
      const q = document.getElementById('hist-q');
      const pondSel = document.getElementById('hist-pond-filter');
      const grid = document.getElementById('hist-grid');
      
      // Populate pond filter
      const pondNames = Array.from(new Set((data || []).map(p => p.PondName).filter(Boolean)))
        .sort((a, b) => a.localeCompare(b, 'vi'));
      
      pondSel.innerHTML = `<option value="">Tất cả hồ</option>` + 
        pondNames.map(n => `<option value="${n}">${n}</option>`).join('');
      
      function renderGrid(arr) {
        if (!Array.isArray(arr) || !arr.length) {
          grid.innerHTML = `<div class="hint text-center">Không có kế hoạch phù hợp</div>`;
          return;
        }
        
        grid.innerHTML = arr.map(p => `
          <div class="history-card">
            <div class="history-row">
              <div class="id">#${p.PlanID}</div>
              <div class="status-pill ${p.Status}">${p.Status}</div>
            </div>
            <div class="title">${p.PondName || '-'}</div>
            <div class="meta">Mục tiêu: ${p.TargetSalinity}% • Bắt đầu: ${p.StartDate?.split(' ')[0] || '-'}</div>
            <div class="actions">
              <button class="btn btn-xs" data-view="${p.PlanID}">Xem chi tiết</button>
              <button class="btn btn-xs btn-danger" data-del="${p.PlanID}">Xóa</button>
            </div>
          </div>
        `).join('');
      }
      
      function applyFilters() {
        const t = (q.value || '').toLowerCase();
        const pond = (pondSel.value || '').toLowerCase();
        const filtered = (data || []).filter(p => {
          const matchText = String(p.PlanID).includes(t) ||
            (p.PondName || '').toLowerCase().includes(t) ||
            (p.Status || '').toLowerCase().includes(t);
          const matchPond = pond ? (p.PondName || '').toLowerCase().includes(pond) : true;
          return matchText && matchPond;
        });
        renderGrid(filtered);
      }
      
      renderGrid(data);
      
      q.addEventListener('input', applyFilters);
      pondSel.addEventListener('change', applyFilters);
      
      grid.addEventListener('click', (e) => {
        const viewBtn = e.target.closest('[data-view]');
        const delBtn = e.target.closest('[data-del]');
        
        if (viewBtn) {
          openPlanDetail(viewBtn.dataset.view, true);
          return;
        }
        
        if (delBtn) {
          handleDeletePlan(delBtn.dataset.del);
        }
      });
      
    } catch (error) {
      console.error('Error loading history:', error);
      historyList.innerHTML = `<div class="hint text-center text-danger">Lỗi tải lịch sử</div>`;
    }
  }

  async function handleDeletePlan(id) {
    // [NEW V10] Use showCustomConfirm
    showCustomConfirm(`Bạn có chắc chắn muốn xóa vĩnh viễn kế hoạch #${id}?`, "Xóa dữ liệu", async () => {
        try {
          await SecureAPI.deletePlan(id);
          notify.showSuccess('Đã xóa kế hoạch');
          openHistory(); // Reload
        } catch (error) {
          console.error('Error deleting plan:', error);
          notify.showError('Không thể xóa kế hoạch');
        }
    });
  }

  // ===================== PLANNER FUNCTIONS =====================
  function openPlannerModal() { 
    if (!plannerModal) return;
    plannerModal.classList.add('show'); 
    
    // Focus first field
    setTimeout(() => {
      const firstInput = plannerModal.querySelector('input, select, textarea');
      if (firstInput) firstInput.focus();
    }, 100);
  }
  
  function closePlannerModal() { 
    if (!plannerModal) return;
    plannerModal.classList.remove('show'); 
  }

  async function openSaltPlanner(pondId) {
    try {
      let volume = 0, p = null;
      
      if (Array.isArray(ponds) && ponds.length) {
        p = ponds.find(x => String(x.PondID) === String(pondId));
      } else {
        const res = await fetch('/HeThongChamSocCaKoi/backend/api/customer/ponds/list.php');
        const arr = await res.json();
        p = Array.isArray(arr) ? arr.find(x => String(x.PondID) === String(pondId)) : null;
      }
      
      if (p) {
        volume = p.VolumeLiters ? Math.round(+p.VolumeLiters) : 
                ((+p.Volume > 0 && +p.Volume <= 200) ? Math.round(+p.Volume * 1000) : Math.round(+p.Volume || 0));
        if (volume > 0) inpVolume.value = Math.round(volume);
      }
      
      // Fetch latest salinity
      const latest = await fetchLatestSalinity(pondId);
      inpCurrent.value = (+latest || 0).toFixed(2);
      
      // Reset form
      if (txtNote) txtNote.value = '';
      if (inpSourceSalinity) inpSourceSalinity.value = '0';
      
      // Apply target based on mode
      updateTargetFromMode();
      toggleSourceWaterField();
      
      // Open planner
      openPlannerModal();
      
    } catch(error) {
      console.error('Error opening planner:', error);
      notify.showError('Không thể mở bộ lập kế hoạch');
    }
  }

  async function fetchLatestSalinity(pondId) {
    try {
      const res = await fetch('/HeThongChamSocCaKoi/backend/api/customer/water_params/list.php');
      const arr = await res.json();
      const list = Array.isArray(arr) ? arr : (Array.isArray(arr?.items) ? arr.items : []);
      const row = list.find(x => String(x.PondID) === String(pondId));
      const salt = parseFloat(row?.Salt ?? row?.salinity ?? row?.Salinity ?? 0);
      return Number.isFinite(salt) ? salt : 0;
    } catch {
      return 0;
    }
  }

  // ===================== CALCULATION FUNCTIONS =====================
  function calculateWaterChangeSteps(current, target, volume, sourceSalinity, isFragile) {
    const stepCap = isFragile ? SAFETY_LIMITS.MAX_WATER_CHANGE_FRAGILE : SAFETY_LIMITS.MAX_WATER_CHANGE_NORMAL;
    const steps = [];
    let S = current;
    const start = Date.now();
    let i = 1;
    
    // [V10] Prevent infinite loop
    if (sourceSalinity >= current - 0.001) {
      return [];
    }
    
    while (S - target > 0.001 && steps.length < 20) {
      const rNeeded = (S - target) / (S - sourceSalinity);
      const r = Math.min(stepCap, rNeeded);
      
      if (r <= 0.001) break;
      
      const liters = Math.round(r * volume);
      const after = +(S - (S - sourceSalinity) * r).toFixed(3);
      
      const dt = new Date(start + (i-1) * 24 * 3600 * 1000);
      steps.push({
        StepIndex: i,
        ScheduledAt: utils.fmtSql(dt),
        ViewAt: utils.fmtView(dt),
        WaterChangeLiters: liters,
        Fraction: r,
        ExpectedPercentAfter: after,
        SourceSalinity: sourceSalinity
      });
      
      S = after;
      i++;
    }
    
    return steps;
  }

  function buildPlan() {
    if (!selMode || !inpTarget || !inpCurrent || !inpVolume || !selFragile) {
      return { 
        ok: false, 
        html: `<div class="result-box"><div class="result-head">⚠️ Thiếu thông tin</div></div>` 
      };
    }
    
    // Collect inputs
    const mode = utils.normMode(selMode.value);
    let target = utils.toNum(inpTarget.value, NaN);
    let current = utils.toNum(inpCurrent.value, 0);
    const volume = Math.max(0, Math.round(utils.toNum(inpVolume.value, 0)));
    const fragile = selFragile.value;
    const isFragile = fragile !== 'none';
    const sourceSalinity = utils.toNum(inpSourceSalinity.value, 0);
    const note = txtNote?.value?.trim() || '';
    
    // Expert validation
    const validation = ValidationSystem.validateInputs({
      mode: mode,
      target: target,
      current: current,
      volume: volume,
      fragile: fragile,
      sourceSalinity: sourceSalinity
    });
    
    // [NEW V10] EMERGENCY MODE (REFINED)
    // Nếu độ mặn hiện tại >= Ngưỡng tử vong -> Chặn tính toán, hiện cảnh báo đỏ
    if (current >= SAFETY_LIMITS.LETHAL_LIMIT) {
        const emergencyHtml = `
            <div class="result-box" style="border-left: 5px solid #d32f2f; background: #ffebee;">
                <div class="result-head" style="color: #d32f2f; display:flex; align-items:center; gap:10px;">
                    <span class="material-icons" style="font-size:28px">gpp_maybe</span>
                    CẤP CỨU: ĐỘ MẶN ${current}% (QUÁ CAO)
                </div>
                <div style="padding: 15px; font-size: 15px; color: #b71c1c;">
                    <p><strong>CẢNH BÁO NGUY HIỂM!</strong></p>
                    <p>Độ mặn này có thể gây sốc hoặc tử vong cho cá Koi thông thường (trừ khi đang điều trị đặc biệt).</p>
                    <div style="background: white; padding: 15px; border-radius: 8px; margin-top: 10px; border: 1px solid #ffcdd2;">
                        <strong>KHUYẾN NGHỊ HÀNH ĐỘNG:</strong>
                        <ul style="margin-top: 5px; margin-left: 20px;">
                            <li><strong>Hạ nồng độ:</strong> Thay nước khoảng 30% - 50% ngay lập tức. Không rút cạn hồ để tránh sốc môi trường kép.</li>
                            <li><strong>Cách ly:</strong> Nếu cá yếu, vớt ra tank riêng có nước muối nhẹ hơn (0.3% - 0.5%).</li>
                            <li><strong>Sục khí:</strong> Bật oxy tối đa để hỗ trợ hô hấp.</li>
                        </ul>
                    </div>
                    <div class="hint" style="margin-top:10px; color:#d32f2f">Hệ thống từ chối lập kế hoạch thông thường để bảo vệ đàn cá.</div>
                </div>
            </div>
        `;
        return { ok: false, html: emergencyHtml };
    }

    // If validation errors, stop
    if (!validation.valid) {
      const errorHtml = validation.errors.map(e => 
        `<div class="error-alert" style="background:#f8d7da;color:#721c24;padding:10px;border-radius:6px;margin:5px 0;">
          <strong>❌ ${e}</strong>
        </div>`
      ).join('');
      
      return {
        ok: false,
        html: `<div class="result-box">${errorHtml}</div>`
      };
    }
    
    // Check if already at target
    if (Math.abs(target - current) < 0.001) {
      return {
        ok: false,
        html: `
          <div class="result-box">
            <div class="result-head">🎯 Mục tiêu đã đạt: ${utils.fmtPct(current)}</div>
            <div class="hint">Hồ đã đạt độ mặn mục tiêu. Không cần lập kế hoạch mới.</div>
          </div>
        `
      };
    }
    
    // REDUCE scenario (water change)
    if (current > target) {
      try {
        const stepsReduce = calculateWaterChangeSteps(current, target, volume, sourceSalinity, isFragile);
        
        if (stepsReduce.length === 0) {
          return {
            ok: false,
            html: `
              <div class="result-box">
                <div class="result-head">⚠️ Không thể giảm độ mặn</div>
                <div class="hint">Nước nguồn không phù hợp để giảm độ mặn.</div>
              </div>
            `
          };
        }
        
        const totalLiters = stepsReduce.reduce((s, x) => s + (x.WaterChangeLiters || 0), 0);
        const totalPercent = ((current - target) / current * 100).toFixed(1);
        
        const table = stepsReduce.map(s => `
          <tr>
            <td>Bước ${s.StepIndex}</td>
            <td>${s.ViewAt}</td>
            <td>~${(s.Fraction * 100).toFixed(0)}%</td>
            <td class="num">${utils.fmtInt(s.WaterChangeLiters)} L</td>
            <td>${utils.fmtPct(s.ExpectedPercentAfter)}</td>
          </tr>
        `).join('');
        
        const html = `
          <div class="result-box">
            <div class="result-head">🎯 Mục tiêu: giảm từ ${utils.fmtPct(current)} xuống ${utils.fmtPct(target)}</div>
            
            <div class="grid-2">
              <div>Thể tích hồ:</div><div>${volume.toLocaleString('vi-VN')} L</div>
              <div>Nước nguồn:</div><div>${utils.fmtPct(sourceSalinity)}</div>
              <div>Khoảng cách giữa các bước:</div><div>24 giờ</div>
              <div>Tổng nước cần thay:</div><div class="num">${utils.fmtInt(totalLiters)} L</div>
              <div>Tổng giảm:</div><div>${totalPercent}% độ mặn</div>
              <div>Số bước:</div><div>${stepsReduce.length} bước</div>
            </div>
            
            <div style="overflow:auto; margin-top:12px">
              <table class="table">
                <thead>
                  <tr>
                    <th>Bước</th><th>Lịch</th><th>Mức thay</th><th>Lượng nước</th><th>Ước tính sau</th>
                  </tr>
                </thead>
                <tbody>${table}</tbody>
              </table>
            </div>
          </div>
        `;
        
        return {
          ok: true,
          reduce: true,
          stepsReduce: stepsReduce,
          html: html,
          summary: {
            mode: mode,
            target: +target.toFixed(3),
            current: +current.toFixed(3),
            volume: volume,
            sourceSalinity: sourceSalinity,
            fragile: fragile,
            note: note,
            riskLevel: validation.riskLevel
          }
        };
        
      } catch (error) {
        return {
          ok: false,
          html: `
            <div class="result-box">
              <div class="result-head">❌ Lỗi tính toán</div>
              <div class="hint">${error.message}</div>
            </div>
          `
        };
      }
    }
    
    // INCREASE scenario (adding salt)
    else {
      // Calculate ramp rate
      let rampPermil = isFragile ? 0.4 : 0.8;
      let intervalHours = isFragile ? 24 : 12;
      
      if (mode === 'intensive' && !isFragile) {
        rampPermil = 1.5;
        intervalHours = 8;
      }
      
      const rampCap = (mode === 'intensive' && !isFragile) 
        ? SAFETY_LIMITS.MAX_RAMP_INTENSIVE 
        : (isFragile ? SAFETY_LIMITS.MAX_RAMP_FRAGILE : SAFETY_LIMITS.MAX_RAMP_NORMAL);
      
      rampPermil = Math.min(rampPermil, rampCap);
      
      // Calculate step size
      const stepPercent = rampPermil * 0.1 * (intervalHours / 24);
      const safeStepPercent = Math.min(stepPercent, SAFETY_LIMITS.MAX_DELTA_PER_STEP);
      
      const steps = [];
      let sal = current;
      let remain = Math.max(0, target - current);
      const totalGrams = utils.gramsForDeltaPercent(remain, volume);
      const startTime = Date.now();
      let i = 1;
      
      while (remain > 0.001 && i <= 365) {
        const d = Math.min(safeStepPercent, remain);
        sal = +(sal + d);
        const grams = utils.gramsForDeltaPercent(d, volume);
        
        const dt = new Date(startTime + (i - 1) * intervalHours * 3600 * 1000);
        steps.push({
          StepIndex: i,
          ScheduledAt: utils.fmtSql(dt),
          ViewAt: utils.fmtView(dt),
          DeltaPercent: +(d.toFixed(4)),
          ExpectedSaltGrams: Math.round(grams),
          ExpectedPercentAfter: +(sal.toFixed(3))
        });
        
        remain -= d;
        i++;
      }
      
      const table = steps.map(s => `
        <tr>
          <td>Bước ${s.StepIndex}</td>
          <td>${s.ViewAt}</td>
          <td>+${(s.DeltaPercent * 10).toFixed(1)}‰ (${utils.fmtPct(s.DeltaPercent)})</td>
          <td class="num">${utils.fmtGram(s.ExpectedSaltGrams)}</td>
          <td>${utils.fmtPct(s.ExpectedPercentAfter)}</td>
        </tr>
      `).join('');
      
      // [NEW V10] HIGH SALINITY WARNING (0.6 - 0.9)
      let warningBlock = "";
      if (target >= SAFETY_LIMITS.HIGH_SALINITY_WARN) {
           warningBlock = `
             <div style="margin-top:10px; padding:10px; background:#fff3e0; border:1px solid #ffe0b2; color:#e65100; border-radius:6px; font-size:13px;">
               <strong>⚠️ CẢNH BÁO MỨC CAO:</strong> Mục tiêu <strong>${target}%</strong> là mức điều trị bệnh. 
               Chỉ áp dụng khi có chỉ định. Đảm bảo sục khí mạnh liên tục.
             </div>
           `;
      }

      const html = `
        <div class="result-box">
          <div class="result-head">🎯 Mục tiêu: tăng từ ${utils.fmtPct(current)} lên ${utils.fmtPct(target)}</div>
          
          <div class="grid-2">
            <div>Thể tích hồ:</div><div>${volume.toLocaleString('vi-VN')} L</div>
            <div>Tăng mỗi ngày:</div><div>${rampPermil.toFixed(2)}‰/ngày (${utils.fmtPct(rampPermil * 0.1)}/ngày)</div>
            <div>Khoảng cách bước:</div><div>${intervalHours} giờ</div>
            <div>Tăng mỗi bước:</div><div>${utils.fmtPct(safeStepPercent)} (giới hạn: ${utils.fmtPct(SAFETY_LIMITS.MAX_DELTA_PER_STEP)})</div>
            <div>Tổng muối cần:</div><div class="num">${utils.fmtGram(totalGrams)} (~${(totalGrams/1000).toFixed(2)} kg)</div>
            <div>Số bước:</div><div>${steps.length} bước (khoảng ${(steps.length * intervalHours / 24).toFixed(1)} ngày)</div>
          </div>
          ${warningBlock}
          <div style="overflow:auto; margin-top:12px">
            <table class="table">
              <thead>
                <tr>
                  <th>Bước</th><th>Lịch</th><th>Mức tăng</th><th>Muối cần</th><th>Ước tính sau</th>
                </tr>
              </thead>
              <tbody>${table}</tbody>
            </table>
          </div>
        </div>
      `;
      
      return {
        ok: true,
        reduce: false,
        html: html,
        steps: steps,
        summary: {
          mode: mode,
          target: +target.toFixed(3),
          current: +current.toFixed(3),
          volume: volume,
          sourceSalinity: sourceSalinity,
          fragile: fragile,
          note: note,
          rampPermil: +rampPermil.toFixed(2),
          intervalHours: intervalHours,
          riskLevel: validation.riskLevel
        },
        totals: {
          totalGrams: Math.round(totalGrams),
          days: Math.ceil(steps.length * intervalHours / 24),
          stepPercent: safeStepPercent
        }
      };
    }
  }

  // ===================== RESULT MODAL HANDLING =====================
  btnCalc?.addEventListener('click', async () => {
    if (!resultModal) return;
    
    resultModal.classList.add('show');
    btnSavePlan2?.classList.add('hidden');
    btnSavePlan2?.setAttribute('disabled', 'disabled');
    
    resultBody.innerHTML = `
      <div style="text-align:center; padding:30px;">
        <div class="spinner" style="width:40px;height:40px;border:4px solid #f3f3f3;border-top:4px solid #3498db;border-radius:50%;animation:spin 1s linear infinite;margin:0 auto 20px;"></div>
        <div class="hint">Đang phân tích an toàn sinh học & tính toán...</div>
      </div>
    `;
    
    setTimeout(() => {
      const plan = buildPlan();
      resultBody.innerHTML = plan.html;
      
      if (plan.ok) {
        btnSavePlan2?.classList.remove('hidden');
        btnSavePlan2?.removeAttribute('disabled');
        
        // Store plan data for saving
        resultBody.dataset.planData = JSON.stringify({
          summary: plan.summary,
          steps: plan.reduce ? plan.stepsReduce : plan.steps,
          reduce: plan.reduce,
          totals: plan.totals,
          riskLevel: plan.summary?.riskLevel || 'safe'
        });
      } else {
        btnSavePlan2?.classList.add('hidden');
        btnSavePlan2?.setAttribute('disabled', 'disabled');
      }
    }, 1500);
  });

  btnSavePlan2?.addEventListener('click', async () => {
    try {
        const planData = JSON.parse(resultBody.dataset.planData || '{}');
        if (!planData.summary) {
            notify.showError('Không có dữ liệu kế hoạch');
            return;
        }
        
        const pondId = (selectedPond || null);
        if (!pondId) {
            notify.showError('Vui lòng chọn hồ trước khi lưu kế hoạch');
            return;
        }
        
        // Show loading
        const originalText = btnSavePlan2.innerHTML;
        btnSavePlan2.disabled = true;
        btnSavePlan2.innerHTML = '<span class="spinner-sm"></span> Đang kiểm tra an toàn...';
        
        // Final safety check
        const finalValidation = ValidationSystem.validateInputs({
            mode: planData.summary.mode,
            target: planData.summary.target,
            current: planData.summary.current,
            volume: planData.summary.volume,
            fragile: planData.summary.fragile,
            sourceSalinity: planData.summary.sourceSalinity
        });
        
        if (!finalValidation.valid) {
            notify.showError('Kế hoạch không đạt yêu cầu an toàn: ' + finalValidation.errors.join(', '));
            btnSavePlan2.disabled = false;
            btnSavePlan2.innerHTML = originalText;
            return;
        }
        
        // Check for active plans
        try {
            const activeCheck = await SecureAPI.listPlans('active');
            const activeData = Array.isArray(activeCheck) ? activeCheck : [];
            
            if (activeData.length > 0 && activeData[0].PondID == pondId) {
                const confirmMsg = `Hồ này đang có kế hoạch #${activeData[0].PlanID} chưa hoàn thành.\n\nBạn có muốn hủy kế hoạch cũ và tạo mới không?`;
                
                showCustomConfirm(confirmMsg, 'Trùng kế hoạch', async () => {
                    await SecureAPI.cancelPlan(activeData[0].PlanID);
                    await savePlanToServer(planData, pondId, originalText);
                });
                return;
            }
        } catch (error) {
            console.warn('Error checking active plans:', error);
            // Continue anyway
        }
        
        await savePlanToServer(planData, pondId, originalText);
        
    } catch (error) {
        console.error('Error in save plan button:', error);
        btnSavePlan2.disabled = false;
        btnSavePlan2.innerHTML = 'Kích hoạt quy trình Expert';
        notify.showError('Không thể lưu kế hoạch: ' + (error.message || 'Unknown error'));
    }
  });

  // ===================== SAVE PLAN FUNCTION =====================
  async function savePlanToServer(planData, pondId, originalText) {
    try {
        console.log("Plan data received:", planData);
        
        const stepsForPayload = planData.reduce
            ? (planData.steps || []).map(s => ({
                StepIndex: s.StepIndex || s.Index || 1,
                ScheduledAt: s.ScheduledAt || null,
                DeltaPercent: s.DeltaPercent || 0,
                ExpectedSaltGrams: s.ExpectedSaltGrams || 0,
                ExpectedPercentAfter: s.ExpectedPercentAfter || null,
                WaterChangeLiters: s.WaterChangeLiters || 0,
                SourceSalinity: s.SourceSalinity || planData.summary.sourceSalinity || 0
            }))
            : (planData.steps || []).map(s => ({
                StepIndex: s.StepIndex,
                ScheduledAt: s.ScheduledAt,
                DeltaPercent: s.DeltaPercent,
                ExpectedSaltGrams: s.ExpectedSaltGrams,
                ExpectedPercentAfter: s.ExpectedPercentAfter,
                WaterChangeLiters: 0,
                SourceSalinity: 0
            }));
        
        console.log("Steps for payload:", stepsForPayload);
        
        // Đảm bảo ReduceByWaterChange được gửi đúng
        const payload = {
            PondID: pondId,
            Mode: (planData.summary.mode === 'maintenance' ? 'main'
                : (planData.summary.mode === 'treatment' || planData.summary.mode === 'intensive' ? 'hospital' : 'main')),
            Purpose: (planData.summary.mode === 'maintenance' ? 'stabilize'
                    : planData.summary.mode === 'anti_nitrite' ? 'nitrite' : 'treat'),
            HasFry: (planData.summary.fragile === 'fry' || planData.summary.fragile === 'fry_plants') ? 1 : 0,
            HasPlants: (planData.summary.fragile === 'plants' || planData.summary.fragile === 'fry_plants') ? 1 : 0,
            VolumeLiters: planData.summary.volume,
            StartPercent: planData.summary.current,
            TargetPercent: planData.summary.target,
            SourceWaterSalinity: planData.summary.sourceSalinity || 0,
            StepPercent: planData.totals?.stepPercent || 0.1,
            IntervalHours: planData.summary.intervalHours || 12,
            Note: planData.summary.note || '',
            ReduceByWaterChange: planData.reduce ? 1 : 0,
            Steps: stepsForPayload
        };
        
        console.log("Final payload to send:", JSON.stringify(payload, null, 2));
        
        btnSavePlan2.innerHTML = '<span class="spinner-sm"></span> Đang lưu kế hoạch...';
        
        const result = await SecureAPI.createPlan(payload);
        
        // Success
        notify.showSuccess('Đã lưu kế hoạch điều trị muối');
        
        resultModal.classList.remove('show');
        plannerModal.classList.remove('show');
        
        // Refresh plans list
        setTimeout(() => {
            refreshAllActivePlans();
        }, 500);
        
    } catch (error) {
        console.error('Error saving plan:', error);
        notify.showError('Không thể lưu kế hoạch: ' + (error.message || 'Unknown error'));
        throw error;
    } finally {
        btnSavePlan2.disabled = false;
        btnSavePlan2.innerHTML = originalText;
    }
  }

  // ===================== ACTIONS (CUSTOM CONFIRM) =====================
  async function handleMarkPlanDone(id) {
    showCustomConfirm('Bạn có chắc chắn muốn đánh dấu kế hoạch này là đã hoàn thành?', 'Xác nhận', async () => {
        try {
          await SecureAPI.markPlanDone(id);
          notify.showSuccess('Đã hoàn thành');
          refreshAllActivePlans();
        } catch (e) { notify.showError(e.message); }
    });
  }

  async function handleCancelPlan(id) {
    showCustomConfirm('Bạn có chắc chắn muốn hủy kế hoạch này?', 'Hủy kế hoạch', async () => {
        try {
          await SecureAPI.cancelPlan(id);
          notify.showSuccess('Đã hủy');
          refreshAllActivePlans();
        } catch (e) { notify.showError(e.message); }
    });
  }

  // ===================== INITIALIZATION =====================
  document.addEventListener('DOMContentLoaded', () => {
    initPage();
  });

  // ===================== GLOBAL EXPORTS =====================
  window.openSaltPlanner = openSaltPlanner;
  window.refreshAllActivePlans = refreshAllActivePlans;
  window.openPlanDetail = openPlanDetail;

})();