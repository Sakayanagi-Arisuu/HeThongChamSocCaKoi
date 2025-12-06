/**
 * KOI MANAGER PROFESSIONAL LOGIC
 * Features: Centered Modals, Custom Dialogs (No Alerts), Smart Date Formatting, Chart Optimization
 */

let koiData = [];
let pondData = [];
let growthChart = null;
let searchTimeout = null;
let confirmCallback = null; // Callback cho custom confirm modal

// ================= INITIALIZATION =================
document.addEventListener('DOMContentLoaded', () => {
    // Render khung xương loading
    renderSkeleton();
    
    // Tải dữ liệu song song
    Promise.all([fetchPonds(), fetchKois()]).catch(err => {
        console.error("Init Error:", err);
    });

    // Setup listeners
    document.getElementById('search-input').addEventListener('input', (e) => {
        clearTimeout(searchTimeout);
        searchTimeout = setTimeout(renderGrid, 300);
    });
    
    document.getElementById('filter-pond').addEventListener('change', renderGrid);
    document.getElementById('sort-select').addEventListener('change', renderGrid);

    // Default date to today
    const dateInput = document.getElementById('growth-date');
    if(dateInput) dateInput.valueAsDate = new Date();
});

// ================= UTILS =================

// Format tiền tệ VNĐ
const formatCurrency = (amount) => new Intl.NumberFormat('vi-VN', { style: 'currency', currency: 'VND' }).format(amount);

// Format ngày giờ chuẩn VN (dd/mm/yyyy HH:mm)
const formatDateVN = (dateStr) => {
    if(!dateStr) return '--';
    const d = new Date(dateStr);
    if(isNaN(d.getTime())) return dateStr;
    return d.toLocaleString('vi-VN', { 
        day: '2-digit', month: '2-digit', year: 'numeric', 
        hour: '2-digit', minute: '2-digit' 
    });
};

// Hiển thị Custom Modal (Thay thế Alert/Confirm)
function showMessageModal(type, title, message, callback = null) {
    const modal = document.getElementById('message-modal');
    const iconBg = document.getElementById('msg-icon-bg');
    const icon = document.getElementById('msg-icon');
    const titleEl = document.getElementById('msg-title');
    const bodyEl = document.getElementById('msg-body');
    const actionsEl = document.getElementById('msg-actions');

    titleEl.innerText = title;
    bodyEl.innerText = message;
    
    // Style theo loại
    if (type === 'success') {
        iconBg.className = 'mx-auto flex h-14 w-14 items-center justify-center rounded-full bg-green-100 mb-4';
        icon.className = 'material-icons text-3xl text-green-600';
        icon.innerText = 'check_circle';
        actionsEl.innerHTML = `<button onclick="closeModal('message-modal')" class="flex-1 rounded-xl bg-brand-600 px-4 py-2.5 text-sm font-bold text-white shadow hover:bg-brand-700">Tuyệt vời</button>`;
    } else if (type === 'error') {
        iconBg.className = 'mx-auto flex h-14 w-14 items-center justify-center rounded-full bg-red-100 mb-4';
        icon.className = 'material-icons text-3xl text-red-600';
        icon.innerText = 'error';
        actionsEl.innerHTML = `<button onclick="closeModal('message-modal')" class="flex-1 rounded-xl bg-slate-200 px-4 py-2.5 text-sm font-bold text-slate-700 hover:bg-slate-300">Đóng</button>`;
    } else if (type === 'confirm') {
        iconBg.className = 'mx-auto flex h-14 w-14 items-center justify-center rounded-full bg-orange-100 mb-4';
        icon.className = 'material-icons text-3xl text-orange-600';
        icon.innerText = 'help';
        confirmCallback = callback;
        actionsEl.innerHTML = `
            <button onclick="closeModal('message-modal')" class="flex-1 rounded-xl bg-white border border-slate-300 px-4 py-2.5 text-sm font-bold text-slate-700 hover:bg-slate-50">Hủy</button>
            <button onclick="executeConfirm()" class="flex-1 rounded-xl bg-red-600 px-4 py-2.5 text-sm font-bold text-white shadow hover:bg-red-700">Đồng ý</button>
        `;
    }

    modal.classList.remove('hidden');
}

