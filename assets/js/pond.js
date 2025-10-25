let modal;

document.addEventListener("DOMContentLoaded", () => {
  modal = new bootstrap.Modal(document.getElementById("pondModal"));
  loadPonds();
});

// 🐟 Load danh sách hồ cá
async function loadPonds() {
  try {
    const res = await fetch("../../backend/api/customer/ponds/list.php");
    if (!res.ok) throw new Error("Không thể kết nối API!");
    const data = await res.json();

    const list = document.getElementById("pondList");
    if (!Array.isArray(data)) {
      console.error("Invalid data:", data);
      list.innerHTML = `<tr><td colspan="6">Không có dữ liệu!</td></tr>`;
      return;
    }

    list.innerHTML = data
      .map(
        (p) => `
      <tr>
        <td>${p.PondID}</td>
        <td>${p.Name}</td>
        <td>${p.Volume}</td>
        <td>${p.Description || ""}</td>
        <td>
          ${
            p.ImageURL
              ? `<img src="${p.ImageURL}" alt="Hồ cá" style="width:50px;height:50px;object-fit:cover;border-radius:4px;">`
              : "Chưa có ảnh"
          }
        </td>
        <td>
          <button class="btn btn-sm btn-warning" onclick='editPond(${JSON.stringify(
            p
          )})'>Sửa</button>
          <button class="btn btn-sm btn-danger" onclick="deletePond(${p.PondID})">Xóa</button>
        </td>
      </tr>
    `
      )
      .join("");
  } catch (err) {
    console.error("Load ponds failed:", err);
    alert("Không thể tải danh sách hồ cá!");
  }
}

// 🆕 Hiển thị modal thêm mới
function showAdd() {
  document.getElementById("pondId").value = "";
  document.getElementById("pondName").value = "";
  document.getElementById("pondVolume").value = "";
  document.getElementById("pondDesc").value = "";
  document.getElementById("pondImage").value = "";
  document.getElementById("modalTitle").innerText = "Thêm hồ cá mới";
  modal.show();
}

// ✏️ Chỉnh sửa hồ cá
function editPond(p) {
  document.getElementById("pondId").value = p.PondID;
  document.getElementById("pondName").value = p.Name;
  document.getElementById("pondVolume").value = p.Volume;
  document.getElementById("pondDesc").value = p.Description;
  document.getElementById("pondImage").value = "";
  document.getElementById("modalTitle").innerText = "Chỉnh sửa hồ cá";
  modal.show();
}

// 💾 Lưu hồ cá (thêm hoặc sửa)
async function savePond() {
  const pondId = document.getElementById("pondId").value;

  // ✅ Lấy thông tin người dùng đăng nhập
  const user = JSON.parse(localStorage.getItem("user"));
  const userId = user ? user.id : null; // <-- Dùng "id" đúng với login.php

  if (!userId) {
    alert("Bạn chưa đăng nhập! Vui lòng đăng nhập lại.");
    window.location.href = "../auth/login.html";
    return;
  }

  const formData = new FormData();
  formData.append("PondID", pondId);
  formData.append("UserID", userId);
  formData.append("Name", document.getElementById("pondName").value.trim());
  formData.append("Volume", document.getElementById("pondVolume").value.trim());
  formData.append("Description", document.getElementById("pondDesc").value.trim());

  const fileInput = document.getElementById("pondImage");
  if (fileInput.files.length > 0) {
    formData.append("Image", fileInput.files[0]);
  }

  if (!formData.get("Name") || !formData.get("Volume")) {
    alert("Vui lòng nhập đầy đủ thông tin hồ cá!");
    return;
  }

  const endpoint = pondId ? "edit.php" : "add.php";

  try {
    const res = await fetch(`../../backend/api/customer/ponds/${endpoint}`, {
      method: "POST",
      body: formData,
    });

    const result = await res.json();
    console.log("Save pond result:", result);

    if (result.status === "success" || result.success === true) {
      alert("✅ " + (pondId ? "Cập nhật" : "Thêm") + " hồ cá thành công!");
      setTimeout(() => modal.hide(), 150);
      loadPonds();
    } else {
      alert("❌ Thất bại: " + (result.message || result.err || "Lỗi không xác định"));
    }
  } catch (err) {
    console.error("Save pond failed:", err);
    alert("Không thể lưu hồ cá!");
  }
}

// 🗑️ Xóa hồ cá
async function deletePond(id) {
  if (!confirm("Bạn có chắc chắn muốn xóa hồ cá này?")) return;

  try {
    const res = await fetch(`../../backend/api/customer/ponds/delete.php?id=${id}`);
    const result = await res.json();
    if (result.status === "success" || result.success === true) {
      alert("Đã xóa hồ cá!");
      loadPonds();
    } else {
      alert("Xóa thất bại: " + (result.message || result.err || "Không rõ lỗi"));
    }
  } catch (err) {
    console.error("Delete pond failed:", err);
    alert("Không thể kết nối đến máy chủ!");
  }
}
