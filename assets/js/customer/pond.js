function openPondForm(mode, pond = {}) {
  document.getElementById('pond-form-modal').style.display = 'flex';
  document.getElementById('pond-form-title').innerText = (mode === 'add') ? 'Thêm hồ cá' : 'Sửa hồ cá';
  document.getElementById('pond-form-submit').innerText = (mode === 'add') ? 'Thêm' : 'Cập nhật';

  const form = document.getElementById('pond-form');
  form.reset();
  form.mode = mode;

  form.elements['PondID'].value = pond.PondID || '';
  form.elements['PondName'].value = pond.PondName || '';
  form.elements['Volume'].value = pond.Volume || '';
  form.elements['Depth'].value = pond.Depth || '';
  form.elements['Type'].value = pond.Type || '';
  form.elements['DrainCount'].value = pond.DrainCount || '';
  form.elements['SkimmerCount'].value = pond.SkimmerCount || '';
  form.elements['PumpingCapacity'].value = pond.PumpingCapacity || '';
  form.elements['Notes'].value = pond.Notes || '';
  form.elements['CurrentImageURL'].value = pond.ImageURL || '';

  document.getElementById('pond-preview').style.display = 'none';
  if (form.elements['ImageFile']) form.elements['ImageFile'].value = '';
}

function closePondForm() {
  document.getElementById('pond-form-modal').style.display = 'none';
}

document.addEventListener('DOMContentLoaded', function() {
  loadPondCards();

  const imgInput = document.querySelector('input[name="ImageFile"]');
  if (imgInput) {
    imgInput.addEventListener('change', function(e) {
      const file = e.target.files[0];
      const preview = document.getElementById('pond-preview');
      if (file) {
        const reader = new FileReader();
        reader.onload = function(ev) {
          preview.src = ev.target.result;
          preview.style.display = 'block';
        };
        reader.readAsDataURL(file);
      } else preview.style.display = 'none';
    });
  }

  document.getElementById('pond-form').onsubmit = function(e) {
    e.preventDefault();
    const form = e.target;
    const formData = new FormData(form);
    let url = '/HeThongChamSocCaKoi/backend/api/customer/ponds/add.php';
    if (form.mode === 'edit') url = '/HeThongChamSocCaKoi/backend/api/customer/ponds/edit.php';

    fetch(url, { method: 'POST', body: formData })
      .then(res => res.json())
      .then(data => {
        if (data.success) {
          closePondForm();
          loadPondCards();
        } else alert(data.error || 'Có lỗi xảy ra!');
      })
      .catch(err => alert('Lỗi: ' + err.message));
  };
});

function toggleDetails(id) {
  const details = document.getElementById('pond-details-' + id);
  const btn = document.getElementById('toggle-btn-' + id);
  const isOpen = details.style.display === 'block';
  details.style.display = isOpen ? 'none' : 'block';
  btn.classList.toggle('active', !isOpen);
}

let pondData = [];
let sortOrder = 'desc';

function loadPondCards() {
  fetch('/HeThongChamSocCaKoi/backend/api/customer/ponds/list.php')
    .then(res => res.json())
    .then(data => {
      pondData = data;
      renderPondCards();
    })
    .catch(err => {
      document.getElementById('ponds-table').innerHTML = `<p>${err.message}</p>`;
    });
}

function renderPondCards() {
  let html = `
    <a href="javascript:void(0)" onclick="openPondForm('add')" class="add-pond-link">
      <span class="material-icons">add</span>
    </a>

    <!-- Nút sắp xếp -->
    <div class="sort-menu">
      <button id="sort-btn"><span class="material-icons">sort</span></button>
      <ul id="sort-options" class="hidden">
        <li onclick="sortPonds('CreatedAt')">Ngày tạo</li>
        <li onclick="sortPonds('FishCount')">Số lượng cá</li>
        <li onclick="sortPonds('Volume')">Thể tích</li>
      </ul>
    </div>
  `;

  pondData.forEach(pond => {
    const fishCount = pond.FishCount || 0;
    const volume = pond.Volume ? `${pond.Volume} m³` : '-';
    const created = pond.CreatedAt
      ? new Date(pond.CreatedAt).toLocaleDateString('vi-VN')
      : '—';

    html += `
      <div class="pond-card">
        <div class="pond-actions">
          <button class="action-btn action-edit" onclick='openPondForm("edit", ${JSON.stringify(pond)})'>
            <span class="material-icons">edit</span>
          </button>
          <button class="action-btn action-delete"
            onclick="if(confirm('Xóa hồ cá này?')) window.location.href='/HeThongChamSocCaKoi/backend/api/customer/ponds/delete.php?id=${pond.PondID}'">
            <span class="material-icons">delete</span>
          </button>
        </div>

        <img src="${pond.ImageURL || '/HeThongChamSocCaKoi/assets/img/no-pond.jpg'}" alt="pond">

        <div class="pond-info">
          <h3>${pond.PondName}</h3>
          <p><strong>Số lượng cá:</strong> ${fishCount}</p>
          <p><strong>Thể tích:</strong> ${volume}</p>

          <div class="pond-details" id="pond-details-${pond.PondID}">
            <p><strong>Độ sâu:</strong> ${pond.Depth || '-'} m</p>
            <p><strong>Loại:</strong> ${pond.Type || '-'}</p>
            <p><strong>Drain:</strong> ${pond.DrainCount || '-'} | <strong>Skimmer:</strong> ${pond.SkimmerCount || '-'}</p>
            <p><strong>Bơm:</strong> ${pond.PumpingCapacity || '-'} l/h</p>
            <p><strong>Ngày tạo:</strong> ${created}</p>
            <p><strong>Ghi chú:</strong> ${pond.Notes || '-'}</p>
            <div class="view-fish-btn">
              <a href="/HeThongChamSocCaKoi/frontend/customer/kois.php?pond_id=${pond.PondID}" class="view-fish-link">
                <span class="material-icons">pets</span> Xem cá trong hồ
              </a>
            </div>

          </div>

          <button id="toggle-btn-${pond.PondID}" class="toggle-btn" onclick="toggleDetails(${pond.PondID})">
            <span class="material-icons">expand_more</span>
          </button>
        </div>
      </div>`;
  });

  document.getElementById('ponds-table').innerHTML = html;

  // Thêm xử lý mở menu sort
  const sortBtn = document.getElementById('sort-btn');
  if (sortBtn) {
    sortBtn.addEventListener('click', () => {
      document.getElementById('sort-options').classList.toggle('hidden');
    });
  }
}

function sortPonds(field) {
  pondData.sort((a, b) => {
    let valA = parseFloat(a[field]) || 0;
    let valB = parseFloat(b[field]) || 0;
    if (field === 'CreatedAt') {
      valA = new Date(a.CreatedAt || 0);
      valB = new Date(b.CreatedAt || 0);
    }
    return sortOrder === 'asc' ? valA - valB : valB - valA;
  });
  sortOrder = sortOrder === 'asc' ? 'desc' : 'asc';
  renderPondCards();
}
