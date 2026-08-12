# KoiCareS

KoiCareS là nền tảng quản lý và chăm sóc cá Koi toàn diện, kết nối người nuôi, cửa hàng và quản trị viên trong một hệ thống web thống nhất. Dự án kết hợp quản lý hồ cá, theo dõi sức khỏe, tư vấn AI, cộng đồng người nuôi và marketplace chuyên biệt cho cá Koi cùng các sản phẩm chăm sóc hồ.

## Tính năng nổi bật

- Quản lý hồ cá, đàn cá Koi, thông số nước, lịch cho ăn và quá trình tăng trưởng.
- Tư vấn chăm sóc bằng Gemini AI, có lớp kiến thức và phương án dự phòng để luồng demo không bị gián đoạn.
- Marketplace đầy đủ cho khách hàng và shop: sản phẩm, phân loại, giỏ hàng, voucher, tồn kho, thanh toán và ví KoiPay.
- Theo dõi đơn hàng từ lúc xác nhận đến khi giao, hỗ trợ bằng chứng vận chuyển, khiếu nại, hoàn tiền và đánh giá sau mua.
- Cộng đồng chia sẻ bài viết, ảnh/video, cảm xúc, bình luận, theo dõi và trung tâm kiểm duyệt cho quản trị viên.
- Xác minh số điện thoại bằng Firebase Phone Authentication để bảo vệ luồng thanh toán.

## Công nghệ chính

- Backend: PHP và MySQL.
- Frontend: HTML, CSS và JavaScript thuần, tối ưu cho desktop lẫn thiết bị di động.
- Tích hợp: Firebase Phone Authentication, Gemini AI, VNPay, PayOS/VietQR và KoiPay.

## Cấu hình an toàn

Sao chép `.env.example` thành `.env`, sau đó điền khóa cho Gemini, Firebase, Google/Facebook OAuth, SMTP, tác vụ nội bộ và các cổng thanh toán. File `.env`, các bản sao `.env.*`, log, cache và backup local đều được loại khỏi Git; không đặt khóa thật trực tiếp trong mã nguồn hoặc commit.

> Trạng thái: dự án đang ưu tiên độ ổn định của bản demo, tính đúng tiền/tồn kho/trạng thái đơn và trải nghiệm marketplace thống nhất.

Phần dưới là nhật ký kỹ thuật chi tiết để tiếp tục phát triển và kiểm thử dự án.

## 1. Môi trường local

- Project: `D:\Xampp\htdocs\HeThongChamSocCaKoi`
- URL: `http://localhost:8080/HeThongChamSocCaKoi/`
- Database: `koi_care_system`
- MySQL: user `root`, mật khẩu rỗng
- PHP: `D:\Xampp\php\php.exe`
- MySQL CLI: `D:\Xampp\mysql\bin\mysql.exe`
- Node: `D:\Downloads\npm\node.exe`

Lệnh kiểm tra:

```powershell
& "D:\Xampp\php\php.exe" -l "path\to\file.php"
& "D:\Downloads\npm\node.exe" --check "assets\js\shop\file.js"
& "D:\Xampp\mysql\bin\mysql.exe" -u root koi_care_system -e "SHOW TABLES;"
```

## 2. Luồng trạng thái đơn hàng đã chốt

1. `Pending`: đơn vừa tạo, đang chờ thanh toán/xác nhận hợp lệ.
2. `Processing`: đã thanh toán, shop đang chuẩn bị hàng.
3. `Shipped`: shop đã bàn giao cho đơn vị vận chuyển, hàng đang trên đường.
4. `Delivered`: hàng đã tới khách, chờ khách kiểm tra.
5. `Completed`: khách xác nhận đã nhận hàng.

Các nhánh đặc biệt:

- `Dispute`: khách gửi khiếu nại từ đơn `Delivered`.
- `AdminReview`: shop từ chối khiếu nại và chuyển admin.
- `Refunded`: khách thắng khiếu nại, tiền được hoàn.
- `Cancelled`: đơn bị hủy.

Quy tắc bắt buộc:

- Khách chỉ thấy nút `Đã nhận hàng` và `Khiếu nại` khi đơn ở `Delivered`.
- Khách không thể xác nhận/khiếu nại khi đơn còn `Shipped`.
- Shop chuyển `Processing -> Shipped` bằng luồng bàn giao vận chuyển.
- Shop chuyển `Shipped -> Delivered` bằng nút `Đã giao tới khách`, hỗ trợ chọn nhiều đơn.
- Khách chuyển `Delivered -> Completed` bằng xác nhận nhận hàng.

File chính:

- `backend/api/shop/order_process/change_status.php`
- `backend/api/shop/order_process/update_shipping.php`
- `backend/api/shop/order_process/mark_delivered.php`
- `backend/api/shop/order_process/confirm_receipt.php`
- `backend/api/shop/order_process/submit_dispute.php`
- `assets/js/shop/order_manage.js`
- `frontend/shop/orders_manage.php`
- `frontend/customer/shopping/order_detail.php`

## 3. Product variant end-to-end

Đã hỗ trợ phân loại sản phẩm xuyên suốt:

- Shop thêm/sửa SKU, tên phân loại, thuộc tính, giá, tồn kho, ảnh và phân loại mặc định.
- Product detail cho khách chọn phân loại.
- Giỏ hàng lưu `VariantID`, hiển thị tên phân loại và SKU.
- Đơn hàng lưu snapshot:
  - `VariantID`
  - `VariantNameSnapshot`
  - `VariantAttributesSnapshot`
  - `SkuSnapshot`
- Các nhánh KoiPay/free, VNPay và PayOS trừ đúng tồn kho variant.
- Sau thanh toán chỉ xóa đúng dòng giỏ theo `ProductID + VariantID`.

File chính:

- `backend/api/shop/products/variant_helpers.php`
- `backend/api/shop/products/add.php`
- `backend/api/shop/products/edit.php`
- `backend/api/shop/products/get_one.php`
- `backend/api/shop/add_to_cart.php`
- `backend/api/shop/update_cart.php`
- `backend/api/shop/create_order.php`
- `backend/api/shop/create_order_from_cart.php`
- `frontend/customer/shopping/product_detail.php`
- `frontend/customer/shopping/cart.php`
- `frontend/customer/shopping/checkout.php`

Dữ liệu demo hiện có variant cho sản phẩm `37` và `39`.

## 4. Giỏ hàng chọn một phần

Giỏ hàng hỗ trợ:

- Checkbox từng sản phẩm.
- Chọn tất cả.
- Tổng tiền chỉ tính các dòng đã chọn.
- Xóa một dòng hoặc xóa nhiều dòng.
- Checkout chỉ nhận danh sách `CartID` đã chọn.
- Không xóa toàn bộ giỏ sau thanh toán một phần.

File chính:

- `frontend/customer/shopping/cart.php`
- `backend/api/shop/remove_from_cart.php`
- `backend/api/shop/create_order_from_cart.php`

## 5. OTP số điện thoại bằng Firebase

Luồng checkout đã chuyển từ OTP cứng sang Firebase Phone Authentication:

- Frontend gửi SMS/xác nhận mã qua Firebase.
- Backend kiểm Firebase ID token trước khi đánh dấu số điện thoại đã xác minh.
- Không trả OTP trong response.
- Có thông báo riêng cho lỗi region, billing, authorized domain và dịch vụ Firebase tạm thời.
- Sau khi gửi thành công, nút gửi lại có thời gian chờ 60 giây.
- Lỗi `auth/error-code:-39`, HTTP `503`, `too-many-requests` hoặc hết quota sẽ khóa gửi lại 15 phút để tránh Firebase chặn số điện thoại/IP lâu hơn.

File chính:

- `includes/firebase_config.php`
- `backend/api/auth/firebase_phone_send.php`
- `backend/api/auth/firebase_phone_code_verify.php`
- `frontend/customer/shopping/checkout.php`

Điều kiện để SMS thật hoạt động:

- Firebase Phone provider đã bật.
- SMS region policy cho phép Việt Nam `+84`.
- Project có Billing/Blaze nếu Firebase yêu cầu.
- Domain demo nằm trong Authorized domains.

Nếu cần demo nhiều lần, nên khai báo một số điện thoại test và mã OTP cố định trong Firebase Console. Số test không gửi SMS thật, không tốn quota và tránh bị cơ chế chống lạm dụng của Firebase chặn.

UX OTP hiện tại:

- Nút gửi OTP chỉ xuất hiện khi số điện thoại chưa được xác thực hoặc người dùng đổi sang số khác.
- Sau khi gửi mã, thao tác gửi lại nằm trong modal nhập OTP.
- Gửi thành công có thời gian chờ 60 giây; lỗi chống lạm dụng/quota có thời gian chờ 15 phút.
- Khi bấm xác nhận, modal hiển thị spinner và khóa nút để người dùng biết hệ thống đang xử lý.
- Xác thực thành công sẽ đóng modal và ẩn hoàn toàn nút gửi OTP.

Không đưa secret mới vào Git. Cấu hình thật cần đặt trong file local hoặc biến môi trường.

## 6. Tracking vận chuyển và cá koi

Tracking dùng bảng `OrderTrackingEvent`.

Shop có thể thêm mốc:

- Tiêu đề, mô tả, thời gian, địa điểm.
- Tọa độ map.
- Ảnh/video bằng chứng.
- Người phụ trách.
- Nhiệt độ nước và ghi chú oxy cho cá koi.

Khi shop bàn giao vận chuyển, hệ thống tự tạo đúng thứ tự:

- Hàng thường: kiểm tra/đóng gói trước.
- Cá koi: kiểm tra sức khỏe, oxy/nước vận chuyển trước.
- Sau đó mới tạo mốc bàn giao cho đơn vị vận chuyển.

Khách xem timeline và map trong chi tiết đơn.

File chính:

- `backend/api/shop/tracking/add_event.php`
- `backend/api/shop/tracking/list_events.php`
- `backend/api/customer/tracking/list_events.php`
- `frontend/shop/order_detail.php`
- `frontend/customer/shopping/order_detail.php`

## 7. Khiếu nại và bằng chứng

Luồng khiếu nại đã được phục dựng:

