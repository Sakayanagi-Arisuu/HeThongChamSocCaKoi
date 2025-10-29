function openFeedForm(mode, feed = {}) {
  document.getElementById('feed-form-modal').style.display = 'flex';
  document.getElementById('feed-form-title').innerText = (mode === 'add') ? 'Thêm lịch cho ăn' : 'Sửa lịch cho ăn';
  document.getElementById('feed-form-submit').innerText = (mode === 'add') ? 'Thêm' : 'Cập nhật';

  const form = document.getElementById('feed-form');
  form.reset();
  form.mode = mode;

  form.elements['FeedID'].value = feed.FeedID || '';
  // datetime-local cần dạng 'YYYY-MM-DDTHH:mm'
  const dt = feed.FeedTime ? new Date(feed.FeedTime.replace(' ', 'T')) : null;
  form.elements['FeedTime'].value = dt ? dt.toISOString().slice(0,16) : '';

  form.elements['FoodType'].value = feed.FoodType || '';
  form.elements['Amount'].value = (feed.Amount ?? '');

  populateFishSelect(feed.FishID || '');
}

function closeFeedForm() {
  document.getElementById('feed-form-modal').style.display = 'none';
}

async function populateFishSelect(selectedId) {
  const sel = document.getElementById('feed-fish-select');
  sel.innerHTML = '<option value="">Đang tải...</option>';
  try {
    // tái sử dụng API koi list để lấy FishID + FishName + PondName
    const res = await fetch('/HeThongChamSocCaKoi/backend/api/customer/kois/list.php');
    const text = await res.text();
    const kois = JSON.parse(text);
    if (kois.error) { sel.innerHTML = '<option value="">Lỗi tải danh sách cá</option>'; return; }
    if (!Array.isArray(kois) || kois.length === 0) { sel.innerHTML = '<option value="">Chưa có cá</option>'; return; }

    sel.innerHTML = kois.map(k => {
      const label = `${k.Name || 'Chưa đặt tên'} - Hồ: ${k.PondName || ''} (#${k.FishID})`;
      return `<option value="${k.FishID}">${label}</option>`;
    }).join('');
    if (selectedId) sel.value = selectedId;
  } catch {
    sel.innerHTML = '<option value="">Lỗi tải danh sách cá</option>';
  }
}

document.addEventListener('DOMContentLoaded', function() {
  loadFeedTable();

  document.getElementById('feed-form').onsubmit = function(e) {
    e.preventDefault();
    const form = e.target;

    // chuẩn hóa FeedTime cho API (YYYY-mm-dd HH:ii:ss)
    const raw = form.elements['FeedTime'].value; // 'YYYY-MM-DDTHH:mm'
    const feedTime = raw ? raw.replace('T', ' ') + ':00' : '';

    const formData = new FormData(form);
    formData.set('FeedTime', feedTime);

    let url = '/HeThongChamSocCaKoi/backend/api/customer/feeding_schedules/add.php';
    if (form.mode === 'edit') url = '/HeThongChamSocCaKoi/backend/api/customer/feeding_schedules/edit.php';

    fetch(url, { method: 'POST', body: formData })
      .then(async (res) => {
        const text = await res.text();
        try { return JSON.parse(text); } catch { throw new Error('Phản hồi không hợp lệ từ server'); }
      })
      .then(data => {
        if (data.success || data === true) {
          closeFeedForm();
          loadFeedTable();
        } else {
          alert(data.error || 'Có lỗi xảy ra!');
        }
      })
      .catch(err => alert('Lỗi: ' + err.message));
  };
});

function loadFeedTable() {
  fetch('/HeThongChamSocCaKoi/backend/api/customer/feeding_schedules/list.php')
    .then(async (res) => {
      const text = await res.text();
      try { return JSON.parse(text); } catch { throw new Error('Phản hồi không hợp lệ từ server'); }
    })
    .then(data => {
      if (data.error) {
        document.getElementById('feeds-table').innerHTML = "<p>" + data.error + "</p>";
        return;
      }
      let html = `
        <h2>Lịch cho ăn</h2>
        <a href="javascript:void(0)" onclick="openFeedForm('add')" class="add-koi-link">+ Thêm lịch</a>
        <table>
          <tr>
            <th>ID</th>
            <th>Cá</th>
            <th>Hồ</th>
            <th>Thời gian</th>
            <th>Thức ăn</th>
            <th>Lượng (g)</th>
            <th>Hành động</th>
          </tr>
      `;
      for (let it of data) {
        html += `
          <tr>
            <td>${it.FeedID}</td>
            <td>${it.FishName || ''}</td>
            <td>${it.PondName || ''}</td>
            <td>${it.FeedTime || ''}</td>
            <td>${it.FoodType || ''}</td>
            <td>${it.Amount ?? ''}</td>
            <td>
              <button type="button" class="action-btn action-edit"
                onclick='openFeedForm("edit", ${JSON.stringify(it)})'>
                <span class="material-icons">edit</span> Sửa
              </button>
              <button type="button" class="action-btn action-delete"
                onclick="if(confirm('Xóa lịch này?')) window.location.href='/HeThongChamSocCaKoi/backend/api/customer/feeding_schedules/delete.php?id=${it.FeedID}'">
                <span class="material-icons">delete</span> Xóa
              </button>
            </td>
          </tr>
        `;
      }
      html += '</table>';
      document.getElementById('feeds-table').innerHTML = html;
    })
    .catch(err => {
      document.getElementById('feeds-table').innerHTML = "<p>" + err.message + "</p>";
    });
}
