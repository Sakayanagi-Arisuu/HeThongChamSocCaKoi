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
    form.elements['Notes'].value = pond.Notes || '';
    form.elements['CurrentImageURL'].value = pond.ImageURL || '';

    // Ngày tạo: hiển thị + hidden
    const created = pond.CreatedAt || '';
    document.getElementById('pond-created-label').textContent = created || '—';
    // edit -> gửi lại ngày cũ; add -> để rỗng để server tự set hôm nay
    form.elements['CreatedAt'].value = (mode === 'edit') ? (created || '') : '';

    document.getElementById('pond-current-image-label').innerHTML =
        pond.ImageURL ? `<a href="${pond.ImageURL}" target="_blank">Xem ảnh</a>` : '—';

    if (form.elements['ImageFile']) form.elements['ImageFile'].value = '';
}

function closePondForm() {
    document.getElementById('pond-form-modal').style.display = 'none';
}

document.addEventListener('DOMContentLoaded', function() {
    loadPondTable();

    document.getElementById('pond-form').onsubmit = function(e) {
        e.preventDefault();
        const form = e.target;
        const formData = new FormData(form);
        let url = '/HeThongChamSocCaKoi/backend/api/customer/ponds/add.php';
        if (form.mode === 'edit') url = '/HeThongChamSocCaKoi/backend/api/customer/ponds/edit.php';

        fetch(url, { method: 'POST', body: formData })
        .then(async (res) => {
            const text = await res.text();
            try { return JSON.parse(text); }
            catch { throw new Error('Phản hồi không hợp lệ từ server'); }
        })
        .then(data => {
            if (data.success) {
                closePondForm();
                loadPondTable();
            } else {
                alert(data.error || 'Có lỗi xảy ra!');
            }
        })
        .catch(err => alert('Lỗi: ' + err.message));
    };
});

function loadPondTable() {
    fetch('/HeThongChamSocCaKoi/backend/api/customer/ponds/list.php')
    .then(async (res) => {
        const text = await res.text();
        try { return JSON.parse(text); }
        catch { throw new Error('Phản hồi không hợp lệ từ server'); }
    })
    .then(data => {
        if (data.error) {
            document.getElementById('ponds-table').innerHTML = "<p>" + data.error + "</p>";
            return;
        }
        let html = `
        <h2>Danh sách hồ cá</h2>
        <a href="javascript:void(0)" onclick="openPondForm('add')" class="add-pond-link">+ Thêm hồ</a>
        <table>
            <tr>
                <th>ID</th>
                <th>Tên hồ</th>
                <th>Thể tích</th>
                <th>Độ sâu</th>
                <th>Loại hồ</th>
                <th>Ngày tạo</th>
                <th>Ghi chú</th>
                <th>Ảnh</th>
                <th>Hành động</th>
            </tr>
        `;
        for (let pond of data) {
            html += `
            <tr>
                <td>${pond.PondID}</td>
                <td>${pond.PondName}</td>
                <td>${pond.Volume || ''}</td>
                <td>${pond.Depth || ''}</td>
                <td>${pond.Type || ''}</td>
                <td>${pond.CreatedAt || ''}</td>
                <td>${pond.Notes || ''}</td>
                <td>${pond.ImageURL ? `<img src="${pond.ImageURL}" width="60">` : ''}</td>
                <td>
                    <button type="button" class="action-btn action-edit"
                      onclick='openPondForm("edit", ${JSON.stringify(pond)})'>
                      <span class="material-icons">edit</span> Sửa
                    </button>
                    <button type="button" class="action-btn action-delete"
                      onclick="if(confirm('Xóa hồ cá này?')) window.location.href='/HeThongChamSocCaKoi/backend/api/customer/ponds/delete.php?id=${pond.PondID}'">
                      <span class="material-icons">delete</span> Xóa
                    </button>
                </td>
            </tr>`;
        }
        html += '</table>';
        document.getElementById('ponds-table').innerHTML = html;
    })
    .catch(err => {
        document.getElementById('ponds-table').innerHTML = "<p>" + err.message + "</p>";
    });
}
