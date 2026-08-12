<?php
if (session_status() === PHP_SESSION_NONE) session_start();
require_once '../../../includes/db.php';
require_once '../../../includes/check_login.php';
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
  SELECT
    c.CartID,
    c.ProductID,
    c.VariantID,
    c.Quantity,
    p.Name,
    COALESCE(pv.Price, p.Price) AS Price,
    COALESCE(pv.ImageURL, p.ImageURL) AS ImageURL,
    COALESCE(pv.Stock, p.Stock) AS Stock,
    pv.VariantName,
    pv.SKU
  FROM Cart c
  JOIN Product p ON c.ProductID = p.ProductID
  LEFT JOIN ProductVariant pv ON pv.VariantID = c.VariantID AND pv.ProductID = c.ProductID AND pv.Status = 'active'
  WHERE c.UserID = ?
");
$stmt->bind_param("i", $uid);
$stmt->execute();
$result = $stmt->get_result();
$cart_items = $result->fetch_all(MYSQLI_ASSOC);

// [START] FIX: Kiểm tra, điều chỉnh hiển thị VÀ CẬP NHẬT CSDL ngay lập tức
$total_amount = 0;
$adjusted_items = []; // Lưu các sản phẩm bị điều chỉnh số lượng

// Chuẩn bị câu lệnh update một lần bên ngoài vòng lặp để tối ưu hiệu suất
$update_cart_stmt = $conn->prepare("UPDATE Cart SET Quantity = ? WHERE CartID = ?");

foreach ($cart_items as $key => $item) {
  $stock = (int)$item['Stock'];
  $quantity = (int)$item['Quantity'];
  $cart_id = (int)$item['CartID'];
  $name = htmlspecialchars($item['Name']);

  // Nếu số lượng trong giỏ lớn hơn tồn kho
  if ($quantity > $stock) {
    // 1. Cập nhật mảng hiển thị (visual)
    $cart_items[$key]['Quantity'] = $stock; 
    
    // 2. CẬP NHẬT TRỰC TIẾP VÀO CSDL (Database Update)
    $update_cart_stmt->bind_param("ii", $stock, $cart_id);
    $update_cart_stmt->execute();

    // 3. Ghi nhận sản phẩm bị điều chỉnh để báo Toast
    $adjusted_items[] = $name;
  }
  
  // Tính tổng tiền dựa trên số lượng MỚI (đã điều chỉnh)
  $total_amount += $cart_items[$key]['Price'] * $cart_items[$key]['Quantity'];
}
$update_cart_stmt->close(); // Đóng statement sau khi lặp xong
// [END] FIX

// helper ảnh
function normalize_img($url) {
  if (!$url) return '/HeThongChamSocCaKoi/assets/images/default_product.png';
  $url = trim($url);
  if (strpos($url, 'http://') === 0 || strpos(strtoupper($url), 'HTTPS://') === 0) return $url;
  return '/' . ltrim($url, '/');
}

// Biến JSON để truyền thông tin sản phẩm bị điều chỉnh cho JS
$adjusted_items_json = json_encode($adjusted_items);
$cart_item_count = count($cart_items);
$cart_total_quantity = array_sum(array_map(static fn($item) => (int)($item['Quantity'] ?? 0), $cart_items));
$cart_available_count = count(array_filter($cart_items, static fn($item) => (int)($item['Stock'] ?? 0) > 0));
?>
<!DOCTYPE html>
<html lang="vi">
<head>
<meta charset="UTF-8">
<title>Giỏ hàng - KoiCareS</title>
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<link rel="stylesheet" href="/HeThongChamSocCaKoi/assets/css/shop/cart.css">
<link rel="stylesheet" href="/HeThongChamSocCaKoi/assets/css/shop/customer-commerce.css?v=<?= filemtime(__DIR__ . '/../../../assets/css/shop/customer-commerce.css') ?>">
<link rel="stylesheet" href="/HeThongChamSocCaKoi/assets/css/shop/customer-flow.css?v=<?= filemtime(__DIR__ . '/../../../assets/css/shop/customer-flow.css') ?>">
<!-- Thêm Lucide Icons CDN -->
<script src="https://unpkg.com/lucide@latest"></script>
</head>
<body>
<?php include '../../../includes/header.php'; ?>

