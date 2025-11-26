<?php
if (session_status() === PHP_SESSION_NONE) session_start();
require_once '../../../includes/db.php';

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

// helper ảnh
function normalize_img($url) {
  if (!$url) return '/HeThongChamSocCaKoi/assets/images/default_product.png';
  $url = trim($url);
  if (strpos($url, 'http://') === 0 || strpos($url, 'https://') === 0) return $url;
  return '/' . ltrim($url, '/');
}
?>
<!DOCTYPE html>
<html lang="vi">
<head>
<meta charset="UTF-8">
<title>Giỏ hàng - KoiLover</title>
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<link rel="stylesheet" href="/HeThongChamSocCaKoi/assets/css/shop/cart.css">
</head>
<body>
<?php include '../../../includes/header.php'; ?>

<div class="cart-page">
  <div class="cart-page-inner">
    <h2 class="cart-title">🛒 Giỏ hàng của bạn</h2>

    <?php if (empty($cart_items)): ?>
      <div class="empty-cart">
        <img src="https://img.icons8.com/clouds/300/shopping-cart.png" alt="Empty cart">
        <p>Giỏ hàng của bạn đang trống.</p>
        <a href="/HeThongChamSocCaKoi/frontend/shop/products.php" class="btn primary">Tiếp tục mua sắm</a>
      </div>
    <?php else: ?>

      <div class="cart-main-layout">
        <!-- Bên trái: danh sách sản phẩm -->
        <div class="cart-left">
          <div class="cart-header-row">
            <span class="ch-product">Sản phẩm</span>
            <span class="ch-price">Đơn giá</span>
            <span class="ch-qty">Số lượng</span>
            <span class="ch-subtotal">Thành tiền</span>
            <span class="ch-action">Thao tác</span>
          </div>

          <?php foreach ($cart_items as $item): 
            $lineTotal = $item['Price'] * $item['Quantity'];
            $img = normalize_img($item['ImageURL']);
          ?>
          <div class="cart-item-row">
            <div class="ci-product">
              <a href="/HeThongChamSocCaKoi/frontend/shop/product_detail.php?id=<?= $item['ProductID'] ?>" class="ci-thumb">
                <img src="<?= htmlspecialchars($img) ?>" alt="<?= htmlspecialchars($item['Name']) ?>">
              </a>
              <div class="ci-info">
                <a href="/HeThongChamSocCaKoi/frontend/shop/product_detail.php?id=<?= $item['ProductID'] ?>" class="ci-name">
                  <?= htmlspecialchars($item['Name']) ?>
                </a>
                <div class="ci-meta">
                  Kho: <?= (int)$item['Stock'] ?>
                  <?php if ((int)$item['Stock'] <= 5): ?>
                    <span class="low-stock">Sắp hết hàng</span>
                  <?php endif; ?>
                </div>
              </div>
            </div>

            <div class="ci-price" data-price="<?= (int)$item['Price'] ?>">
              <?= number_format($item['Price'],0,',','.') ?> đ
            </div>

            <div class="ci-qty">
              <div class="qty-control" data-cartid="<?= $item['CartID'] ?>" data-stock="<?= (int)$item['Stock'] ?>">
                <button type="button" class="qty-btn minus">−</button>
                <input type="number"
                       class="quantity-input"
                       value="<?= (int)$item['Quantity'] ?>"
                       min="1"
                       max="<?= (int)$item['Stock'] ?>">
                <button type="button" class="qty-btn plus">+</button>
              </div>
            </div>

            <div class="ci-subtotal">
              <?= number_format($lineTotal,0,',','.') ?> đ
            </div>

            <div class="ci-action">
              <a href="/HeThongChamSocCaKoi/backend/api/shop/remove_from_cart.php?id=<?= $item['CartID'] ?>"
                 class="ci-remove"
                 onclick="return confirm('Xóa sản phẩm này khỏi giỏ hàng?');">
                Xóa
              </a>
            </div>
          </div>
          <?php endforeach; ?>
        </div>

        <!-- Bên phải: tóm tắt đơn hàng -->
        <div class="cart-right">
          <div class="cart-summary-card">
            <h3>Thông tin đơn hàng</h3>

            <div class="summary-row">
              <span>Tạm tính</span>
              <span id="summary-subtotal"><?= number_format($total_amount,0,',','.') ?> đ</span>
            </div>

            <div class="summary-row">
              <span>Phí vận chuyển</span>
              <span class="summary-note">Sẽ được tư vấn sau</span>
            </div>

            <div class="summary-row total">
              <span>Tổng cộng</span>
              <span id="summary-total"><?= number_format($total_amount,0,',','.') ?> đ</span>
            </div>

            <p class="summary-hint">
              Sau khi đặt hàng, KoiCareS sẽ liên hệ xác nhận đơn và tư vấn phí giao hàng phù hợp hồ cá của bạn.
            </p>

            <button type="button" class="checkout-btn" onclick="confirmShippingInfo()">
              Tiến hành đặt hàng
            </button>
          </div>
        </div>
      </div>

    <?php endif; ?>
  </div>

  <!-- Toast -->
  <div id="toast-stack" class="toast-stack"></div>
