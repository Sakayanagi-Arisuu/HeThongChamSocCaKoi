// frontend/js/order.js
let orderDetailModal;

document.addEventListener("DOMContentLoaded", () => {
  orderDetailModal = new bootstrap.Modal(document.getElementById("orderDetailModal"));
  loadOrders();
});

// ================== TẢI DANH SÁCH ĐƠN HÀNG ==================
async function loadOrders() {
  try {
    const res = await fetch("../../backend/shop/orders/list.php");
    const orders = await res.json();

    document.getElementById("orderList").innerHTML = orders
      .map(
        o => `
        <tr>
          <td>${o.OrderID}</td>
          <td>${o.CustomerName || o.UserID}</td>
          <td>${o.OrderDate}</td>
          <td>${o.TotalAmount}</td>
          <td>${o.Status}</td>
          <td>
            <button class="btn btn-sm btn-info" onclick="viewOrder(${o.OrderID})">View</button>
          </td>
        </tr>
      `
      )
      .join("");
  } catch (error) {
    console.error("Lỗi khi tải danh sách đơn hàng:", error);
  }
}

// ================== XEM CHI TIẾT ĐƠN HÀNG ==================
async function viewOrder(id) {
  try {
    const res = await fetch(`../../backend/shop/orders/detail.php?OrderID=${id}`);
    const data = await res.json();

    const order = data.Order || {};
    const details = data.Details || [];

    document.getElementById("orderDetailBody").innerHTML = `
      <h5>Order #${order.OrderID || id} — ${order.FullName || order.UserID || "Unknown"}</h5>
      <p>Date: ${order.OrderDate || "N/A"}</p>
      <p>Total: ${order.TotalAmount || 0}</p>
      <table class="table">
        <thead>
          <tr><th>Product</th><th>Qty</th><th>Unit</th></tr>
        </thead>
        <tbody>
          ${details
            .map(
              d =>
                `<tr>
                  <td>${d.ProductName}</td>
                  <td>${d.Quantity}</td>
                  <td>${d.UnitPrice}</td>
                </tr>`
            )
            .join("")}
        </tbody>
      </table>
    `;

    orderDetailModal.show();
  } catch (error) {
    console.error("Lỗi khi xem chi tiết đơn hàng:", error);
  }
}
