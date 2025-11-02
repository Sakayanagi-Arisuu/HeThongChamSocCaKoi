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
<style>
body { font-family: "Segoe UI", Arial, sans-serif; margin: 0; background: #f4f6f8; color: #333; }
a { text-decoration: none; color: #007bff; }

.cart-container {
  max-width: 1100px;
  margin: 40px auto;
  background: #fff;
  padding: 25px 30px;
  border-radius: 12px;
  box-shadow: 0 4px 20px rgba(0,0,0,0.06);
}
h2 { color: #003580; border-bottom: 2px solid #003580; padding-bottom: 10px; margin-bottom: 25px; }

.cart-table { width: 100%; border-collapse: collapse; }
.cart-table th, .cart-table td {
  padding: 14px 10px;
  border-bottom: 1px solid #eaeaea;
  text-align: center;
  vertical-align: middle;
}
.cart-table th { background: #f0f4ff; color: #003580; font-weight: bold; }
.cart-table img { width: 75px; height: 75px; border-radius: 8px; object-fit: cover; }

.btn {
  background: #007bff; color: #fff;
  padding: 8px 14px; border: none; border-radius: 6px;
  cursor: pointer; font-weight: 600; transition: background 0.2s;
}
.btn:hover { background: #0056b3; }
.btn-danger { background: #dc3545; }
.btn-danger:hover { background: #a71d2a; }

.cart-summary {
  text-align: right;
  margin-top: 30px;
  font-size: 18px;
}
.cart-summary span { font-weight: bold; color: #e65100; }

.checkout-section { text-align: right; margin-top: 20px; }
.checkout-btn {
  background: linear-gradient(135deg, #ff6600, #ff9900);
  color: white;
  padding: 12px 26px;
  border: none; border-radius: 8px;
  font-size: 17px; cursor: pointer; font-weight: bold;
  transition: 0.2s;
}
.checkout-btn:hover { opacity: 0.9; transform: translateY(-2px); }

.empty-cart { text-align: center; color: #666; font-size: 18px; padding: 60px 0; }
.empty-cart img { width: 220px; margin-bottom: 20px; }

.qty-control {
  display: inline-flex; align-items: center;
  border: 1px solid #ccc; border-radius: 6px;
  overflow: hidden; width: 110px; justify-content: space-between;
}
.qty-btn {
  width: 32px; height: 32px; border: none; background: #f0f0f0;
  font-size: 18px; cursor: pointer; transition: background 0.2s;
}
.qty-btn:hover { background: #dfe6f0; }
.quantity-input {
  width: 40px; border: none; text-align: center;
  font-weight: 600; font-size: 15px; outline: none;
}

.cart-table td:nth-child(5) { transition: background 0.3s ease; }
.cart-table td.updated { background: #fff8e1; }

/* ✅ Loading overlay logo */
#global-loading {
  position: fixed; inset: 0;
  background: rgba(255,255,255,0.7);
  display: none; align-items: center; justify-content: center;
  z-index: 10000; backdrop-filter: blur(3px);
  opacity: 0; transition: opacity 0.3s ease;
}
#global-loading.show { display: flex; opacity: 1; }
.spinner-container { position: relative; width: 100px; height: 100px; }
.spinner {
  width: 100px; height: 100px;
  border: 6px solid #ddd; border-top-color: #ff6600;
  border-radius: 50%; animation: spin 0.9s linear infinite;
}
.logo-text {
  position: absolute; top: 50%; left: 50%;
  transform: translate(-50%, -50%);
  font-family: "Poppins", "Segoe UI", sans-serif;
  font-weight: 700; font-size: 18px;
  color: #ff6600; letter-spacing: 0.5px; user-select: none;
}
.logo-text span { color: #003580; }
@keyframes spin { to { transform: rotate(360deg); } }

/* ✅ Toast thông báo góc phải trên */
.toast-stack {
  position: fixed;
  top: 25px;         /* 👈 đổi từ bottom -> top */
  right: 25px;       /* giữ nguyên */
  display: flex;
  flex-direction: column;
  gap: 10px;
  z-index: 12000;
}
.toast {
  background: #fff;
  border-left: 6px solid #007bff;
  box-shadow: 0 2px 10px rgba(0,0,0,0.1);
  padding: 10px 14px;
  border-radius: 8px;
  display: flex;
  align-items: center;
  gap: 8px;
  font-size: 15px;
  animation: slideIn 0.3s ease, fadeOut 0.4s ease 2.8s forwards;
}
.toast.success { border-color: #28a745; }
.toast.error { border-color: #dc3545; }
.toast.warn { border-color: #ffc107; }

@keyframes slideIn {
  from { opacity: 0; transform: translateX(60px); }
  to { opacity: 1; transform: translateX(0); }
}
@keyframes fadeOut {
  to { opacity: 0; transform: translateX(60px); }
}


/* Modal */
#confirm-info-modal, #payment-method-modal {
  position: fixed; inset: 0; background: rgba(0,0,0,0.45);
  display: none; align-items: center; justify-content: center; z-index: 9999;
}
#confirm-info-modal .modal-content, #payment-method-modal .modal-content {
  background: #fff; border-radius: 12px;
  padding: 25px 30px; width: 420px; max-width: 95%;
  box-shadow: 0 8px 25px rgba(0,0,0,0.25);
  animation: fadeIn 0.25s ease; position: relative;
}
#confirm-info-modal h3, #payment-method-modal h3 { margin-top: 0; color: #003580; }
label { display: block; margin-top: 10px; font-weight: 600; }
input, select { width: 100%; padding: 8px; border: 1px solid #ccc; border-radius: 6px; margin-top: 4px; }
.modal-actions { text-align: right; margin-top: 20px; }
.close-btn {
  position: absolute; right: 15px; top: 10px;
  border: none; background: #f0f2f5;
  border-radius: 50%; width: 32px; height: 32px;
  font-size: 18px; cursor: pointer;
}
.close-btn:hover { background: #e0e3e8; }
@keyframes fadeIn { from { opacity: 0; transform: translateY(15px); } to { opacity: 1; transform: translateY(0); } }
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

<!-- Modals -->
<div id="confirm-info-modal"><div class="modal-content">
<button class="close-btn" onclick="closeConfirmModal()">&times;</button>
<h3>📦 Xác nhận thông tin giao hàng</h3>
<label>Họ tên</label><input type="text" id="userFullName" value="<?= htmlspecialchars($user['FullName'] ?? '') ?>" readonly>
<label>Số điện thoại</label><input type="text" id="userPhone" value="<?= htmlspecialchars($user['Phone'] ?? '') ?>" placeholder="Nhập SĐT...">
<label>Địa chỉ nhận hàng</label><input type="text" id="userAddress" value="<?= htmlspecialchars($user['Address'] ?? '') ?>" placeholder="Nhập địa chỉ...">
<div class="modal-actions"><button class="btn" onclick="saveUserInfo()">Xác nhận</button></div></div></div>

<div id="payment-method-modal"><div class="modal-content">
<button class="close-btn" onclick="closePaymentModal()">&times;</button>
<h3>💳 Chọn phương thức thanh toán</h3>
<label><b>Phương thức:</b></label>
<select id="pay-method">
  <option value="vietqr">💰 VietQR (PayOS)</option>
  <option value="vnpay">💳 VNPay (test)</option>
</select>
<div class="modal-actions"><button class="btn primary" onclick="confirmCheckout()">Thanh toán</button></div>
</div></div>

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
    if(res.success){
      closeConfirmModal();
      setTimeout(()=>{
        loader.classList.remove("show");
        toast("✅ Thông tin cập nhật, chọn phương thức thanh toán","success");
        document.getElementById("payment-method-modal").style.display="flex";
      },2000);
    } else {
      loader.classList.remove("show");
      toast("❌ "+(res.error||"Không thể cập nhật thông tin"),"error");
    }
  })
  .catch(()=>{
    loader.classList.remove("show");
    toast("❌ Lỗi kết nối máy chủ","error");
  });
}

function confirmCheckout(){
  const method=document.getElementById("pay-method").value;
  closePaymentModal();
  toast("✅ Đang chuyển đến thanh toán...","success");
  setTimeout(()=>{
    window.location.href=`/HeThongChamSocCaKoi/backend/api/payment/create_payment.php?payment_method=${method}`;
  },1200);
}

// ===== Giữ nguyên logic cập nhật giỏ hàng =====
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