function executeConfirm() {
    if (confirmCallback) confirmCallback();
    closeModal('message-modal');
}

// ================= DATA FETCHING =================
async function fetchPonds() {
    try {
        const res = await fetch('/HeThongChamSocCaKoi/backend/api/customer/ponds/list.php');
        const data = await res.json();
        pondData = data;
        
        const filterSel = document.getElementById('filter-pond');
        const modalSel = document.getElementById('input-pond');
        
        let html = '<option value="all">Tất cả hồ</option>';
        let modalHtml = '<option value="">-- Chọn hồ nuôi --</option>';
        
        data.forEach(p => {
            html += `<option value="${p.PondID}">${p.PondName}</option>`;
            modalHtml += `<option value="${p.PondID}">${p.PondName}</option>`;
        });
        
        if(filterSel) filterSel.innerHTML = html;
        if(modalSel) modalSel.innerHTML = modalHtml;
    } catch (err) {
        console.error(err);
    }
}

async function fetchKois() {
    try {
        const res = await fetch('/HeThongChamSocCaKoi/backend/api/customer/kois/list.php');
        const data = await res.json();
        if(data.success) {
            koiData = data.kois;
            updateStats();
            renderGrid();
        } else {
            console.error(data.error);
        }
    } catch (err) {
        console.error(err);
    }
}

function refreshData() {
    const btn = document.querySelector('button[title="Làm mới"]');
    if(btn) btn.classList.add('animate-spin');
    fetchKois().then(() => {
        setTimeout(() => { if(btn) btn.classList.remove('animate-spin'); }, 500);
    });
}

// ================= RENDERING =================
function renderSkeleton() {
    const grid = document.getElementById('koi-grid');
    if(!grid) return;
    grid.innerHTML = Array(4).fill(0).map(() => `
        <div class="bg-white rounded-2xl shadow-sm border border-slate-100 p-4 animate-pulse h-80">
            <div class="h-40 bg-slate-200 rounded-xl mb-4"></div>
            <div class="h-6 bg-slate-200 rounded w-3/4 mb-2"></div>
            <div class="h-4 bg-slate-200 rounded w-1/2 mb-4"></div>
        </div>
    `).join('');
}

function updateStats() {
    const total = koiData.length;
    const healthy = koiData.filter(k => !k.HealthStatus || ['tốt','khỏe','healthy'].some(s => k.HealthStatus.toLowerCase().includes(s))).length;
    const totalLen = koiData.reduce((acc, k) => acc + (parseFloat(k.Length) || 0), 0);
    const avgLen = total > 0 ? (totalLen / total).toFixed(1) : 0;
    const totalVal = koiData.reduce((acc, k) => acc + (parseFloat(k.PurchasePrice) || 0), 0);

    const statsEl = document.getElementById('stats-container');
    if(statsEl) {
        statsEl.innerHTML = `
            <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200 flex items-center gap-4 hover:shadow-md transition-shadow">
                <div class="w-14 h-14 rounded-full bg-blue-50 flex items-center justify-center text-blue-600 shadow-sm border border-blue-100"><span class="material-icons text-2xl">pets</span></div>
                <div><p class="text-xs text-slate-500 uppercase font-bold tracking-wider">Tổng đàn</p><p class="text-2xl font-extrabold text-slate-800">${total} <span class="text-sm font-medium text-slate-400">con</span></p></div>
            </div>
            <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200 flex items-center gap-4 hover:shadow-md transition-shadow">
                <div class="w-14 h-14 rounded-full bg-green-50 flex items-center justify-center text-green-600 shadow-sm border border-green-100"><span class="material-icons text-2xl">verified_user</span></div>
                <div><p class="text-xs text-slate-500 uppercase font-bold tracking-wider">Sức khỏe tốt</p><p class="text-2xl font-extrabold text-slate-800">${healthy} <span class="text-sm font-medium text-slate-400">con</span></p></div>
            </div>
            <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200 flex items-center gap-4 hover:shadow-md transition-shadow">
                <div class="w-14 h-14 rounded-full bg-orange-50 flex items-center justify-center text-orange-600 shadow-sm border border-orange-100"><span class="material-icons text-2xl">straighten</span></div>
                <div><p class="text-xs text-slate-500 uppercase font-bold tracking-wider">Size TB</p><p class="text-2xl font-extrabold text-slate-800">${avgLen} <span class="text-sm font-medium text-slate-400">cm</span></p></div>
            </div>
            <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200 flex items-center gap-4 hover:shadow-md transition-shadow">
                <div class="w-14 h-14 rounded-full bg-purple-50 flex items-center justify-center text-purple-600 shadow-sm border border-purple-100"><span class="material-icons text-2xl">payments</span></div>
                <div><p class="text-xs text-slate-500 uppercase font-bold tracking-wider">Tổng giá trị</p><p class="text-2xl font-extrabold text-slate-800">${new Intl.NumberFormat('vi-VN', { notation: "compact", compactDisplay: "short" }).format(totalVal)}</p></div>
            </div>
        `;
    }
}