</div>

<!-- ✅ Modal xác nhận thông tin giao hàng -->
<div id="confirm-info-modal" class="modal-overlay">
  <div class="modal-box">
    <button class="close-btn" onclick="closeConfirmModal()">&times;</button>
    <h3>📦 Xác nhận thông tin giao hàng</h3>

    <label>Họ tên</label>
    <input type="text" id="userFullName" value="<?= htmlspecialchars($user['FullName'] ?? '') ?>" readonly>

    <label>Số điện thoại</label>
    <input type="text" id="userPhone" value="<?= htmlspecialchars($user['Phone'] ?? '') ?>" placeholder="Nhập SĐT...">

    <label>Địa chỉ nhận hàng</label>
    <input type="text" id="userAddress" value="<?= htmlspecialchars($user['Address'] ?? '') ?>" placeholder="Nhập địa chỉ...">

    <div class="modal-actions">
      <button class="btn primary" onclick="saveUserInfo()">Xác nhận</button>
    </div>
  </div>
</div>

<!-- ✅ Modal chọn phương thức thanh toán -->
<div id="payment-method-modal" class="modal-overlay">
  <div class="modal-box">
    <button class="close-btn" onclick="closePaymentModal()">&times;</button>
    <h3>💳 Chọn phương thức thanh toán</h3>

    <label for="pay-method"><b>Phương thức:</b></label>
    <select id="pay-method">
      <option value="vietqr">💰 VietQR (PayOS)</option>
      <option value="vnpay">💳 VNPay (test)</option>
    </select>

    <div class="modal-actions">
      <button class="btn primary" onclick="confirmCheckout()">Thanh toán</button>
    </div>
  </div>
</div>

<!-- ✅ Loading overlay -->
<div id="global-loading">
  <div class="spinner-container">
    <div class="spinner"></div>
    <div class="logo-text">Koi<span>Lover</span></div>
  </div>
</div>

<?php include '../../../includes/footer.php'; ?>

<script>
// ===== Toast gọn, dùng chung =====
function toast(message, type='success'){
  let stack = document.getElementById('toast-stack');
  if (!stack) {
    stack = document.createElement('div');
    stack.id = 'toast-stack';
    stack.className = 'toast-stack';
    document.body.appendChild(stack);
  }
  const item = document.createElement('div');
  item.className = 'toast ' + type;
  item.innerHTML = `<i>${type==='success'?'✅':type==='error'?'❌':'⚠️'}</i><span>${message}</span>`;
  stack.appendChild(item);
  setTimeout(()=>item.classList.add('hide'),2600);
  setTimeout(()=>item.remove(),3200);
}

// ===== Modal giao hàng & thanh toán =====
function confirmShippingInfo(){
  const modal = document.getElementById("confirm-info-modal");
  if (modal) modal.style.display = "flex";
}
function closeConfirmModal(){
  const modal = document.getElementById("confirm-info-modal");
  if (modal) modal.style.display = "none";
}
function closePaymentModal(){
  const modal = document.getElementById("payment-method-modal");
  if (modal) modal.style.display = "none";
}

// Cập nhật thông tin giao hàng (Phone + Address), sau đó mở chọn phương thức thanh toán
function saveUserInfo(){
  const phone   = (document.getElementById('userPhone')?.value || '').trim();
  const address = (document.getElementById('userAddress')?.value || '').trim();

  if (!phone || !address) {
    toast('⚠️ Vui lòng nhập đầy đủ SĐT và địa chỉ!', 'warn');
    return;
  }

  const loader = document.getElementById("global-loading");
  if (loader) loader.classList.add("show");

  fetch("/HeThongChamSocCaKoi/backend/api/users/profile/update_info.php", {
    method:"POST",
    headers:{"Content-Type":"application/json"},
    body:JSON.stringify({Phone:phone,Address:address})
  })
  .then(r=>r.json())
  .then(res=>{
    if (loader) loader.classList.remove("show");
    if(res.success){
      closeConfirmModal();
      toast("✅ Thông tin đã cập nhật. Vui lòng chọn phương thức thanh toán","success");
      const payModal = document.getElementById("payment-method-modal");
      if (payModal) payModal.style.display = "flex";
    } else {
      toast("❌ " + (res.error || "Không thể cập nhật thông tin"),"error");
    }
  })
  .catch(()=>{
    if (loader) loader.classList.remove("show");
    toast("❌ Lỗi kết nối máy chủ","error");
  });
}

