document.addEventListener("DOMContentLoaded", () => {
    const fileInput = document.getElementById("image-input");
    const fileNameLabel = document.getElementById("file-name");
    const form = document.getElementById("scan-form");
    const submitBtn = document.getElementById("submit-btn");
    const btnSpinner = document.getElementById("btn-spinner");
    const btnText = document.getElementById("btn-text");

    const previewWrapper = document.getElementById("preview-wrapper");
    const previewImage = document.getElementById("preview-image");

    // Khi chọn file
    fileInput.addEventListener("change", () => {
        if (fileInput.files && fileInput.files[0]) {
            const file = fileInput.files[0];
            fileNameLabel.textContent = file.name;

            const reader = new FileReader();
            reader.onload = (e) => {
                previewImage.src = e.target.result;
                previewWrapper.style.display = "block";
            };
            reader.readAsDataURL(file);
        } else {
            fileNameLabel.textContent = "Chưa có ảnh nào được chọn";
            previewWrapper.style.display = "none";
        }
    });

    // Khi submit form
    form.addEventListener("submit", () => {
        submitBtn.disabled = true;
        btnSpinner.style.display = "inline-block";
        btnText.textContent = "Đang phân tích...";
    });

    document.addEventListener("click", function(e) {
    if (e.target.classList.contains("detail-toggle")) {
        const content = e.target.nextElementSibling;
        const isOpen = content.style.display === "block";

        content.style.display = isOpen ? "none" : "block";
        e.target.textContent = isOpen ? "🔽 Xem chi tiết" : "🔼 Thu gọn";
    }
    });

    
});
