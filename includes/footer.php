<?php
require_once __DIR__ . '/site_config.php';

$kcsFooterConfig = kcs_site_config();
$kcsFooterPolicies = $kcsFooterConfig['policies'];

function kcs_footer_e($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}
?>
<footer class="koi-footer">
  <div class="footer-container">
    <section class="footer-trust-row" aria-label="Cam kết thương mại KoiCareS">
      <a href="<?= kcs_footer_e($kcsFooterPolicies['buyer_protection']) ?>" class="footer-trust-item">
        <i class="fa-solid fa-shield-halved" aria-hidden="true"></i>
        <span>
          <strong>Bảo vệ đơn hàng</strong>
          <small>Hỗ trợ khiếu nại và hoàn tiền theo chính sách.</small>
        </span>
      </a>
      <a href="<?= kcs_footer_e($kcsFooterPolicies['shipping']) ?>" class="footer-trust-item">
        <i class="fa-solid fa-truck-fast" aria-hidden="true"></i>
        <span>
          <strong>Tracking vận chuyển</strong>
          <small>Theo dõi từng mốc xử lý sau thanh toán.</small>
        </span>
      </a>
      <a href="<?= kcs_footer_e($kcsFooterPolicies['seller_responsibility']) ?>" class="footer-trust-item">
        <i class="fa-solid fa-store" aria-hidden="true"></i>
        <span>
          <strong>Shop có trách nhiệm</strong>
          <small>Gian hàng phải minh bạch tồn kho và giao nhận.</small>
        </span>
      </a>
    </section>

    <div class="footer-main">
      <div class="footer-section">
        <h3 class="footer-section-title"><?= kcs_footer_e($kcsFooterConfig['brand']) ?></h3>
        <p class="footer-description">
          Hệ sinh thái chăm sóc cá Koi và marketplace chuyên ngành, kết nối người nuôi với sản phẩm, shop và quy trình hỗ trợ minh bạch.
        </p>
        <?php if (!empty($kcsFooterConfig['socials'])): ?>
          <div class="footer-social" aria-label="Kênh mạng xã hội KoiCareS">
            <?php foreach ($kcsFooterConfig['socials'] as $social): ?>
              <a href="<?= kcs_footer_e($social['url']) ?>"
                 class="social-icon"
                 target="_blank"
                 rel="noopener noreferrer"
                 aria-label="<?= kcs_footer_e($social['label']) ?>">
                <?php if ($social['icon'] === 'zalo'): ?>
                  <span class="social-icon-label">Zalo</span>
                <?php else: ?>
                  <i class="<?= kcs_footer_e($social['icon']) ?>" aria-hidden="true"></i>
                <?php endif; ?>
              </a>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>

      <div class="footer-section">
        <h4 class="footer-column-title">Mua sắm</h4>
        <ul class="footer-links">
          <li><a href="/HeThongChamSocCaKoi/">Trang chủ</a></li>
          <li><a href="/HeThongChamSocCaKoi/frontend/customer/shopping/products.php">Marketplace</a></li>
          <li><a href="/HeThongChamSocCaKoi/frontend/customer/shopping/promotions.php">Ưu đãi</a></li>
          <li><a href="/HeThongChamSocCaKoi/frontend/customer/shopping/orders.php">Đơn hàng của tôi</a></li>
          <li><a href="/HeThongChamSocCaKoi/frontend/community/index.php">Cộng đồng</a></li>
        </ul>
      </div>

      <div class="footer-section">
        <h4 class="footer-column-title">Chính sách</h4>
        <ul class="footer-links">
          <li><a href="<?= kcs_footer_e($kcsFooterPolicies['shipping']) ?>">Vận chuyển</a></li>
          <li><a href="<?= kcs_footer_e($kcsFooterPolicies['live_koi']) ?>">Vận chuyển cá Koi sống</a></li>
          <li><a href="<?= kcs_footer_e($kcsFooterPolicies['returns']) ?>">Đổi trả / hoàn tiền</a></li>
          <li><a href="<?= kcs_footer_e($kcsFooterPolicies['buyer_protection']) ?>">Bảo vệ người mua</a></li>
          <li><a href="<?= kcs_footer_e($kcsFooterPolicies['seller_responsibility']) ?>">Trách nhiệm shop</a></li>
          <li><a href="/HeThongChamSocCaKoi/frontend/privacy.html">Bảo mật</a></li>
          <li><a href="/HeThongChamSocCaKoi/frontend/terms.html">Điều khoản</a></li>
        </ul>
      </div>

      <div class="footer-section">
        <h4 class="footer-column-title">Hỗ trợ</h4>
        <div class="footer-contact">
          <div class="contact-item">
            <i class="fa-solid fa-envelope contact-icon" aria-hidden="true"></i>
            <a href="<?= kcs_footer_e($kcsFooterConfig['support_email_href']) ?>"><?= kcs_footer_e($kcsFooterConfig['support_email']) ?></a>
          </div>
          <div class="contact-item">
            <i class="fa-solid fa-phone contact-icon" aria-hidden="true"></i>
            <a href="<?= kcs_footer_e($kcsFooterConfig['support_phone_href']) ?>"><?= kcs_footer_e($kcsFooterConfig['support_phone']) ?></a>
          </div>
          <div class="contact-item">
            <i class="fa-solid fa-location-dot contact-icon" aria-hidden="true"></i>
            <span><?= kcs_footer_e($kcsFooterConfig['address']) ?></span>
          </div>
        </div>
      </div>
    </div>

    <div class="footer-divider"></div>

    <div class="footer-bottom">
      <div class="footer-copyright">
        <p>&copy; <span id="footer-year"></span> <?= kcs_footer_e($kcsFooterConfig['brand_full']) ?>. All rights reserved.</p>
        <p class="footer-text-small">Ngôn ngữ: Tiếng Việt</p>
      </div>
      <div class="footer-badges">
        <div class="badge">SSL</div>
        <div class="badge">Thanh toán an toàn</div>
        <div class="badge">Bảo vệ đơn hàng</div>
      </div>
    </div>
  </div>
</footer>

<script>
  setInterval(() => {
    fetch('/HeThongChamSocCaKoi/backend/api/common/update_lastseen.php', { credentials: 'same-origin' }).catch(() => {});
  }, 60000);

  const footerYear = document.getElementById('footer-year');
  if (footerYear) footerYear.textContent = new Date().getFullYear();
</script>
<?php $footerCssVersion = @filemtime(__DIR__ . '/../assets/css/footer.css') ?: time(); ?>
<link rel="stylesheet" href="/HeThongChamSocCaKoi/assets/css/footer.css?v=<?= (int)$footerCssVersion ?>">