<nav class="flow-quick-nav" aria-label="Điều hướng mua sắm cá nhân">
  <a class="flow-home-link" href="/HeThongChamSocCaKoi/frontend/customer/shopping/products.php"><i class="fas fa-arrow-left"></i> Tiếp tục mua sắm</a>
  <div class="flow-nav-group">
    <a href="/HeThongChamSocCaKoi/frontend/customer/shopping/wishlist.php"><i class="far fa-heart"></i> Yêu thích</a>
    <a class="active" href="/HeThongChamSocCaKoi/frontend/customer/shopping/cart.php"><i class="fas fa-cart-shopping"></i> Giỏ hàng</a>
    <a href="/HeThongChamSocCaKoi/frontend/customer/shopping/orders.php"><i class="fas fa-box"></i> Đơn mua</a>
  </div>
</nav>

<div class="cart-page">
  <div class="cart-page-inner">
    <h2 class="cart-title">Giỏ hàng của bạn</h2>

    <section class="cart-flow-overview" aria-label="Tổng quan giỏ hàng">
      <div>
        <span class="cart-flow-kicker">Chuẩn bị đặt hàng</span>
        <h1>Chọn đúng món, xác nhận nhanh, theo dõi rõ ràng.</h1>
        <p>KoiCareS giữ nguyên các sản phẩm bạn đã chọn, sau đó chuyển sang bước xác nhận thông tin nhận hàng và thanh toán.</p>
      </div>
      <div class="cart-flow-steps" aria-label="Các bước thanh toán">
        <span><i class="fas fa-check"></i> Chọn sản phẩm</span>
        <span><i class="fas fa-user-check"></i> Xác nhận thông tin</span>
        <span><i class="fas fa-shield-alt"></i> Thanh toán an toàn</span>
      </div>
    </section>

    <div class="flow-stat-grid cart-stat-grid" aria-label="Tóm tắt giỏ hàng">
      <div class="flow-stat-card">
        <span>Dòng sản phẩm</span>
        <strong><?= number_format($cart_item_count, 0, ',', '.') ?></strong>
        <small>Đang nằm trong giỏ</small>
      </div>
      <div class="flow-stat-card">
        <span>Tổng số lượng</span>
        <strong><?= number_format($cart_total_quantity, 0, ',', '.') ?></strong>
        <small>Tính theo từng biến thể</small>
      </div>
      <div class="flow-stat-card">
        <span>Có thể mua</span>
        <strong><?= number_format($cart_available_count, 0, ',', '.') ?></strong>
        <small>Còn hàng tại thời điểm kiểm tra</small>
      </div>
    </div>

    <?php if (empty($cart_items)): ?>
      <div class="empty-cart" style="text-align: center;">
        <img src="https://img.icons8.com/clouds/300/shopping-cart.png" alt="Empty cart" style="max-width: 150px; margin: 20px auto;">
        <p>Giỏ hàng của bạn đang trống.</p>
        <a href="/HeThongChamSocCaKoi/frontend/customer/shopping/products.php" class="btn primary">Tiếp tục mua sắm</a>
      </div>
    <?php else: ?>

      <div class="cart-main-layout">
        <!-- Bên trái: danh sách sản phẩm -->
        <div class="cart-left">
          <div class="cart-header-row">
            <span class="ch-select">
              <input type="checkbox" id="cart-select-all" checked aria-label="Chọn tất cả sản phẩm">
            </span>
            <span class="ch-product">Sản phẩm</span>
            <span class="ch-price">Đơn giá</span>
            <span class="ch-qty">Số lượng</span>
            <span class="ch-subtotal">Thành tiền</span>
            <span class="ch-action">Thao tác</span>
          </div>

          <?php foreach ($cart_items as $item): 
            $quantity_display = (int)$item['Quantity'];
            $stock_display = (int)$item['Stock'];
            $lineTotal = $item['Price'] * $quantity_display;
            $img = normalize_img($item['ImageURL']);
          ?>
          <div class="cart-item-row" data-cartid="<?= $item['CartID'] ?>">
            <div class="ci-select">
              <input type="checkbox"
                     class="cart-select"
                     value="<?= (int)$item['CartID'] ?>"
                     <?= $stock_display > 0 ? 'checked' : 'disabled' ?>
                     aria-label="Chọn sản phẩm <?= htmlspecialchars($item['Name']) ?>">
            </div>
            <div class="ci-product">
              <a href="/HeThongChamSocCaKoi/frontend/customer/shopping/product_detail.php?id=<?= $item['ProductID'] ?>" class="ci-thumb">
                <img src="<?= htmlspecialchars($img) ?>" alt="<?= htmlspecialchars($item['Name']) ?>" loading="lazy" decoding="async" onerror="this.onerror=null; this.src='/HeThongChamSocCaKoi/assets/images/default_product.png';">
              </a>
              <div class="ci-info">
                <a href="/HeThongChamSocCaKoi/frontend/customer/shopping/product_detail.php?id=<?= $item['ProductID'] ?>" class="ci-name">
                  <?= htmlspecialchars($item['Name']) ?>
                </a>
                <?php if (!empty($item['VariantName'])): ?>
                  <div class="ci-variant">
                    Phân loại: <?= htmlspecialchars($item['VariantName']) ?>
                    <?php if (!empty($item['SKU'])): ?>
                      · SKU: <?= htmlspecialchars($item['SKU']) ?>
                    <?php endif; ?>
                  </div>
                <?php endif; ?>
                <div class="ci-meta">
                  Kho: <?= $stock_display ?>
                  <?php if ($stock_display <= 5 && $stock_display > 0): ?>
                    <span class="low-stock">Sắp hết hàng</span>
                  <?php elseif ($stock_display === 0): ?>
                    <span class="out-of-stock">Hết hàng</span>
                  <?php endif; ?>
                </div>
              </div>
            </div>

            <div class="ci-price" data-price="<?= (int)$item['Price'] ?>">
              <?= number_format($item['Price'],0,',','.') ?> đ
            </div>

            <div class="ci-qty">
              <?php if ($stock_display > 0): ?>
              <div class="qty-control" data-cartid="<?= $item['CartID'] ?>" data-stock="<?= $stock_display ?>" data-product-name="<?= htmlspecialchars($item['Name']) ?>">
                <button type="button" class="qty-btn minus" title="Giảm số lượng" <?= $quantity_display <= 1 ? 'disabled' : '' ?>>−</button>
                <input type="number"
                       class="quantity-input"
                       value="<?= $quantity_display ?>"
                       min="1"
                       max="<?= $stock_display ?>"
                       >
                <!-- FIX 1: Loại bỏ 'disabled' khỏi nút Plus để cho phép sự kiện click được gọi và hiển thị Toast -->
                <button type="button" class="qty-btn plus" title="Tăng số lượng">+</button>
              </div>
              <?php else: ?>
                <span class="text-rose-500 font-semibold">Hết hàng</span>
              <?php endif; ?>
            </div>

            <div class="ci-subtotal">
              <?= number_format($lineTotal,0,',','.') ?> đ
            </div>

            <div class="ci-action">
              <button type="button"
                    class="ci-remove-btn"
                    onclick="confirmRemoveItem(event, <?= $item['CartID'] ?>)">
                <i data-lucide="trash-2" class="w-3 h-3"></i>
                Xóa
              </button>
            </div>
          </div>
          <?php endforeach; ?>
        </div>

        <!-- Bên phải: tóm tắt đơn hàng -->
        <div class="cart-right">
          <div class="cart-summary-card">
            <h3>Thông tin đơn hàng</h3>

            <div class="summary-row">
              <span>Đã chọn</span>
              <span id="summary-selected-count">0 sản phẩm</span>
            </div>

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
              Đơn hàng sẽ được tạo và chuyển sang trang <strong>Xác nhận</strong> để bạn chọn phương thức thanh toán.
            </p>

            <button type="button" class="checkout-btn" onclick="startCheckoutProcess()" 
              <?= $total_amount <= 0 ? 'disabled' : '' // Vô hiệu hóa nút nếu tổng tiền = 0 ?>>
              Thanh toán sản phẩm đã chọn
            </button>
            <?php if ($total_amount <= 0): ?>
              <p class="text-rose-500 text-sm mt-2 text-center" id="out-of-stock-checkout-msg">Giỏ hàng rỗng hoặc tất cả sản phẩm đã hết hàng, không thể đặt hàng.</p>
            <?php endif; ?>

            <button type="button" class="bulk-delete-btn" onclick="removeSelectedItems()">
              Xóa sản phẩm đã chọn
            </button>
          </div>
        </div>
      </div>

    <?php endif; ?>
  </div>

  <!-- Toast (đồng bộ với products.php) -->
  <div id="toast-stack" class="toast-stack"></div>
