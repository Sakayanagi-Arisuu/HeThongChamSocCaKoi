// assets/js/users/profile.js

// --- MODAL FUNCTIONS (Global scope) ---
function openPasswordModal() {
    const modal = document.getElementById('password-modal'); 
    if(!modal) return;
    modal.style.display = 'flex'; 
    setTimeout(() => modal.classList.add('show'), 10);
}

function closePasswordModal() {
    const modal = document.getElementById('password-modal');
    if(!modal) return;
    modal.classList.remove('show');
    setTimeout(() => {
        modal.style.display = 'none';
    }, 300);
}

document.addEventListener('DOMContentLoaded', function() {
    
    // --- 1. IMAGE PREVIEW LOGIC ---
    // Hàm này hỗ trợ cả việc hiển thị ảnh và ẩn placeholder (nếu có)
    function handleImagePreview(inputId, imgId, placeholderId = null) {
        const input = document.getElementById(inputId);
        if (!input) return;

        input.addEventListener('change', function(e) {
            if (this.files && this.files[0]) {
                const reader = new FileReader();
                
                reader.onload = function(e) {
                    // Cập nhật thẻ img
                    const imgElement = document.getElementById(imgId);
                    if (imgElement) {
                        imgElement.src = e.target.result;
                        imgElement.style.display = 'block';
                    }
                    
                    // Ẩn placeholder div nếu có (dùng cho Cover Photo)
                    if (placeholderId) {
                        const placeholder = document.getElementById(placeholderId);
                        if (placeholder) {
                            placeholder.style.display = 'none';
                        }
                    }
                }
                reader.readAsDataURL(this.files[0]);
            }
        });
    }

    // Kích hoạt listener cho Avatar và Cover
    handleImagePreview('avatarInput', 'previewAvatar');
    handleImagePreview('coverInput', 'previewCover', 'coverPlaceholder');

    // --- Close modal when clicking outside ---
    const modal = document.getElementById('password-modal');
    if (modal) {
        window.addEventListener('click', function(e) {
            if (e.target === modal) {
                closePasswordModal();
            }
        });
    }

    // --- 2. PROFILE UPDATE SUBMIT ---
    const profileForm = document.getElementById('profileForm');
    const saveBtn = document.getElementById('saveProfileBtn');
    const btnSpinner = document.getElementById('btnSpinner');

    if (profileForm) {
        profileForm.addEventListener('submit', function(e) {
            e.preventDefault();
            
            // UI Loading state
            if(saveBtn) {
                saveBtn.disabled = true;
                saveBtn.classList.add('opacity-75', 'cursor-not-allowed');
            }
            if(btnSpinner) btnSpinner.classList.remove('hidden');

            const formData = new FormData(this);

            fetch('/HeThongChamSocCaKoi/backend/api/users/profile/update.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    alert('Cập nhật thành công!'); // Thông báo đơn giản thay vì console.log
                    location.reload(); 
                } else {
                    alert('Lỗi: ' + data.message);
                }
            })
            .catch(error => {
                console.error('Error:', error);
                alert('Có lỗi xảy ra khi kết nối server.');
            })
            .finally(() => {
                if(saveBtn) {
                    saveBtn.disabled = false;
                    saveBtn.classList.remove('opacity-75', 'cursor-not-allowed');
                }
                if(btnSpinner) btnSpinner.classList.add('hidden');
            });
        });
    }

    // --- 3. PASSWORD CHANGE SUBMIT ---
    const passwordForm = document.getElementById('passwordForm');
    if (passwordForm) {
        passwordForm.addEventListener('submit', function(e) {
            e.preventDefault();
            const formData = new FormData(this);

            if (formData.get('new_password') !== formData.get('confirm_password')) {
                alert('Mật khẩu xác nhận không khớp!');
                return;
            }

            fetch('/HeThongChamSocCaKoi/backend/api/users/profile/change_password.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    alert(data.message);
                    closePasswordModal();
                    passwordForm.reset();
                } else {
                    alert('Lỗi: ' + data.message);
                }
            })
            .catch(error => {
                console.error('Error:', error);
                alert('Có lỗi xảy ra.');
            });
        });
    }
});