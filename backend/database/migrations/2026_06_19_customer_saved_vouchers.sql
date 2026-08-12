CREATE TABLE IF NOT EXISTS SavedVoucher (
    SavedVoucherID INT AUTO_INCREMENT PRIMARY KEY,
    UserID INT NOT NULL,
    VoucherID INT NOT NULL,
    SavedAt DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT uniq_saved_voucher_user UNIQUE (UserID, VoucherID),
    FOREIGN KEY (UserID) REFERENCES Users(UserID) ON DELETE CASCADE,
    FOREIGN KEY (VoucherID) REFERENCES Voucher(VoucherID) ON DELETE CASCADE,
    INDEX idx_saved_voucher_user_date (UserID, SavedAt)
);

INSERT INTO Voucher (
    Code, Scope, ShopID, DiscountType, DiscountValue, MaxDiscountAmount,
    MinOrderAmount, StartDate, EndDate, UsageLimitTotal, UsageLimitPerUser,
    Status, CreatedByUserID, Note
)
SELECT
    'KOICARE10', 'system', NULL, 'percent', 10, 50000,
    100000, '2026-06-01 00:00:00', '2027-12-31 23:59:59', 1000, 3,
    'active', NULL, 'Voucher demo toàn sàn cho trang Ưu đãi'
WHERE NOT EXISTS (
    SELECT 1 FROM Voucher WHERE Code = 'KOICARE10' AND Scope = 'system'
);

INSERT INTO Voucher (
    Code, Scope, ShopID, DiscountType, DiscountValue, MaxDiscountAmount,
    MinOrderAmount, StartDate, EndDate, UsageLimitTotal, UsageLimitPerUser,
    Status, CreatedByUserID, Note
)
SELECT
    'NHATSHOP15', 'shop', u.UserID, 'percent', 15, 80000,
    150000, '2026-06-01 00:00:00', '2027-12-31 23:59:59', 500, 2,
    'active', u.UserID, 'Voucher demo riêng của shop'
FROM Users u
WHERE u.UserID = 6
  AND u.Role = 'Shop'
  AND NOT EXISTS (
      SELECT 1 FROM Voucher WHERE Code = 'NHATSHOP15' AND Scope = 'shop' AND ShopID = u.UserID
  );