- Chỉ nhận khi đơn `Delivered`.
- Upload ảnh/video có preview, tên file, kích thước và tiến trình.
- Hỗ trợ tối đa theo giới hạn API hiện tại.
- Dữ liệu bằng chứng cũ và mới đều đọc được qua `includes/dispute_helpers.php`.
- Shop xem được danh sách từng file bằng chứng.
- Shop có thể chấp nhận hoàn tiền hoặc chuyển admin phán quyết.
- Admin phán quyết gửi thông báo cho cả khách và shop.

Tiền shop thắng khiếu nại dùng cùng công thức với luồng hoàn thành đơn:

- Cơ sở tính phí gồm tiền khách trả và phần voucher sàn tài trợ.
- `PlatformFee` và `NetEarnings` được ghi đúng.

File chính:

- `includes/dispute_helpers.php`
- `backend/api/shop/order_process/submit_dispute.php`
- `backend/api/shop/order_process/resolve_dispute.php`
- `backend/api/admin/final_verdict.php`
- `frontend/customer/shopping/order_detail.php`
- `frontend/shop/orders_manage.php`
- `frontend/shop/order_detail.php`
- `frontend/admin/disputes.php`

Nếu upload qua Cloudflare Tunnel báo `ERR_HTTP2_PROTOCOL_ERROR`, thử lại bằng localhost hoặc chạy tunnel với HTTP/2. PHP local đã được cấu hình cho file review/khiếu nại lớn hơn mức mặc định.

## 8. Thông báo hệ thống

Thông báo dùng bảng `SystemNotifications`.

Đã có:

- Dropdown bám theo vị trí nút chuông khi cuộn/resize.
- Nội dung thông báo đơn hàng có mã đơn, sản phẩm và mã vận chuyển.
- Thông báo khi đơn đã giao.
- Thông báo khi khách gửi khiếu nại.
- Thông báo kết quả phán quyết cho khách và shop.
- Thông báo thưởng Koi xu.
- Thông báo hủy đơn quá hạn.

File chính:

- `assets/js/common/notifications.js`
- `backend/api/notifications/list.php`
- `includes/header.php`

## 9. Review theo đơn và thưởng Koi xu

Product detail là nơi xem/lọc review. Trang chính để viết review là:

`frontend/customer/shopping/review_order.php?order_id=...`

Luồng:

- Khách bấm `Đã nhận hàng`.
- API trả `review_url`.
- Trang chi tiết đơn hiện lời mời đánh giá.
- Trang review gom đánh giá từng sản phẩm và đánh giá shop.
- Hỗ trợ ảnh/video, preview, tiến trình upload và toast.

Giới hạn MVP:

- Tối đa 6 media/review.
- Ảnh tối đa 15MB.
- Video tối đa 150MB.

Thưởng:

- Review sản phẩm: `+200` Koi xu.
- Review shop: `+100` Koi xu.
- Cộng trực tiếp vào `Users.AccountBalance`.
- Ghi `CustomerTransactions` dạng `deposit`.
- `ReviewReward` chỉ dùng chống cộng trùng.

Shop/admin có thể phản hồi review sản phẩm.

File chính:

- `frontend/customer/shopping/review_order.php`
- `backend/api/customer/reviews/add_or_update.php`
- `backend/api/customer/reviews/list.php`
- `backend/api/customer/reviews/shop_add_or_update.php`
- `backend/api/customer/reviews/shop_list.php`
- `backend/api/shop/reviews/reply.php`
- `includes/review_reward_helpers.php`
- `docs/shopping_review_chat_standard.md`

## 10. Chat với shop

Product detail và gian hàng công khai có nút chat.

Chat dùng lại:

- `Conversations`
- `Messages`
- `Attachments`

Khi mở từ product detail, widget nhận ngữ cảnh sản phẩm: shop, ảnh, tên, giá và link. Người dùng có thể gửi thẻ sản phẩm vào hội thoại.

File chính:

- `includes/chat_widget_include.php`
- `assets/js/chat/chat_widget.js`
- `backend/api/chat/get_conversations.php`
- `backend/api/chat/send_message.php`

## 11. Gợi ý sản phẩm và gian hàng công khai

Đã có:

- Thẻ thông tin shop trên product detail.
- Trang công khai `frontend/customer/shopping/shop.php?shop_id=...`.
- Tối đa 8 sản phẩm tương tự ở cuối product detail.
- Sort `Gợi ý cho bạn` trên danh sách sản phẩm.
- Cá nhân hóa nhẹ theo danh mục trong Wishlist.
- Fallback theo đánh giá, lượt bán và sản phẩm mới.

Chưa có bảng tag cứng. “Tag” hiện là:

- Danh mục.
- Từ khóa mềm từ tên/mô tả.
- Tín hiệu Wishlist.

File chính:

- `backend/api/shop/products/list.php`
- `frontend/customer/shopping/products.php`
- `frontend/customer/shopping/product_detail.php`
- `frontend/customer/shopping/shop.php`
- `assets/js/shop/products.js`

## 12. Báo cáo Excel và CSV

Shop:

- Doanh thu.
- Đơn hàng.
- Tồn kho/variant.
- Khiếu nại.

Admin:

- Doanh thu nền tảng/GMV.
- Hiệu suất shop.
- Đơn toàn hệ thống.
- Khiếu nại/refund.
- Yêu cầu rút tiền.

Mỗi báo cáo hỗ trợ:

- `format=xlsx`: Excel OpenXML thật, header đậm, freeze dòng đầu, filter cột.
- `format=csv`: dữ liệu thô UTF-8.

File chính:

- `includes/report_csv_helpers.php`
- `backend/api/shop/reports/export.php`
- `backend/api/admin/reports/export.php`
- `frontend/shop/dashboard.php`
- `frontend/admin/dashboard.php`

## 13. Auto-cancel admin

Nút `Hủy đơn chưa thanh toán quá hạn` chỉ xử lý:

- `Status IN ('Pending', 'Paid')`
- `PaymentStatus IN ('PENDING', 'FAILED')`
- `OrderDate` quá 24 giờ

Không tự hủy:

- `Processing`
- `Shipped`
- `Delivered`
- `Completed`
- `Dispute`
- `AdminReview`
- `Refunded`

Tác vụ không hoàn tiền vì chỉ nhắm vào đơn chưa thanh toán. API yêu cầu `POST`, ghi lịch sử và gửi thông báo.

File:

- `backend/api/admin/auto_cancel_overdue.php`
- `frontend/admin/dashboard.php`

## 14. Database và migration

`backend/database/init.sql` là schema tổng hợp để dựng mới. File đã bao gồm:

- `SystemNotifications`
- `ProductVariant`
- cột variant của `Cart` và `OrderDetail`
- `ProductReviewImage`
- `ShopReview`
- `ReviewReward`
- `OrderTrackingEvent`
- payment method/provider `vnpay`, `vietqr`, `koipay`, `free`

Thứ tự migration cho database cũ:

1. `backend/database/migrations/2026_06_12_shopping_demo_foundation.sql`
2. `backend/database/migrations/2026_06_12_demo_product_variants.sql`
3. `backend/database/migrations/2026_06_12_review_media_shop_reply.sql`
4. `backend/database/migrations/2026_06_13_tracking_flow_refinement.sql`
5. `backend/database/migrations/2026_06_14_review_order_rewards.sql`

Không chạy lại migration demo variant trên database production nếu không muốn thay dữ liệu sản phẩm `37` và `39`.

## 15. Kết quả kiểm tra phục dựng ngày 19/06/2026

Đã kiểm tra:

- PHP lint sạch toàn bộ `321` file PHP trong `backend`, `frontend`, `includes`.
- JS syntax sạch toàn bộ `28` file JS trong `assets`.
- `backend/database/init.sql` dựng thành công database tạm gồm `61` bảng, sau đó database tạm đã được xóa.
- Live DB có `ProductVariant`, `OrderTrackingEvent`, `ReviewReward`, `SystemNotifications`.
- Product detail public trả HTTP 200, có:
  - thẻ shop;
  - 8 sản phẩm tương tự;
  - chat widget;
  - bộ lọc review 5-1 sao, media và phản hồi shop;
  - khối tóm tắt review shop;
  - link sang đơn hoàn thành để viết/cập nhật review.
- Product detail không còn form review cũ; việc viết review chỉ thực hiện theo đúng đơn tại `review_order.php`.
- 10 màn khách/shop/admin chính render HTTP 200 và không tạo warning/fatal mới trong Apache log.
- JavaScript nội tuyến của product detail, danh sách sản phẩm, giỏ hàng, chi tiết đơn, review order, quản lý đơn shop và dashboard admin đều biên dịch sạch.
- API gợi ý sản phẩm, tracking, shop orders, review shop và notification trả JSON hợp lệ.
- Excel shop/admin có chữ ký `PK`; CSV tải thành công.
- API `Pending -> Processing` và `Shipped -> Delivered` đã được test thành công bằng 2 đơn tạm; history, tracking và thông báo tạo đúng.
- Toàn bộ đơn, history, tracking và notification dùng cho smoke test đã được xóa; không còn dữ liệu test.
- API đổi trạng thái từ chối đúng đơn chưa thanh toán và không làm thay đổi dữ liệu.
- API xác nhận nhận hàng và khiếu nại từ chối đúng đơn chưa ở `Delivered`.
- API auto-cancel từ chối request `GET`, chỉ nhận `POST`.
- API tạo đơn từ `CartID` không hợp lệ từ chối đúng và không tạo đơn.
- `git diff --check` cần giữ sạch trước khi commit.

Các thao tác có thể đổi dữ liệu thật chưa được bấm trong lượt phục dựng:

- Auto-cancel thật.
- Mark Delivered thật.
- Xác nhận nhận hàng thật.
- Gửi review mới.
- Phán quyết khiếu nại thật.

Lý do: tránh làm thay đổi dữ liệu demo hiện có ngoài yêu cầu.

## 16. Giao diện marketplace KoiCareS

Module mua sắm đã được xây lại theo hướng marketplace chuyên nghiệp:

