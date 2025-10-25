let saltModal;

document.addEventListener("DOMContentLoaded", () => {
  saltModal = new bootstrap.Modal(document.getElementById("saltModal"));
  loadPondOptions();
  loadSalt();
});

// 🐠 Load danh sách hồ cho dropdown
async function loadPondOptions() {
  try {
    const res = await fetch("customer/ponds/pond/list.php");
    if (!res.ok) throw new Error("Không thể tải danh sách hồ cá!");
    const ponds = await res.json();

    document.getElementById("SaltPondID").innerHTML = ponds.map(
      p => `<option value="${p.PondID}">${p.Name}</option>`
    ).join("");
  } catch (err) {
    console.error("Load pond options failed:", err);
    alert("Lỗi khi tải danh sách hồ cá!");
  }
}

// 🧂 Load danh sách tính lượng muối
async function loadSalt() {
  try {
    const res = await fetch("customer/ponds/salt/list.php");
    if (!res.ok) throw new Error("Không thể tải dữ liệu muối!");
    const items = await res.json();

    document.getElementById("saltList").innerHTML = items.map(s => `
      <tr>
        <td>${s.SaltID}</td>
        <td>${s.PondName || s.PondID}</td>
        <td>${s.SaltRequired}</td>
        <td>${s.Note || ""}</td>
        <td>${s.DateCalculated}</td>
        <td>
          <button class="btn btn-sm btn-warning" onclick='editSalt(${JSON.stringify(s)})'>Sửa</button>
          <button class="btn btn-sm btn-danger" onclick="deleteSalt(${s.SaltID})">Xóa</button>
        </td>
      </tr>
    `).join("");
  } catch (err) {
    console.error("Load salt failed:", err);
    alert("Không thể tải danh sách lượng muối!");
  }
}

// ➕ Thêm mới
function showAdd() {
  document.getElementById("SaltID").value = "";
  document.getElementById("SaltRequired").value = "";
  document.getElementById("SaltNote").value = "";
  document.getElementById("saltTitle").innerText = "Thêm lượng muối mới";
  saltModal.show();
}

// ✏️ Sửa
function editSalt(s) {
  document.getElementById("SaltID").value = s.SaltID;
  document.getElementById("SaltPondID").value = s.PondID;
  document.getElementById("SaltRequired").value = s.SaltRequired;
  document.getElementById("SaltNote").value = s.Note;
  document.getElementById("saltTitle").innerText = "Chỉnh sửa lượng muối";
  saltModal.show();
}

// 💾 Lưu (thêm hoặc sửa)
async function saveSalt() {
  const data = {
    SaltID: document.getElementById("SaltID").value,
    PondID: parseInt(document.getElementById("SaltPondID").value || 0),
    SaltRequired: parseFloat(document.getElementById("SaltRequired").value || 0),
    Note: document.getElementById("SaltNote").value.trim()
  };

  if (!data.PondID || !data.SaltRequired) {
    alert("Vui lòng nhập đủ thông tin!");
    return;
  }

  const endpoint = data.SaltID ? "customer/ponds/salt/edit.php" : "customer/ponds/salt/add.php";

  try {
    const res = await fetch(endpoint, {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify(data)
    });
    const result = await res.json();

    if (result.status === "success") {
      alert("✅ " + (data.SaltID ? "Cập nhật" : "Thêm") + " lượng muối thành công!");
      saltModal.hide();
      loadSalt();
    } else {
      alert("❌ Lỗi: " + (result.message || "Không thể lưu dữ liệu!"));
    }
  } catch (err) {
    console.error("Save salt failed:", err);
    alert("Không thể kết nối đến máy chủ!");
  }
}

// 🗑️ Xóa
async function deleteSalt(id) {
  if (!confirm("Bạn có chắc muốn xóa bản ghi này?")) return;

  try {
    const res = await fetch(`customer/ponds/salt/delete.php?SaltID=${id}`);
    const result = await res.json();

    if (result.status === "success") {
      alert("Đã xóa thành công!");
      loadSalt();
    } else {
      alert("Xóa thất bại!");
    }
  } catch (err) {
    console.error("Delete salt failed:", err);
    alert("Không thể kết nối đến máy chủ!");
  }
}
