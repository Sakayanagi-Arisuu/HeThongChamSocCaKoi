<?php
// D:\Xampp\htdocs\HeThongChamSocCaKoi\frontend\shop\wishlist.php
if (session_status() === PHP_SESSION_NONE) session_start();
require_once '../../includes/db.php';

$username = $_SESSION['username'] ?? null;

// Sau này bạn load dữ liệu wishlist thật từ DB.
// Tạm thời mock rỗng để hiện giao diện "chưa có sản phẩm"
$wishlist_items = []; 

$page_title = "Sản phẩm yêu thích - KoiCare Shop";
?>
<!DOCTYPE html>
<html lang="vi">
<head>
  <meta charset="UTF-8">
  <title><?= htmlspecialchars($page_title) ?></title>
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <link rel="stylesheet" href="/HeThongChamSocCaKoi/assets/css/shop/orders.css">
  <style>
    /* Tái sử dụng style card giống đơn hàng nhưng cho wishlist riêng */
    .wishlist-page {
      max-width: 1100px;
      margin: 24px auto 40px;
      padding: 0 16px;
    }
    .wishlist-header h1 {
      margin:0 0 4px;
      font-size:22px;
    }
    .wishlist-header p {
      margin:0 0 12px;
      font-size:14px;
      color:#64748b;
    }
    .wishlist-empty {
      text-align:center;
      background:#ffffff;
      border-radius:18px;
      padding:28px 16px;
      border:1px dashed #e2e8f0;
      box-shadow:0 10px 26px rgba(15,23,42,0.12);
    }
    .wishlist-empty img { max-width:220px; }
    .wishlist-empty p { margin:10px 0; }
    .wishlist-empty .btn {
      border-radius:999px;
      padding:8px 16px;
      text-decoration:none;
      font-size:14px;
      font-weight:600;
    }
    .wishlist-empty .btn.primary {
      background:linear-gradient(135deg,#0ea5e9,#0369a1);
      color:#fff;
    }

    .wishlist-list {
      display:flex;
      flex-direction:column;
      gap:10px;
    }
    .wishlist-item {
      display:flex;
      background:#ffffff;
      border-radius:16px;
      padding:10px 12px;
      border:1px solid rgba(148,163,184,0.3);
      box-shadow:0 10px 26px rgba(15,23,42,0.12);
      align-items:flex-start;
      gap:10px;
    }
    .wl-thumb img {
      width:80px;
      height:80px;
      border-radius:12px;
      object-fit:cover;
      border:1px solid #e5e7eb;
    }
    .wl-info {
      flex:1;
      font-size:14px;
    }
    .wl-name {
      font-weight:600;
      margin-bottom:4px;
      color:#0f172a;
      text-decoration:none;
    }
    .wl-name:hover { color:#0369a1; }
    .wl-meta {
      font-size:13px;
      color:#64748b;
      margin-bottom:4px;
    }
    .wl-price {
      font-weight:700;
      color:#b91c1c;
      margin-bottom:4px;
    }
    .wl-actions {
      display:flex;
      flex-direction:column;
      gap:6px;
    }
    .btn {
      border-radius:999px;
      border:none;
      padding:6px 12px;
      font-size:13px;
      font-weight:600;
      cursor:pointer;
      text-decoration:none;
      text-align:center;
      display:inline-block;
    }
    .btn.primary { background:linear-gradient(135deg,#0ea5e9,#0369a1); color:#fff; }
    .btn.ghost { background:#ffffff; border:1px solid #e5e7eb; color:#0f172a; }
    .btn.danger { background:#fee2e2; color:#b91c1c; border:1px solid #fecaca; }

    @media (max-width: 640px) {
      .wishlist-item {
        flex-direction:column;
      }
      .wl-actions {
        flex-direction:row;
        flex-wrap:wrap;
      }
    }
  </style>
</head>
<body>

<?php include '../../includes/header.php'; ?>

<div class="wishlist-page">
  <div class="wishlist-header">
    <h1>Sản phẩm yêu thích</h1>
    <p>Lưu lại các sản phẩm bạn quan tâm để dễ dàng mua sắm cho hồ Koi sau này.</p>
  </div>

  <?php if (empty($wishlist_items)): ?>
    <div class="wishlist-empty">
      <img src="https://img.icons8.com/clouds/300/hearts.png" alt="Wishlist trống">
      <p>Danh sách yêu thích của bạn đang trống.</p>
      <a href="/HeThongChamSocCaKoi/frontend/shop/products.php" class="btn primary">Khám phá sản phẩm</a>
    </div>
  <?php else: ?>
    <div class="wishlist-list">
      <?php foreach ($wishlist_items as $item): ?>
        <div class="wishlist-item">
          <div class="wl-thumb">
            <a href="/HeThongChamSocCaKoi/frontend/shop/product_detail.php?id=<?= (int)$item['ProductID'] ?>">
              <img src="<?= htmlspecialchars($item['ImageURL']) ?>" alt="<?= htmlspecialchars($item['Name']) ?>">
            </a>
          </div>
          <div class="wl-info">
            <a href="/HeThongChamSocCaKoi/frontend/shop/product_detail.php?id=<?= (int)$item['ProductID'] ?>" class="wl-name">
              <?= htmlspecialchars($item['Name']) ?>
            </a>
            <div class="wl-meta">
              Kho: <?= (int)$item['Stock'] ?> |
              Đã bán: <?= (int)($item['SoldCount'] ?? 0) ?>
            </div>
            <div class="wl-price"><?= number_format($item['Price'],0,',','.') ?> đ</div>
          </div>
          <div class="wl-actions">
            <button class="btn primary" onclick="addToCart(<?= (int)$item['ProductID'] ?>, 1)">Thêm vào giỏ</button>
            <a class="btn danger" href="/HeThongChamSocCaKoi/backend/api/shop/wishlist/remove.php?id=<?= (int)$item['WishlistID'] ?>">
              Xóa khỏi yêu thích
            </a>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</div>

<?php include '../../includes/footer.php'; ?>

<script src="/HeThongChamSocCaKoi/assets/js/shop/products.js"></script>
</body>
</html>