- Commerce shell dùng chung gồm tìm kiếm lớn, lối tắt yêu thích/đơn mua và thanh danh mục ngang.
- Trang sản phẩm có sidebar lọc, banner khuyến mãi gọn, cam kết mua sắm và lưới card mật độ cao.
- Card sản phẩm hiển thị danh mục, đánh giá, shop, vị trí, giá, số đã bán, tồn kho, yêu thích và hành động mua.
- Trang chi tiết có breadcrumb, gallery, variant, thông tin shop, đánh giá và sản phẩm liên quan.
- Giỏ hàng dùng bảng sản phẩm và summary sticky trên desktop; card gọn trên mobile.
- Checkout có stepper, form nhận hàng, OTP, phương thức thanh toán và summary sticky.
- Đơn hàng, chi tiết đơn, tracking, khiếu nại, wishlist, review và gian hàng công khai dùng chung design system.
- Mục tiêu chạm tối thiểu 44px, focus rõ, không tràn ngang tại viewport 390px và 1280px.
- Ảnh/banner quan trọng dùng asset local, không phụ thuộc URL Facebook tạm thời.
- Tên thương hiệu cũ `KoiLover` đã được thay thành `KoiCareS`.

File giao diện dùng chung:

- `includes/shopping_commerce_header.php`
- `assets/css/shop/customer-commerce.css`
- `assets/css/shop/products.css`
- `assets/js/shop/products.js`

## 17. Việc tiếp theo

Ưu tiên ngay:

1. Chạy demo end-to-end bằng tài khoản thật:
   - mua variant;
   - checkout một phần giỏ;
   - OTP;
   - shop xử lý;
   - tracking;
   - Delivered;
   - nhận hàng;
   - review/Koi xu;
   - khiếu nại;
   - admin phán quyết;
   - tải Excel/CSV.
2. Chuẩn bị dữ liệu demo đẹp và backup database.
3. Chuẩn hóa tên variant/sản phẩm cũ đang bị lỗi dấu trực tiếp trong dữ liệu database.

Không dùng `git restore .`, `git reset --hard`, `git checkout --` hoặc `git clean` khi các thay đổi này chưa được commit.

## 18. Bản nâng cấp ngày 20/06/2026

### 18.1. Khôi phục quản lý sản phẩm Shop/Admin

Lỗi phát sinh do renderer card marketplace dành cho khách ghi đè renderer quản lý.

Đã sửa:

- Shop/Admin nhìn lại được nút `Sửa nhanh` và `Xóa` trên từng sản phẩm.
- Nút `Thêm mới` mở đúng form.
- Modal thêm/sửa và modal xác nhận xóa có lớp overlay, giới hạn chiều cao và responsive.
- Trang khách vẫn dùng card marketplace, không bị lẫn thao tác quản trị.

File chính:

- `frontend/shop/products.php`
- `assets/js/shop/products.js`
- `assets/css/shop/products.css`

### 18.2. Sửa trang yêu thích

Trang Wishlist trước đây bắt nhầm lỗi JavaScript thành `Lỗi kết nối máy chủ`.

Đã sửa:

- Tách helper escape/format/add cart riêng cho Wishlist.
- Không còn phụ thuộc vào toàn bộ `products.js`.
- Hiển thị lỗi API thật nếu backend trả lỗi.
- Tải, sắp xếp, bỏ yêu thích và thêm giỏ hoạt động bình thường.

File:

- `frontend/customer/shopping/wishlist.php`
- `assets/js/shop/wishlist.js`

### 18.3. Kho ưu đãi và ví voucher khách hàng

Đã bổ sung luồng voucher kiểu marketplace:

- Trang `frontend/customer/shopping/promotions.php`.
- Khách xem voucher toàn sàn và voucher của shop.
- Khách lưu/bỏ lưu voucher vào ví cá nhân.
- Gian hàng công khai hiển thị voucher riêng của shop để khách lưu.
- Checkout mở danh sách voucher đã lưu, chỉ hiện mã phù hợp với shop và giá trị đơn.
- Vẫn giữ ô nhập mã thủ công làm phương án dự phòng.
- API áp voucher kiểm tra session và quyền sở hữu đơn hàng.

Database:

- Bảng mới `SavedVoucher`.
- Migration: `backend/database/migrations/2026_06_19_customer_saved_vouchers.sql`.
- `backend/database/init.sql` đã được cập nhật.

API/UI chính:

- `backend/api/shop/vouchers/customer_list.php`
- `backend/api/shop/vouchers/save.php`
- `backend/api/shop/vouchers/apply.php`
- `assets/js/shop/customer-vouchers.js`
- `assets/css/shop/customer-vouchers.css`
- `frontend/customer/shopping/promotions.php`
- `frontend/customer/shopping/shop.php`
- `frontend/customer/shopping/checkout.php`

Migration có thêm hai voucher demo còn hiệu lực:

- `KOICARE10`: voucher toàn sàn, giảm 10%, đơn từ 100.000đ.
- `NHATSHOP15`: voucher shop `UserID=6`, giảm 15%, đơn từ 150.000đ.

### 18.4. Giao diện Shop/Admin thống nhất

Đã thêm design system quản trị dùng chung:

- Thanh điều hướng riêng cho Seller Center và Admin.
- Chuẩn hóa nền, card, KPI, bảng, form, tab, modal và nút chính.
- Áp dụng tự động cho toàn bộ trang trong `frontend/shop/` và `frontend/admin/`.
- Trang tranh chấp Admin được làm lại header, thẻ hồ sơ, thông tin hai bên, hành động và modal nhập lý do phán quyết.
- Không thay đổi API/trạng thái nghiệp vụ cũ.

File:

- `assets/css/shop/management-commerce.css`
- `includes/header.php`
- `frontend/admin/disputes.php`

### 18.5. Kết quả kiểm tra

Đã kiểm tra trực tiếp bằng tài khoản Customer, Shop và Admin:

- Thêm/Sửa/Xóa sản phẩm: modal mở đúng; không thực hiện xóa dữ liệu thật khi test.
- Wishlist tải đúng 2 sản phẩm thử, không có lỗi JavaScript.
- Trang Ưu đãi tải voucher và lưu voucher vào ví thành công.
- Gian hàng shop hiển thị voucher riêng.
- Checkout đơn `#154` chọn `NHATSHOP15` từ ví và tính đúng:
  - tạm tính 165.000đ;
  - giảm 24.750đ;
  - còn 140.250đ.
- Trang tranh chấp Admin hiển thị hồ sơ `AdminReview` và mở modal phán quyết đúng; không gửi phán quyết thật khi test.
- HTTP 200 cho 6 trang Admin và 5 trang Shop chính.
- Không tràn ngang tại desktop mặc định và viewport mobile 390px.
- Không có console error trong vòng kiểm thử cuối.

Lưu ý: file đăng nhập thử cục bộ `__codex_session.php` chỉ dùng khi kiểm tra và phải được xóa trước commit.

## 19. UI polish pass bang Taste + UI/UX Pro Max ngay 25/06/2026

Da them mot lop giao dien moi cho module mua sam, uu tien nang chat luong nhin va cam giac su dung ma khong doi API hay nghiep vu:

- Storefront dung token moi gon hon: nen trung tinh, chu xanh dam, teal lam mau hanh dong, cam lam mau nhan va shadow tiet che.
- Trang danh sach san pham co hero lon hon, bo loc chac hon, card san pham ro gia/tinh trang/hanh dong hon va mobile grid on dinh hon.
- Cac trang khach hang dung chung polish pass cho cart, checkout, orders, order detail, product detail, wishlist, review va shop public.
- Shop/Admin co management pass moi cho nav, KPI, card, bang, form, modal, sticky tabs va cac trang dung Tailwind rieng nhu quan ly don hang.
- Khong sua luong trang thai don, khong sua database, khong doi route.

File chinh:

- `assets/css/shop/customer-commerce.css`
- `assets/css/shop/products.css`
- `assets/css/shop/management-commerce.css`

## 20. UI correction pass ngay 25/06/2026

Da sua cac diem bi phan hoi sau vong polish dau:

- Header chinh duoc ep sticky bang class rieng `kc-main-header`; khong con phu thuoc vao overflow cua trang con.
- Thanh commerce search/danh muc sticky duoi header chinh tren cac trang mua sam.
- Link `Cua hang` tren header desktop/mobile tro ve trang public `frontend/customer/shopping/products.php`.
- Neu khach vao route cu `frontend/shop/products.php`, he thong tu chuyen ve storefront public thay vi bat dang nhap.
- Trang uu dai va voucher tren shop public dung lai ticket card moi, dong bo font Outfit va tu lam sach note co nhan `[Ten hien thi]`/`[Mo ta]`.
- DB demo da cap nhat note cho `KOICARE10` va `NHATSHOP15` de khong con ky tu hong dau.

File chinh:

- `includes/header.php`
- `frontend/shop/products.php`
- `frontend/customer/shopping/shop.php`
- `frontend/shop/vouchers.php`
- `assets/css/shop/customer-commerce.css`
- `assets/css/shop/customer-vouchers.css`
- `assets/css/shop/products.css`
- `assets/css/shop/management-commerce.css`
- `assets/css/shop/vouchers.css`
- `assets/js/shop/customer-vouchers.js`

## 21. Admin/Shop UI correction pass ngay 25/06/2026

Phan hoi moi cho thay nhieu trang Admin/Shop khong nhin thay thay doi vi cac trang co inline style rieng duoc khai bao sau header, lam CSS chung bi ghi de.

Da sua:

- Them late stylesheet `assets/css/shop/management-polish.css`.
- `includes/header.php` preload file nay va append lai sau `DOMContentLoaded` cho trang Admin/Shop, de lop polish thang cac style noi tuyen cu.
- Trang `frontend/admin/disputes.php` duoc thay lai thanh case workbench:
  - hero phan quyet tranh chap;
  - tab dang cho xu ly / lich su phan quyet;
  - moi don la mot ho so gom gia tri don, thoi gian, khach, shop, ly do, bang chung, tac dong tai chinh;
  - bo emoji trong UI, dung Font Awesome cung he voi header;
  - modal phan quyet giu nguyen API `backend/api/admin/final_verdict.php`.
- Khong sua cong thuc hoan tien, phi phat, ghi doanh thu shop hoac trang thai don.

File chinh:

- `assets/css/shop/management-polish.css`
- `frontend/admin/disputes.php`
- `includes/header.php`

