# Skill: Tracking Flow

Dung khi sua tracking/van chuyen.

## Muc tieu

Tracking phai giong luong san TMĐT:

1. Shop chuan bi hang.
2. Shop ban giao van chuyen.
3. Don dang tren duong.
4. Don da giao toi khach.
5. Khach xac nhan hoan thanh hoac khieu nai.

## Quy tac bat buoc

- `Shipped` = dang van chuyen, khong phai da giao.
- `Delivered` = da giao toi khach, luc nay moi mo nut `Da nhan hang` va `Khieu nai`.
- Khi ban giao van chuyen, auto tao event tracking; shop khong phai vao tung event neu chi can luong co ban.
- Ca koi phai co event kiem tra suc khoe/oxy truoc khi ban giao van chuyen.
- Event timeline phai theo thoi gian tang dan, khong duoc ban giao roi moi kiem tra suc khoe.

## File quan trong

- `backend/api/shop/order_process/update_shipping.php`
- `backend/api/shop/order_process/mark_delivered.php`
- `backend/api/shop/order_process/confirm_receipt.php`
- `backend/api/shop/order_process/submit_dispute.php`
- `backend/api/shop/order_process/change_status.php`
- `backend/api/shop/tracking/*`
- `backend/api/customer/tracking/*`
- `frontend/shop/orders_manage.php`
- `assets/js/shop/order_manage.js`
- `frontend/customer/shopping/order_detail.php`
- `frontend/customer/shopping/orders.php`
- `backend/database/migrations/2026_06_13_tracking_flow_refinement.sql`

## Test nhanh

- PHP lint cac API order_process.
- JS check `assets/js/shop/order_manage.js`.
- Query `Orders.Status` phai la `VARCHAR(50)` hoac ho tro `Delivered`.
- Vao tab shop `?tab=Shipped`, kiem tra co nut `Da giao toi khach` va bulk action.

