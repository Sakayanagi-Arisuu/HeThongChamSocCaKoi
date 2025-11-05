let koiData = [];
let sortMode = 'created';
let sortMenuOpen = false;

// =============================
// SORT MENU
// =============================
function toggleSortMenu() {
  const menu = document.getElementById('sort-menu');
  sortMenuOpen = !sortMenuOpen;
  menu.style.display = sortMenuOpen ? 'block' : 'none';
}

function setSortMode(mode) {
  sortMode = mode;
  toggleSortMenu();
  renderKoiCards();
}

// =============================
// FORM OPEN/CLOSE
// =============================
function openKoiForm(mode, koi = {}) {
  const modal = document.getElementById('koi-form-modal');
  modal.style.display = 'flex';
  const form = document.getElementById('koi-form');
  form.reset();
  form.mode = mode;

  document.getElementById('koi-form-title').innerText =
    mode === 'add' ? 'Thêm cá Koi' : 'Cập nhật cá Koi';
  document.getElementById('koi-form-submit').innerText =
    mode === 'add' ? 'Thêm' : 'Cập nhật';

  const f = [
    'FishID', 'PondID', 'Name', 'Age', 'Length', 'Weight',
    'Color', 'HealthStatus', 'Sex', 'Variety', 'PondSince',
    'Breeder', 'PurchasePrice', 'Remarks', 'CurrentImageURL'
  ];
  f.forEach(x => {
    if (form.elements[x]) form.elements[x].value = koi[x] || '';
  });

  // Giới tính hiển thị đúng
  if (form.elements['Sex'] && koi.Sex)
    form.elements['Sex'].value = koi.Sex === 'Male' ? 'Đực' : koi.Sex === 'Female' ? 'Cái' : '';

  // Ngày vào hồ format chuẩn yyyy-MM-dd
  if (form.elements['PondSince'] && koi.PondSince) {
    const iso = koi.PondSince.includes('/')
      ? koi.PondSince.split('/').reverse().join('-')
      : koi.PondSince;
    form.elements['PondSince'].value = iso;
  }

  populatePondSelect(koi.PondID || '');
}

function closeKoiForm() {
  document.getElementById('koi-form-modal').style.display = 'none';
}

// =============================
// LOAD KOI LIST
// =============================
document.addEventListener('DOMContentLoaded', () => {
  loadKoiCards();

  const sortBtn = document.getElementById('sort-btn');
  if (sortBtn) sortBtn.addEventListener('click', toggleSortMenu);

  const imgInput = document.querySelector('input[name="ImageFile"]');
  if (imgInput) {
    imgInput.addEventListener('change', e => {
      const file = e.target.files[0];
      const preview = document.getElementById('koi-preview');
      if (file) {
        const reader = new FileReader();
        reader.onload = ev => {
          preview.src = ev.target.result;
          preview.style.display = 'block';
        };
        reader.readAsDataURL(file);
      } else preview.style.display = 'none';
    });
  }

  document.getElementById('koi-form').onsubmit = e => {
    e.preventDefault();
    const form = e.target;
    const formData = new FormData(form);
    const sex = form.elements['Sex'].value;
    if (sex === 'Đực') formData.set('Sex', 'Male');
    else if (sex === 'Cái') formData.set('Sex', 'Female');
    else formData.set('Sex', 'Unknown');

    let url = '/HeThongChamSocCaKoi/backend/api/customer/kois/add.php';
    if (form.mode === 'edit')
      url = '/HeThongChamSocCaKoi/backend/api/customer/kois/edit.php';

    fetch(url, { method: 'POST', body: formData })
      .then(r => r.json())
      .then(d => {
        if (d.success) {
          closeKoiForm();
          loadKoiCards();
        } else alert(d.error || 'Có lỗi xảy ra!');
      });
  };
});

function loadKoiCards() {
  fetch('/HeThongChamSocCaKoi/backend/api/customer/kois/list.php')
    .then(res => res.json())
    .then(data => {
      koiData = data.kois || data;
      renderKoiCards();
    });
}