## 22. Customer shopping flow UI pass ngay 25/06/2026

Da xu ly tiep phan hoi ve cac trang khach hang trong module mua sam:

- Header chinh `kc-main-header` van la header sticky khi cuon trang.
- Thanh marketplace/search/danh muc khong con duoc gan vao cac trang flow ca nhan: wishlist, cart, checkout, orders, order detail va review order.
- Thanh marketplace van giu cho cac trang kham pha/mua sam nhu products, product detail, promotions va shop public.
- Them stylesheet cuoi `assets/css/shop/customer-flow.css` de ep dong bo Outfit, spacing, card, badge, button, form va responsive cho cac trang flow.
- Wishlist, don mua, chi tiet don, gio hang, checkout va review order co dieu huong nho rieng, bo cuc day du hon va khong con cam giac trang mau so sai.
- Wishlist, orders, cart va order detail co them khoi tong quan/stats doc tu du lieu hien co, khong ghi them database.
- Sua chu trong gio hang: bo markdown `**Xac nhan**`, style lai dong `Se duoc tu van sau`, va bo emoji trong cac UI/notification hien thi chinh.
- Khong sua API, database, trang thai don, tinh tien, ton kho hoac luong thanh toan.

File chinh:

- `assets/css/shop/customer-flow.css`
- `assets/css/shop/customer-commerce.css`
- `assets/css/shop/cart.css`
- `assets/css/shop/orders.css`
- `assets/css/shop/wishlist.css`
- `frontend/customer/shopping/wishlist.php`
- `frontend/customer/shopping/cart.php`
- `frontend/customer/shopping/checkout.php`
- `frontend/customer/shopping/orders.php`
- `frontend/customer/shopping/order_detail.php`
- `frontend/customer/shopping/review_order.php`

## 23. Nang cap chatbot AI ngay 07/07/2026

Da nang cap chatbot he thong tu prompt co ban sang tro ly co ngu canh du an:

- Them file kien thuc dung chung `includes/ai_project_knowledge.php`.
- Chatbot nam cac module chinh cua KoiCareS: tai khoan, ho ca, ca Koi, cong cu cham soc, AI suc khoe, cong dong, thong bao, vi KoiPay, Shop/Admin.
- Trong tam kien thuc mua sam gom: san pham/variant, gio hang chon mot phan, checkout, Firebase phone OTP, voucher, VietQR/VNPay/KoiPay/free order, trang thai don, tracking, khieu nai, refund, review, thuong Koi xu, chat voi shop, bao cao.
- API `backend/api/ai/chatbot.php` nap kien thuc he thong, ngu canh user/session, trang hien tai va co the doc du lieu that cua don/san pham/gio hang neu user co quyen.
- API uu tien bien moi truong `GEMINI_API_KEY` neu muon dung Gemini that; neu chua co key hop le, chatbot dung lop tra loi noi bo theo kien thuc du an de demo khong bi loi.
- Widget `assets/js/ai/chatbot.js` gui them `page_url`, `page_title`, cat gon lich su hoi thoai va hien thi cau tra loi nhieu dong ro hon.
- Neu Gemini loi hoac tra ve rong, backend co cau tra loi fallback theo tu khoa de demo khong bi im lang.
- Khong sua database, khong doi luong mua hang, khong doi trang thai don hay cong thuc tien.

File chinh:

- `includes/ai_project_knowledge.php`
- `includes/ai_module_knowledge.php`
- `backend/api/ai/chatbot.php`
- `assets/js/ai/chatbot.js`

### 23.1. Chatbot multi-module routing

Da nang tiep chatbot theo huong router kien thuc:

- Them `includes/ai_module_knowledge.php` lam catalog module rieng.
- Moi cau hoi chi nap 1-4 module lien quan thay vi nhoi toan bo kien thuc vao prompt.
- Cac module da co kien thuc sau hon:
  - mua sam/order/payment/voucher/review;
  - ho ca va ca Koi;
  - thong so nuoc;
  - tinh muoi;
  - feeding/AI feeding;
  - AI kiem tra suc khoe;
  - cong dong;
  - vi/giao dich/rut tien;
  - admin/bao cao/tranh chap;
  - tai khoan/ho so;
  - thong bao.
- Chatbot co the doc them ngu canh that theo quyen:
  - san pham/variant;
  - don hang/tracking/history;
  - gio hang;
  - ho ca;
  - ca Koi va lich su tang truong;
  - thong so nuoc gan nhat;
  - feeding plan gan nhat;
  - vi/giao dich gan nhat;
  - bai viet cong dong;
  - tong quan nhanh admin.
- Da sua rule ID de `ho #1`/`ca #1` khong bi hieu nham thanh `don #1`.
- Da sua pattern module de `.php` khong bi hieu nham thanh chi so `pH`, va tu `nam` trong cau "nam o dau" khong bi hieu nham thanh benh nam.
- Da Viet hoa lop fallback noi bo: khi chua co `GEMINI_API_KEY` hoac Gemini loi, chatbot van tra loi co dau, bot hon may moc va khong lo nhan module.
- Neu hoi kieu "ho ca co bao nhieu con" ma chua co PondID, fallback se doc tong quan ho/cac so ca theo user dang nhap; neu guest thi yeu cau dang nhap/mo trang Ho ca.
- Kien thuc noi bo/router la nguon du lieu dung; Gemini chi nen dong vai tro dien dat, suy luan va hoi-dap tu nhien hon. Khong nen bo fallback noi bo vi can demo on dinh khi key/API loi.

### 23.2. Cau hinh Gemini API key

Da gom cac tinh nang dung Gemini ve bien moi truong `GEMINI_API_KEY`:

- chatbot AI he thong;
- AI thong so nuoc qua `backend/api/ai/gemini.php`;
- AI suc khoe/phac do dieu tri qua `backend/api/ai/gemini_health.php`;
- AI feeding qua `backend/api/customer/feeding/feeding_advisor.php`.

Khong con hardcode Gemini API key trong cac endpoint tren. Firebase phone OTP va PayOS la key khac, khong dung chung `GEMINI_API_KEY`.

Cach cau hinh local de demo:

- Tao/cap nhat file `.env` o thu muc goc project.
- Dien `GEMINI_API_KEY=your_new_key_here`.
- `.env` da nam trong `.gitignore`, khong commit file nay.
- Neu da set bien moi truong Windows va co `.env`, he thong uu tien key trong `.env` de demo local de kiem soat hon.

### 23.3. Lam dep phan hoi chatbot AI he thong

Da sua chatbot AI mau cam:

- `assets/js/ai/chatbot.js`: render Markdown nhe cho phan hoi bot, nen `**...**` thanh chu dam va dong `* ...` thanh bullet that, khong con lo dau sao tho tren UI.
- `assets/js/ai/chatbot.js` va `assets/css/ai/chatbot.css`: ep rieng widget AI dung font Times New Roman, bubble bot sang hon, text/link dai tu xuong dong de khong tran khung.
- `includes/ai_project_knowledge.php` va `includes/ai_module_knowledge.php`: khong dua URL tho vao ngu canh tra loi, them rule khong lo URL noi bo/query string/UserID/ShopID; khi o shop/san pham thi noi tu nhien nhu "gian hang hien tai" hoac "san pham nay".
- `backend/api/ai/chatbot.php`: loc lai phan hoi cuoi cung truoc khi tra ve UI va truoc khi luu history, tranh Gemini/fallback nhac `shop.php?shop_id=...` hay link noi bo trong cau tra loi nguoi dung.

## 24. Sua uu tien du lieu form trong bo tinh thuc an ngay 08/07/2026

Da sua `backend/api/customer/feeding/feeding_advisor.php`:

- Frontend `assets/js/customer/feeding.js` da gui `avg_weight` va `fish_count` tu form, nhung backend truoc do van uu tien tinh lai tu `KoiFish.Weight` trong database.
- Neu ca trong database co `Weight = 0`, API bao loi "Trong luong trung binh khong hop le (0 kg)" du user da nhap can nang trung binh trong form.
- Backend nay uu tien du lieu form neu user gui `fish_count > 0` hoac `avg_weight > 0`.
- Khi user nhap can nang trung binh, `total_weight` duoc tinh lai bang `fish_count * avg_weight`, de AI/manual feeding dung dung so vua nhap.
- Neu database khong co can nang ca nhung form co du lieu hop le, body state tam coi la binh thuong thay vi suy ra ca gay do Weight = 0.

## 25. KoiCareS Shop cho san pham he thong ngay 08/07/2026

Da sua luong chi tiet/gian hang san pham he thong trong module mua sam:

- San pham do Admin tao bang API shop hien co `ShopID = NULL`, nen trang chi tiet truoc do khong render thong tin shop va khong co nut chat.
- `frontend/customer/shopping/product_detail.php` nay tao fallback "KoiCareS Shop" cho san pham khong co `ShopID`, hien thi thong tin shop, thong ke san pham he thong va nut chat ve tai khoan Admin ho tro dau tien.
- Link "Xem gian hang" cua nhom nay tro toi `frontend/customer/shopping/shop.php?shop_id=system`.
- `frontend/customer/shopping/shop.php` ho tro gian hang he thong, chi liet ke cac san pham `ShopID IS NULL OR ShopID = 0`, va van giu nguyen luong shop thuong.
- Tab mo ta san pham duoc doi tu do van ban tho sang layout co tom tat, diem noi bat, noi dung chi tiet va thong tin nhanh de nhin giong san thuong mai dien tu hon.

## 26. Sua chat shop, mobile detail va goi y tim kiem ngay 08/07/2026

Da sua tiep cac diem tren trang mua sam:

- `frontend/customer/shopping/product_detail.php`: nut `Chat voi shop` truoc do bi dat handler ben trong ham review form nen khong chay o trang binh thuong. Da tach thanh `bindProductChatButtons()` va goi ngay khi trang load.
- `assets/css/shop/product_detail.css`: them mobile guard cuoi file de ep trang chi tiet ve 1 cot tren mobile, tranh rule desktop sau do ghi de lam tran ngang.
- `includes/shopping_commerce_header.php` va `assets/css/shop/customer-commerce.css`: thanh search marketplace co dropdown goi y san pham khi user dang go tu khoa.
- `assets/js/shop/products.js` va `assets/css/shop/products.css`: o tim kiem trong trang danh sach san pham cung co goi y nhanh, chon goi y se mo thang chi tiet san pham.
- `assets/css/ai/chatbot.css` va `assets/js/ai/chatbot.js`: doi header/input cua chatbot AI sang class rieng, scope CSS vao `#chatbot-container` de khong bi chat shop ghi de mau cam thanh mau khac.
- `includes/header.php`: them `?v=filemtime` cho chatbot CSS/JS va them guard CSS nho de domain/proxy/trinh duyet khong giu asset cu lam header AI quay ve mau xanh.
- `assets/js/shop/products.js` va `assets/css/shop/products.css`: tang carousel hero marketplace len 6 slide, dung bo anh local moi trong `assets/images/marketplace/`, tang chieu cao hero va can object-position de anh Koi ro net hon.
- Khong sua database, khong doi API mua hang/thanh toan/don hang.

## 27. Nang giao dien chat shop va tin nhan san pham ngay 08/07/2026

Da nang cap widget chat shop trong module mua sam:

- `includes/chat_widget_include.php`: thiet ke lai header, thanh san pham dang xem, bubble tin nhan, composer va responsive mobile de widget bot so sai, giong chat thuong mai dien tu hon.
- `assets/js/chat/chat_widget.js`: nut `Gui san pham nay` khong con chen ten + link vao input nua; thay vao do gui tin nhan `product_link` co payload san pham gom ten, anh, gia, link va ma san pham.
- `assets/js/chat/chat_widget.js`: tin nhan `product_link` render thanh card san pham co anh, gia va nut xem; cac tin nhan text cu kieu "Minh muon hoi ve san pham..." van duoc nhan dien va hien thi lai thanh card.
- `assets/js/chat/chat_widget.js`: text/link dai duoc boc dong bang `overflow-wrap:anywhere`, tranh loi nen bubble khong om tron URL dai.
- `assets/js/chat/chat_widget.js` va `includes/chat_widget_include.php`: header ten shop trong chat co link ve gian hang, card san pham dung nen sang hon va ten san pham khong bi be tung chu tren mobile.
- `backend/api/chat/send_message.php`: chap nhan `msg_type=product_link`, lam sach payload san pham truoc khi luu vao `Messages.Content`, cap nhat preview hoi thoai dang `[San pham] Ten san pham`.
- Khong sua schema vi bang `Messages` da co san enum `product_link`.

### 27.1. Chat shop product preview va quick replies

Da nang tiep chat shop de giong tinh nang chat cua san TMĐT hon:

- `backend/api/chat/get_messages.php`: hydrate `ProductPreview` cho tin nhan san pham bang cach doc `productId` tu JSON payload hoac URL `product_detail.php?id=...`, sau do lay ten/anh/gia/ton kho/shop/category tu DB.
- Tin nhan cu chi co text + URL cung co the hien lai anh san pham that neu URL co product id.
- `assets/js/chat/chat_widget.js`: card san pham uu tien `ProductPreview`, hien anh that, gia, ma san pham, trang thai con/hết hang va danh muc.
- `includes/chat_widget_include.php`: them quick replies trong composer: hoi con hang, tu van chon loai, thoi gian giao.
- `assets/js/chat/chat_widget.js`: them nhan trang thai tin nhan `Dang gui`/`Da gui` cho luong gui tin.
- `includes/chat_widget_include.php`: empty inbox duoc thiet ke lai de co huong dan mo chat tu trang san pham.
- Khong sua database. Cac nang cap lon nhu typing indicator that, online/offline that, WebSocket/realtime va SLA shop nen lam sau neu co them bang/API trang thai.

### 27.2. Avatar shop va tra loi tu dong

Da nang chat shop tiep theo huong TMĐT:

- `frontend/customer/shopping/product_detail.php` va `frontend/customer/shopping/shop.php`: truyen them `shopAvatar` vao context chat.
- `backend/api/chat/get_conversations.php`: normalize avatar hoi thoai de cac duong dan `/uploads/...` chay dung trong project subfolder.
- `backend/api/chat/get_messages.php`: tra them `SenderName`, `SenderAvatar`, `SenderRole`, `IsAutoReply` cho tung tin nhan.
- `includes/chat_widget_include.php` va `assets/js/chat/chat_widget.js`: header chat hien avatar shop that, tin nhan phia shop/co doi tac hien avatar canh bubble.
- `backend/api/chat/send_message.php`: tao auto-reply tu shop khi khach gui san pham hoac hoi cac mau pho bien:
  - con/hết hang;
  - giao hang/ship;
  - gia/uu dai/voucher;
  - tu van chon san pham.
- Auto-reply luu bang `Messages` hien co voi prefix noi bo `[AUTO_REPLY]`; frontend an prefix va hien badge `Tu dong`.
- Chua them schema moi. Cac muc nen lam sau: shop tu cau hinh mau tra loi, online/offline that, typing indicator that, websocket/realtime, SLA phan hoi, phan cong nhan vien shop.

## 28. Polish modal nhan hang va vi shop ngay 10/07/2026

Da sua hai diem UI trong module mua sam/shop:

- `frontend/customer/shopping/order_detail.php`: modal "Da nhan hang" khong con dang alert tho; doi thanh modal nghiep vu co backdrop blur, icon, noi dung tac dong, nut phu/chinh ro rang va loading state khi xac nhan.
- Khi modal nhan hang mo tren mobile, tam an `#chat-widget-container`, `#ai-robot-launcher` va `#chatbot-container` de khong che nut "Xac nhan hoan thanh".
- `frontend/shop/wallet.php`: lam lai giao dien vi shop thanh wallet dashboard gom hero, card so du kha dung, quỹ bao dam, cac chi so phu va lich su giao dich gon hon.
- Sua loi so tien trong vi/ký quỹ bi trang mat chu do CSS polish chung ep `.wallet-container .balance-card` ve nen trang. Trang vi nay dung class rieng `wallet-balance-card`, mau chu toi ro va khong phu thuoc gradient cu.
- Bo emoji trang tri trong wallet, thay bang Font Awesome de nhin dong bo hon.
- Khong sua database, khong doi cong thuc tien, khong doi luong `confirm_receipt.php` hay rut tien.

### 28.1. Inbox chat trung tam cho shop

Da sua luong chat cua shop de khong phai di toi tung trang co nut chat moi tra loi duoc khach:

- `includes/header.php`: them muc `Tin nhan` vao thanh Seller Center desktop, them link `Tin nhan khach hang` trong mobile sidebar va include chat widget tren moi trang `frontend/shop/*`.
- `includes/chat_widget_include.php`: khi role la Shop/Admin, nut noi chat doi thanh pill `Tin nhan khach hang`, header la `Tin nhan khach hang`, subtitle la `Hop thu Seller Center`, quick replies doi sang mau tra loi nhanh cua shop.
- `assets/js/chat/chat_widget.js`: them `openGlobalChatInbox()` va trigger chung `[data-open-chat-inbox]`; mo inbox tu nav, tu nut noi, tu `#messages` hoac `?open_chat=1`.
- `assets/js/chat/chat_widget.js`: badge unread cap nhat ngay ca khi chat dang dong, polling nen 15 giay khi dong va 1 giay khi inbox dang mo.
- `assets/js/chat/chat_widget.js`: them alias `openChatWith()` de cac nut chat cu trong trang chi tiet don shop van chay; tach context hoi thoai va context san pham de shop mo inbox khong bi hien sai "dang tu van theo san pham".
- Khong sua database/API schema; tiep tuc dung `Conversations`, `Messages`, `get_conversations.php`, `get_messages.php`, `send_message.php`.

### 28.2. Polish vi KoiPay khach hang

Da lam lai `frontend/users/wallet.php` de vi khach khong con dang card + bang tho:

- Giao dien moi co hero `Vi KoiPay cua toi`, card so du toi mau, nut hanh dong nhanh `Nap tien`, `Don hang cua toi`, `Yeu thich`.
- Them cac chi so nhanh: da thanh toan, da hoan ve vi, Koi xu danh gia, chi trong thang.
- Lich su giao dich doi tu bang sang danh sach card co icon, nhan loai giao dich, link don hang va so tien tach mau cong/tru.
- Nut `Nap tien` khong con dung `alert()` mac dinh; doi thanh modal rieng, giai thich tinh nang nap truc tiep dang kiem thu va cac nguon tien hien co trong vi.
- Responsive mobile 1 cot, nut cao de cham, khong tran ngang; khong sua database/API hay cong thuc tien.

### 28.3. Polish giao dien sau thanh toan

Da lam lai trai nghiem ket qua thanh toan de khong con dang card/debug tho:

- `frontend/thanks.php`: gom thanh mot result page chuyen nghiep cho cac trang thai `PAID`, `PENDING`, `FAILED`, `CANCELLED`; lay du lieu that tu `Orders`, `Payment`, `OrderDetail`.
- Trang ket qua co tom tat giao dich, timeline buoc tiep theo, hotline doi soat, nut theo doi chi tiet don va tiep tuc mua sam.
- Responsive mobile uu tien hien ket qua truoc, nut cham cao 48px, khong tran ngang.
- `frontend/cancel.php`: doi sang endpoint xu ly va redirect ve `thanks.php`; dung prepared statement, khong huy cac don da `PAID`.
- `backend/api/payment/vnpay_return.php`: bo output HTML/debug sau callback; sau khi cap nhat DB se redirect ve result page chung, bao gom nhanh thanh cong, that bai, huy va loi xac thuc.
- Khong sua schema database, khong doi cong thuc tien hay ton kho ngoai luong VNPay san co.

## 29. Production optimization pass ngay 10/07/2026

Da thuc hien pass toi uu production cho shopping/payment/chat:

