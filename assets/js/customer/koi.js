let koiData = [];
let sortMode = 'created'; // mặc định sắp theo ngày tạo

function openKoiForm(mode, koi = {}) {
  document.getElementById('koi-form-modal').style.display = 'flex';
  document.getElementById('koi-form-title').innerText = (mode === 'add') ? 'Thêm cá Koi' : 'Sửa cá Koi';
  document.getElementById('koi-form-submit').innerText = (mode === 'add') ? 'Thêm' : 'Cập nhật';

  const form = document.getElementById('koi-form');
  form.reset();
  form.mode = mode;

  const fields = [
    'FishID', 'PondID', 'Name', 'Age', 'Length', 'Weight',
    'Color', 'HealthStatus', 'Sex', 'Variety', 'PondSince',
    'Breeder', 'PurchasePrice', 'Remarks', 'CurrentImageURL'
  ];
  fields.forEach(f => form.elements[f] && (form.elements[f].value = koi[f] || ''));

  // chọn đúng giới tính
  if (form.elements['Sex'] && koi.Sex) {
    form.elements['Sex'].value = koi.Sex;
  }

  // ảnh hiện tại
  document.getElementById('koi-current-image-label').innerHTML =
    koi.ImageURL ? `<a href="${koi.ImageURL}" target="_blank">Xem ảnh</a>` : '—';
  if (form.elements['ImageFile']) form.elements['ImageFile'].value = '';

  populatePondSelect(koi.PondID || '');
}

function closeKoiForm() {
  document.getElementById('koi-form-modal').style.display = 'none';
}

async function populatePondSelect(selectedId) {
  const sel = document.getElementById('koi-pond-select');
  sel.innerHTML = '<option value="">Đang tải...</option>';
  try {
    const res = await fetch('/HeThongChamSocCaKoi/backend/api/customer/ponds/list.php');
    const ponds = await res.json();
    if (ponds.error) { sel.innerHTML = '<option value="">Lỗi tải hồ</option>'; return; }
    sel.innerHTML = ponds.map(p => `<option value="${p.PondID}">${p.PondName}</option>`).join('');
    if (selectedId) sel.value = selectedId;
  } catch {
    sel.innerHTML = '<option value="">Lỗi tải hồ</option>';
  }
}

document.addEventListener('DOMContentLoaded', function() {
  loadKoiCards();

  document.getElementById('koi-form').onsubmit = function(e) {
    e.preventDefault();
    const form = e.target;
    const formData = new FormData(form);

    let url = '/HeThongChamSocCaKoi/backend/api/customer/kois/add.php';
    if (form.mode === 'edit') url = '/HeThongChamSocCaKoi/backend/api/customer/kois/edit.php';

    fetch(url, { method: 'POST', body: formData })
      .then(res => res.json())
      .then(data => {
        if (data.success) {
          closeKoiForm();
          loadKoiCards();
        } else {
          alert(data.error || 'Có lỗi xảy ra!');
        }
      })
      .catch(err => alert('Lỗi: ' + err.message));
  };

  // xử lý nút sắp xếp
  const sortBtn = document.getElementById('sort-btn');
  if (sortBtn) {
    sortBtn.addEventListener('click', function() {
      const modes = ['created', 'age', 'length', 'weight'];
      const labels = {
        created: 'Ngày tạo',
        age: 'Tuổi cá',
        length: 'Chiều dài',
        weight: 'Cân nặng'
      };
      const next = modes[(modes.indexOf(sortMode) + 1) % modes.length];
      sortMode = next;
      document.getElementById('sort-label').innerText = `Đang sắp xếp theo: ${labels[next]}`;
      renderKoiCards();
    });
  }
});

function toggleDetails(id) {
  const details = document.getElementById('koi-details-' + id);
  const btn = document.getElementById('toggle-btn-' + id);
  const isOpen = details.style.display === 'block';
  details.style.display = isOpen ? 'none' : 'block';
  btn.classList.toggle('active', !isOpen);
}

function loadKoiCards() {
  fetch('/HeThongChamSocCaKoi/backend/api/customer/kois/list.php')
    .then(res => res.json())
    .then(data => {
      if (data.error) {
        document.getElementById('kois-table').innerHTML = `<p>${data.error}</p>`;
        return;
      }
      koiData = data.kois || data;
      renderKoiCards();
    })
    .catch(err => {
      document.getElementById('kois-table').innerHTML = `<p>${err.message}</p>`;
    });
}

function renderKoiCards() {
  if (!Array.isArray(koiData)) koiData = [];

  let sorted = [...koiData];
  sorted.sort((a, b) => {
    switch (sortMode) {
      case 'age': return (b.Age || 0) - (a.Age || 0);
      case 'length': return (b.Length || 0) - (a.Length || 0);
      case 'weight': return (b.Weight || 0) - (a.Weight || 0);
      default: return new Date(b.CreatedAt || 0) - new Date(a.CreatedAt || 0);
    }
  });

  let html = `
    <div id="sort-label" style="margin:10px 0;font-weight:600;color:#009fe3;">
      Đang sắp xếp theo: ${sortMode === 'created' ? 'Ngày tạo' :
        sortMode === 'age' ? 'Tuổi cá' :
        sortMode === 'length' ? 'Chiều dài' : 'Cân nặng'}
    </div>
  `;

  sorted.forEach(koi => {
    html += `
      <div class="pond-card koi-card">
        <div class="pond-actions">
          <button class="action-btn action-edit" onclick='openKoiForm("edit", ${JSON.stringify(koi)})'>
            <span class="material-icons">edit</span>
          </button>
          <button class="action-btn action-delete"
            onclick="if(confirm('Xóa cá này?')) window.location.href='/HeThongChamSocCaKoi/backend/api/customer/kois/delete.php?id=${koi.FishID}'">
            <span class="material-icons">delete</span>
          </button>
        </div>

        <img src="${koi.ImageURL || '/HeThongChamSocCaKoi/assets/img/no-fish.jpg'}" alt="Koi">

        <div class="pond-info">
          <h3>${koi.Name || 'Chưa đặt tên'}</h3>
          <p><strong>Hồ:</strong> ${koi.PondName || '-'}</p>
          <p><strong>Giới tính:</strong> ${koi.Sex || '-'}</p>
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
