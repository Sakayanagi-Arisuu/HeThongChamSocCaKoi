<div align="center">
  <img src="assets/images/logo_koi1.png" width="112" alt="KoiCareS logo">
  <h1>KoiCareS</h1>
  <p><strong>Nền tảng quản lý, chăm sóc và thương mại điện tử dành riêng cho cộng đồng cá Koi.</strong></p>
  <p>
    Theo dõi hồ cá, tư vấn bằng AI, kết nối cộng đồng và vận hành marketplace<br>
    trong một trải nghiệm web thống nhất cho người nuôi, cửa hàng và quản trị viên.
  </p>

  [![PHP](https://img.shields.io/badge/PHP-8.2-777BB4?logo=php&logoColor=white)](https://www.php.net/)
  [![MariaDB](https://img.shields.io/badge/MariaDB-10.4-003545?logo=mariadb&logoColor=white)](https://mariadb.org/)
  [![Firebase](https://img.shields.io/badge/Firebase-Phone_Auth-FFCA28?logo=firebase&logoColor=black)](https://firebase.google.com/)
  [![Gemini](https://img.shields.io/badge/Gemini-AI_Assistant-8E75B2?logo=googlegemini&logoColor=white)](https://ai.google.dev/)
  [![Responsive](https://img.shields.io/badge/UI-Responsive-0F766E)](#giao-diện-và-trải-nghiệm)

  [Xem website](https://koicares.xyz/HeThongChamSocCaKoi/) ·
  [Tính năng](#tính-năng-nổi-bật) ·
  [Cài đặt](#chạy-dự-án-trên-máy-local) ·
  [Bảo mật](#bảo-mật-và-cấu-hình)
</div>

![KoiCareS marketplace](assets/images/marketplace/market_hero_koi_lotus.jpg)

## KoiCareS giải quyết điều gì?

Việc chăm sóc cá Koi thường bị chia nhỏ giữa sổ theo dõi hồ, lịch cho ăn, công cụ kiểm tra nước, nhóm cộng đồng và các kênh mua bán riêng lẻ. KoiCareS gom các nhu cầu đó vào một hệ thống duy nhất, giúp dữ liệu chăm sóc liền mạch và các giao dịch minh bạch hơn.

Hệ thống phục vụ ba nhóm người dùng:

| Vai trò | Giá trị chính |
|---|---|
| Người nuôi Koi | Quản lý hồ/cá, nhận tư vấn chăm sóc, mua sắm và tham gia cộng đồng |
| Cửa hàng | Quản lý sản phẩm, tồn kho, voucher, đơn hàng, doanh thu và chăm sóc khách hàng |
| Quản trị viên | Kiểm duyệt cộng đồng, xử lý tranh chấp và giám sát hoạt động hệ thống |

## Tính năng nổi bật

### Chăm sóc cá Koi

- Quản lý hồ cá, đàn cá, cân nặng, kích thước và lịch sử tăng trưởng.
- Theo dõi thông số nước, lịch cho ăn và tình trạng sức khỏe.
- Công cụ hỗ trợ tính muối, lượng thức ăn và đánh giá điều kiện hồ.
- Trợ lý Gemini AI có ngữ cảnh dự án và cơ chế trả lời dự phòng để giữ luồng demo ổn định.

### Marketplace chuyên biệt

- Sản phẩm và biến thể end-to-end: SKU, thuộc tính, giá, tồn kho, ảnh và snapshot đơn hàng.
- Giỏ hàng chọn từng sản phẩm, voucher, wishlist và checkout responsive.
- Thanh toán qua KoiPay, VNPay và PayOS/VietQR.
- Quy trình đơn hàng rõ ràng: `Pending → Processing → Shipped → Delivered → Completed`.
- Tracking vận chuyển dành riêng cho cá Koi, gồm kiểm tra sức khỏe, oxy/nước và bằng chứng bàn giao.
- Khiếu nại, hoàn tiền, đánh giá sản phẩm/shop và thưởng Koi xu sau giao dịch.

### Cộng đồng và tương tác

- Bảng tin, bài viết ảnh/video, cảm xúc, bình luận và theo dõi người dùng/shop.
- Chat giữa khách hàng và cửa hàng, hỗ trợ ngữ cảnh sản phẩm và thu hồi tin nhắn.
- Trung tâm kiểm duyệt cho admin: report, ẩn/khôi phục, khóa bình luận và hạn chế người dùng.

## Giao diện và trải nghiệm

- Thiết kế mobile-first cho storefront, checkout, quản lý đơn và Seller Center.
- Hệ thống card, badge, modal, toast, sticky summary và touch target nhất quán.
- Giao diện thương mại điện tử gọn, ưu tiên hành động chính và hạn chế hiệu ứng không cần thiết.
- SEO nền tảng với metadata dùng chung, `robots.txt` và sitemap động.

## Kiến trúc dự án

```text
HeThongChamSocCaKoi/
├── assets/                  # CSS, JavaScript, hình ảnh và media giao diện
├── backend/
│   ├── api/                 # API theo module: auth, AI, shop, chat, community...
│   └── database/            # Schema khởi tạo và migrations
├── frontend/                # Trang Customer, Shop, Admin và Community
├── includes/                # Cấu hình, bảo mật và helper dùng chung
├── docs/                    # Tài liệu nghiệp vụ và lịch sử phát triển
├── .env.example             # Mẫu biến môi trường, không chứa khóa thật
└── index.php                # Điểm vào của ứng dụng
```

## Công nghệ

| Lớp | Công nghệ |
|---|---|
| Backend | PHP 8.2, MySQL/MariaDB, MySQLi |
| Frontend | HTML5, CSS3, JavaScript thuần |
| Xác thực | Session, Google OAuth, Facebook Login, Firebase Phone Authentication |
| AI | Google Gemini API và lớp kiến thức nội bộ |
| Thanh toán | KoiPay, VNPay, PayOS/VietQR |
| Email | PHPMailer qua SMTP |

## Chạy dự án trên máy local

### Yêu cầu

- XAMPP có Apache, PHP 8.2+ và MariaDB/MySQL.
- Composer 2.x.
- Một trình duyệt hiện đại.

### 1. Lấy mã nguồn và cài thư viện

```powershell
git clone https://github.com/Sakayanagi-Arisuu/HeThongChamSocCaKoi.git
Set-Location HeThongChamSocCaKoi
composer install
```

Đặt thư mục dự án trong `htdocs` nếu chạy bằng XAMPP.

### 2. Khởi tạo cơ sở dữ liệu

Tạo database `koi_care_system`, sau đó import:

```powershell
& "D:\Xampp\mysql\bin\mysql.exe" -u root koi_care_system < backend\database\init.sql
```

Nếu thông tin kết nối local khác cấu hình XAMPP mặc định, cập nhật `includes/db.php`.

### 3. Cấu hình biến môi trường

```powershell
Copy-Item .env.example .env
```

Điền các biến cần dùng trong `.env` cho Gemini, Firebase, OAuth, SMTP và cổng thanh toán. Có thể để trống tích hợp chưa sử dụng; tuyệt đối không commit `.env`.

### 4. Mở ứng dụng

Với cấu hình Apache local của dự án:

```text
http://localhost:8080/HeThongChamSocCaKoi/
```

## Bảo mật và cấu hình

- Secret được đọc từ `.env`/biến môi trường; mã nguồn chỉ giữ giá trị công khai hoặc placeholder.
- `.env`, bản sao môi trường, backup, cache, log, upload runtime và cấu hình IDE đã được loại khỏi Git.
- Firebase, Gemini, OAuth, SMTP, VNPay, PayOS và cron nội bộ có biến cấu hình riêng.
- Các kết nối API quan trọng xác minh chứng chỉ TLS theo mặc định.
- API thương mại điện tử sử dụng kiểm tra quyền, CSRF, transaction và guard sở hữu đơn hàng ở các luồng nhạy cảm.

Nếu phát hiện lỗ hổng, vui lòng làm theo [chính sách bảo mật](SECURITY.md) thay vì đăng secret hoặc dữ liệu người dùng vào issue công khai.

## Kiểm tra nhanh trước khi commit

```powershell
# PHP
& "D:\Xampp\php\php.exe" -l "path\to\file.php"

# JavaScript
& "D:\Downloads\npm\node.exe" --check "assets\js\shop\file.js"

# Database
& "D:\Xampp\mysql\bin\mysql.exe" -u root koi_care_system -e "SHOW TABLES;"
```

## Tài liệu

- [Lịch sử phát triển và quyết định nghiệp vụ](docs/PROJECT_HISTORY.md)
- [Chuẩn review và chat trong module mua sắm](docs/shopping_review_chat_standard.md)
- [Hướng dẫn môi trường Antigravity](ANTIGRAVITY_SETUP.md)

## Trạng thái dự án

KoiCareS đang ở giai đoạn hoàn thiện bản demo. Ưu tiên hiện tại là độ ổn định, tính đúng tiền/tồn kho/trạng thái đơn và trải nghiệm nhất quán trên desktop lẫn mobile.

---

<div align="center">
  <strong>KoiCareS</strong> — Chăm Koi khoa học, kết nối cộng đồng, giao dịch minh bạch.
</div>