</div>

<!-- ✅ Modal xác nhận xóa sản phẩm -->
<div id="remove-confirm-modal" class="modal-overlay">
    <div class="modal-box max-w-sm">
      <button class="close-btn" onclick="closeRemoveModal()">&times;</button>
      <h3 class="text-rose-500">Xác nhận xóa</h3>
      <p id="remove-confirm-message" class="text-center text-slate-600 mb-6">
        Bạn có chắc chắn muốn xóa sản phẩm này khỏi giỏ hàng?
      </p>
      <div class="modal-actions justify-center">
        <button class="btn bg-slate-200 text-slate-700 hover:bg-slate-300 transition-colors" onclick="closeRemoveModal()">Hủy</button>
        <button class="btn bg-rose-500 text-white hover:bg-rose-600 transition-colors" onclick="performConfirmedRemoval()">Xóa</button>
      </div>
    </div>
</div>


<!-- ✅ Loading overlay -->
<div id="global-loading">
  <div class="spinner-container">
    <div class="spinner"></div>
    <div class="logo-text">KoiCare<span>S</span></div>
  </div>
</div>

<?php include '../../../includes/footer.php'; ?>

<script>
// Biến lưu CartID cần xóa
let cartIdToRemove = null;
let selectedCartIdsToRemove = [];