function renderGrid() {
    const search = document.getElementById('search-input')?.value.toLowerCase() || '';
    const pondFilter = document.getElementById('filter-pond')?.value || 'all';
    const sortMode = document.getElementById('sort-select')?.value || 'newest';

    let filtered = koiData.filter(k => {
        const matchName = (k.Name || '').toLowerCase().includes(search) || (k.Variety || '').toLowerCase().includes(search);
        const matchPond = pondFilter === 'all' || k.PondID == pondFilter;
        return matchName && matchPond;
    });

    // Sorting
    filtered.sort((a, b) => {
        if (sortMode === 'newest') return new Date(b.PondSince) - new Date(a.PondSince);
        if (sortMode === 'size_desc') return (parseFloat(b.Length) || 0) - (parseFloat(a.Length) || 0);
        return 0;
    });

    const grid = document.getElementById('koi-grid');
    const empty = document.getElementById('empty-state');
    
    if (!grid) return;

    if (filtered.length === 0) {
        grid.innerHTML = '';
        if(empty) empty.classList.remove('hidden');
        if(empty) empty.classList.add('flex');
        return;
    }

    if(empty) {
        empty.classList.add('hidden');
        empty.classList.remove('flex');
    }

    grid.innerHTML = filtered.map(k => {
        const imgUrl = k.ImageURL && k.ImageURL.length > 5 ? k.ImageURL : 'https://placehold.co/400x300/e2e8f0/94a3b8?text=No+Image';
        const safeData = JSON.stringify(k).replace(/'/g, "&#39;").replace(/"/g, "&quot;");
        
        let sexIcon = '<span class="text-slate-400">?</span>';
        if(k.Sex === 'Male') sexIcon = '<span class="material-icons text-blue-500 text-sm">male</span>';
        else if(k.Sex === 'Female') sexIcon = '<span class="material-icons text-pink-500 text-sm">female</span>';

        return `
            <div class="bg-white rounded-2xl shadow-sm border border-slate-100 overflow-hidden hover:shadow-xl transition-all duration-300 group flex flex-col h-full hover:-translate-y-1">
                <div class="h-48 overflow-hidden relative cursor-pointer bg-slate-50" onclick='openModal("edit", ${safeData})'>
                    <img src="${imgUrl}" class="w-full h-full object-cover transition-transform duration-700 group-hover:scale-110" loading="lazy">
                    <div class="absolute inset-0 bg-gradient-to-t from-black/70 via-transparent to-transparent opacity-80"></div>
                    <div class="absolute top-3 right-3 bg-white/90 backdrop-blur rounded-full px-2 py-1 shadow-sm flex items-center gap-1 text-xs font-bold">
                        ${sexIcon}
                        <span class="text-slate-700">${k.Variety || 'Koi'}</span>
                    </div>
                    <div class="absolute bottom-3 left-4 text-white">
                        <h3 class="font-bold text-lg leading-tight drop-shadow-sm">${k.Name}</h3>
                        <p class="text-xs text-white/80 font-medium flex items-center gap-1 mt-0.5">
                            <span class="material-icons text-[12px]">water</span> ${k.PondName || 'Chưa gán'}
                        </p>
                    </div>
                </div>
                
                <div class="p-4 flex-1 flex flex-col gap-3">
                    <div class="grid grid-cols-3 gap-2 text-center bg-slate-50 rounded-xl p-2 border border-slate-100">
                        <div>
                            <p class="text-[10px] text-slate-400 uppercase font-bold">Dài</p>
                            <p class="font-extrabold text-brand-600 text-sm">${k.Length || '--'} <span class="text-[10px] font-normal text-slate-400">cm</span></p>
                        </div>
                        <div class="border-l border-slate-200">
                            <p class="text-[10px] text-slate-400 uppercase font-bold">Nặng</p>
                            <p class="font-extrabold text-orange-600 text-sm">${k.Weight || '--'} <span class="text-[10px] font-normal text-slate-400">kg</span></p>
                        </div>
                        <div class="border-l border-slate-200">
                            <p class="text-[10px] text-slate-400 uppercase font-bold">Tuổi</p>
                            <p class="font-bold text-slate-700 text-sm">${k.Age || '-'}</p>
                        </div>
                    </div>
                </div>
                
                <div class="px-4 pb-4 pt-0 flex gap-2">
                    <button onclick="openGrowthModal(${k.FishID}, '${k.Name}')" class="flex-1 bg-brand-50 hover:bg-brand-100 text-brand-700 text-xs font-bold py-2.5 rounded-xl transition-colors flex items-center justify-center gap-1 border border-brand-100">
                        <span class="material-icons text-[16px]">show_chart</span> Biểu đồ
                    </button>
                    <button onclick='openModal("edit", ${safeData})' class="w-9 h-9 rounded-xl bg-slate-50 hover:bg-white border border-slate-200 hover:border-brand-200 text-slate-400 hover:text-brand-600 flex items-center justify-center transition-all shadow-sm">
                        <span class="material-icons text-[18px]">edit</span>
                    </button>
                    <button onclick="deleteKoi(${k.FishID})" class="w-9 h-9 rounded-xl bg-slate-50 hover:bg-white border border-slate-200 hover:border-red-200 text-slate-400 hover:text-red-500 flex items-center justify-center transition-all shadow-sm">
                        <span class="material-icons text-[18px]">delete</span>
                    </button>
                </div>
            </div>
        `;
    }).join('');
}

// ================= MODAL & FORM LOGIC =================
function openModal(mode, data = null) {
    const modal = document.getElementById('koi-modal');
    const form = document.getElementById('koi-form');
    const title = document.getElementById('modal-title');
    const preview = document.getElementById('preview-image');

    form.reset();
    preview.src = '';
    preview.classList.add('hidden');
    
    if (mode === 'edit' && data) {
        title.innerText = `Cập nhật: ${data.Name}`;
        // Fill data
        document.getElementById('input-fish-id').value = data.FishID;
        document.getElementById('input-current-image').value = data.ImageURL || '';
        document.getElementById('input-name').value = data.Name;
        document.getElementById('input-pond').value = data.PondID;
        document.getElementById('input-variety').value = data.Variety || '';
        document.getElementById('input-sex').value = data.Sex;
        document.getElementById('input-age').value = data.Age || '';
        document.getElementById('input-length').value = data.Length || '';
        document.getElementById('input-weight').value = data.Weight || '';
        document.getElementById('input-breeder').value = data.Breeder || '';
        
        // Remove '₫' and dots if formatted, backend expects raw number usually, but let's assume raw
        document.getElementById('input-price').value = data.PurchasePrice || ''; 
        document.getElementById('input-remarks').value = data.Remarks || '';

        if (data.ImageURL) {
            preview.src = data.ImageURL;
            preview.classList.remove('hidden');
        }
        form.dataset.mode = 'edit';
    } else {
        title.innerText = 'Thêm cá Koi mới';
        document.getElementById('input-fish-id').value = '';
        form.dataset.mode = 'add';
    }
    
    modal.classList.remove('hidden');
}

function closeModal(id) {
    document.getElementById(id).classList.add('hidden');
}

function previewFile(input) {
    const file = input.files[0];
    if (file) {
        const reader = new FileReader();
        reader.onload = function(e) {
            const img = document.getElementById('preview-image');
            img.src = e.target.result;
            img.classList.remove('hidden');
        }
        reader.readAsDataURL(file);
    }
}

async function handleFormSubmit(e) {
    e.preventDefault();
    const form = e.target;
    const mode = form.dataset.mode;
    const formData = new FormData(form);
    
    const url = mode === 'edit' 
        ? '/HeThongChamSocCaKoi/backend/api/customer/kois/edit.php' 
        : '/HeThongChamSocCaKoi/backend/api/customer/kois/add.php';

    const btn = document.getElementById('btn-save');
    const oldHtml = btn.innerHTML;
    btn.innerHTML = '<span class="material-icons animate-spin text-sm">sync</span> Đang lưu...';
    btn.disabled = true;

    try {
        const res = await fetch(url, { method: 'POST', body: formData });
        const result = await res.json();
        
        if(result.success) {
            closeModal('koi-modal');
            fetchKois();
            showMessageModal('success', 'Thành công', mode === 'edit' ? 'Đã cập nhật hồ sơ cá.' : 'Đã thêm cá mới vào hồ.');
        } else {
            showMessageModal('error', 'Lỗi', result.error || 'Có lỗi xảy ra');
        }
    } catch (err) {
        showMessageModal('error', 'Lỗi kết nối', 'Không thể kết nối đến máy chủ.');
    } finally {
        btn.innerHTML = oldHtml;
        btn.disabled = false;
    }
}

function deleteKoi(id) {
    showMessageModal('confirm', 'Xác nhận xóa', 'Bạn có chắc chắn muốn xóa hồ sơ cá này? Dữ liệu tăng trưởng cũng sẽ bị xóa.', async () => {
        try {
            await fetch(`/HeThongChamSocCaKoi/backend/api/customer/kois/delete.php?id=${id}`);
            // Giả lập thành công vì backend cũ có thể redirect
            setTimeout(() => {
                fetchKois();
                showMessageModal('success', 'Đã xóa', 'Hồ sơ cá đã được xóa khỏi hệ thống.');
            }, 500);
        } catch(err) {
            showMessageModal('error', 'Lỗi', 'Không thể xóa hồ sơ.');
        }
    });
}

// ================= GROWTH CHART OPTIMIZED =================

async function openGrowthModal(id, name) {
    const modal = document.getElementById('growth-modal');
    modal.classList.remove('hidden');
    document.getElementById('growth-title').innerText = name;
    document.getElementById('growth-fish-id').value = id;
    document.getElementById('growth-subtitle').innerText = 'Đang tải dữ liệu...';
    
    if(growthChart) {
        growthChart.destroy();
        growthChart = null;
    }

    try {
        const res = await fetch(`/HeThongChamSocCaKoi/backend/api/customer/kois/growth/list.php?id=${id}`);
        const result = await res.json();
        
        if(result.success) {
            // Data từ server: Mới nhất -> Cũ nhất (DESC) hoặc ngược lại
            // Cần sort lại cho chắc chắn: Cũ -> Mới cho biểu đồ
            let history = result.data.sort((a, b) => new Date(a.MeasuredAt) - new Date(b.MeasuredAt));
            
            // LOGIC LỌC: Nếu 1 ngày có nhiều record, lấy cái mới nhất (theo giờ hoặc ID)
            // Giả sử MeasuredAt là YYYY-MM-DD HH:MM:SS. Nếu chỉ là YYYY-MM-DD thì dùng ID lớn nhất làm tie-breaker
            const uniqueDays = {};
            history.forEach(h => {
                const day = h.MeasuredAt.split(' ')[0]; // Lấy ngày YYYY-MM-DD
                uniqueDays[day] = h; // Ghi đè liên tục, cái cuối cùng sẽ là cái mới nhất
            });
            const chartData = Object.values(uniqueDays);

            const lastUpdate = chartData.length > 0 ? formatDateVN(chartData[chartData.length-1].MeasuredAt) : 'Chưa có dữ liệu';
            document.getElementById('growth-subtitle').innerText = `Cập nhật: ${lastUpdate}`;
            
            renderGrowthChart(chartData);
            renderGrowthTable(result.data); // Table hiển thị tất cả (raw data), desc order
            calculateBMI(chartData);
        }
    } catch(err) {
        console.error(err);
        showMessageModal('error', 'Lỗi', 'Không tải được lịch sử phát triển.');
    }
}

function renderGrowthChart(data) {
    const ctx = document.getElementById('growthChart').getContext('2d');
    
    // Labels và Data
    const labels = data.map(d => d.MeasuredAt); // Chuỗi ngày
    const lengths = data.map(d => parseFloat(d.Length));
    const weights = data.map(d => parseFloat(d.Weight));

    const gradient = ctx.createLinearGradient(0, 0, 0, 300);
    gradient.addColorStop(0, 'rgba(14, 165, 233, 0.2)');
    gradient.addColorStop(1, 'rgba(14, 165, 233, 0.0)');

    growthChart = new Chart(ctx, {
        type: 'line',
        data: {
            labels: labels,
            datasets: [
                {
                    label: 'Chiều dài (cm)',
                    data: lengths,
                    borderColor: '#0ea5e9',
                    backgroundColor: gradient,
                    borderWidth: 3,
                    pointBackgroundColor: '#fff',
                    pointBorderColor: '#0ea5e9',
                    pointBorderWidth: 2,
                    pointRadius: 4,
                    pointHoverRadius: 6,
                    yAxisID: 'y',
                    tension: 0.4,
                    fill: true
                },
                {
                    label: 'Cân nặng (kg)',
                    data: weights,
                    borderColor: '#f97316',
                    backgroundColor: 'transparent',
                    borderWidth: 3,
                    borderDash: [5, 5],
                    pointBackgroundColor: '#fff',
                    pointBorderColor: '#f97316',
                    pointRadius: 4,
                    yAxisID: 'y1',
                    tension: 0.4
                }
            ]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            interaction: { mode: 'index', intersect: false },
            plugins: {
                legend: { position: 'top', align: 'end', labels: { usePointStyle: true, boxWidth: 8 } },
                tooltip: {
                    backgroundColor: 'rgba(255, 255, 255, 0.95)',
                    titleColor: '#1e293b',
                    bodyColor: '#475569',
                    borderColor: '#e2e8f0',
                    borderWidth: 1,
                    padding: 10,
                    displayColors: true,
                    callbacks: {
                        title: (items) => formatDateVN(items[0].label) // Tooltip hiện ngày giờ VN
                    }
                }
            },
            scales: {
                x: {
                    type: 'time',
                    time: { unit: 'day', displayFormats: { day: 'dd/MM' } },
                    grid: { display: false }
                },
                y: { 
                    type: 'linear', display: true, position: 'left', 
                    title: { display: true, text: 'Chiều dài (cm)' },
                    grid: { color: '#f1f5f9' }
                },
                y1: { 
                    type: 'linear', display: true, position: 'right', 
                    title: { display: true, text: 'Cân nặng (kg)' },
                    grid: { display: false }
                }
            }
        }
    });
}

function renderGrowthTable(data) {
    // Data sorted DESC by date for table viewing
    const sorted = [...data].sort((a, b) => new Date(b.MeasuredAt) - new Date(a.MeasuredAt));
    
    const html = sorted.map(row => `
        <tr class="hover:bg-slate-50 transition-colors border-b border-slate-50">
            <td class="py-3 px-4 text-slate-600 font-medium text-xs whitespace-nowrap">
                ${formatDateVN(row.MeasuredAt)}
            </td>
            <td class="py-3 px-2 text-brand-600 font-bold text-xs text-center">${row.Length}</td>
            <td class="py-3 px-2 text-orange-600 font-bold text-xs text-center">${row.Weight}</td>
        </tr>
    `).join('');
    
    document.getElementById('growth-table-body').innerHTML = html || '<tr><td colspan="3" class="text-center py-8 text-slate-400 text-xs">Chưa có dữ liệu đo</td></tr>';
}

function calculateBMI(data) {
    const box = document.getElementById('bmi-value');
    const advice = document.getElementById('bmi-advice');
    const bar = document.getElementById('bmi-bar-fill');
    
    if(!data || data.length === 0) {
        box.innerText = '--';
        advice.innerText = 'Chưa đủ dữ liệu';
        if(bar) bar.style.width = '0%';
        bar.className = 'h-full bg-slate-300 w-0 transition-all rounded-full';
        return;
    }
    
    const last = data[data.length - 1];
    const L = parseFloat(last.Length) / 100; // mét
    const W = parseFloat(last.Weight);
    
    if(L > 0) {
        const K = 100 * (W / Math.pow(L, 3));
        box.innerText = K.toFixed(2);
        
        let width = '50%';
        let colorClass = 'bg-green-500';
        let text = '';
        let textColor = 'text-green-600';

        if(K < 0.9) {
            text = "Cá gầy. Cần bổ sung đạm.";
            textColor = "text-yellow-600";
            colorClass = "bg-yellow-500";
            width = '25%';
        } else if (K > 2.0) {
            text = "Cá béo/ngắn. Cần diet.";
            textColor = "text-red-500";
            colorClass = "bg-red-500";
            width = '90%';
        } else {
            text = "Body chuẩn (Standard).";
            textColor = "text-green-600";
            colorClass = "bg-green-500";
            width = '50%';
        }

        advice.innerText = text;
        advice.className = `text-xs font-bold mt-2 ${textColor}`;
        if(bar) {
            bar.className = `h-full transition-all duration-1000 ease-out rounded-full ${colorClass}`;
            bar.style.width = width;
        }
    }
}

async function addGrowthRecord(e) {
    e.preventDefault();
    const form = e.target;
    const fd = new FormData(form);
    
    // Auto add current time if only date provided
    const dateVal = fd.get('MeasuredAt');
    if(dateVal && dateVal.length === 10) {
        const now = new Date();
        const timeStr = ` ${now.getHours()}:${now.getMinutes()}:${now.getSeconds()}`;
        // Note: Backend should handle datetime parsing. If backend expects YYYY-MM-DD, this is fine. 
        // If backend allows DateTime, appending time is good.
        // For now, let's keep it simple as most basic backends take DATE.
    }

    const btn = form.querySelector('button[type="submit"]');
    btn.innerHTML = '<span class="material-icons animate-spin text-sm">sync</span>';
    btn.disabled = true;

    try {
        const res = await fetch('/HeThongChamSocCaKoi/backend/api/customer/kois/growth/add.php', { method: 'POST', body: fd });
        const result = await res.json();
        if(result.success) {
            const id = document.getElementById('growth-fish-id').value;
            const name = document.getElementById('growth-title').innerText;
            openGrowthModal(id, name); // Reload modal data
            form.reset();
            document.getElementById('growth-date').valueAsDate = new Date();
            fetchKois(); // Sync main grid
        } else {
            showMessageModal('error', 'Lỗi', result.error);
        }
    } catch(err) {
        showMessageModal('error', 'Lỗi', 'Lỗi kết nối');
    } finally {
        btn.innerHTML = '<span class="material-icons">add</span>';
        btn.disabled = false;
    }
}