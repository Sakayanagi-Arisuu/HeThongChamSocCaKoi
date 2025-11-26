<?php
if (session_status() === PHP_SESSION_NONE) session_start();
require_once '../../../includes/db.php';

$username = $_SESSION['username'] ?? null;
if (!$username) {
  header('Location: /HeThongChamSocCaKoi/frontend/account/login.php');
  exit;
}

$orderId = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($orderId <= 0) {
  die("Đơn hàng không hợp lệ.");
}

// ✅ Lấy user hiện tại
$uStmt = $conn->prepare("SELECT UserID, FullName, Phone, Address FROM Users WHERE Username=? LIMIT 1");
$uStmt->bind_param("s", $username);
$uStmt->execute();
$user = $uStmt->get_result()->fetch_assoc();
if (!$user) {
  die("Không tìm thấy tài khoản người dùng.");
}
$userId = (int)$user['UserID'];

// ✅ Lấy đơn hàng thuộc về user
$oStmt = $conn->prepare("
  SELECT o.*, u.FullName 
  FROM Orders o 
  JOIN Users u ON o.UserID = u.UserID
  WHERE o.OrderID = ? AND o.UserID = ? 
  LIMIT 1
");
$oStmt->bind_param("ii", $orderId, $userId);
$oStmt->execute();
$order = $oStmt->get_result()->fetch_assoc();
if (!$order) {
  die("Không tìm thấy đơn hàng hoặc bạn không có quyền xem.");
}

// ✅ Lấy danh sách sản phẩm trong đơn
$dStmt = $conn->prepare("
  SELECT od.ProductID, od.Quantity, od.UnitPrice, p.Name, p.ImageURL
  FROM OrderDetail od
  JOIN Product p ON p.ProductID = od.ProductID
  WHERE od.OrderID = ?
");
$dStmt->bind_param("i", $orderId);
$dStmt->execute();
$items = $dStmt->get_result()->fetch_all(MYSQLI_ASSOC);

function normalize_img($url) {
  if (!$url) return '/HeThongChamSocCaKoi/assets/images/default_product.png';
  $url = trim($url);
  if (strpos($url, 'http://') === 0 || strpos($url, 'https://') === 0) return $url;
  return '/' . ltrim($url, '/');
}
function humanPaymentStatus($s) {
    $s = strtoupper((string)$s);
    return match($s) {
        'PAID'      => 'Đã thanh toán',
        'FAILED'    => 'Thanh toán thất bại',
        'CANCELLED' => 'Đã hủy thanh toán',
        default     => 'Chờ thanh toán',
    };
}
function paymentStatusClass($s) {
    $s = strtoupper((string)$s);
    return match($s) {
        'PAID'      => 'status-paid',
        'FAILED'    => 'status-failed',
        'CANCELLED' => 'status-cancelled',
        default     => 'status-pending',
    };
}
function humanOrderStatus($s) {
    $s = strtolower((string)$s);
    return match($s) {
        'processing' => 'Đang xử lý',
        'completed'  => 'Hoàn thành',
        'cancelled'  => 'Đã hủy',
        default      => 'Chờ xác nhận',
    };
}
function methodLabel($m) {
    return match($m ?? '') {
        'vietqr' => 'VietQR (PayOS)',
        'vnpay'  => 'VNPay',
        default  => 'Khác',
    };
}

$total              = (float)($order['TotalAmount'] ?? 0);
$orderDate          = $order['OrderDate'] ? date('d/m/Y H:i', strtotime($order['OrderDate'])) : '-';
$paymentStatusText  = humanPaymentStatus($order['PaymentStatus']);
$paymentStatusClass = paymentStatusClass($order['PaymentStatus']);
$orderStatusText    = humanOrderStatus($order['Status']);
$methodText         = methodLabel($order['PaymentMethod']);
$receiverPhone      = $order['ReceiverPhone']  ?: ($user['Phone'] ?? '');
$receiverAddress    = $order['ReceiverAddress'] ?: ($user['Address'] ?? '');
?>
<!DOCTYPE html>
<html lang="vi">
<head>
  <meta charset="UTF-8">
  <title>Chi tiết đơn hàng #<?= (int)$orderId ?> - KoiLover</title>
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <link rel="stylesheet" href="/HeThongChamSocCaKoi/assets/css/shop/orders.css">
</head>
<body>

<?php include '../../../includes/header.php'; ?>

<div class="order-detail-page">
  <div class="order-detail-header">
    <a href="/HeThongChamSocCaKoi/frontend/shop/orders.php" class="back-link">&laquo; Quay lại danh sách đơn</a>
    <h1>Đơn hàng #<?= (int)$order['OrderID'] ?></h1>
    <p>Đặt ngày: <strong><?= $orderDate ?></strong></p>
  </div>

  <div class="order-detail-layout">
    <!-- Bên trái: trạng thái & thông tin nhận hàng -->
    <div class="od-left">
      <div class="od-card">
        <h3>Trạng thái đơn hàng</h3>
        <div class="od-status-line">
          <div>
            Thanh toán:
            <span class="status-badge <?= $paymentStatusClass ?>">
              <?= htmlspecialchars($paymentStatusText) ?>
            </span>
          </div>
          <div>
            Trạng thái xử lý:
            <span class="status-chip">
              <?= htmlspecialchars($orderStatusText) ?>
            </span>
          </div>
          <div>
            Phương thức thanh toán:
            <strong><?= htmlspecialchars($methodText) ?></strong>
          </div>
        </div>
      </div>

      <div class="od-card">
        <h3>Thông tin nhận hàng</h3>
        <div class="shipping-info">
          <div><strong>Người nhận:</strong> <?= htmlspecialchars($order['FullName'] ?? '') ?></div>
          <div><strong>Số điện thoại:</strong> <?= htmlspecialchars($receiverPhone) ?></div>
          <div><strong>Địa chỉ:</strong> <?= htmlspecialchars($receiverAddress) ?></div>
        </div>
      </div>
    </div>

    <!-- Bên phải: danh sách sản phẩm -->
    <div class="od-right">
      <div class="order-items-card">
        <h3>Sản phẩm trong đơn</h3>

        <?php if (empty($items)): ?>
          <p>Đơn hàng này hiện chưa có chi tiết sản phẩm.</p>
        <?php else: ?>
          <?php foreach ($items as $it): 
            $img       = normalize_img($it['ImageURL']);
            $qty       = (int)$it['Quantity'];
            $price     = (float)$it['UnitPrice'];
            $lineTotal = $qty * $price;
          ?>
          <div class="order-item-row">
            <div class="order-item-thumb">
              <a href="/HeThongChamSocCaKoi/frontend/shop/product_detail.php?id=<?= (int)$it['ProductID'] ?>">
                <img src="<?= htmlspecialchars($img) ?>" alt="<?= htmlspecialchars($it['Name']) ?>">
              </a>
            </div>
            <div class="order-item-info">
              <a href="/HeThongChamSocCaKoi/frontend/shop/product_detail.php?id=<?= (int)$it['ProductID'] ?>" class="order-item-name">
                <?= htmlspecialchars($it['Name']) ?>
              </a>
              <div class="order-item-meta">
                Số lượng: <strong><?= $qty ?></strong>
              </div>
              <div class="order-item-price">
                Đơn giá: <?= number_format($price, 0, ',', '.') ?> đ
              </div>
              <div class="order-item-total">
                Thành tiền: <?= number_format($lineTotal, 0, ',', '.') ?> đ
              </div>
            </div>
          </div>
          <?php endforeach; ?>

          <div class="order-summary-footer">
            <span>Tổng thanh toán:</span>
            <span><?= number_format($total, 0, ',', '.') ?> đ</span>
          </div>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>

<?php include '../../../includes/footer.php'; ?>

</body>
</html>