// Biến lưu danh sách các sản phẩm bị điều chỉnh số lượng
const adjustedItems = <?php echo $adjusted_items_json; ?>;

// Khởi tạo Lucide Icons khi DOM đã tải xong
document.addEventListener("DOMContentLoaded", () => {
  if (window.lucide) window.lucide.createIcons();
  
  // ✅ HIỂN THỊ CẢNH BÁO NẾU SỐ LƯỢNG BỊ ĐIỀU CHỈNH (Tối ưu nội dung)
  if (adjustedItems && adjustedItems.length > 0) {
    // Tối ưu thông báo: chỉ cần thông báo đã điều chỉnh, không cần lặp lại "đã được điều chỉnh về mức tồn kho tối đa"
    let message = "Lưu ý: Số lượng các sản phẩm sau (" + adjustedItems.join(", ") + ") đã được điều chỉnh về mức tồn kho tối đa.";
    toast(message, "warn");
  }
});

// ===== Toast (Đồng bộ với products.js) =====
function toast(message, type = 'success') {
    let stack = document.getElementById('toast-stack');
    if (!stack) return; 

    const colors = {
      success: 'border-l-emerald-500 text-emerald-800',
      error: 'border-l-rose-500 text-rose-800',
      warn: 'border-l-amber-500 text-amber-800'
    };
    
    const icon = type === 'success' ? 'check-circle' : type === 'error' ? 'x-circle' : 'alert-triangle';
    const colorClass = colors[type] || colors.success;

    const item = document.createElement('div');
    item.className = `toast show ${type}`;
    item.innerHTML = `
      <i data-lucide="${icon}" class="w-5 h-5"></i>
      <span class="toast-message">${message}</span>
      <button onclick="this.closest('.toast').remove()" class="ml-auto text-slate-400 hover:text-slate-600"><i data-lucide="x" class="w-3 h-3"></i></button>
    `;

    stack.appendChild(item);
    if(window.lucide) window.lucide.createIcons();

    setTimeout(() => {
      item.classList.remove('show');
    }, 6000); // Tăng thời gian hiển thị cho cảnh báo dài
    setTimeout(() => item.remove(), 6500);
}

