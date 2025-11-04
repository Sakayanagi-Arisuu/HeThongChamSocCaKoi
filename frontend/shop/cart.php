<?php
if (session_status() === PHP_SESSION_NONE) session_start();
require_once '../../includes/db.php';

$username = $_SESSION['username'] ?? null;
if (!$username) {
  header('Location: /HeThongChamSocCaKoi/frontend/account/login.php');
  exit;
}

// ✅ Lấy thông tin người dùng
$user_stmt = $conn->prepare("SELECT UserID, FullName, Phone, Address FROM Users WHERE Username=?");
$user_stmt->bind_param("s", $username);
$user_stmt->execute();
$user = $user_stmt->get_result()->fetch_assoc();
$uid = $user['UserID'];

// ✅ Lấy thông tin giỏ hàng
$stmt = $conn->prepare("
  SELECT c.CartID, c.ProductID, c.Quantity, p.Name, p.Price, p.ImageURL, p.Stock
  FROM Cart c
  JOIN Product p ON c.ProductID = p.ProductID
  WHERE c.UserID = ?
");
$stmt->bind_param("i", $uid);
$stmt->execute();
$result = $stmt->get_result();
$cart_items = $result->fetch_all(MYSQLI_ASSOC);

// ✅ Tính tổng tiền
$total_amount = 0;
foreach ($cart_items as $item) {
  $total_amount += $item['Price'] * $item['Quantity'];
}
?>
<!DOCTYPE html>
<html lang="vi">
<head>
<meta charset="UTF-8">
<title>Giỏ hàng - KoiLover</title>
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<link rel="stylesheet" href="/HeThongChamSocCaKoi/assets/css/shop/cart.css">
<style>
/* (Giữ nguyên toàn bộ CSS bạn đã gửi trước — tôi lược bỏ để gọn) */
</style>
</head>
<body>
<?php include '../../includes/header.php'; ?>

<div class="cart-container">
<h2>🛒 Giỏ hàng của bạn</h2>

<?php if (empty($cart_items)): ?>
  <div class="empty-cart">
    <img src="https://img.icons8.com/clouds/300/shopping-cart.png" alt="Empty cart">
    <p>Giỏ hàng của bạn đang trống. <a href="/HeThongChamSocCaKoi/frontend/shop/products.php">Mua sắm ngay →</a></p>
  </div>
<?php else: ?>
  <table class="cart-table">
    <tr>
      <th>Ảnh</th><th>Tên sản phẩm</th><th>Giá</th><th>Số lượng</th><th>Tổng</th><th>Hành động</th>
    </tr>
    <?php foreach ($cart_items as $item): ?>
    <tr>
      <td><img src="<?= htmlspecialchars($item['ImageURL'] ?: '/HeThongChamSocCaKoi/assets/images/default_product.png') ?>"></td>
      <td><?= htmlspecialchars($item['Name']) ?></td>
      <td><?= number_format($item['Price'],0,',','.') ?> đ</td>
      <td>
        <div class="qty-control" data-cartid="<?= $item['CartID'] ?>" data-stock="<?= $item['Stock'] ?>">
          <button type="button" class="qty-btn minus">−</button>
          <input type="number" class="quantity-input" value="<?= $item['Quantity'] ?>" min="1" max="<?= $item['Stock'] ?>">
          <button type="button" class="qty-btn plus">+</button>
        </div>
      </td>
      <td><?= number_format($item['Price'] * $item['Quantity'],0,',','.') ?> đ</td>
      <td><a href="/HeThongChamSocCaKoi/backend/api/shop/remove_from_cart.php?id=<?= $item['CartID'] ?>" class="btn btn-danger">Xóa</a></td>
    </tr>
    <?php endforeach; ?>
  </table>
  <div class="cart-summary">Tổng cộng: <span><?= number_format($total_amount,0,',','.') ?> đ</span></div>
  <div class="checkout-section"><button type="button" class="checkout-btn" onclick="confirmShippingInfo()">Tiến hành đặt hàng</button></div>
<?php endif; ?>
</div>

<!-- ✅ Modals -->
<div id="confirm-info-modal">
  <div class="modal-content">
    <button class="close-btn" onclick="closeConfirmModal()">&times;</button>
    <h3>📦 Xác nhận thông tin giao hàng</h3>
    <label>Họ tên</label><input type="text" id="userFullName" value="<?= htmlspecialchars($user['FullName'] ?? '') ?>" readonly>
    <label>Số điện thoại</label><input type="text" id="userPhone" value="<?= htmlspecialchars($user['Phone'] ?? '') ?>" placeholder="Nhập SĐT...">
    <label>Địa chỉ nhận hàng</label><input type="text" id="userAddress" value="<?= htmlspecialchars($user['Address'] ?? '') ?>" placeholder="Nhập địa chỉ...">
    <div class="modal-actions"><button class="btn" onclick="saveUserInfo()">Xác nhận</button></div>
  </div>
</div>

<div id="payment-method-modal">
  <div class="modal-content">
    <button class="close-btn" onclick="closePaymentModal()">&times;</button>
    <h3>💳 Chọn phương thức thanh toán</h3>
    <label><b>Phương thức:</b></label>
    <select id="pay-method">
      <option value="vietqr">💰 VietQR (PayOS)</option>
      <option value="vnpay">💳 VNPay (test)</option>
    </select>
    <div class="modal-actions"><button class="btn primary" onclick="confirmCheckout()">Thanh toán</button></div>
  </div>
</div>

<div id="global-loading"><div class="spinner-container"><div class="spinner"></div><div class="logo-text">Koi<span>Lover</span></div></div></div>
<div id="toast-stack" class="toast-stack"></div>

<?php include '../../includes/footer.php'; ?>

<script>
function toast(message, type='success'){
  const stack=document.getElementById('toast-stack');
  const item=document.createElement('div');
  item.className=`toast ${type}`;
  item.innerHTML=`<i>${type==='success'?'✅':type==='error'?'❌':'⚠️'}</i><span>${message}</span>`;
  stack.appendChild(item);
  setTimeout(()=>item.remove(),3200);
}
function confirmShippingInfo(){document.getElementById("confirm-info-modal").style.display="flex";}
function closeConfirmModal(){document.getElementById("confirm-info-modal").style.display="none";}
function closePaymentModal(){document.getElementById("payment-method-modal").style.display="none";}

function saveUserInfo(){
  const phone=document.getElementById('userPhone').value.trim();
  const address=document.getElementById('userAddress').value.trim();
  if(!phone||!address){toast('⚠️ Vui lòng nhập đầy đủ SĐT và địa chỉ!','warn');return;}
  const loader=document.getElementById("global-loading");
  loader.classList.add("show");
  fetch("/HeThongChamSocCaKoi/backend/api/users/profile/update_info.php",{
    method:"POST",headers:{"Content-Type":"application/json"},
    body:JSON.stringify({Phone:phone,Address:address})
  })
  .then(r=>r.json())
  .then(res=>{
    loader.classList.remove("show");
    if(res.success){
      closeConfirmModal();
      toast("✅ Thông tin cập nhật, chọn phương thức thanh toán","success");
      document.getElementById("payment-method-modal").style.display="flex";
    } else toast("❌ "+(res.error||"Không thể cập nhật thông tin"),"error");
  })
  .catch(()=>{loader.classList.remove("show");toast("❌ Lỗi kết nối máy chủ","error");});
}

// ✅ NEW: tạo đơn hàng từ giỏ hàng rồi thanh toán
async function confirmCheckout(){
  const method=document.getElementById("pay-method").value;
  const loader=document.getElementById("global-loading");
  loader.classList.add("show");

  try {
    const res = await fetch("/HeThongChamSocCaKoi/backend/api/shop/create_order_from_cart.php", {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({ PaymentMethod: method })
    });
    const data = await res.json();

    loader.classList.remove("show");

    if(!data.success){
      toast(data.error || "Không thể tạo đơn hàng", "error");
      return;
    }

    const { order_id, total_amount } = data;
    toast("✅ Đơn hàng đã tạo, đang chuyển sang thanh toán...", "success");
    setTimeout(() => {
      window.location.href = `/HeThongChamSocCaKoi/backend/api/payment/create_payment.php?amount=${total_amount}&orderId=${order_id}&payment_method=${method}`;
    }, 1000);
  } catch {
    loader.classList.remove("show");
    toast("❌ Lỗi kết nối máy chủ", "error");
  }
}

// ===== Cập nhật số lượng giỏ hàng =====
document.addEventListener("DOMContentLoaded",()=>{
  const qtyControls=document.querySelectorAll(".qty-control");
  qtyControls.forEach(ctrl=>{
    const input=ctrl.querySelector(".quantity-input");
    const cartId=ctrl.dataset.cartid;
    const maxStock=parseInt(ctrl.dataset.stock);
    ctrl.querySelector(".minus").addEventListener("click",()=>changeQty(input,cartId,-1,maxStock));
    ctrl.querySelector(".plus").addEventListener("click",()=>changeQty(input,cartId,1,maxStock));
    input.addEventListener("input",debounce(()=>updateQty(input,cartId,maxStock),400));
  });
  function changeQty(input,id,delta,max){
    let val=parseInt(input.value)||1; val=Math.min(Math.max(val+delta,1),max);
    input.value=val; updateQty(input,id,max);
  }
  function updateQty(input,id,max){
    const qty=Math.min(parseInt(input.value)||1,max);
    const loading=document.getElementById("global-loading");
    loading.classList.add("show");
    fetch("/HeThongChamSocCaKoi/backend/api/shop/update_cart.php",{
      method:"POST",body:new URLSearchParams({[`quantities[${id}]`]:qty})
    })
    .then(r=>r.json())
    .then(res=>{
      loading.classList.remove("show");
      if(res.success){
        const row=input.closest("tr");
        const price=parseInt(row.querySelector("td:nth-child(3)").textContent.replace(/\D/g,""));
        const totalCell=row.querySelector("td:nth-child(5)");
        const newTotal=price*qty;
        totalCell.textContent=newTotal.toLocaleString("vi-VN")+" đ";
        totalCell.classList.add("updated");
        setTimeout(()=>totalCell.classList.remove("updated"),800);
        updateCartTotal();
      } else toast("❌ "+(res.error||"Không thể cập nhật giỏ hàng"),"error");
    })
    .catch(()=>{loading.classList.remove("show");toast("❌ Lỗi kết nối máy chủ","error");});
  }
  function updateCartTotal(){
    let total=0;
    document.querySelectorAll(".cart-table tr").forEach(tr=>{
      const t=tr.querySelector("td:nth-child(5)");
      if(t) total+=parseInt(t.textContent.replace(/\D/g,""))||0;
    });
    document.querySelector(".cart-summary span").textContent=total.toLocaleString("vi-VN")+" đ";
  }
  function debounce(fn,delay){let t;return(...args)=>{clearTimeout(t);t=setTimeout(()=>fn(...args),delay);};}
});
</script>
</body>
</html>
