# Huong dan dung Antigravity cho du an KoiCareS

File nay de ban mo Antigravity lan dau va lam viec gan giong cach Codex dang lam voi du an.

## 1. Viec can lam ngay trong giao dien Antigravity

1. Ben trai, chon project `HeThongChamSocCaKoi`.
2. Neu thay nut `Install IDE` o goc phai tren, bam nut do truoc. Muc tieu la de Antigravity co quyen mo editor/terminal/browser trong project, khong chi chat thuan.
3. Bam `New Conversation`.
4. O hop chat, chon model:
   - Task kho/sua nhieu file: `Gemini 3.1 Pro (High)`.
   - Task doc/tom tat nhe: model nhanh/reasoning thap hon neu co.
5. Trong cau dau tien, paste prompt o file `.antigravity/prompts/start_session_vi.md`.
6. Neu Antigravity chua tu doc file, hay mention truc tiep:
   - `@AGENTS.md`
   - `@readme.md`
   - `@.antigravity/workflows/IMPLEMENT_FEATURE.md`
   - `@.antigravity/skills/koi-shopping-module.md`

## 2. Cau lenh mo dau nen paste vao Antigravity

Ban co the copy cau nay:

```text
Hay doc @AGENTS.md, @readme.md va @.antigravity/workflows/IMPLEMENT_FEATURE.md truoc. Sau do tom tat ngan gon ban hieu gi ve du an KoiCareS, chay/kiem tra nhung file lien quan, roi moi de xuat ke hoach. Khi sua code, hay sua truc tiep trong repo, chay test phu hop va cap nhat readme.md neu thay doi luong nghiep vu.
```

## 3. Cach giao task de tiet kiem usage

Dung mau ngan gon:

```text
Tiep tuc module MUA SAM. Pham vi chi gom [ten chuc nang]. Hay doc @AGENTS.md va cac file lien quan truoc, khong doc toan bo repo neu khong can. Sua truc tiep, test bang PHP lint/JS check, cap nhat readme neu co thay doi luong.
```

Neu task gan voi tracking:

```text
Sua/nang cap tracking don hang. Hay doc @AGENTS.md, @readme.md va @.antigravity/skills/tracking-flow.md. Giu dung luong Processing -> Shipped -> Delivered -> Completed. Khach chi duoc nhan hang/khieu nai khi Delivered.
```

Neu task gan voi UI:

```text
Polish UI trang mua sam [ten trang]. Hay doc @.antigravity/skills/vietnamese-commerce-ui.md. Muc tieu la nhin chuyen nghiep nhu san TMĐT, khong gradient/AI mockup, khong vo layout mobile.
```

## 4. Workflow nen bat Antigravity tuan thu

- Luon bat dau bang doc context.
- Neu task lon, yeu cau Antigravity tao checklist 3-6 muc.
- Moi lan xong mot muc, yeu cau no update tien do.
- Sau khi sua code, yeu cau no chay:
  - PHP lint cho file PHP da sua.
  - JS check cho file JS da sua.
  - Query/migration neu sua database.
  - Test local URL neu co trang web lien quan.
- Cuoi cung bat no ghi ro:
  - Da sua file nao.
  - Da test gi.
  - Con phan nao nen lam tiep.

## 5. Cach dung song song voi Codex

De tranh hai agent dam vao nhau:

- Khong cho Codex va Antigravity sua cung luc cung mot nhom file.
- Neu Antigravity dang lam tracking, Codex nen tam thoi lam review/UI hoac nguoc lai.
- Moi lan doi agent, hay bao agent moi doc `readme.md` va `AGENTS.md`.
- Neu mot agent da sua xong, agent tiep theo chay `git status --short` va chi tiep tuc phan lien quan.

## 6. Thiet lap nen khuyen dung

Neu Antigravity co muc Settings/Rules/Custom Instructions, paste noi dung ngan nay vao:

```text
Lam viec bang tieng Viet. Day la du an PHP/MySQL XAMPP ten KoiCareS. Luon doc AGENTS.md va readme.md truoc khi sua code. Uu tien demo on dinh trong 1 tuan. Khong revert/xoa thay doi khong phai cua minh. Khi sua module mua sam, phai doi chieu frontend, backend API va init.sql/migrations. Sau khi sua, chay PHP lint/JS check/local request neu phu hop, roi cap nhat readme.md neu co thay doi luong nghiep vu.
```

## 7. Khi nao nen dung Antigravity thay Codex

- Dung Antigravity cho viec can thao tac editor/browser lien tuc, polish UI, kiem tra layout bang browser.
- Dung Codex cho viec can doc/sua co cau truc, migration, backend logic, tom tat va giu lo trinh.
- Neu Antigravity bat dau di lech huong, dung ngay va paste lai `@AGENTS.md` kem yeu cau "chi tiep tuc dung dung rule".

