# AGENTS.md - Huong dan lam viec cho AI agent trong du an KoiCareS

File nay la bo nho lam viec chung cho Codex, Antigravity va cac AI agent khac khi sua du an `HeThongChamSocCaKoi`.

## Ngon ngu va cach phan hoi

- Trao doi voi chu du an bang tieng Viet, ngan gon, de hieu, han che thuat ngu neu khong can.
- Khi dang lam viec lau, cap nhat tien do theo tung buoc nho: dang doc phan nao, da hieu gi, sap sua gi.
- Khi ket thuc, tom tat ro: da sua gi, file nao quan trong, da test gi, con rui ro gi.
- Chu du an can demo gap trong 1 tuan, nen uu tien luong chay on dinh hon refactor lon.

## Nguyen tac bat buoc

- Doc code lien quan truoc khi sua. Khong doan kien truc neu co the kiem tra trong repo.
- Neu cham vao module mua sam, phai doc them `readme.md`, `backend/database/init.sql`, cac API shop/customer/admin lien quan.
- Khong xoa, revert, reset hoac format hang loat cac thay doi khong nam trong yeu cau.
- Khong dung lenh pha huy nhu `git reset --hard`, `git checkout --`, xoa thu muc lon, truncate database, neu chua duoc yeu cau ro.
- Neu phat hien file dang co thay doi khac, coi do la thay doi cua chu du an hoac agent khac va lam viec cung no.
- Bao mat sau co the de sau demo, nhung loi lam vo demo, mat tien, sai trang thai don, sai so tien thi phai sua.
- Khong dua secret/API key vao file moi neu khong can. Neu can cau hinh, uu tien file config local va ghi chu ro.

## Cach doc du an

Thu tu nen lam khi nhan mot task moi:

1. Doc `readme.md` de nam lo trinh va cac quyet dinh da chot.
2. Tim file lien quan bang tim kiem nhanh.
3. Doc API backend, trang frontend va schema/migration co lien quan.
4. Neu lien quan don hang/thanh toan, doi chieu ca `Orders`, `OrderDetail`, `OrderStatusHistory`, `OrderTrackingEvent`, `ShopTransactions`, `CustomerTransactions`.
5. Neu lien quan shop/admin, doc ca trang quan ly cua shop/admin truoc khi tao them thu moi.
6. Neu can sua DB, tao migration trong `backend/database/migrations/` va cap nhat `backend/database/init.sql`.

## Moi truong local

- Project path: `D:\Xampp\htdocs\HeThongChamSocCaKoi`
- Apache XAMPP dang chay cong `8080`.
- Base URL local: `http://localhost:8080/HeThongChamSocCaKoi/`
- MySQL local:
  - Database: `koi_care_system`
  - User: `root`
  - Password: rong
  - CLI: `D:\Xampp\mysql\bin\mysql.exe`
- PHP CLI: `D:\Xampp\php\php.exe`
- Node CLI tren may hien tai: `D:\Downloads\npm\node.exe`

Lenh test hay dung:

```powershell
& "D:\Xampp\php\php.exe" -l "path\to\file.php"
& "D:\Downloads\npm\node.exe" --check "assets/js/shop/file.js"
& "D:\Xampp\mysql\bin\mysql.exe" -u root koi_care_system -e "SHOW TABLES;"
```

## Quyet dinh nghiep vu da chot

### Tracking don hang

Dung luong trang thai:

- `Pending`: khach vua tao don/cho xac nhan.
- `Processing`: shop dang chuan bi hang.
- `Shipped`: dang van chuyen, chua phai da giao den khach.
- `Delivered`: da giao toi khach, cho khach kiem tra va xac nhan.
- `Completed`: khach da xac nhan, don hoan thanh.

Quy tac:

- Khach chi duoc bam `Da nhan hang` hoac `Khieu nai` khi don o `Delivered`.
- Khi shop ban giao van chuyen, he thong tu tao tracking event:
  - Hang thuong: dong goi/kiem tra don truoc.
  - Ca koi: kiem tra suc khoe, oxy/nuoc van chuyen truoc.
  - Sau do moi den moc ban giao cho don vi van chuyen.
- Neu co nhieu don `Shipped`, shop co the chon hang loat va danh dau `Delivered`.

### OTP dien thoai

- Muc tieu la xac minh so dien thoai that de shipper lien he duoc.
- Email OTP khong thay the duoc phone OTP.
- Firebase Phone Authentication da duoc chon de thay cho eSMS vi eSMS can brandname/doanh nghiep.
- Neu sua OTP, phai bao ve luong checkout va khong dua lai ma cung `123456`.

### Review

- Review san pham ho tro anh va video.
- Gioi han MVP dang dung: toi da 6 media/review, anh 15MB, video 150MB.
- Shop/admin co the phan hoi review san pham.
- Co them danh gia shop theo don hoan thanh.

### Gio hang va variant

- Gio hang can cho chon tung san pham de thanh toan/xoa hang loat.
- Product variants phai di end-to-end: product detail, add cart, cart, order, stock, snapshot.

## Workflow sua code

1. Neu task nho va ro, sua truc tiep sau khi doc file lien quan.
2. Neu task lon, lap checklist ngan roi lam tung muc.
3. Truoc khi sua file, noi ro se sua nhom file nao va vi sao.
4. Sau khi sua, chay test phu hop:
   - PHP: `php -l`
   - JS: `node --check`
   - DB: query/migration nho neu co
   - HTTP local neu can
5. Cap nhat `readme.md` neu thay doi anh huong lo trinh/luong nghiep vu.
6. Cuoi cung, ghi tom tat va cac buoc tiep theo de agent khac tiep tuc duoc.

## Frontend shopping UI

- Muc tieu la nhin giong san thuong mai dien tu hon, it cam giac AI mockup.
- Uu tien trang mua sam: products, product detail, cart, checkout, orders, order detail.
- Giao dien nen gon, ro hanh dong chinh, tranh gradient/animation du thua.
- Mobile khong duoc vo layout, nut khong chong nhau.
- Dung component/control quen thuoc: checkbox, tabs, badge, modal, sticky summary.

## Khi ban giao giua Codex va Antigravity

Neu tiep tuc cong viec tu agent khac:

1. Doc `readme.md`.
2. Doc muc gan nhat trong README theo ngay.
3. Chay `git status --short` de biet file dang ban.
4. Khong revert thay doi cu.
5. Neu can tiep tuc mot phan dang do, tim bang ten file/chuc nang trong README truoc khi tao moi.