// ===== Logic Xóa sản phẩm (Giữ nguyên) =====
function confirmRemoveItem(event, cartId) {
    event.preventDefault(); // Ngăn chặn hành vi mặc định của thẻ <a>
    cartIdToRemove = cartId;
    selectedCartIdsToRemove = [];
    document.getElementById("remove-confirm-message").textContent =
      "Bạn có chắc chắn muốn xóa sản phẩm này khỏi giỏ hàng?";
    const modal = document.getElementById("remove-confirm-modal");
    if (modal) modal.style.display = "flex";
}

function closeRemoveModal() {
    cartIdToRemove = null;
    selectedCartIdsToRemove = [];
    const modal = document.getElementById("remove-confirm-modal");
    if (modal) modal.style.display = "none";
}

function performConfirmedRemoval() {
    if (selectedCartIdsToRemove.length > 0) {
      performRemoveSelectedItems([...selectedCartIdsToRemove]);
      return;
    }
    performRemoveItem();
}

function performRemoveItem() {
    // FIX 1: Kiểm tra kỹ ID trước khi gọi fetch
    const id = parseInt(cartIdToRemove);
    if (isNaN(id) || id <= 0) {
        toast("Lỗi: Không tìm thấy ID sản phẩm hợp lệ để xóa.", "error");
        return;
    }

    closeRemoveModal(); 

    const loader = document.getElementById("global-loading");
    if (loader) loader.classList.add("show");
    
    // FIX 2: Chuyển sang dùng POST với body JSON để truyền ID (đồng bộ với API cập nhật)
    fetch("/HeThongChamSocCaKoi/backend/api/shop/remove_from_cart.php", {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({ cart_id: id }) 
    })
    .then(r => r.json())
    .then(res => {
      if (loader) loader.classList.remove("show");
      if (res.success) {
        toast("Đã xóa sản phẩm khỏi giỏ hàng", "success");
        setTimeout(() => window.location.reload(), 500);
      } else {
        toast(res.error || "Không thể xóa sản phẩm", "error");
      }
    })
    .catch(() => {
      if (loader) loader.classList.remove("show");
      toast("Lỗi kết nối máy chủ khi xóa sản phẩm", "error");
    });
}

function getSelectedCartIds() {
    return Array.from(document.querySelectorAll(".cart-select:checked"))
      .filter(cb => !cb.disabled)
      .map(cb => parseInt(cb.value, 10))
      .filter(id => Number.isInteger(id) && id > 0);
}

function syncSelectAllState() {
    const selectAll = document.getElementById("cart-select-all");
    if (!selectAll) return;

    const enabledBoxes = Array.from(document.querySelectorAll(".cart-select:not(:disabled)"));
    const checkedBoxes = enabledBoxes.filter(cb => cb.checked);

    selectAll.checked = enabledBoxes.length > 0 && checkedBoxes.length === enabledBoxes.length;
    selectAll.indeterminate = checkedBoxes.length > 0 && checkedBoxes.length < enabledBoxes.length;
    selectAll.disabled = enabledBoxes.length === 0;
}

async function removeSelectedItems() {
    const selectedIds = getSelectedCartIds();
    if (selectedIds.length === 0) {
      toast("Vui lòng chọn ít nhất một sản phẩm để xóa.", "warn");
      return;
    }

    cartIdToRemove = null;
    selectedCartIdsToRemove = selectedIds;
    document.getElementById("remove-confirm-message").textContent =
      `Bạn có chắc chắn muốn xóa ${selectedIds.length} sản phẩm đã chọn khỏi giỏ hàng?`;
    document.getElementById("remove-confirm-modal").style.display = "flex";
}

async function performRemoveSelectedItems(selectedIds) {
    closeRemoveModal();
    const loader = document.getElementById("global-loading");
    if (loader) loader.classList.add("show");

    try {
      const res = await fetch("/HeThongChamSocCaKoi/backend/api/shop/remove_from_cart.php", {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify({ cart_ids: selectedIds })
      });
      const data = await res.json();

      if (loader) loader.classList.remove("show");

      if (!data.success) {
        toast(data.error || "Không thể xóa sản phẩm đã chọn", "error");
        return;
      }

      toast(`Đã xóa ${data.deleted_count || selectedIds.length} sản phẩm khỏi giỏ hàng`, "success");
      setTimeout(() => window.location.reload(), 500);
    } catch (err) {
      if (loader) loader.classList.remove("show");
      toast("Lỗi kết nối máy chủ khi xóa sản phẩm đã chọn", "error");
    }
}

