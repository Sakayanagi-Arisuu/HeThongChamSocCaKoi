function openWaterForm(mode, rec = {}) {
  document.getElementById('water-form-modal').style.display = 'flex';
  document.getElementById('water-form-title').innerText = (mode==='add')?'Thêm thông số':'Sửa thông số';
  document.getElementById('water-form-submit').innerText = (mode==='add')?'Thêm':'Cập nhật';

  const form = document.getElementById('water-form');
  form.reset(); form.mode = mode;

  form.elements['ParameterID'].value = rec.ParameterID || '';
  form.elements['PondID'].value = rec.PondID || '';
  form.elements['pH'].value = rec.pH ?? '';
  form.elements['Temperature'].value = rec.Temperature ?? '';
  form.elements['Ammonia'].value = rec.Ammonia ?? '';
  form.elements['Nitrate'].value = rec.Nitrate ?? '';

  // convert "YYYY-MM-DD HH:MM:SS" to "YYYY-MM-DDTHH:MM"
  let dt = rec.RecordedAt || '';
  if (dt && dt.indexOf(' ')>0) dt = dt.replace(' ', 'T').slice(0,16);
  form.elements['RecordedAt'].value = (mode==='edit') ? dt : '';

  populatePondSelect(rec.PondID || '');
}
function closeWaterForm(){ document.getElementById('water-form-modal').style.display='none'; }

async function populatePondSelect(selectedId) {
  const sel = document.getElementById('water-pond-select');
  sel.innerHTML = '<option value="">Đang tải...</option>';
  try {
    const res = await fetch('/HeThongChamSocCaKoi/backend/api/customer/ponds/list.php');
    const text = await res.text(); const ponds = JSON.parse(text);
    if (ponds.error){ sel.innerHTML='<option value="">Lỗi tải hồ</option>'; return; }
    sel.innerHTML = ponds.map(p=>`<option value="${p.PondID}">${p.PondName}</option>`).join('');
    if (selectedId) sel.value = selectedId;
  } catch(e) { console.error(e); sel.innerHTML='<option value="">Lỗi tải hồ</option>'; }
}

document.addEventListener('DOMContentLoaded', function(){
  loadWaterTable();
  document.getElementById('water-form').onsubmit = function(e){
    e.preventDefault();
    const form = e.target;
    const fd = new FormData(form);
    let url = '/HeThongChamSocCaKoi/backend/api/customer/water_params/add.php';
    if (form.mode==='edit') url = '/HeThongChamSocCaKoi/backend/api/customer/water_params/edit.php';
    fetch(url,{method:'POST', body:fd})
      .then(async r=>{ const t=await r.text(); try{return JSON.parse(t)}catch{throw new Error(t)} })
      .then(d=>{ if(d.success){ closeWaterForm(); loadWaterTable(); } else alert(d.error||'Có lỗi xảy ra!'); })
      .catch(err=> alert('Lỗi: '+err.message));
  };
});

function loadWaterTable(){
  fetch('/HeThongChamSocCaKoi/backend/api/customer/water_params/list.php')
   .then(async r=>{ const t=await r.text(); try{return JSON.parse(t)}catch{throw new Error('Phản hồi không hợp lệ từ server')} })
   .then(data=>{
     if (data.error){ document.getElementById('water-table').innerHTML = "<p>"+data.error+"</p>"; return; }
     let html = `
       <h2>Thông số nước</h2>
       <a href="javascript:void(0)" onclick="openWaterForm('add')" class="add-link">+ Ghi thông số</a>
       <table>
         <tr>
           <th>ID</th><th>Hồ</th><th>Thời điểm</th><th>pH</th>
           <th>Nhiệt độ (°C)</th><th>Ammonia</th><th>Nitrate</th><th>Hành động</th>
         </tr>`;
     for (let r of data){
       html += `
       <tr>
         <td>${r.ParameterID}</td>
         <td>${r.PondName||''}</td>
         <td>${r.RecordedAt||''}</td>
         <td>${r.pH??''}</td>
         <td>${r.Temperature??''}</td>
         <td>${r.Ammonia??''}</td>
         <td>${r.Nitrate??''}</td>
         <td>
           <button class="action-btn action-edit" onclick='openWaterForm("edit", ${JSON.stringify(r)})'>
             <span class="material-icons">edit</span> Sửa
           </button>
           <button class="action-btn action-delete"
             onclick="if(confirm('Xoá bản ghi này?')) window.location.href='/HeThongChamSocCaKoi/backend/api/customer/water_params/delete.php?id=${r.ParameterID}'">
             <span class="material-icons">delete</span> Xoá
           </button>
         </td>
       </tr>`;
     }
     html += '</table>';
     document.getElementById('water-table').innerHTML = html;
   })
   .catch(e=> document.getElementById('water-table').innerHTML = "<p>"+e.message+"</p>");
}
