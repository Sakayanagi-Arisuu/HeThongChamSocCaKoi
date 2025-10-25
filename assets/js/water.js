// frontend/js/water.js
let waterModal;
document.addEventListener("DOMContentLoaded", ()=>{
  waterModal = new bootstrap.Modal(document.getElementById("waterModal"));
  loadPondOptions();
  loadWater();
});

async function loadPondOptions(){
  const res = await fetch(`${API_BASE}customer/ponds/pond/list.php`);
  const ponds = await apiJson(res);
  document.getElementById("WaterPondID").innerHTML = ponds.map(p=>`<option value="${p.PondID}">${p.Name}</option>`).join("");
}

async function loadWater(){
  const res = await fetch(`${API_BASE}customer/ponds/water/list.php`);
  const items = await apiJson(res);
  document.getElementById("waterList").innerHTML = items.map(w=>`
    <tr>
      <td>${w.ParameterID}</td>
      <td>${w.PondName || w.PondID}</td>
      <td>${w.pH}</td>
      <td>${w.Temperature}</td>
      <td>${w.Ammonia}</td>
      <td>${w.Nitrate}</td>
      <td>${w.RecordedAt}</td>
      <td>
        <button class="btn btn-sm btn-warning" onclick='editWater(${JSON.stringify(w)})'>Edit</button>
        <button class="btn btn-sm btn-danger" onclick="deleteWater(${w.ParameterID})">Del</button>
      </td>
    </tr>`).join("");
}

function showAdd(){
  document.getElementById("ParameterID").value="";
  document.getElementById("pH").value="";
  document.getElementById("Temp").value="";
  document.getElementById("Ammonia").value="";
  document.getElementById("Nitrate").value="";
  document.getElementById("waterTitle").innerText="Add";
  waterModal.show();
}

function editWater(w){
  document.getElementById("ParameterID").value=w.ParameterID;
  document.getElementById("WaterPondID").value=w.PondID;
  document.getElementById("pH").value=w.pH;
  document.getElementById("Temp").value=w.Temperature;
  document.getElementById("Ammonia").value=w.Ammonia;
  document.getElementById("Nitrate").value=w.Nitrate;
  document.getElementById("waterTitle").innerText="Edit";
  waterModal.show();
}

async function saveWater(){
  const data = {
    ParameterID: document.getElementById("ParameterID").value,
    PondID: parseInt(document.getElementById("WaterPondID").value||0),
    pH: parseFloat(document.getElementById("pH").value||0),
    Temperature: parseFloat(document.getElementById("Temp").value||0),
    Ammonia: parseFloat(document.getElementById("Ammonia").value||0),
    Nitrate: parseFloat(document.getElementById("Nitrate").value||0)
  };
  const endpoint = data.ParameterID ? "customer/ponds/water/edit.php" : "customer/ponds/water/add.php";
  await fetch(API_BASE + endpoint, {method:"POST", headers:{"Content-Type":"application/json"}, body:JSON.stringify(data)});
  waterModal.hide();
  loadWater();
}

async function deleteWater(id){
  if(!confirm("Delete?")) return;
  await fetch(`${API_BASE}customer/ponds/water/delete.php?ParameterID=${id}`);
  loadWater();
}