- Backup truoc khi sua tai `backups/20260710_1340_pre_optimization/`: co SQL dump, code snapshot zip, `.env.local.backup`, `git_status_short.txt`, `git_diff_binary.patch`, `git_untracked.txt`.
- Them `includes/site_config.php` va `includes/seo_meta.php` de dung chung brand/support/social/base URL va render canonical, Open Graph, Twitter Card, JSON-LD.
- Them `sitemap.php` va `robots.txt`; sitemap sinh dong trang tinh, product detail va shop public.
- Them `.env.example` cho social/support/payment/AI keys; `backend/api/payment/config.php` khong con hardcode PayOS/VNPay secret, checkout disable cong thanh toan thieu key thay vi trang trang/lo debug.
- Them trang `frontend/customer/shopping/policies.php` va link trust layer tu product detail, checkout, order detail, shop page.
- Them migration `backend/database/migrations/2026_07_10_chat_commerce_hardening.sql`, dong bo `init.sql` voi `ShopChatSettings` va `ChatTypingStatus`.
- Them API chat `backend/api/chat/settings.php`, `backend/api/chat/typing.php`; `get_messages.php` tra them metadata online/typing, `send_message.php` doc auto-reply settings neu co.
- Them `includes/security/csrf.php`; chat POST quan trong (`send_message`, `typing`, `settings`, `recall_message`) kiem CSRF token.
- Chat widget hien online/offline, typing indicator, quick replies co the nap tu settings, va van tuong thich response chat cu.
- Performance polish nho: lazy/async cho anh product/shop, hero marketplace co eager/lazy/fetchpriority, mobile smoke khong horizontal scroll cho products/product detail/shop/policies.
- `backend/api/customer/reviews/shop_list.php` tra success rong cho san pham he thong `ShopID` null de product detail khong bi console 404.

Da test:

- PHP lint cac file moi/sua lien quan production pass.
- `node --check assets/js/chat/chat_widget.js` va `assets/js/shop/products.js`.
- Chay migration local, xac nhan co bang `ShopChatSettings`, `ChatTypingStatus`.
- Browser smoke desktop/mobile cho products, product detail, shop system, policies: status 200, khong scroll ngang, co OG title/image.
- HTTP smoke sitemap/robots tra 200; chat endpoints khi chua dang nhap tra 401 an toan.

### 29.1. Fix UI commerce sau production pass ngay 10/07/2026

Da sua cac loi phat hien sau khi review tren Chrome/mobile:

- `frontend/customer/shopping/policies.php`: bo `shopping_commerce_header.php` khoi trang chinh sach de khong hien raw marketplace header khi CSS shell khong duoc load trong ngu canh nay.
- `backend/api/shop/products/list.php`, `assets/js/shop/products.js`, `includes/shopping_commerce_header.php`: them `scope=public/manage`. Marketplace va search goi y luon xem toan san, con trang quan tri shop van chi tra san pham cua shop dang dang nhap.
- Sua bug `order_by` mac dinh trong API product list: khi khong truyen `order_by` khong con tao SQL `ORDER BY P. DESC`.
- `assets/css/shop/customer-flow.css`: sua cart mobile 390px de grid co cot checkbox/anh/noi dung ro rang, khong con chong anh voi ten san pham va khong scroll ngang.
- `includes/header.php`: nap `management-polish.css` la stylesheet that va day link xuong cuoi head sau `DOMContentLoaded` de vua khong bi FOUC vua giu vai tro polish layer.
- `assets/css/shop/management-polish.css`: polish modal tao/sua san pham shop, form phan loai, chi tiet don shop va responsive mobile cho bang san pham/tracking.
- `assets/css/shop/wishlist.css` va `customer-flow.css`: polish wishlist header/toolbar/card va ep mobile nho ve 1 cot khi can de tranh bop nut/chu.

Da test:

- `php -l` cho `includes/header.php`, `frontend/customer/shopping/policies.php`, `frontend/shop/order_detail.php`, `frontend/customer/shopping/wishlist.php`, `backend/api/shop/products/list.php`.
- `node --check assets/js/shop/products.js`.
- HTTP local: policies 200 va khong con `commerce-shell`; product API `scope=public` tra JSON sach.
- Chrome headless 390px: cart, wishlist, shop order detail va modal tao san pham khong horizontal scroll; shop scope public tra 36 san pham, manage shop `nhat` tra 9 san pham `ShopID=6`.

### 29.2. Tiep tuc hardening production plan ngay 11/07/2026

Da tiep tuc cac muc con thieu trong plan production shopping/payment/chat:

- `includes/header.php`: them title tinh cho cac trang chua co head rieng, giu `document.title` fallback; neu trang da render SEO truoc do thi khong render duplicate title/viewport.
- `includes/site_config.php`: sua `kcs_public_url()` de khong lap `/HeThongChamSocCaKoi` khi path dau vao da co app path; `og:image` product detail khong con bi double path.
- `includes/header.php`: them breakpoint mobile nho `max-width: 380px` cho header, giam gap/logo va an notification de 375px khong bi tran ngang; nut phone/cart/login/avatar giu vung cham 44px.
- `backend/api/shop/products/delete.php`: endpoint xoa san pham shop chi nhan POST/DELETE JSON, kiem session role, ownership va CSRF, khong con xoa bang GET redirect.
- `assets/js/shop/products.js`: xoa san pham goi POST JSON co `X-CSRF-Token`, khong coi response non-JSON/fetch fail la thanh cong.
- `frontend/customer/shopping/checkout.php`: them hidden CSRF token cho form checkout va session payment intent truoc khi tao link thanh toan.
- `backend/api/payment/create_payment.php`: yeu cau checkout payment intent con han truoc khi tao payment link, giam nguy co goi truc tiep endpoint thanh toan.
- `frontend/cancel.php`: chi cap nhat huy don/payment neu user hien tai la chu don; truy cap sai khong duoc mutate DB.
- `backend/api/payment/vnpay_return.php`: bo nhanh cancel truoc khi verify hash; moi response VNPay deu qua kiem tra checksum roi moi cap nhat trang thai.
- Review endpoints quan trong (`customer/reviews/*`, `shop/reviews/*`) da kiem CSRF; frontend review append token vao FormData.
- `frontend/shop/chat_settings.php`, `assets/css/shop/chat-settings.css`, `assets/js/chat/chat_settings.js`: them trang Seller Center de shop cau hinh auto-reply, loi chao, quick replies va mau tra loi ton kho/ship/uu dai.
- Performance tiep: anh product/cart/checkout/order/review lazy + async, video preview preload metadata; hero/main product image giu uu tien cao.
- Da kiem PHP GD local khong co `imagewebp`, nen pass nay khong tao WebP moi, chi toi uu loading/dimensions.

Da test:

- `php -l` tat ca PHP changed/untracked lien quan pass nay: 72 file OK.
- `node --check` tat ca JS changed/untracked lien quan pass nay: 6 file OK.
- MySQL local co bang `Product` va `ShopChatSettings`.
- HTTP smoke: product detail co title/canonical/OG image dung path; sitemap tra XML 200; robots tro sitemap production.
- Security smoke: product delete POST thieu CSRF tra `403`; chat settings POST thieu CSRF tra `403`; chat settings POST dung token tra `200`.
- Chrome headless CDP mobile: products, product detail, cart, wishlist, shop chat settings, policies deu `overflow=0` o 390px va 375px.

### 29.3. Sua loi mojibake tren marketplace ngay 11/07/2026

Da sua loi chu tieng Viet hien thanh `Tá»•ng quan`, `Chá»n Ä‘Ãºng...` tren trang marketplace:

- `includes/header.php`: convert lai cac dong bi mojibake ve UTF-8 dung, header/nav/topbar/mobile sidebar hien tieng Viet binh thuong.
- `assets/js/shop/products.js`: convert lai cac chuoi JS bi mojibake, bao gom banner hero, toast, label filter, danh sach tinh thanh va card san pham.
- Khong convert hang loat toan repo; chi sua 2 file dang sinh ra loi tren trang products de tranh lam hong cac file da dung UTF-8.

Da test:

- `php -l includes/header.php`.
- `node --check assets/js/shop/products.js`.
- HTTP products page tra HTML co `Tong quan`, `Ho ca`, `Cua hang`, `San pham danh cho ho ca Koi` dung tieng Viet co dau.

### 29.4. Visible UI polish Seller Center va commerce flow ngay 11/07/2026

Da tiep tuc dung `ui-ux-pro-max` de lam cac thay doi UI nhin thay ro hon, khong doi nghiep vu:

- `assets/css/shop/management-polish.css`: them lop Seller Center visible upgrade cho quan ly san pham, quan ly don, voucher va chat settings. Header quan tri, KPI cards, toolbar, order card, voucher card va modal co border/shadow/spacing dong bo hon.
- `assets/css/shop/management-polish.css`: responsive mobile rieng cho Seller Center bang `body:has(...)`; status tabs khong tran, order card ve 1 cot, nut cham >=44px.
- `assets/css/shop/management-polish.css`: tren mobile Seller Center, an nut AI mau cam de khong che card doanh thu/du lieu; giu nut inbox shop dang nut tron 56px o goc phai duoi.
- `assets/css/shop/customer-flow.css`: polish cart/checkout/orders/wishlist/order detail bang hero/card/summary/progress nav ro hon, giu touch target 44px va wrap text dai.
- `assets/css/shop/customer-flow.css`: sua quick nav cart mobile 390px giu 3 nut ngang gon, chi ve 1 cot o man rat nho <=360px.
- `includes/footer.php`, `assets/css/footer.css`: them trust strip footer gom Bao ve don hang, Tracking van chuyen, Shop co trach nhiem; link ve policy that, khong them link chet.
- `backend/api/payment/vnpay_return.php`: sua note VNPay con mojibake thanh `Thanh toán VNPay thành công`.

Da test:

- `php -l includes/footer.php`, `php -l backend/api/payment/vnpay_return.php`.
- `node --check assets/js/shop/products.js`, `assets/js/shop/order_manage.js`, `assets/js/chat/chat_settings.js`.
- HTTP smoke khong dang nhap: products/policies 200, cac trang can login redirect dung.
- Tao PHP session test local tam cho Customer `UserID=2` va Shop `UserID=6`, HTTP smoke cart/orders/wishlist/shop products/shop vouchers/shop orders/chat settings deu 200.
- Chrome headless CDP 390px va 375px: products, policies, cart, orders, wishlist, shop products, shop vouchers, shop orders, shop chat settings deu `overflow=0`.
- Kiem nhanh screenshot 390px cho cart va shop products; sau khi chinh, quick nav cart gon hon va Seller Center khong con nut AI che card doanh thu.

