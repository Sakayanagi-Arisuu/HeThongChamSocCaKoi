function openSaltForm(mode, row = {}) {
  document.getElementById('salt-form-modal').style.display = 'flex';
  document.getElementById('salt-form-title').innerText = (mode === 'add') ? 'Thêm tính toán muối' : 'Sửa tính toán muối';
  document.getElementById('salt-form-submit').innerText = (mode === 'add') ? 'Thêm' : 'Cập nhật';

  const form = document.getElementById('salt-form');
  form.reset();
  form.mode = mode;

  form.elements['SaltID'].value = row.SaltID || '';
  form.elements['SaltRequired'].value = (row.SaltRequired ?? '');
  form.elements['Note'].value = row.Note || '';

  populatePondSelectForSalt(row.PondID || '');
}

function closeSaltForm() {
  document.getElementById('salt-form-modal').style.display = 'none';
}

async function populatePondSelectForSalt(selectedId) {
  const sel = document.getElementById('salt-pond-select');
  sel.innerHTML = '<option value="">Đang tải...</option>';
  try {
    const res = await fetch('/HeThongChamSocCaKoi/backend/api/customer/ponds/list.php');
    const text = await res.text();
    const ponds = JSON.parse(text);
    if (ponds.error) { sel.innerHTML = '<option value="">Lỗi tải hồ</option>'; return; }
    if (!Array.isArray(ponds) || ponds.length === 0) { sel.innerHTML = '<option value="">Chưa có hồ</option>'; return; }

    sel.innerHTML = ponds.map(p => `<option value="${p.PondID}">${p.PondName}</option>`).join('');
    if (selectedId) sel.value = selectedId;
  } catch {
    sel.innerHTML = '<option value="">Lỗi tải hồ</option>';
  }
}

document.addEventListener('DOMContentLoaded', function() {
  loadSaltTable();

  document.getElementById('salt-form').onsubmit = function(e) {
    e.preventDefault();
    const form = e.target;
    const formData = new FormData(form);

    let url = '/HeThongChamSocCaKoi/backend/api/customer/salt_calculations/add.php';
    if (form.mode === 'edit') url = '/HeThongChamSocCaKoi/backend/api/customer/salt_calculations/edit.php';

    fetch(url, { method: 'POST', body: formData })
      .then(async (res) => {
        const text = await res.text();
        try { return JSON.parse(text); } catch { throw new Error('Phản hồi không hợp lệ từ server'); }
      })
      .then(data => {
        if (data.success || data === true) {
          closeSaltForm();
          loadSaltTable();
        } else {
          alert(data.error || 'Có lỗi xảy ra!');
        }
      })
      .catch(err => alert('Lỗi: ' + err.message));
  };
});

function loadSaltTable() {
  fetch('/HeThongChamSocCaKoi/backend/api/customer/salt_calculations/list.php')
    .then(async (res) => {
      const text = await res.text();
      try { return JSON.parse(text); } catch { throw new Error('Phản hồi không hợp lệ từ server'); }
    })
    .then(data => {
      if (data.error) {
        document.getElementById('salt-table').innerHTML = "<p>" + data.error + "</p>";
        return;
      }
      let html = `
        <h2>Tính toán lượng muối</h2>
        <a href="javascript:void(0)" onclick="openSaltForm('add')" class="add-koi-link">+ Thêm bản ghi</a>
        <table>
          <tr>
            <th>ID</th>
            <th>Hồ</th>
            <th>Lượng muối (kg)</th>
            <th>Ghi chú</th>
            <th>Ngày tính</th>
            <th>Hành động</th>
          </tr>
      `;
      for (let it of data) {
        html += `
          <tr>
            <td>${it.SaltID}</td>
            <td>${it.PondName || ''}</td>
            <td>${it.SaltRequired ?? ''}</td>
            <td>${it.Note ? it.Note.replace(/</g,'&lt;').replace(/>/g,'&gt;') : ''}</td>
            <td>${it.DateCalculated || ''}</td>
            <td>
              <button type="button" class="action-btn action-edit"
                onclick='openSaltForm("edit", ${JSON.stringify(it)})'>
                <span class="material-icons">edit</span> Sửa
              </button>
              <button type="button" class="action-btn action-delete"
                onclick="if(confirm('Xóa bản ghi này?')) window.location.href='/HeThongChamSocCaKoi/backend/api/customer/salt_calculations/delete.php?id=${it.SaltID}'">
                <span class="material-icons">delete</span> Xóa
              </button>
            </td>
          </tr>
        `;
      }
      html += '</table>';
      document.getElementById('salt-table').innerHTML = html;
    })
    .catch(err => {
      document.getElementById('salt-table').innerHTML = "<p>" + err.message + "</p>";
    });
}