// =============================
// RENDER KOI CARDS
// =============================
function renderKoiCards() {
  const sorted = [...(koiData || [])].sort((a, b) => {
    switch (sortMode) {
      case 'age': return (b.Age || 0) - (a.Age || 0);
      case 'length': return (b.Length || 0) - (a.Length || 0);
      case 'weight': return (b.Weight || 0) - (a.Weight || 0);
      default: return new Date(b.CreatedAt || 0) - new Date(a.CreatedAt || 0);
    }
  });

  let html = '';
  sorted.forEach(koi => {
    const sexIcon =
      koi.Sex === 'Male'
        ? '<span style="color:#2196f3;font-size:18px;">♂</span>'
        : koi.Sex === 'Female'
        ? '<span style="color:#e91e63;font-size:18px;">♀</span>'
        : '';

    html += `
      <div class="pond-card koi-card">
        <div class="pond-actions">
          <button class="action-btn" onclick="openGrowthHistory(${koi.FishID})" title="Lịch sử tăng trưởng">
            <span class="material-icons">trending_up</span>
          </button>
          <button class="action-btn action-edit" onclick='openKoiForm("edit", ${JSON.stringify(koi)})' title="Chỉnh sửa">
            <span class="material-icons">edit</span>
          </button>
          <button class="action-btn action-delete"
            onclick="if(confirm('Xóa cá này?')) window.location.href='/HeThongChamSocCaKoi/backend/api/customer/kois/delete.php?id=${koi.FishID}'" title="Xóa">
            <span class="material-icons">delete</span>
          </button>
        </div>

        <img src="${koi.ImageURL || '/HeThongChamSocCaKoi/assets/img/no-fish.jpg'}" alt="Koi">

        <div class="pond-info">
          <h3>${koi.Name || 'Chưa đặt tên'} ${sexIcon}</h3>
          <p><strong>Hồ:</strong> ${koi.PondName || '-'}</p>
          <p><strong>Dài:</strong> ${koi.Length || '-'} cm | <strong>Nặng:</strong> ${koi.Weight || '-'} kg</p>
          <p><strong>Sức khỏe:</strong> ${koi.HealthStatus || '-'}</p>

          <div class="pond-details" id="koi-details-${koi.FishID}">
            <p><strong>Màu sắc:</strong> ${koi.Color || '-'}</p>
            <p><strong>Giống:</strong> ${koi.Variety || '-'}</p>
            <p><strong>Nhà lai tạo:</strong> ${koi.Breeder || '-'}</p>
            <p><strong>Giá mua:</strong> ${koi.PurchasePrice ? koi.PurchasePrice + '₫' : '-'}</p>
            <p><strong>Ngày vào hồ:</strong> ${koi.PondSince || '-'}</p>
            <p><strong>Ghi chú:</strong> ${koi.Remarks || '-'}</p>
          </div>

          <button id="toggle-btn-${koi.FishID}" class="toggle-btn" onclick="toggleDetails(${koi.FishID})">
            <span class="material-icons">expand_more</span>
          </button>
        </div>
      </div>`;
  });

  document.getElementById('kois-table').innerHTML = html;
}

// =============================
// GROWTH HISTORY POPUP
// =============================
function openGrowthHistory(fishID) {
  fetch(`/HeThongChamSocCaKoi/backend/api/customer/kois/growth/list.php?id=${fishID}`)
    .then(r => r.json())
    .then(d => {
      const list = d.data || [];
      let rows = list
        .map(
          g => `
        <tr>
          <td>${g.MeasuredAt}</td>
          <td>${g.Length} cm</td>
          <td>${g.Weight} kg</td>
          <td>${g.Note || '-'}</td>
        </tr>`
        )
        .join('');
      if (!rows) rows = `<tr><td colspan="4" style="text-align:center;">Chưa có dữ liệu</td></tr>`;

      const modal = document.createElement('div');
      modal.className = 'growth-modal';
      modal.innerHTML = `
        <div class="growth-content">
          <button class="close-btn" onclick="this.closest('.growth-modal').remove()">&times;</button>
          <h3>Lịch sử tăng trưởng</h3>
          <table class="growth-table">
            <thead><tr><th>Ngày đo</th><th>Chiều dài</th><th>Cân nặng</th><th>Ghi chú</th></tr></thead>
            <tbody>${rows}</tbody>
          </table>

          <form id="growth-form">
            <h4>Thêm lần đo mới</h4>
            <input type="hidden" name="FishID" value="${fishID}">
            <label>Chiều dài (cm): <input name="Length" type="number" step="0.1" required></label>
            <label>Cân nặng (kg): <input name="Weight" type="number" step="0.01" required></label>
            <label>Ghi chú: <input name="Note"></label>
            <button type="submit">Thêm</button>
          </form>
        </div>
      `;
      document.body.appendChild(modal);

      const form = modal.querySelector('#growth-form');
      form.onsubmit = e => {
        e.preventDefault();
        const fd = new FormData(form);
        fetch('/HeThongChamSocCaKoi/backend/api/customer/kois/growth/add.php', {
          method: 'POST',
          body: fd,
        })
          .then(r => r.json())
          .then(d => {
            if (d.success) {
              modal.remove();
              openGrowthHistory(fishID);
              loadKoiCards(); // cập nhật lại chiều dài, cân nặng
            } else alert(d.error || 'Lỗi thêm dữ liệu!');
          });
      };
    });
}

// =============================
function toggleDetails(id) {
  const el = document.getElementById('koi-details-' + id);
  const btn = document.getElementById('toggle-btn-' + id);
  const open = el.style.display === 'block';
  el.style.display = open ? 'none' : 'block';
  btn.classList.toggle('active', !open);
}

async function populatePondSelect(id) {
  const sel = document.getElementById('koi-pond-select');
  const res = await fetch('/HeThongChamSocCaKoi/backend/api/customer/ponds/list.php');
  const ponds = await res.json();
  sel.innerHTML = ponds.map(p => `<option value="${p.PondID}">${p.PondName}</option>`).join('');
  if (id) sel.value = id;
}
