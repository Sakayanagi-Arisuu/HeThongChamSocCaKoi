# Skill: KoiCareS Shopping Module

Dung khi lam module MUA SAM.

## Khu vuc file chinh

- Khach hang: `frontend/customer/shopping/*`
- Shop: `frontend/shop/*`
- API shop: `backend/api/shop/*`
- API customer review/tracking: `backend/api/customer/*`
- Thanh toan: `backend/api/payment/*`
- Header/cart/chat: `includes/header.php`, `includes/chat_widget_include.php`
- Schema: `backend/database/init.sql`
- Migration: `backend/database/migrations/*`

## Luong don hang hien tai

- `Pending`: cho shop xac nhan.
- `Processing`: shop chuan bi.
- `Shipped`: dang van chuyen.
- `Delivered`: da giao toi khach, cho xac nhan/khieu nai.
- `Completed`: hoan thanh.
- `Dispute`, `AdminReview`, `Refunded`, `Cancelled`: luong tranh chap/huy/hoan.

## Luong thanh toan

- `Orders.Status` la trang thai van hanh don.
- `Orders.PaymentStatus` la trang thai thanh toan.
- Khong day `Orders.Status` sang `Paid/Failed`; dung `PaymentStatus` cho viec do.

## Khi sua

- Sua frontend + API + DB cung nhau neu can.
- Neu thay doi gio hang/order detail, coi chung webhook/payment xoa cart.
- Neu thay doi tien/doanh thu, doi chieu wallet/dashboard.

