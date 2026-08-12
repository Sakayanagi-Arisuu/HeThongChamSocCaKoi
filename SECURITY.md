# Chính sách bảo mật

## Báo cáo lỗ hổng

Không đăng công khai API key, thông tin đăng nhập, dữ liệu người dùng hoặc hướng dẫn khai thác chi tiết trong GitHub Issue.

Vui lòng gửi báo cáo riêng tới `quynht9343@ut.edu.vn` với:

- Thành phần và phiên bản bị ảnh hưởng.
- Các bước tái hiện tối thiểu.
- Mức độ ảnh hưởng dự kiến.
- Log hoặc ảnh minh họa đã loại bỏ dữ liệu nhạy cảm.

## Quản lý secret

- Chỉ lưu secret trong `.env` local hoặc biến môi trường của máy chủ.
- Dùng `.env.example` làm danh sách cấu hình; không điền khóa thật vào file mẫu.
- Không commit log, cache, backup database, service-account JSON hoặc private key.
- Nếu một khóa từng xuất hiện trong Git, hãy thu hồi/đổi khóa tại nhà cung cấp; xóa ở commit mới không làm khóa biến mất khỏi lịch sử cũ.

## Phạm vi hỗ trợ

Dự án đang ưu tiên bản demo. Các báo cáo có thể gây lộ dữ liệu, chiếm quyền tài khoản, sai số tiền, sai tồn kho hoặc thay đổi trái phép trạng thái đơn hàng sẽ được ưu tiên xử lý trước.
