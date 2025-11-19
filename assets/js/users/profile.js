document.addEventListener("DOMContentLoaded", () => {
  loadProfile();

  document.getElementById("avatarBtn").onclick = () =>
    document.getElementById("avatarInput").click();
  document.getElementById("avatarInput").onchange = uploadAvatar;
  document.getElementById("passwordForm").onsubmit = changePassword;
});

/* ======= HÀM XỬ LÝ URL AVATAR (Google / Local) ======= */
/* ======= HÀM XỬ LÝ URL AVATAR (Google / Local) ======= */
function resolveAvatarUrl(rawUrl) {
  if (!rawUrl) {
    // Nếu không có avatar -> dùng ảnh mặc định của hệ thống
    return "/HeThongChamSocCaKoi/uploads/avatars/default.png";
  }

  rawUrl = rawUrl.trim();

  // Trường hợp backend trả về dạng "/https://lh3.googleusercontent.com/..."
  if (rawUrl.startsWith("/https://") || rawUrl.startsWith("/http://")) {
    rawUrl = rawUrl.slice(1); // bỏ dấu "/" đầu
  }

  // Nếu là URL tuyệt đối (Google, CDN, vv.)
  if (rawUrl.startsWith("http://") || rawUrl.startsWith("https://")) {
    return rawUrl;
  }

  // Nếu đã là path bắt đầu bằng "/" thì dùng luôn (local)
  if (rawUrl.startsWith("/")) {
    return rawUrl;
  }

  // Còn lại là path tương đối trong hệ thống -> thêm base path
  return "/HeThongChamSocCaKoi/" + rawUrl;
}


/* ======= TOAST FUNCTION ======= */
function showToast(message, type = "success") {
  const toast = document.createElement("div");
  toast.className = `toast ${type}`;
  const icon = type === "success" ? "✅" : type === "error" ? "❌" : "⚠️";
  toast.innerHTML = `<i>${icon}</i> <span>${message}</span>`;
  document.body.appendChild(toast);
  setTimeout(() => toast.remove(), 3500);
}

/* ======= LOAD PROFILE ======= */
function loadProfile() {
  fetch("/HeThongChamSocCaKoi/backend/api/users/profile/get_info.php")
    .then((r) => r.json())
    .then((u) => {
      if (u.error) return showToast(u.error, "error");

      const avatarEl = document.getElementById("profile-avatar");
      avatarEl.src = resolveAvatarUrl(u.AvatarURL) + "?v=" + Date.now();

      const formHTML = `
        <form id="infoForm">
          <label>Tên đăng nhập</label><input type="text" value="${u.Username}" readonly>
          <label>Họ và tên</label><input name="FullName" value="${u.FullName}">
          <label>Số điện thoại</label><input name="Phone" value="${u.Phone || ''}">
          <label>Địa chỉ</label><input name="Address" value="${u.Address || ''}">
          <label>Vai trò</label><input value="${u.Role}" readonly>
          <div class="action-row">
            <button class="btn" type="submit">Lưu thông tin</button>
            <button type="button" class="btn small-btn" onclick="openPasswordModal()">Đổi mật khẩu</button>
          </div>
        </form>`;
      document.getElementById("profile-form").innerHTML = formHTML;
      document.getElementById("infoForm").onsubmit = updateInfo;
    });
}

/* ======= UPDATE INFO ======= */
function updateInfo(e) {
  e.preventDefault();
  const data = Object.fromEntries(new FormData(e.target).entries());
  fetch("/HeThongChamSocCaKoi/backend/api/users/profile/update_info.php", {
    method: "POST",
    body: JSON.stringify(data),
  })
    .then((r) => r.json())
    .then((res) => {
      if (res.success) showToast("Cập nhật thành công!", "success");
      else showToast(res.error || "Lỗi cập nhật", "error");
    });
}

/* ======= UPLOAD AVATAR ======= */
function uploadAvatar() {
  const formData = new FormData(document.getElementById("avatarForm"));
  fetch("/HeThongChamSocCaKoi/backend/api/users/profile/upload_avatar.php", {
    method: "POST",
    body: formData,
  })
    .then((r) => r.json())
    .then((res) => {
      if (res.success) {
        const avatarEl = document.getElementById("profile-avatar");
        avatarEl.src = resolveAvatarUrl(res.avatar) + "?v=" + Date.now();
        showToast("Ảnh đại diện đã được cập nhật!", "success");
      } else showToast(res.error, "error");
    });
}

/* ======= CHANGE PASSWORD ======= */
function changePassword(e) {
  e.preventDefault();
  const data = Object.fromEntries(new FormData(e.target).entries());
  fetch("/HeThongChamSocCaKoi/backend/api/users/profile/change_password.php", {
    method: "POST",
    body: JSON.stringify(data),
  })
    .then((r) => r.json())
    .then((res) => {
      if (res.success) {
        showToast("Đổi mật khẩu thành công!", "success");
        closePasswordModal();
      } else showToast(res.error, "error");
    });
}

/* ======= MODAL ======= */
function openPasswordModal() {
  document.getElementById("password-modal").style.display = "flex";
  document.body.style.overflow = "hidden";
}

function closePasswordModal() {
  document.getElementById("password-modal").style.display = "none";
  document.body.style.overflow = "";
}
