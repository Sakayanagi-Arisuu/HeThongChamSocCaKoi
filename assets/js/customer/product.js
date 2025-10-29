let productModal;

document.addEventListener("DOMContentLoaded", () => {
  productModal = new bootstrap.Modal(document.getElementById("productModal"));
  loadCategories();
  loadProducts();
});

// 🧩 Load danh mục
async function loadCategories() {
  try {
    const res = await fetch("shop/category/list.php");
    if (!res.ok) throw new Error("Không thể tải danh mục!");
    const cats = await res.json();

    document.getElementById("ProdCategory").innerHTML = cats.map(c =>
      `<option value="${c.CategoryID}">${c.CategoryName}</option>`
    ).join("");
  } catch (err) {
    console.error(err);
    alert("Lỗi khi tải danh mục!");
  }
}

// 🛍️ Load sản phẩm
async function loadProducts() {
  try {
    const res = await fetch("shop/products/list.php");
    if (!res.ok) throw new Error("Không thể tải danh sách sản phẩm!");
    const items = await res.json();

    document.getElementById("productList").innerHTML = items.map(p => `
      <tr>
        <td>${p.ProductID}</td>
        <td>${p.Name}</td>
        <td>${p.CategoryName || ''}</td>
        <td>${p.Price}</td>
        <td>${p.Stock}</td>
        <td>
          <button class="btn btn-sm btn-warning" onclick='editProduct(${JSON.stringify(p)})'>Sửa</button>
          <button class="btn btn-sm btn-danger" onclick="deleteProduct(${p.ProductID})">Xóa</button>
        </td>
      </tr>
    `).join("");
  } catch (err) {
    console.error(err);
    alert("Không thể tải danh sách sản phẩm!");
  }
}

// ➕ Hiển thị modal thêm
function showAdd() {
  document.getElementById("ProductID").value = "";
  document.getElementById("ProdName").value = "";
  document.getElementById("ProdDesc").value = "";
  document.getElementById("ProdPrice").value = "";
  document.getElementById("ProdStock").value = "";
  document.getElementById("ProdImage").value = "";
  document.getElementById("productTitle").innerText = "Thêm sản phẩm";
  productModal.show();
}

// ✏️ Sửa sản phẩm
function editProduct(p) {
  document.getElementById("ProductID").value = p.ProductID;
  document.getElementById("ProdName").value = p.Name;
  document.getElementById("ProdCategory").value = p.CategoryID;
  document.getElementById("ProdDesc").value = p.Description;
  document.getElementById("ProdPrice").value = p.Price;
  document.getElementById("ProdStock").value = p.Stock;
  document.getElementById("ProdImage").value = p.ImageURL;
  document.getElementById("productTitle").innerText = "Chỉnh sửa sản phẩm";
  productModal.show();
}

// 💾 Lưu sản phẩm (thêm/sửa)
async function saveProduct() {
  const data = {
    ProductID: document.getElementById("ProductID").value,
    CategoryID: parseInt(document.getElementById("ProdCategory").value || 0),
    Name: document.getElementById("ProdName").value.trim(),
    Description: document.getElementById("ProdDesc").value.trim(),
    Price: parseFloat(document.getElementById("ProdPrice").value || 0),
    Stock: parseInt(document.getElementById("ProdStock").value || 0),
    ImageURL: document.getElementById("ProdImage").value.trim()
  };

  if (!data.Name) {
    alert("Vui lòng nhập tên sản phẩm!");
    return;
  }

  const endpoint = data.ProductID ? "shop/products/edit.php" : "shop/products/add.php";

  try {
    const res = await fetch(endpoint, {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify(data)
    });

    const result = await res.json();
    if (result.status === "success") {
      alert("✅ " + (data.ProductID ? "Cập nhật" : "Thêm") + " sản phẩm thành công!");
      productModal.hide();
      loadProducts();
    } else {
      alert("❌ Lỗi: " + (result.message || "Không thể lưu sản phẩm!"));
    }
  } catch (err) {
    console.error("Save product failed:", err);
    alert("Không thể kết nối đến máy chủ!");
  }
}

// 🗑️ Xóa sản phẩm
async function deleteProduct(id) {
  if (!confirm("Bạn có chắc muốn xóa sản phẩm này?")) return;

  try {
    const res = await fetch(`shop/products/delete.php?ProductID=${id}`);
    const result = await res.json();

    if (result.status === "success") {
      alert("Đã xóa sản phẩm!");
      loadProducts();
    } else {
      alert("Xóa thất bại!");
    }
  } catch (err) {
    console.error("Delete product failed:", err);
    alert("Không thể kết nối đến máy chủ!");
  }
}
