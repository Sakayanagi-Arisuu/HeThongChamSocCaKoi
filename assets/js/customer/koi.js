function openKoiForm(mode, koi = {}) {
  document.getElementById('koi-form-modal').style.display = 'flex';
  document.getElementById('koi-form-title').innerText = (mode === 'add') ? 'Thêm cá Koi' : 'Sửa cá Koi';
  document.getElementById('koi-form-submit').innerText = (mode === 'add') ? 'Thêm' : 'Cập nhật';

  const form = document.getElementById('koi-form');
  form.reset();
  form.mode = mode;

  form.elements['FishID'].value = koi.FishID || '';
  form.elements['PondID'].value = koi.PondID || '';
  form.elements['Name'].value = koi.Name || '';
  form.elements['Age'].value = koi.Age || '';
  form.elements['Length'].value = koi.Length || '';
  form.elements['Weight'].value = koi.Weight || '';
  form.elements['Color'].value = koi.Color || '';
  form.elements['HealthStatus'].value = koi.HealthStatus || '';
  form.elements['CurrentImageURL'].value = koi.ImageURL || '';

  document.getElementById('koi-current-image-label').innerHTML =
    koi.ImageURL ? `<a href="${koi.ImageURL}" target="_blank">Xem ảnh</a>` : '—';
  if (form.elements['ImageFile']) form.elements['ImageFile'].value = '';

  // nạp danh sách hồ vào select (nếu chưa có)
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
    const text = await res.text();
    const ponds = JSON.parse(text);
    if (ponds.error) { sel.innerHTML = '<option value="">Lỗi tải hồ</option>'; return; }
    sel.innerHTML = ponds.map(p => `<option value="${p.PondID}">${p.PondName}</option>`).join('');
    if (selectedId) sel.value = selectedId;
  } catch {
    sel.innerHTML = '<option value="">Lỗi tải hồ</option>';
  }
}

document.addEventListener('DOMContentLoaded', function() {
  loadKoiTable();

  document.getElementById('koi-form').onsubmit = function(e) {
    e.preventDefault();
    const form = e.target;
    const formData = new FormData(form);

    let url = '/HeThongChamSocCaKoi/backend/api/customer/kois/add.php';
    if (form.mode === 'edit') url = '/HeThongChamSocCaKoi/backend/api/customer/kois/edit.php';

    fetch(url, { method: 'POST', body: formData })
      .then(async (res) => {
        const text = await res.text();
        try { return JSON.parse(text); } catch { throw new Error('Phản hồi không hợp lệ từ server'); }
      })
      .then(data => {
        if (data.success) {
          closeKoiForm();
          loadKoiTable();
        } else {
          alert(data.error || 'Có lỗi xảy ra!');
        }
      })
      .catch(err => alert('Lỗi: ' + err.message));
  };
});

function loadKoiTable() {
  fetch('/HeThongChamSocCaKoi/backend/api/customer/kois/list.php')
    .then(async (res) => {
      const text = await res.text();
      try { return JSON.parse(text); } catch { throw new Error('Phản hồi không hợp lệ từ server'); }
    })
    .then(data => {
      if (data.error) {
        document.getElementById('kois-table').innerHTML = "<p>" + data.error + "</p>";
        return;
      }
      let html = `
        <h2>Danh sách cá Koi</h2>
        <a href="javascript:void(0)" onclick="openKoiForm('add')" class="add-koi-link">+ Thêm cá</a>
        <table>
          <tr>
            <th>ID</th>
            <th>Tên cá</th>
            <th>Hồ</th>
            <th>Tuổi</th>
            <th>Dài (cm)</th>
            <th>Nặng (kg)</th>
            <th>Màu</th>
            <th>Sức khoẻ</th>
            <th>Ảnh</th>
            <th>Hành động</th>
          </tr>
      `;
      for (let koi of data) {
        html += `
          <tr>
            <td>${koi.FishID}</td>
            <td>${koi.Name || ''}</td>
            <td>${koi.PondName || ''}</td>
            <td>${koi.Age ?? ''}</td>
            <td>${koi.Length ?? ''}</td>
            <td>${koi.Weight ?? ''}</td>
            <td>${koi.Color || ''}</td>
            <td>${koi.HealthStatus || ''}</td>
            <td>${koi.ImageURL ? `<img src="${koi.ImageURL}" width="60">` : ''}</td>
            <td>
              <button type="button" class="action-btn action-edit"
                onclick='openKoiForm("edit", ${JSON.stringify(koi)})'>
                <span class="material-icons">edit</span> Sửa
              </button>
              <button type="button" class="action-btn action-delete"
                onclick="if(confirm('Xóa cá này?')) window.location.href='/HeThongChamSocCaKoi/backend/api/customer/kois/delete.php?id=${koi.FishID}'">
                <span class="material-icons">delete</span> Xóa
              </button>
            </td>
          </tr>
        `;
      }
      html += '</table>';
      document.getElementById('kois-table').innerHTML = html;
    })
    .catch(err => {
      document.getElementById('kois-table').innerHTML = "<p>" + err.message + "</p>";
    });
}
