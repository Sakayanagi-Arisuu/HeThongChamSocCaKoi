<?php
if (session_status() === PHP_SESSION_NONE) session_start();
require_once '../../../includes/db.php';

$username = $_SESSION['username'] ?? null;
if (!$username) {
  header('Location: /HeThongChamSocCaKoi/frontend/account/login.php');
  exit;
}

// ✅ Lấy thông tin user hiện tại
$uStmt = $conn->prepare("SELECT UserID, FullName FROM Users WHERE Username=? LIMIT 1");
$uStmt->bind_param("s", $username);
$uStmt->execute();
$user = $uStmt->get_result()->fetch_assoc();
if (!$user) {
  die("Không tìm thấy tài khoản người dùng.");
}
$userId   = (int)$user['UserID'];
$fullName = $user['FullName'] ?? '';

// ✅ Lấy danh sách đơn hàng của user
$sql = "
  SELECT 
    o.OrderID,
    o.OrderDate,
    o.TotalAmount,
    o.Status,
    o.PaymentStatus,
    o.PaymentMethod,
    o.ReceiverPhone,
    o.ReceiverAddress,
    COALESCE(SUM(od.Quantity),0) AS TotalQuantity,
    COUNT(DISTINCT od.OrderDetailID) AS ItemLines
  FROM Orders o
  LEFT JOIN OrderDetail od ON o.OrderID = od.OrderID
  WHERE o.UserID = ?
  GROUP BY 
    o.OrderID, o.OrderDate, o.TotalAmount, o.Status, 
    o.PaymentStatus, o.PaymentMethod, o.ReceiverPhone, o.ReceiverAddress
  ORDER BY o.OrderDate DESC
";
$st = $conn->prepare($sql);
$st->bind_param("i", $userId);
$st->execute();
$orders = $st->get_result()->fetch_all(MYSQLI_ASSOC);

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
?>
<!DOCTYPE html>
<html lang="vi">
<head>
  <meta charset="UTF-8">
  <title>Đơn hàng của tôi - KoiLover</title>
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <link rel="stylesheet" href="/HeThongChamSocCaKoi/assets/css/shop/orders.css">
</head>
<body>

<?php include '../../../includes/header.php'; ?>

<div class="orders-page">
  <div class="orders-header">
    <h1>Đơn hàng của tôi</h1>
    <p>Xin chào, <?= htmlspecialchars($fullName) ?>. Đây là lịch sử mua sắm của bạn trên KoiCareS.</p>
  </div>

  <?php if (empty($orders)): ?>
    <div class="orders-empty">
      <img src="https://img.icons8.com/clouds/300/shopping-cart.png" alt="No orders">
      <p>Bạn chưa có đơn hàng nào.</p>
      <a href="/HeThongChamSocCaKoi/frontend/customer/shopping/products.php" class="btn primary">Bắt đầu mua sắm</a>
    </div>
  <?php else: ?>
    <div class="orders-list">
      <?php foreach ($orders as $o): ?>
        <?php
          $createdAt   = $o['OrderDate'] ? date('d/m/Y H:i', strtotime($o['OrderDate'])) : '-';
          $total       = (float)($o['TotalAmount'] ?? 0);
          $qty         = (int)($o['TotalQuantity'] ?? 0);
          $itemLines   = (int)($o['ItemLines'] ?? 0);
          $pmStatus    = humanPaymentStatus($o['PaymentStatus']);
          $pmClass     = paymentStatusClass($o['PaymentStatus']);
          $oStatus     = humanOrderStatus($o['Status']);
          $methodLabel = match($o['PaymentMethod'] ?? '') {
              'vietqr' => 'VietQR (PayOS)',
              'vnpay'  => 'VNPay',
              default  => 'Khác',
          };
        ?>
        <a href="/HeThongChamSocCaKoi/frontend/customer/shopping/order_detail.php?id=<?= (int)$o['OrderID'] ?>" class="order-card">
          <div class="order-card-top">
            <div class="order-id">Đơn hàng #<?= (int)$o['OrderID'] ?></div>
            <div class="order-top-right">
              <span class="status-badge <?= $pmClass ?>"><?= htmlspecialchars($pmStatus) ?></span>
              <span class="status-chip"><?= htmlspecialchars($oStatus) ?></span>
            </div>
          </div>

          <div class="order-card-middle">
            <div class="order-meta">
              <span>Ngày đặt: <strong><?= $createdAt ?></strong></span>
              <span>Số lượng: <strong><?= $qty ?></strong> (<?= $itemLines ?> loại sản phẩm)</span>
              <span>Thanh toán: <strong><?= htmlspecialchars($methodLabel) ?></strong></span>
            </div>
          </div>

          <div class="order-card-bottom">
            <div class="order-total">
              Tổng tiền:
              <span><?= number_format($total, 0, ',', '.') ?> đ</span>
            </div>
            <div class="order-more">Xem chi tiết &raquo;</div>
          </div>
        </a>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</div>

<?php include '../../../includes/footer.php'; ?>

</body>
</html>
