<?php
$page_title = 'Chính sách mua hàng - KoiCareS Marketplace';
$seo_meta = [
    'title' => 'Chính sách mua hàng - KoiCareS Marketplace',
    'description' => 'Chính sách vận chuyển, bảo vệ người mua, đổi trả hoàn tiền và trách nhiệm shop khi mua sản phẩm chăm sóc cá Koi trên KoiCareS.',
    'canonical' => 'https://koicares.xyz/HeThongChamSocCaKoi/frontend/customer/shopping/policies.php',
    'image' => '/HeThongChamSocCaKoi/assets/images/marketplace/market_hero_tracking_commerce.jpg',
    'type' => 'article',
];
include '../../../includes/header.php';
?>

<style>
  .policy-page {
    max-width: 1120px;
    margin: 28px auto 56px;
    padding: 0 16px;
  }
  .policy-hero {
    border-radius: 22px;
    padding: clamp(24px, 4vw, 42px);
    color: #fff;
    background:
      linear-gradient(120deg, rgba(8, 24, 39, .92), rgba(8, 99, 105, .86)),
      url('/HeThongChamSocCaKoi/assets/images/marketplace/market_hero_tracking_commerce.jpg');
    background-size: cover;
    background-position: center;
    box-shadow: 0 22px 54px rgba(15, 23, 42, .22);
  }
  .policy-hero p {
    max-width: 760px;
    color: rgba(255,255,255,.82);
    line-height: 1.65;
  }
  .policy-hero h1 {
    margin: 8px 0 10px;
    font-size: clamp(32px, 4vw, 48px);
  }
  .policy-kicker {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    color: #fbbf24;
    font-weight: 900;
    text-transform: uppercase;
    letter-spacing: .08em;
    font-size: 12px;
  }
  .policy-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 16px;
    margin-top: 18px;
  }
  .policy-card {
    scroll-margin-top: 120px;
    border-radius: 18px;
    padding: 22px;
    background: #fff;
    border: 1px solid rgba(148, 163, 184, .32);
    box-shadow: 0 12px 28px rgba(15, 23, 42, .08);
  }
  .policy-card h2 {
    margin: 0 0 10px;
    color: #0f172a;
    font-size: 21px;
  }
  .policy-card p,
  .policy-card li {
    color: #475569;
    line-height: 1.65;
  }
  .policy-card ul {
    margin: 12px 0 0;
    padding-left: 20px;
  }
  .policy-icon {
    width: 44px;
    height: 44px;
    border-radius: 14px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    color: #fff;
    background: linear-gradient(135deg, #f97316, #0f9baa);
    margin-bottom: 12px;
  }
  .policy-contact {
    margin-top: 18px;
    display: flex;
    gap: 10px;
    flex-wrap: wrap;
  }
  .policy-contact a {
    min-height: 44px;
    display: inline-flex;
    align-items: center;
    gap: 8px;
    padding: 10px 14px;
    border-radius: 999px;
    color: #0f172a;
    background: #fff;
    text-decoration: none;
    font-weight: 900;
  }
  @media (max-width: 760px) {
    .policy-grid { grid-template-columns: 1fr; }
  }
</style>

<main class="policy-page">
  <section class="policy-hero">
    <span class="policy-kicker"><i class="fas fa-shield-heart"></i> KoiCareS Trust Center</span>
    <h1>Chính sách mua hàng</h1>
    <p>
      Các chính sách dưới đây giúp người mua, shop và đội KoiCareS xử lý đơn hàng minh bạch hơn:
      từ vận chuyển, cá Koi sống, đổi trả, khiếu nại đến trách nhiệm gian hàng.
    </p>
    <div class="policy-contact">
      <a href="tel:0792299564"><i class="fas fa-phone"></i> 0792.299.564</a>
      <a href="/HeThongChamSocCaKoi/frontend/customer/shopping/products.php"><i class="fas fa-store"></i> Tiếp tục mua sắm</a>
    </div>
  </section>

  <section class="policy-grid" aria-label="Danh sách chính sách">
    <article class="policy-card" id="shipping">
      <span class="policy-icon"><i class="fas fa-truck-fast"></i></span>
      <h2>Vận chuyển</h2>
      <p>Shop cần cập nhật đơn vị vận chuyển, mã vận đơn, thời gian dự kiến và ghi chú xử lý khi bàn giao đơn.</p>
      <ul>
        <li>Đơn chỉ chuyển sang đang vận chuyển sau khi shop xác nhận đóng gói/bàn giao.</li>
        <li>Khách chỉ xác nhận đã nhận hàng khi đơn được đánh dấu đã giao đến người nhận.</li>
        <li>Mọi bằng chứng giao nhận nên được cập nhật trong timeline đơn hàng.</li>
      </ul>
    </article>

    <article class="policy-card" id="live-koi">
      <span class="policy-icon"><i class="fas fa-fish"></i></span>
      <h2>Vận chuyển cá Koi sống</h2>
      <p>Đơn cá Koi cần ưu tiên kiểm tra sức khỏe và điều kiện nước/oxy trước khi bàn giao vận chuyển.</p>
      <ul>
        <li>Shop nên ghi rõ tình trạng cá, nhiệt độ nước và phương án oxy/túi vận chuyển.</li>
        <li>Khách nên kiểm tra tình trạng cá ngay khi nhận hàng và lưu bằng chứng nếu có vấn đề.</li>
        <li>Không nên kéo dài thời gian vận chuyển vượt ghi chú khuyến nghị của shop.</li>
      </ul>
    </article>

    <article class="policy-card" id="returns">
      <span class="policy-icon"><i class="fas fa-rotate-left"></i></span>
      <h2>Đổi trả / hoàn tiền</h2>
      <p>Yêu cầu đổi trả hoặc hoàn tiền được xử lý qua luồng khiếu nại trong chi tiết đơn hàng.</p>
      <ul>
        <li>Khách gửi khiếu nại khi đơn ở trạng thái đã giao và trước khi xác nhận hoàn thành.</li>
        <li>Bằng chứng nên gồm ảnh/video sản phẩm, bao bì, tình trạng giao nhận.</li>
        <li>Shop có thể chấp nhận hoàn tiền hoặc chuyển admin phán quyết khi không thống nhất.</li>
      </ul>
    </article>

    <article class="policy-card" id="buyer-protection">
      <span class="policy-icon"><i class="fas fa-user-shield"></i></span>
      <h2>Bảo vệ người mua</h2>
      <p>KoiCareS giữ luồng xác nhận nhiều bước để tránh hoàn tất đơn khi khách chưa kiểm tra hàng.</p>
      <ul>
        <li>Tiền chỉ được ghi nhận cho shop theo trạng thái đơn và chính sách phí sàn.</li>
        <li>Khách có quyền mở khiếu nại khi có sai lệch sản phẩm, hư hại hoặc vấn đề giao nhận.</li>
        <li>Thông tin thanh toán và tracking được lưu để đối soát khi cần.</li>
      </ul>
    </article>

    <article class="policy-card" id="seller-responsibility">
      <span class="policy-icon"><i class="fas fa-store"></i></span>
      <h2>Trách nhiệm shop</h2>
      <p>Shop cần đảm bảo thông tin sản phẩm, tồn kho, đóng gói và phản hồi khách hàng đúng thực tế.</p>
      <ul>
        <li>Cập nhật trạng thái đơn đúng mốc: chuẩn bị, bàn giao vận chuyển, đã giao.</li>
        <li>Phản hồi tin nhắn và khiếu nại bằng thông tin rõ ràng, không né tránh trách nhiệm.</li>
        <li>Tuân thủ quy định quỹ đảm bảo và phí phạt khi phát sinh lỗi shop.</li>
      </ul>
    </article>

    <article class="policy-card" id="support">
      <span class="policy-icon"><i class="fas fa-headset"></i></span>
      <h2>Hỗ trợ đối soát</h2>
      <p>Khi có lỗi thanh toán, vận chuyển hoặc tranh chấp, hãy cung cấp mã đơn, mã giao dịch và bằng chứng liên quan.</p>
      <ul>
        <li>Hotline: 0792.299.564.</li>
        <li>Email: quynht9343@ut.edu.vn.</li>
        <li>Ưu tiên gửi kèm ảnh/video để rút ngắn thời gian xử lý.</li>
      </ul>
    </article>
  </section>
</main>

<?php include '../../../includes/footer.php'; ?>