// ✅ [CẬP NHẬT] Logic TẠO ĐƠN HÀNG VÀ CHUYỂN HƯỚNG SANG CHECKOUT.PHP
async function startCheckoutProcess(){
  const selectedIds = getSelectedCartIds();
  if (selectedIds.length === 0) {
    toast("Vui lòng chọn ít nhất một sản phẩm để đặt hàng.", "warn");
    return;
  }

  // Kiểm tra tổng tiền lần cuối trước khi đặt hàng
  const currentTotal = parseFloat(document.getElementById("summary-total").textContent.replace(/[^0-9]/g, '')) || 0;
  if (currentTotal <= 0) {
    toast("Giỏ hàng rỗng hoặc tất cả sản phẩm đã hết hàng. Không thể đặt đơn.", "error");
    return;
  }

  const loader = document.getElementById("global-loading");
  if (loader) loader.classList.add("show");
  toast("Đang tạo đơn hàng và chuyển đến trang xác nhận...", "warn");

  try {
    // API tạo đơn hàng từ giỏ hàng (chưa kèm thông tin nhận hàng hay phương thức)
    const res = await fetch("/HeThongChamSocCaKoi/backend/api/shop/create_order_from_cart.php", {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({ cart_ids: selectedIds })
    });
    const data = await res.json();

    if (loader) loader.classList.remove("show");

    if(!data.success){
      toast(data.error || "Không thể tạo đơn hàng. Vui lòng kiểm tra lại giỏ hàng.", "error");
      return;
    }

    const { order_id } = data;
    toast("Đơn hàng tạm thời đã tạo thành công!", "success");
    
    // CHUYỂN HƯỚNG SANG TRANG CHECKOUT ĐỂ XÁC NHẬN VÀ THANH TOÁN
    setTimeout(() => {
      window.location.href =
        `/HeThongChamSocCaKoi/frontend/customer/shopping/checkout.php?order=${order_id}`;
    }, 1000);
    
  } catch(err) {
    if (loader) loader.classList.remove("show");
    console.error(err);
    toast("Lỗi kết nối máy chủ", "error");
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
    // Lấy tên sản phẩm để hiển thị trong Toast
    const productName = ctrl.dataset.productName || "Sản phẩm này"; 

    if (!input) return;

    if (minus) {
      minus.addEventListener("click", () => changeQty(input, cartId, -1, maxStock, plus, minus, productName));
    }
    if (plus) {
      // FIX 1: Thêm productName vào hàm changeQty
      plus.addEventListener("click", () => changeQty(input, cartId, 1, maxStock, plus, minus, productName));
      // FIX 1: Cập nhật trạng thái nút Plus ngay khi load trang
      plus.disabled = (parseInt(input.value) >= maxStock);
    }
    input.addEventListener("blur", () => updateQty(input, cartId, maxStock, plus, minus));
    input.addEventListener("change", () => updateQty(input, cartId, maxStock, plus, minus));
  });

  const selectAll = document.getElementById("cart-select-all");
  const itemCheckboxes = document.querySelectorAll(".cart-select");

  if (selectAll) {
    selectAll.addEventListener("change", () => {
      itemCheckboxes.forEach(cb => {
        if (!cb.disabled) cb.checked = selectAll.checked;
      });
      syncSelectAllState();
      updateCartTotal();
    });
  }

  itemCheckboxes.forEach(cb => {
    cb.addEventListener("change", () => {
      syncSelectAllState();
      updateCartTotal();
    });
  });

  syncSelectAllState();
  updateCartTotal();

  function changeQty(input, cartId, delta, max, plusBtn, minusBtn, productName){
    let val = parseInt(input.value) || 1;
    let newVal = val + delta;
    
    // Nếu cố gắng tăng khi đã đạt tối đa, hiển thị cảnh báo
    if (delta > 0 && val >= max) {
        // Cập nhật thông báo Toast
        toast(`${productName} đã đạt số lượng tối đa mà bạn có thể đặt hàng (${max}).`, "warn");
        // FIX 1: Vô hiệu hóa nút Plus ngay lập tức nếu đã đạt max
        if (plusBtn) plusBtn.disabled = true; 
        return; // Dừng, không thay đổi giá trị và không gọi AJAX
    }

    // Giới hạn giá trị
    newVal = Math.min(Math.max(newVal, 1), max);
    input.value = newVal;
    
    // Cập nhật trạng thái nút
    if (plusBtn) plusBtn.disabled = (newVal >= max);
    if (minusBtn) minusBtn.disabled = (newVal <= 1);
    
    updateQty(input, cartId, max, plusBtn, minusBtn);
  }

  function updateQty(input, cartId, max, plusBtn, minusBtn){
    let qty = parseInt(input.value) || 1;
    
    // Giới hạn giá trị nhập vào
    qty = Math.min(Math.max(qty, 1), max);
    input.value = qty;

    // Cập nhật trạng thái nút sau khi nhập/thay đổi
    if (plusBtn) plusBtn.disabled = (qty >= max);
    if (minusBtn) minusBtn.disabled = (qty <= 1);

    const loading = document.getElementById("global-loading");
    if (loading) loading.classList.add("show");

    if (input.dataset.isUpdating === 'true') {
      if (loading) loading.classList.remove("show");
      return;
    }
    input.dataset.isUpdating = 'true';

    fetch("/HeThongChamSocCaKoi/backend/api/shop/update_cart.php", {
      method:"POST",
      body:new URLSearchParams({[`quantities[${cartId}]`]: qty})
    })
    .then(r=>r.json())
    .then(res=>{
      input.dataset.isUpdating = 'false';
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
        toast(res.error || "Không thể cập nhật giỏ hàng", "error");
        // Tải lại trang để đồng bộ lại số lượng chính xác nhất
        setTimeout(() => window.location.reload(), 1000); 
      }
    })
    .catch(()=>{
      input.dataset.isUpdating = 'false';
      if (loading) loading.classList.remove("show");
      toast("Lỗi kết nối máy chủ","error");
      // Tải lại trang để đồng bộ lại số lượng chính xác nhất
      setTimeout(() => window.location.reload(), 1000);
    });
  }

  function updateCartTotal(){
    let total = 0;
    let selectedCount = 0;
    document.querySelectorAll(".cart-item-row").forEach(row => {
      const selectEl = row.querySelector(".cart-select");
      if (selectEl && (!selectEl.checked || selectEl.disabled)) return;

      const qtyEl = row.querySelector(".quantity-input");
      const priceEl = row.querySelector(".ci-price");
      if (qtyEl && priceEl) {
        const qty = parseInt(qtyEl.value) || 0;
        const price = parseInt(priceEl.getAttribute("data-price") || "0");
        total += qty * price;
        selectedCount += 1;
      }
    });
    
    const subEl = document.getElementById("summary-subtotal");
    const totalEl = document.getElementById("summary-total");
    const selectedCountEl = document.getElementById("summary-selected-count");
    const checkoutBtn = document.querySelector(".checkout-btn");
    const bulkDeleteBtn = document.querySelector(".bulk-delete-btn");
    const outOfStockMsg = document.getElementById("out-of-stock-checkout-msg");

    if (subEl) subEl.textContent = total.toLocaleString("vi-VN") + " đ";
    if (totalEl) totalEl.textContent = total.toLocaleString("vi-VN") + " đ";
    if (selectedCountEl) selectedCountEl.textContent = selectedCount.toLocaleString("vi-VN") + " sản phẩm";
    
    // Cập nhật trạng thái nút Thanh toán
    if (checkoutBtn) {
      if (total <= 0 || selectedCount === 0) {
        checkoutBtn.disabled = true;
        if (outOfStockMsg) outOfStockMsg.style.display = 'block';
      } else {
        checkoutBtn.disabled = false;
        if (outOfStockMsg) outOfStockMsg.style.display = 'none';
      }
    }

    if (bulkDeleteBtn) {
      bulkDeleteBtn.disabled = selectedCount === 0;
    }
  }
});
</script>
</body>
</html>
