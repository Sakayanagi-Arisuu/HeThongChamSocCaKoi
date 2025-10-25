// frontend/js/news.js
let newsModal;

document.addEventListener("DOMContentLoaded", () => {
  newsModal = new bootstrap.Modal(document.getElementById("newsModal"));
  loadNews();
});

// ================== TẢI DANH SÁCH TIN TỨC ==================
async function loadNews() {
  try {
    const res = await fetch("../../backend/customer/news/list.php");
    const list = await res.json();

    document.getElementById("newsList").innerHTML = list
      .map(
        n => `
        <div class="col-md-6 mb-3">
          <div class="card p-3">
            <h5>${n.Title}</h5>
            <p>${n.Content.slice(0, 200)}...</p>
            <p class="text-muted">By ${n.Author} — ${n.PublishedDate}</p>
            <div>
              <button class="btn btn-sm btn-warning" onclick='editNews(${JSON.stringify(
                n
              )})'>Edit</button>
              <button class="btn btn-sm btn-danger" onclick='deleteNews(${n.NewsID})'>Del</button>
            </div>
          </div>
        </div>
      `
      )
      .join("");
  } catch (error) {
    console.error("Lỗi khi tải tin tức:", error);
  }
}

// ================== HIỂN THỊ FORM THÊM ==================
function showAdd() {
  document.getElementById("NewsID").value = "";
  document.getElementById("NewsTitle").value = "";
  document.getElementById("NewsContent").value = "";
  document.getElementById("NewsAuthor").value = "";
  document.getElementById("newsTitle").innerText = "Add News";
  newsModal.show();
}

// ================== CHỈNH SỬA ==================
function editNews(n) {
  document.getElementById("NewsID").value = n.NewsID;
  document.getElementById("NewsTitle").value = n.Title;
  document.getElementById("NewsContent").value = n.Content;
  document.getElementById("NewsAuthor").value = n.Author;
  document.getElementById("newsTitle").innerText = "Edit News";
  newsModal.show();
}

// ================== LƯU LẠI ==================
async function saveNews() {
  const data = {
    NewsID: document.getElementById("NewsID").value,
    Title: document.getElementById("NewsTitle").value,
    Content: document.getElementById("NewsContent").value,
    Author: document.getElementById("NewsAuthor").value
  };

  const endpoint = data.NewsID
    ? "../../backend/customer/news/edit.php"
    : "../../backend/customer/news/add.php";

  try {
    await fetch(endpoint, {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify(data)
    });
    newsModal.hide();
    loadNews();
  } catch (error) {
    console.error("Lỗi khi lưu tin tức:", error);
  }
}

// ================== XÓA ==================
async function deleteNews(id) {
  if (!confirm("Bạn có chắc muốn xóa tin này?")) return;

  try {
    await fetch(`../../backend/customer/news/delete.php?NewsID=${id}`);
    loadNews();
  } catch (error) {
    console.error("Lỗi khi xóa tin:", error);
  }
}