### 29.5. Sua cac loi nho commerce/chat/AI ngay 12/07/2026

Da tiep tuc xu ly cac diem user bao sau khi test UI:

- Wishlist product detail: doi microcopy `Duoc luu boi X nguoi` thanh `X luot yeu thich`; toggle yeu thich cap nhat realtime theo `favorite_count` API, nut bi disable trong luc gui va toast commerce co tieu de/noi dung ro hon.
- Wishlist page: doi dong cong dong thanh `X luot yeu thich`.
- Chat widget: backend `send_message.php` tra ve `message_id`, `conversation_id`, thong tin auto-reply; frontend reload messages ngay sau khi gui de tin moi co menu thu hoi on dinh.
- Chat widget: nut 3 cham doi thanh `button` co `aria-label`, co trang thai `menu-open`; CSS meta `Dang gui/Da gui` khong xuong dong lam vo layout khi tin ngan.
- Gemini/chatbot: sua parser `.env` doc duoc BOM dau file, ho tro them alias `GOOGLE_API_KEY`, `GOOGLE_AI_API_KEY`, `KCS_GEMINI_API_KEY`; them `GEMINI_MODEL` vao `.env.example`.
- Chatbot: prompt Gemini rut gon, xung `minh/ban`, khong tu keo order/product tu URL neu cau hoi chi la chao hoi hoac hoi chung; fallback cung ngan hon va bo dau `**`.
- Shop order detail tracking: chi cho them moc khi don o `Processing`, `Shipped`, `Delivered`; don `Dispute/AdminReview/Completed/Refunded/Cancelled` hien tracking read-only va API cung chan.
- Tracking shop: doi form thanh `Nhat ky cham soc & van chuyen noi bo`, co preset nhanh cho kiem tra suc khoe ca Koi, dong oxy, ban giao, giao toi khach va bat thuong.
- Chat settings shop: toggle auto-reply tu luu ngay khi bat/tat, hien trang thai dong bo, them preset quick reply; parser API nhan boolean/string/number on dinh hon.
- Shop wallet withdrawal modal: doi modal thanh sheet co body cuon rieng, footer sticky, layout 2 cot desktop/1 cot mobile, khong can keo scrollbar trang de dien het form.
- Music iframe: preload audio, luu currentTime thuong xuyen, restore sau `loadedmetadata/canplay`, dong bo play/pause khi iframe load de giam khung 1 nhip khi doi trang.

Da test:

- Gemini local chatbot: prompt `chao ban` tren URL order detail goi Gemini that, khong fallback, tra loi ngan `Chao ban, minh la KoiCareS...`.
- `php -l`: `includes/gemini_config.php`, `backend/api/ai/chatbot.php`, `backend/api/chat/send_message.php`, `backend/api/chat/settings.php`, `backend/api/shop/tracking/add_event.php`, `frontend/shop/order_detail.php`, `frontend/shop/wallet.php`, `frontend/customer/shopping/product_detail.php`, `includes/music_player.php`, `includes/header.php`.
- `node --check`: `assets/js/chat/chat_widget.js`, `assets/js/chat/chat_settings.js`, `assets/js/shop/products.js`, `assets/js/shop/wishlist.js`.
- MySQL smoke: co bang `ShopChatSettings`, `ChatTypingStatus`; `OrderTrackingEvent` doc duoc du lieu.
- HTTP smoke: `sitemap.php` 200 XML; `frontend/customer/shopping/products.php` 200 va co `toast-stack`.

### 29.6. Nang cap Seller order flow, quy bao dam va dashboard ngay 12/07/2026

Da xu ly cac diem user bao trong luong quan ly don va vi shop:

- `frontend/shop/orders_manage.php`, `assets/js/shop/order_manage.js`: redesign lai trang quan ly don shop thanh Seller Operations dashboard nho, co hero, KPI, rule panel, tab sticky, order card moi va modal huy/van chuyen/khieu nai ro hon.
- Don `Pending` chua thanh toan khong con hien copy "hoan tien"; nut thao tac hien `Cho thanh toan` hoac `Huy don treo` va modal noi ro khong phat sinh hoan tien.
- Don `Pending` da thanh toan moi co nut xac nhan chuan bi hang; don da thanh toan bi huy moi hien hanh dong hoan tien.
- `backend/api/shop/order_process/shop_cancel.php`: khi shop huy don, API tra `refunded=true/false`; payment row paid cancel duoc gan `REFUNDED`, unpaid cancel giu `CANCELLED`.
- `backend/api/shop/orders/get_orders_by_status.php`, `get_shop_stats.php`: them metadata SLA `AgeHours`, `IsPaymentOverdue`, `IsSlaOverdue`, item summary va stats don treo/paid overdue de UI canh bao som.
- Them `includes/shop_wallet_helpers.php`: doanh thu don hoan tat se uu tien xoa so du am/cong no, sau do bu `DepositBalance` ve muc chuan 2.000.000d, phan con lai moi vao `AccountBalance`.
- Neu shop thua khieu nai/phat: tru `AccountBalance` truoc, thieu thi tru `DepositBalance`; neu van thieu thi ghi cong no bang so du am de doanh thu tuong lai tu bu.
- Them migration `backend/database/migrations/2026_07_12_shop_reserve_replenishment.sql` va dong bo `init.sql` de `ShopTransactions.Type` co them `reserve`.
- `frontend/shop/dashboard.php`: thay bang dashboard moi co hero van hanh, wallet/quy bao dam, SLA don hang, chart doanh thu, top san pham, don gan day va lien ket thao tac nhanh.
- `frontend/shop/wallet.php`: them meter quy bao dam, card `Bu quy bao dam`, transaction icon rieng cho `reserve`, modal chinh sach giai thich co che bu quy tu doanh thu moi.

Da test:

- Chay migration local, `ShopTransactions.Type` da co `enum('income','fee','withdraw','refund','reserve')`.
- `php -l`: orders manage, dashboard, wallet, order APIs, wallet helper, admin verdict deu OK.
- `node --check assets/js/shop/order_manage.js` OK.
- HTTP local khong session: shop dashboard/orders/wallet deu tra 200 sau redirect/login, khong loi 500.

### 29.7. Chuan hoa rating/sold, tracking va alert commerce ngay 13/07/2026

Da tiep tuc xu ly cac diem user test tren Seller Center va shopping:

- `frontend/shop/dashboard.php`: thong ke san pham va top san pham khong con lay `Product.SoldCount`/rating stale; sold tinh tu `Orders + OrderDetail` voi don `Delivered/Completed`, rating chi tinh review `approved + IsVerifiedPurchase` co `OrderID` hop le va don da giao/hoan tat.
- `backend/api/shop/products/list.php`: API product list tra `ActualSoldCount`, `RatingAverage`, `RatingCount` theo cung chuan verified review; sort/recommend khong dua vao rating stale.
- `frontend/customer/shopping/shop.php`, `frontend/customer/shopping/product_detail.php`: shop public, product detail va related card dung sold/rating verified; san pham chua co review verified hien `Chua co danh gia` thay vi `0.0 sao`.
- `backend/api/shop/order_process/update_shipping.php`: khi shop ban giao van chuyen, he thong chi tao moc precheck + ban giao, khong tao duplicate `Don hang da duoc ban giao van chuyen`; dong thoi gui notification cho khach.
- `backend/api/shop/order_process/mark_delivered.php`, `assets/js/shop/order_manage.js`: doi nghiep vu `Delivered` thanh "nha xe/don vi van chuyen bao da giao"; UI nut va modal ghi ro day la ghi nhan theo thong tin nha xe, khach van phai kiem tra va xac nhan nhan hang.
- `frontend/shop/order_detail.php`, `frontend/customer/shopping/order_detail.php`: loc duplicate handover legacy khi hien thi va chuan hoa moc cu `Da giao den nguoi nhan` thanh `Nha xe bao da giao toi nguoi nhan`.
- `assets/js/shop/order_manage.js`, `assets/js/shop/vouchers.js`, `assets/js/shop/products.js`, `frontend/admin/disputes.php`: thay native `alert/confirm` trong luong commerce/shop/admin dispute bang modal/toast rieng; dong `confirm()` con lai trong shopping la Firebase OTP API, khong phai browser confirm.

Da test:

- `php -l`: `frontend/shop/dashboard.php`, `backend/api/shop/products/list.php`, `frontend/customer/shopping/shop.php`, `frontend/customer/shopping/product_detail.php`, `frontend/shop/order_detail.php`, `frontend/customer/shopping/order_detail.php`, `frontend/admin/disputes.php`, `backend/api/shop/order_process/update_shipping.php`, `backend/api/shop/order_process/mark_delivered.php`.
- `node --check`: `assets/js/shop/order_manage.js`, `assets/js/shop/vouchers.js`, `assets/js/shop/products.js`.
- MySQL smoke: san pham shop co `SoldCount=0` deu `VerifiedRatings=0`.
- HTTP smoke public: shop public va product detail tra 200, khong con `★ 0.0`, co copy `Chua co danh gia`.

### 29.8. Checkout OTP, VietQR copy va huong COD/shipping ngay 13/07/2026

Da xu ly cac diem phat sinh o checkout:

- `frontend/customer/shopping/checkout.php`: giu dung huong da chot la Firebase Phone Authentication cho OTP checkout; khong dung eSMS fallback tren checkout nua.
- Browser chi lay reCAPTCHA token, backend goi Firebase REST `accounts:sendVerificationCode` va `accounts:signInWithPhoneNumber`; cach nay tranh loi CORS truc tiep tu Chrome toi `identitytoolkit.googleapis.com`.
- Neu Firebase loi mang/sai domain/captcha/quota thi UI hien loi ro de kiem tra Firebase, khong tu chuyen sang endpoint OTP cu/eSMS.
- Tren domain that, Firebase OTP can HTTPS; local `localhost/127.0.0.1` van duoc phep de dev.
- Bo copy `VietQR (PayOS - chuyen khoan that)`, doi thanh `VietQR qua PayOS`.
- Them option `Thanh toan khi nhan hang` dang disabled/de dang thiet ke, neu khong co phi ship va luong COD thi khong cho user chon de tranh tao don tien/trang thai sai.
- Doi dong phi van chuyen tren tom tat thanh `Shop xac nhan sau`, phan anh dung trang thai hien tai.
- `.env.example`: bo sung nhom Firebase Phone OTP de nguoi tiep tuc biet can dat key o dau neu muon override config mac dinh.

