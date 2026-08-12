# Chuẩn nghiệp vụ đánh giá và chat mua sắm KoiCareS

Tài liệu này chốt cách hiển thị đánh giá và chat với shop trong module mua sắm. Mục tiêu demo là nhìn gần chuẩn sàn thương mại điện tử lớn, dễ hiểu trong 3 giây đầu, không làm rối người mua.

## 1. Vai trò từng nơi

- Trang chi tiết sản phẩm là nơi **xem đánh giá và hỏi shop**, không phải nơi chính để viết đánh giá.
- Trang đánh giá đơn hàng `review_order.php` là nơi **viết/cập nhật đánh giá sản phẩm và shop** sau khi đơn hoàn thành.
- Tab đánh giá trên product detail chỉ hiển thị:
  - tổng quan sao sản phẩm;
  - bộ lọc đánh giá;
  - danh sách đánh giá sản phẩm;
  - tóm tắt đánh giá shop;
  - nút điều hướng sang đơn đã hoàn thành nếu người mua đủ điều kiện đánh giá.

## 2. Chuẩn hiển thị đánh giá sản phẩm

- Header đánh giá phải có điểm trung bình, tổng số đánh giá, breakdown 5 sao và nút lọc.
- Bộ lọc tối thiểu:
  - Tất cả;
  - 5 sao, 4 sao, 3 sao, 2 sao, 1 sao;
  - Có ảnh/video;
  - Có phản hồi shop.
- Mỗi review sản phẩm cần hiển thị:
  - avatar, tên người mua, sao, thời gian;
  - nhãn `Đã mua hàng`;
  - nội dung bình luận;
  - media dạng thumbnail nhỏ, ảnh/video cùng kích thước; video không được phóng quá lớn trong danh sách;
  - phản hồi shop đặt dưới review, nền nhẹ và tiêu đề rõ `Phản hồi từ shop`;
  - nếu là tài khoản shop/admin, form phản hồi phải gọn, không lẫn với đánh giá của khách.
- Media review:
  - thumbnail 84-96px trên desktop, không full-width;
  - video dùng preview nhỏ, chỉ phát khi người dùng bấm;
  - bấm vào media mở tab mới hoặc viewer đơn giản.
- Không đặt form đánh giá sản phẩm và form đánh giá shop cạnh nhau trong product detail vì làm người dùng nhầm vai trò.

## 3. Chuẩn hiển thị đánh giá shop

- Đánh giá shop trên product detail là khối tóm tắt riêng:
  - điểm trung bình shop;
  - số lượng đánh giá shop;
  - điểm dịch vụ, vận chuyển, đóng gói;
  - 2-3 review shop mới nhất.
- Không hiển thị form chấm shop trong product detail. Form shop review chỉ nằm ở `review_order.php`.
- Nút hành động phù hợp:
  - Nếu khách có đơn hoàn thành: `Đánh giá đơn đã mua`.
  - Nếu chưa mua: hiển thị nhắc nhẹ `Bạn có thể đánh giá sau khi đơn hoàn thành`.

## 4. Chuẩn chat với shop

- Product detail phải có nút `Chat với shop` cạnh các nút mua hàng.
- Khi mở chat từ sản phẩm:
  - mở thẳng hội thoại với shop;
  - hiển thị product context card gồm ảnh, tên, giá và link sản phẩm;
  - có nút `Gửi sản phẩm này` để gửi ngữ cảnh sang shop;
  - không tự động gửi tin nếu khách chưa bấm, tránh spam shop.
- Mini chat cần có:
  - inbox hội thoại;
  - trạng thái rỗng dễ hiểu;
  - khung chat với tên đối phương;
  - tin nhắn text, ảnh/file;
  - preview file trước khi gửi;
  - trạng thái đang gửi;
  - thu hồi tin nhắn bằng modal nội bộ, không dùng confirm trình duyệt;
  - polling ngắn cho demo, nhưng không spam UI khi đóng.
- Chat phải dùng lại bảng hiện có:
  - `Conversations`;
  - `Messages`;
  - `Attachments`.
- Không tạo schema chat mới nếu chưa cần. Product context có thể gửi như text/link để demo ổn định.

## 5. Những việc sau demo

- Thêm typing indicator và trạng thái online/offline thật.
- Thêm viewer media trong chat thay vì mở tab mới.
- Thêm phân trang/lazy load tin nhắn cũ.
- Thêm lọc review nâng cao theo phân loại sản phẩm/variant.
- Thêm moderation review và báo cáo review vi phạm.
