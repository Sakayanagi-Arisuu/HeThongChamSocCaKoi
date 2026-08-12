# Workflow: Implement Feature

Dung workflow nay cho moi tinh nang moi hoac nang cap lon.

## 1. Context scan

- Doc `AGENTS.md`.
- Doc `readme.md`.
- Tim file lien quan bang keyword.
- Doc frontend, backend API, schema/migration lien quan.
- Neu co admin/shop/customer cung dung du lieu do, doc ca ba phia.

## 2. Mini plan

Viet checklist ngan 3-6 buoc:

- Database/schema neu co.
- Backend API.
- Frontend UI.
- Test.
- README/handoff.

Chi hoi lai user neu thieu thong tin khong the tu suy luan an toan.

## 3. Implementation

- Sua it file nhat co the.
- Giu style code hien co.
- Khong refactor lon neu khong can cho demo.
- Neu them migration, dat ten theo ngay: `backend/database/migrations/YYYY_MM_DD_short_name.sql`.
- Neu them API, giu response JSON ro: `success`, `message` hoac `error`.

## 4. Verification

Chay tuy loai file:

```powershell
& "D:\Xampp\php\php.exe" -l "file.php"
& "D:\Downloads\npm\node.exe" --check "file.js"
& "D:\Xampp\mysql\bin\mysql.exe" -u root koi_care_system -e "SQL"
```

Neu co UI:

- Mo URL local bang browser neu Antigravity co browser tool.
- Kiem tra console neu co.
- Kiem tra desktop/mobile neu la polish UI.

## 5. Update documentation

Cap nhat `readme.md` khi:

- Them/chinh luong trang thai.
- Them bang/cot/migration.
- Them API quan trong.
- Chot mot quyet dinh nghiep vu.

## 6. Final response

Tra loi bang tieng Viet:

- Da lam gi.
- File nao quan trong.
- Da test gi.
- Buoc tiep theo nen lam.