// ✅ Tạo đơn hàng từ giỏ hàng và chuyển sang cổng thanh toán
async function confirmCheckout(){
  const method = document.getElementById("pay-method")?.value || "vietqr";
  const loader = document.getElementById("global-loading");
  if (loader) loader.classList.add("show");

  try {
    const res = await fetch("/HeThongChamSocCaKoi/backend/api/shop/create_order_from_cart.php", {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({ PaymentMethod: method })
    });
    const data = await res.json();

    if (loader) loader.classList.remove("show");

    if(!data.success){
      toast(data.error || "Không thể tạo đơn hàng", "error");
      return;
    }

    const { order_id, total_amount } = data;
    toast("✅ Đơn hàng đã tạo, đang chuyển sang thanh toán...", "success");
    setTimeout(() => {
      window.location.href =
        `/HeThongChamSocCaKoi/backend/api/payment/create_payment.php?amount=${total_amount}&orderId=${order_id}&payment_method=${method}`;
    }, 1000);
  } catch {
    if (loader) loader.classList.remove("show");
    toast("❌ Lỗi kết nối máy chủ", "error");
  }
}

// ===== Cập nhật số lượng giỏ hàng (AJAX) =====
document.addEventListener("DOMContentLoaded", () => {
  const qtyControls = document.querySelectorAll(".qty-control");
  qtyControls.forEach(ctrl => {
    const input   = ctrl.querySelector(".quantity-input");
    const minus   = ctrl.querySelector(".qty-btn.minus");
    const plus    = ctrl.querySelector(".qty-btn.plus");
    const cartId  = ctrl.dataset.cartid;
    const maxStock = parseInt(ctrl.dataset.stock || "1");

    if (!input) return;

    if (minus) {
      minus.addEventListener("click", () => changeQty(input, cartId, -1, maxStock));
    }
    if (plus) {
      plus.addEventListener("click", () => changeQty(input, cartId, 1, maxStock));
    }
    input.addEventListener("input", debounce(() => updateQty(input, cartId, maxStock), 400));
  });

  function changeQty(input, cartId, delta, max){
    let val = parseInt(input.value) || 1;
    val = Math.min(Math.max(val + delta, 1), max);
    input.value = val;
    updateQty(input, cartId, max);
  }

  function updateQty(input, cartId, max){
    let qty = parseInt(input.value) || 1;
    qty = Math.min(Math.max(qty, 1), max);
    input.value = qty;

    const loading = document.getElementById("global-loading");
    if (loading) loading.classList.add("show");

    fetch("/HeThongChamSocCaKoi/backend/api/shop/update_cart.php", {
      method:"POST",
      body:new URLSearchParams({[`quantities[${cartId}]`]: qty})
    })
    .then(r=>r.json())
    .then(res=>{
      if (loading) loading.classList.remove("show");
      if(res.success){
        const row = input.closest(".cart-item-row");
        if (row) {
          const priceCell    = row.querySelector(".ci-price");
          const subtotalCell = row.querySelector(".ci-subtotal");
          if (priceCell && subtotalCell) {
            const priceVal = parseInt(priceCell.getAttribute("data-price") || "0");
            const newTotal = priceVal * qty;
            subtotalCell.textContent = newTotal.toLocaleString("vi-VN") + " đ";
            subtotalCell.classList.add("updated");
            setTimeout(()=>subtotalCell.classList.remove("updated"), 800);
          }
        }
        updateCartTotal();
      } else {
        toast("❌ " + (res.error || "Không thể cập nhật giỏ hàng"), "error");
      }
    })
    .catch(()=>{
      if (loading) loading.classList.remove("show");
      toast("❌ Lỗi kết nối máy chủ","error");
    });
  }

  function updateCartTotal(){
    let total = 0;
    document.querySelectorAll(".ci-subtotal").forEach(cell => {
      const v = parseInt(cell.textContent.replace(/\D/g,"")) || 0;
      total += v;
    });
    const subEl = document.getElementById("summary-subtotal");
    const totalEl = document.getElementById("summary-total");
    if (subEl)   subEl.textContent   = total.toLocaleString("vi-VN") + " đ";
    if (totalEl) totalEl.textContent = total.toLocaleString("vi-VN") + " đ";
  }

  function debounce(fn, delay){
    let t;
    return (...args)=>{
      clearTimeout(t);
      t = setTimeout(()=>fn(...args), delay);
    };
  }
});
</script>
</body>
</html>
