// frontend/js/koi.js
let koiModal;

document.addEventListener("DOMContentLoaded", () => {
  koiModal = new bootstrap.Modal(document.getElementById("koiModal"));
  loadPondOptions();
  loadKois();
});

// ================== TẢI DANH SÁCH AO ==================
async function loadPondOptions() {
  try {
    const res = await fetch("../../backend/api/customer/ponds/list.php");
    const ponds = await res.json();

    const sel = document.getElementById("PondID");
    sel.innerHTML = ponds
      .map(p => `<option value="${p.PondID}">${p.Name}</option>`)
      .join("");
  } catch (error) {
    console.error("Lỗi khi tải danh sách ao:", error);
  }
}

// ================== TẢI DANH SÁCH CÁ KOI ==================
async function loadKois() {
  try {
    const res = await fetch("../../backend/api/customer/kois/list.php");
    const kois = await res.json();

    document.getElementById("koiList").innerHTML = kois
      .map(
        k => `
        <tr>
          <td>${k.FishID}</td>
          <td>${k.Name}</td>
          <td>${k.PondID || ''}</td>
          <td>${k.Age || ''}</td>
          <td>${k.Length || ''}</td>
          <td>${k.Weight || ''}</td>
          <td>${k.Color || ''}</td>
          <td>${k.HealthStatus || ''}</td>
          <td>
            <button class="btn btn-sm btn-warning" onclick='editKoi(${JSON.stringify(k)})'>Edit</button>
            <button class="btn btn-sm btn-danger" onclick="deleteKoi(${k.FishID})">Delete</button>
          </td>
        </tr>`
      )
      .join("");
  } catch (error) {
    console.error("Lỗi khi tải danh sách cá Koi:", error);
  }
}

// ================== THÊM MỚI ==================
function showAdd() {
  document.getElementById("FishID").value = "";
  document.getElementById("KoiName").value = "";
  document.getElementById("KoiAge").value = "";
  document.getElementById("KoiLength").value = "";
  document.getElementById("KoiWeight").value = "";
  document.getElementById("KoiColor").value = "";
  document.getElementById("KoiHealth").value = "";
  document.getElementById("koiTitle").innerText = "Add Koi";
  koiModal.show();
}

// ================== CHỈNH SỬA ==================
function editKoi(k) {
  document.getElementById("FishID").value = k.FishID;
  document.getElementById("PondID").value = k.PondID;
  document.getElementById("KoiName").value = k.Name;
  document.getElementById("KoiAge").value = k.Age;
  document.getElementById("KoiLength").value = k.Length;
  document.getElementById("KoiWeight").value = k.Weight;
  document.getElementById("KoiColor").value = k.Color;
  document.getElementById("KoiHealth").value = k.HealthStatus;
  document.getElementById("koiTitle").innerText = "Edit Koi";
  koiModal.show();
}

// ================== LƯU LẠI ==================
async function saveKoi() {
  const data = {
    FishID: document.getElementById("FishID").value,
    PondID: parseInt(document.getElementById("PondID").value || 0),
    Name: document.getElementById("KoiName").value,
    Age: parseInt(document.getElementById("KoiAge").value || 0),
    Length: parseFloat(document.getElementById("KoiLength").value || 0),
    Weight: parseFloat(document.getElementById("KoiWeight").value || 0),
    Color: document.getElementById("KoiColor").value,
    HealthStatus: document.getElementById("KoiHealth").value
  };

  const endpoint = data.FishID
    ? "../../backend/api/customer/kois/edit.php"
    : "../../backend/api/customer/kois/add.php";

  try {
    const res = await fetch(endpoint, {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify(data)
    });

    const result = await res.json();
    console.log("Save koi result:", result);

    if (result.status === "success" || result.success) {
      alert("✅ Lưu cá thành công!");
      koiModal.hide();
      loadKois();
    } else {
      alert("❌ Lỗi: " + (result.message || "Không xác định"));
    }
  } catch (error) {
    console.error("Lỗi khi lưu cá:", error);
    alert("Không thể kết nối máy chủ!");
  }
}

// ================== XÓA ==================
async function deleteKoi(id) {
  if (!confirm("Bạn có chắc muốn xóa cá này?")) return;

  try {
    const res = await fetch(`../../backend/api/customer/kois/delete.php?FishID=${id}`);
    const result = await res.json();

    if (result.status === "success" || result.success) {
      alert("✅ Đã xóa cá!");
      loadKois();
    } else {
      alert("❌ Xóa thất bại: " + (result.message || ""));
    }
  } catch (error) {
    console.error("Lỗi khi xóa cá:", error);
    alert("Không thể kết nối đến máy chủ!");
  }
}
