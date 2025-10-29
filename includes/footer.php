<div style="margin-top:40px;"></div>
<div style="background:#fff; border-top:1px solid #eee; padding:18px 0 8px 0; text-align:center; color:#555;">
    <div>Liên hệ: <b>12345678@gmail.com</b></div>
    <div style="font-size:13px;color:#bbb;">&copy; <?= date('Y') ?> Koi Care System. All rights reserved.</div>
</div>

<!-- ✅ Tự động cập nhật thời gian hoạt động của người dùng -->
<script>
setInterval(() => {
  fetch('/HeThongChamSocCaKoi/backend/api/common/update_lastseen.php');
}, 60000); // Cập nhật mỗi 60 giây (1 phút)
</script>

</body>
</html>