Quyet dinh nghiep vu tam thoi:

- Chua bat COD full trong pass nay. Hien tai `Orders.PaymentMethod` chua co `cod`, shipping API dang chan giao hang neu don chua thanh toan, wallet/quy bao dam/platform fee deu gia dinh don da thu tien online.
- Huong nen lam tiep: them buoc `Cho shop bao phi van chuyen` truoc thanh toan. Shop nhap phi ship/nhan nha xe, khach xac nhan tong tien moi thanh toan online/KoiPay.
- COD chi nen lam giai doan sau voi dat coc online/phi ship tra truoc, gioi han theo shop da xac minh va san pham khong rui ro cao; ca Koi song/high-value nen uu tien prepaid/escrow.

### 29.9. Hardening loi tien/kho/order commerce ngay 13/07/2026

Da fix cac loi uu tien cao trong audit luong mua hang:

- Them `includes/commerce_order_guards.php` de kiem tra don chi thuoc dung 1 shop va shop dang thao tac so huu toan bo don.
- `backend/api/shop/create_order_from_cart.php`: chan tao don tu gio hang neu san pham da chon thuoc nhieu shop; MVP hien tai bat buoc thanh toan rieng tung shop de doi soat chinh xac.
- Cac API shop `change_status.php`, `update_shipping.php`, `mark_delivered.php`, `shop_cancel.php`, `resolve_dispute.php` dung guard moi de ngan 1 shop xu ly ca don nhieu shop cu.
- `backend/api/shop/order_process/confirm_receipt.php`, `backend/api/admin/final_verdict.php`: chan hoan tat/phan quyet sai doanh thu voi don nhieu shop; can Admin tach/doi soat rieng neu gap data cu.
- `backend/api/payment/vnpay_return.php`, `backend/api/payment/payos_webhook.php`: callback thanh toan da idempotent theo `Orders.PaymentStatus`; neu don da `PAID` thi callback lap lai khong tru kho/xoa gio/ghi history lan nua.
- `frontend/customer/shopping/checkout.php`: KoiPay lock order va vi bang `FOR UPDATE`, update vi co dieu kien `AccountBalance >= amount`, ghi them row `Payment` cho giao dich KoiPay.
- `backend/api/shop/order_process/shop_cancel.php`: neu shop huy don da thanh toan, he thong hoan tien va hoan lai ton kho product/variant theo `OrderDetail`.
- `backend/api/customer/reviews/list.php`: review public va summary rating chi tinh review da duyet, verified purchase, co don `Delivered/Completed`, dong bo voi product list.
- `backend/api/shop/order_process/resolve_dispute.php`: shop refund/reject dispute co notification cho khach; reject len Admin se notify admin.
- `backend/api/admin/final_verdict.php`: them CSRF verify cho endpoint phan quyet tranh chap.

Da test:

- `php -l`: tat ca file tren deu OK.
- MySQL smoke: DB van con data cu don nhieu shop `#159/#157/#132/#115`; guard moi nhan dung `shop_count=2` va don thuong `#168` la `shop_count=1`.
- MySQL schema smoke: `Payment.Provider` co `koipay`, `Orders.PaymentStatus` co `PAID`, phu hop insert/guard moi.

### 30. Rebuild module cong dong public ngay 13/07/2026

Da dong goi truoc khi sua:

- Backup local: `backups/20260713_173148_pre_community_rebuild/`.
- Co dump database `koi_care_system.sql`, snapshot source, `.env` local, `git status`, `git diff --binary`.
- Khong commit secret/API key vao repo.

Huong trien khai da chot:

- Khong xoa API/admin cong dong cu trong pass nay de tranh mat chuc nang quan tri/ban/report cu.
- Public community duoc rebuild bang core v2 rieng, giam phu thuoc vao cac file JS cu rat lon va kho debug.
- Giu schema cu, chi them truong nho cho bai viet: `Title`, `PostType`, `LinkURL`.

File moi/chinh:

- `includes/community_v2.php`: helper current user, json response, upload media, ban check, notification, asset url.
- `backend/database/migrations/2026_07_13_community_v2_rebuild.sql`: them cot cho `CommunityPost`.
- `backend/api/community/v2/`: feed, create post, like, comment, follow, report, soft delete.
- `assets/css/community/community-v2.css`: giao dien community moi, mobile-first, card/badge/modal/toast.
- `assets/js/community/community-v2.js`: feed async, composer, comment, reaction, follow, report, confirm modal; khong dung alert/confirm.
- `frontend/community/index.php`: bang tin moi.
- `frontend/community/user_posts.php`: ho so/bai viet theo user.
- `frontend/community/post_detail.php`: permalink/chi tiet bai viet.
- `frontend/community/partials/community_modals.php`: modal dang bai, bao cao, xac nhan dung chung.

Tinh nang public da co:

- Bang tin tat ca/dang theo doi/tin shop/bai cua toi.
- Dang bai co loai bai: thao luan, hoi dap, tin shop; admin co them thong bao.
- Dinh kem toi da 6 anh/video theo rule upload hien tai.
- Tim kiem feed theo tieu de/noi dung/user.
- Like realtime tren card, comment inline, follow user/shop, copy link bai viet.
- Bao cao bai/comment va soft delete bai cua minh/admin.
- Trang ca nhan user/shop va trang chi tiet bai viet dung URL cu.

Bo sung chuyen sau sau phan public:

- Sua loi fatal do frontend goi `kcs_community_allowed_post_types()` nhung ham chi nam trong API bootstrap; ham nay da duoc chuyen ve `includes/community_v2.php` de frontend/API dung chung.
- Them `frontend/community/admin/moderation.php` lam Moderation Center v2 cho Admin.
- Them `backend/api/community/v2/admin/overview.php`: tong quan active post, pending reports, hidden/locked posts, active bans, danh sach reports/posts/bans.
- Them `backend/api/community/v2/admin/moderate_post.php`: Admin co the an/bo an, khoa/mo khoa binh luan, ghim/bo ghim, xoa mem/khoi phuc bai viet.
- Them `backend/api/community/v2/admin/moderate_report.php`: Admin xu ly report bai viet/binh luan, co the bo qua, danh dau da xu ly, an/go noi dung bi bao cao.
- Them `backend/api/community/v2/admin/ban_user.php` va `unban_user.php`: han che/mo han che user trong pham vi community/all theo schema `UserBan` hien co.
- Community index hien link Moderation Center cho Admin; Shop thay CTA dang tin shop; Customer thay CTA xem marketplace.
- UI moderation dung modal/toast rieng, khong dung `alert/confirm/prompt` trinh duyet.

Luu y cho agent tiep theo:

- API/admin moderation cu van con de khong pha luong appeal/ban cu, nhung moderation public chinh da co v2 rieng.
- Feed v2 hien chua lam realtime websocket; dang dung fetch async theo thao tac.
- Neu can social notification realtime thi co the noi tiep tu `CommunityNotification` san co.
- Header chung da them `<meta charset="UTF-8">` de giam rui ro mojibake tren cac trang khong tu khai bao charset.

### 30.1. Nang cap reaction community ngay 13/07/2026

Da tiep tuc polish bo reaction cua community v2:

- Picker reaction dung z-index cao hon sidebar, co bridge hover va animation phong to tung icon khi re chuot.
- Icon reaction PNG cu duoc ep hien thi tron bang CSS `clip-path`/`border-radius`, khong sua anh goc.
- Label reaction co mau theo tung cam xuc, hien ro hon khi hover/focus.
- Tong luot cam xuc tren card thanh nut co the bam, mo modal chi tiet giong Facebook: tab Tat ca/tung loai reaction, so luot va danh sach nguoi da tha cam xuc.
- Them API `backend/api/community/v2/reactions.php` de tra counts + user list theo quyen xem bai viet.
- `toggle_reaction.php` tra them breakdown reaction de card cap nhat dung icon/top reaction ngay sau khi bam.

Da test:

- `node --check assets/js/community/community-v2.js`.
- `php -l backend/api/community/v2/reactions.php`.
- `php -l backend/api/community/v2/toggle_reaction.php`.
- `php -l frontend/community/partials/community_modals.php`.
- PHP CLI smoke voi user local lay chi tiet reaction bai #51 tra JSON hop le.

### 30.2. Polish media composer va hien thi anh/video community ngay 13/07/2026

Da sua cac diem UI con lai cua community v2:

- Bai ngan khong tao nut "Xem them"; bai dai chi hien nut nay khi noi dung bi cat that su.
- Logic read-more duoc sync lai sau render/font/resize de khong vo tren mobile.
- Form dang bai hien preview anh/video da chon, co thumbnail, loai tep, dung luong va nut xoa tung tep.
- Input file duoc style lai, khong con hien ten file tho cua browser sau khi chon.
- Anh/video trong bai viet gan orientation metadata; anh doc o bai don/chi tiet dung contain de xem du hinh, khong cat manh nhu truoc.
- Pass UI sau do doi preview thanh media wall giong Facebook hon: khong hien ten file/dung luong, 2 anh chia doi, 3 anh bo cuc 1 lon 2 nho, 4 anh 2x2, 5-6 anh thanh grid gon.
- Pass crop sau do them smart orientation cho preview: anh doc/tall dung contain tren nen blur tu chinh anh de khong cat mat; anh ngang dung cover nhung can len phan tren de giam mat dau/guong mat.
- Pass interaction sau do: toast community chuyen len goc tren phai, follow button khong con bi restore ve icon cu sau API, icon-only follow chi hien spinner khi loading, nut load-more co loading/hit het bai ro rang, mobile sidebar thanh tab ngang sticky va rail CTA thu gon.
- Fix load-more community: `.kc-btn` dang override hidden attribute lam nut "Tai them bai viet" van hien khi JS da dat `hidden=true`; them CSS `[hidden] { display:none!important; }` trong community shell va guard JS an nut neu `state.hasMore=false`.

Da test:

- `node --check assets/js/community/community-v2.js`.
- `php -l frontend/community/partials/community_modals.php`.
