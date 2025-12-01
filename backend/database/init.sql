CREATE DATABASE IF NOT EXISTS koi_care_system;
USE koi_care_system;

-- ===================================
-- NGƯỜI DÙNG
-- ===================================
CREATE TABLE Users (
    UserID INT AUTO_INCREMENT PRIMARY KEY,
    FullName VARCHAR(100) NOT NULL,
    Email VARCHAR(100) UNIQUE NOT NULL,
    PasswordHash VARCHAR(255) NOT NULL,
    Username VARCHAR(50) NOT NULL,
    Phone VARCHAR(20),
    Address VARCHAR(255),
    Role ENUM('Admin', 'Shop', 'Customer') DEFAULT 'Customer',
    AuthProvider ENUM('local', 'google', 'facebook', 'github') DEFAULT 'local',
    ProviderID VARCHAR(255),
    AvatarURL VARCHAR(255),
    IsActive TINYINT(1) DEFAULT 1,
    LastSeen DATETIME DEFAULT NULL,
    INDEX (Username),
    INDEX (Email)
);

-- ===================================
-- LOẠI SẢN PHẨM
-- ===================================
CREATE TABLE Category (
    CategoryID INT AUTO_INCREMENT PRIMARY KEY,
    CategoryName VARCHAR(100) NOT NULL
);

INSERT INTO Category (CategoryName) VALUES
('Thức ăn cho cá Koi'),
('Thuốc & hóa chất xử lý nước'),
('Thiết bị lọc nước'),
('Phụ kiện hồ cá'),
('Trang trí hồ cá'),
('Dụng cụ bảo trì hồ'),
('Cá Koi giống'),
('Thức ăn bổ sung & vitamin'),
('Thiết bị điều khiển tự động'),
('Sản phẩm vệ sinh hồ cá'),
('Phụ kiện điện & điện tử'),
('Dụng cụ vận chuyển & nuôi cách ly');

-- ===================================
-- SẢN PHẨM
-- ===================================
CREATE TABLE Product (
    ProductID INT AUTO_INCREMENT PRIMARY KEY,
    CategoryID INT NOT NULL,
    Name VARCHAR(100) NOT NULL,
    Description TEXT,
    Price DECIMAL(10,2) NOT NULL,
    Stock INT DEFAULT 0,
    ImageURL VARCHAR(255),
    FOREIGN KEY (CategoryID) REFERENCES Category(CategoryID) ON DELETE CASCADE,
    INDEX (CategoryID)
);

-- ===================================
-- ĐƠN HÀNG
-- ===================================
CREATE TABLE Orders (
    OrderID INT AUTO_INCREMENT PRIMARY KEY,
    UserID INT NOT NULL,
    OrderDate DATETIME DEFAULT CURRENT_TIMESTAMP,
    TotalAmount DECIMAL(10,2),
    Status VARCHAR(50) DEFAULT 'Pending',
    PaymentMethod ENUM('vnpay','vietqr') NULL,
    PaymentStatus ENUM('PENDING','PAID','FAILED','CANCELLED') DEFAULT 'PENDING',
    FOREIGN KEY (UserID) REFERENCES Users(UserID) ON DELETE CASCADE,
    INDEX (UserID)
);

-- ===================================
-- GIỎ HÀNG
-- ===================================
CREATE TABLE Cart (
    CartID INT AUTO_INCREMENT PRIMARY KEY,
    UserID INT NOT NULL,
    ProductID INT NOT NULL,
    Quantity INT DEFAULT 1,
    AddedAt DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (UserID) REFERENCES Users(UserID) ON DELETE CASCADE,
    FOREIGN KEY (ProductID) REFERENCES Product(ProductID) ON DELETE CASCADE,
    INDEX (UserID),
    INDEX (ProductID)
);

-- ===================================
-- CHI TIẾT ĐƠN HÀNG
-- ===================================
CREATE TABLE OrderDetail (
    OrderDetailID INT AUTO_INCREMENT PRIMARY KEY,
    OrderID INT NOT NULL,
    ProductID INT NOT NULL,
    Quantity INT NOT NULL,
    UnitPrice DECIMAL(10,2) NOT NULL,
    FOREIGN KEY (OrderID) REFERENCES Orders(OrderID) ON DELETE CASCADE,
    FOREIGN KEY (ProductID) REFERENCES Product(ProductID),
    INDEX (OrderID),
    INDEX (ProductID)
);

-- ===================================
-- THANH TOÁN (ĐÃ RÚT GỌN & ĐỦ DÙNG)
-- ===================================
CREATE TABLE Payment (
    PaymentID INT(11) AUTO_INCREMENT PRIMARY KEY,
    UserID INT(11) NOT NULL,
    OrderID INT(11) NOT NULL,

    PaymentDate DATETIME DEFAULT CURRENT_TIMESTAMP,
    PaidAt DATETIME NULL,

    PaymentMethod VARCHAR(50) DEFAULT NULL,          -- 'VNPay', 'VietQR'...
    Provider ENUM('vnpay','vietqr') DEFAULT 'vnpay', -- cổng thanh toán

    PaymentStatus VARCHAR(50) DEFAULT 'Pending',     -- Pending / PAID / CANCELLED
    Amount DECIMAL(10,2) DEFAULT NULL,

    GatewayTxnId VARCHAR(100) DEFAULT NULL,          -- mã giao dịch từ cổng
    Reference VARCHAR(255) DEFAULT NULL,             -- mã tham chiếu (FT..., TF...)
    Bank VARCHAR(100) DEFAULT NULL,                  -- tên ngân hàng (nếu muốn lưu)
    PaymentLink VARCHAR(255) DEFAULT NULL,           -- link thanh toán PayOS (nếu có)

    SignatureVerified TINYINT(1) DEFAULT 0,          -- 1 nếu đã verify chữ ký webhook

    FOREIGN KEY (UserID) REFERENCES Users(UserID) ON DELETE CASCADE,
    FOREIGN KEY (OrderID) REFERENCES Orders(OrderID) ON DELETE CASCADE,
    INDEX (UserID),
    INDEX (OrderID),
    INDEX (GatewayTxnId),
    INDEX (Reference)
);

-- ===================================
-- HỒ CÁ
-- ===================================
CREATE TABLE Pond (
    PondID INT AUTO_INCREMENT PRIMARY KEY,
    UserID INT NOT NULL,
    PondName VARCHAR(100) NOT NULL,
    Volume DECIMAL(10,2) NOT NULL,
    Depth DECIMAL(5,2),
    Type VARCHAR(50),
    CreatedAt DATE DEFAULT (CURRENT_DATE),
    Notes TEXT,
    ImageURL VARCHAR(255),
    FOREIGN KEY (UserID) REFERENCES Users(UserID) ON DELETE CASCADE,
    INDEX (UserID)
);

-- ===================================
-- CÁ KOI
-- ===================================
CREATE TABLE KoiFish (
    FishID INT AUTO_INCREMENT PRIMARY KEY,
    PondID INT NOT NULL,
    Name VARCHAR(100) NOT NULL,
    Age INT,
    Length DECIMAL(5,2),
    Weight DECIMAL(5,2),
    Color VARCHAR(100),
    HealthStatus VARCHAR(100),
    ImageURL VARCHAR(255),
    FOREIGN KEY (PondID) REFERENCES Pond(PondID) ON DELETE CASCADE,
    INDEX (PondID)
);

-- ===================================
-- LỊCH CHO ĂN
-- ===================================
CREATE TABLE FeedingSchedule (
    FeedID INT AUTO_INCREMENT PRIMARY KEY,
    FishID INT NOT NULL,
    FeedTime DATETIME NOT NULL,
    FoodType VARCHAR(100),
    Amount DECIMAL(5,2),
    FOREIGN KEY (FishID) REFERENCES KoiFish(FishID) ON DELETE CASCADE,
    INDEX (FishID)
);

-- ===================================
-- THÔNG SỐ NƯỚC
-- ===================================
CREATE TABLE WaterParameter (
    ParameterID INT AUTO_INCREMENT PRIMARY KEY,
    PondID INT NOT NULL,
    RecordedAt DATETIME DEFAULT CURRENT_TIMESTAMP,
    pH DECIMAL(3,1),
    Temperature DECIMAL(4,1),
    Ammonia DECIMAL(4,2),
    Nitrate DECIMAL(4,2),
    FOREIGN KEY (PondID) REFERENCES Pond(PondID) ON DELETE CASCADE,
    INDEX (PondID)
);

-- ===================================
-- TÍNH TOÁN LƯỢNG MUỐI
-- ===================================
CREATE TABLE SaltCalculation (
    SaltID INT AUTO_INCREMENT PRIMARY KEY,
    PondID INT NOT NULL,
    DateCalculated DATETIME DEFAULT CURRENT_TIMESTAMP,
    SaltRequired DECIMAL(8,2),
    Note TEXT,
    FOREIGN KEY (PondID) REFERENCES Pond(PondID) ON DELETE CASCADE,
    INDEX (PondID)
);

-- ===================================
-- TIN TỨC
-- ===================================
CREATE TABLE News (
    NewsID INT AUTO_INCREMENT PRIMARY KEY,
    Title VARCHAR(255) NOT NULL,
    Content TEXT,
    Author VARCHAR(100),
    PublishedDate DATETIME DEFAULT CURRENT_TIMESTAMP,
    Category VARCHAR(100),
    ImageURL VARCHAR(255)
);

-- ===================================
-- AI PHÂN TÍCH
-- ===================================
CREATE TABLE AI_Analysis (
    AnalysisID INT AUTO_INCREMENT PRIMARY KEY,
    UserID INT,
    FishID INT,
    AnalysisType VARCHAR(50),
    Result TEXT,
    CreatedAt DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (UserID) REFERENCES Users(UserID) ON DELETE CASCADE,
    FOREIGN KEY (FishID) REFERENCES KoiFish(FishID) ON DELETE CASCADE,
    INDEX (UserID),
    INDEX (FishID)
);

-- ===================================
-- LỊCH SỬ CHAT AI
-- ===================================
CREATE TABLE ChatHistory (
    ChatID INT AUTO_INCREMENT PRIMARY KEY,
    UserID INT,
    Message TEXT,
    Response TEXT,
    SentAt DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (UserID) REFERENCES Users(UserID) ON DELETE CASCADE,
    INDEX (UserID)
);


CREATE TABLE KoiGrowthHistory (
    GrowthID INT AUTO_INCREMENT PRIMARY KEY,
    FishID INT NOT NULL,
    MeasuredAt DATE DEFAULT (CURRENT_DATE),
    Length DECIMAL(5,2),
    Weight DECIMAL(5,2),
    Note VARCHAR(255),
    FOREIGN KEY (FishID) REFERENCES KoiFish(FishID) ON DELETE CASCADE,
    INDEX (FishID)
);


USE koi_care_system;

ALTER TABLE Orders
ADD COLUMN ReceiverPhone VARCHAR(20) AFTER TotalAmount,
ADD COLUMN ReceiverAddress VARCHAR(255) AFTER ReceiverPhone;

ALTER TABLE Pond
ADD COLUMN DrainCount INT DEFAULT NULL,
ADD COLUMN SkimmerCount INT DEFAULT NULL,
ADD COLUMN PumpingCapacity DECIMAL(10,2) DEFAULT NULL;

ALTER TABLE KoiFish
ADD COLUMN Sex ENUM('Male', 'Female', 'Unknown') DEFAULT 'Unknown' AFTER Weight,
ADD COLUMN Variety VARCHAR(100) AFTER Sex,
ADD COLUMN PondSince DATE DEFAULT CURRENT_DATE AFTER Variety,
ADD COLUMN Breeder VARCHAR(100) AFTER PondSince,
ADD COLUMN PurchasePrice DECIMAL(10,2) DEFAULT NULL AFTER Breeder,
ADD COLUMN Remarks TEXT AFTER PurchasePrice,
ADD COLUMN GrowthHistory TEXT AFTER Remarks;

-- CẬP NHẬT BẢNG WATERPARAMETER ĐẦY ĐỦ CỘT GIỐNG APP
ALTER TABLE WaterParameter
ADD COLUMN Nitrite DECIMAL(4,2) DEFAULT NULL AFTER Ammonia,
ADD COLUMN Phosphate DECIMAL(4,2) DEFAULT NULL AFTER Nitrite,
ADD COLUMN Hardness DECIMAL(5,2) DEFAULT NULL AFTER Phosphate,
ADD COLUMN Salt DECIMAL(5,2) DEFAULT NULL AFTER Hardness,
ADD COLUMN Oxygen DECIMAL(5,2) DEFAULT NULL AFTER Salt,
ADD COLUMN CO2 DECIMAL(5,2) DEFAULT NULL AFTER Oxygen,
ADD COLUMN CH DECIMAL(5,2) DEFAULT NULL AFTER CO2,
ADD COLUMN GH DECIMAL(5,2) DEFAULT NULL AFTER CH,
ADD COLUMN Note TEXT AFTER GH;

-- ===================================
-- SALT PLAN (kế hoạch châm muối)
-- ===================================
CREATE TABLE IF NOT EXISTS SaltPlan (
  PlanID INT AUTO_INCREMENT PRIMARY KEY,
  PondID INT NOT NULL,
  Mode ENUM('main','hospital','dip') NOT NULL DEFAULT 'main',
  Purpose ENUM('stabilize','nitrite','treat','prophylaxis','dip') NOT NULL DEFAULT 'stabilize',
  HasFry TINYINT(1) NOT NULL DEFAULT 0,          -- có cá con?
  HasPlants TINYINT(1) NOT NULL DEFAULT 0,       -- có cây thủy sinh?
  VolumeLiters DECIMAL(10,2) NOT NULL,           -- khoá thể tích (snapshot)
  StartPercent DECIMAL(5,2) NOT NULL DEFAULT 0,  -- % muối đang có (vd 0.10)
  TargetPercent DECIMAL(5,2) NOT NULL,           -- % muối mục tiêu (vd 0.30)
  StepPercent DECIMAL(5,2) NOT NULL DEFAULT 0.10,-- tăng mỗi bước (vd 0.10)
  IntervalHours INT NOT NULL DEFAULT 12,         -- khoảng cách giữa các bước
  Status ENUM('active','done','cancelled') NOT NULL DEFAULT 'active',
  StartAt DATETIME DEFAULT CURRENT_TIMESTAMP,
  EndAt DATETIME DEFAULT NULL,
  Note TEXT NULL,
  CreatedAt DATETIME DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (PondID) REFERENCES Pond(PondID) ON DELETE CASCADE,
  INDEX (PondID),
  INDEX (Status)
);

-- ===================================
-- SALT DOSE STEP (các bước châm trong kế hoạch)
-- ===================================
CREATE TABLE IF NOT EXISTS SaltDoseStep (
  StepID INT AUTO_INCREMENT PRIMARY KEY,
  PlanID INT NOT NULL,
  StepIndex INT NOT NULL,                        -- 1,2,3...
  ScheduledAt DATETIME NOT NULL,
  DeltaPercent DECIMAL(5,2) NOT NULL,            -- % tăng ở bước này (vd 0.10)
  ExpectedSaltGrams DECIMAL(10,2) NOT NULL,      -- gram muối cần châm ở bước này
  ExpectedPercentAfter DECIMAL(5,2) DEFAULT NULL,-- % dự kiến sau khi châm (tính dần)
  ExecutedAt DATETIME DEFAULT NULL,              -- thời điểm bấm "đã châm"
  AddedSaltGrams DECIMAL(10,2) DEFAULT NULL,     -- gram thực tế đã châm
  WaterChangeLiters DECIMAL(10,2) DEFAULT NULL,  -- lít thay nước trước/đồng thời bước
  MeasuredPercent DECIMAL(5,2) DEFAULT NULL,     -- % đo thực tế sau bước (nếu có)
  ParameterID INT DEFAULT NULL,                  -- link bản ghi WaterParameter nếu có
  CreatedAt DATETIME DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (PlanID) REFERENCES SaltPlan(PlanID) ON DELETE CASCADE,
  FOREIGN KEY (ParameterID) REFERENCES WaterParameter(ParameterID) ON DELETE SET NULL,
  INDEX (PlanID),
  INDEX (ScheduledAt)
);

-- Tuỳ chọn: nếu không dùng bảng cũ nữa thì bỏ comment dòng dưới
-- DROP TABLE IF EXISTS SaltCalculation;
-- ===================================
-- FEEDING PLAN (Kế hoạch cho ăn)
-- ===================================
CREATE TABLE IF NOT EXISTS FeedingPlan (
  PlanID INT AUTO_INCREMENT PRIMARY KEY,
  PondID INT NOT NULL,
  Objective ENUM('growth','maintenance','color','recovery','custom') DEFAULT 'growth',  -- mục tiêu chính
  FeedRatePct DECIMAL(5,2) NOT NULL,              -- % trọng lượng/ngày (do AI tính)
  DailyFeedGrams DECIMAL(10,2) NOT NULL,          -- tổng gram/ngày (toàn hồ)
  FishCount INT DEFAULT NULL,                     -- số lượng cá (snapshot)
  AvgWeight DECIMAL(6,3) DEFAULT NULL,            -- trọng lượng trung bình (kg)
  ProteinPct DECIMAL(5,2) DEFAULT NULL,           -- % protein của thức ăn
  WaterTemp DECIMAL(4,1) DEFAULT NULL,            -- nhiệt độ nước tại thời điểm lập kế hoạch
  FeedType ENUM('floating','sinking','mixed') DEFAULT 'floating',  -- loại viên
  Source ENUM('ai','manual') DEFAULT 'ai',        -- kế hoạch do AI hay user nhập
  Status ENUM('active','done','cancelled') DEFAULT 'active',        -- trạng thái kế hoạch
  Note TEXT NULL,                                 -- ghi chú thêm (AI có thể chèn khuyến nghị)
  CreatedAt DATETIME DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (PondID) REFERENCES Pond(PondID) ON DELETE CASCADE,
  INDEX (PondID),
  INDEX (Status)
);

-- ===================================
-- FEEDING EVENT (Các lần cho ăn trong ngày)
-- ===================================
CREATE TABLE IF NOT EXISTS FeedingEvent (
  EventID INT AUTO_INCREMENT PRIMARY KEY,
  PlanID INT NOT NULL,
  FeedIndex INT NOT NULL,                         -- 1,2,3... (các cữ trong ngày)
  ScheduledAt DATETIME NOT NULL,                  -- thời gian dự kiến
  AmountExpected DECIMAL(10,2) NOT NULL,          -- lượng AI/plan đề xuất (g)
  AmountGiven DECIMAL(10,2) DEFAULT NULL,         -- lượng thực tế user nhập (g)
  ExecutedAt DATETIME DEFAULT NULL,               -- thời gian thực tế cho ăn
  Observation TEXT NULL,                          -- ghi chú: cá ăn nhanh, dư thức ăn...
  WaterTempSnapshot DECIMAL(4,1) DEFAULT NULL,    -- nhiệt độ nước lúc cho ăn
  MeasuredWeight DECIMAL(6,3) DEFAULT NULL,       -- cân cá thực tế (nếu có)
  AutoFeedFlag TINYINT(1) DEFAULT 0,              -- 1 nếu cho ăn bằng máy tự động (IoT)
  AIAdjusted TINYINT(1) DEFAULT 0,                -- 1 nếu AI điều chỉnh lượng ăn
  CreatedAt DATETIME DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (PlanID) REFERENCES FeedingPlan(PlanID) ON DELETE CASCADE,
  INDEX (PlanID),
  INDEX (ScheduledAt)
);

-- ===================================
-- Ví dụ mẫu để test nhanh UI sau này (có thể xoá sau)
-- ===================================
INSERT INTO FeedingPlan (
  PondID, Objective, FeedRatePct, DailyFeedGrams, FishCount, AvgWeight, ProteinPct, WaterTemp, Note
) VALUES (
  1, 'growth', 2.0, 175.00, 25, 0.35, 35.0, 26.5, 'AI đề xuất chia 3 cữ/ngày (sáng 40%, trưa 30%, chiều 30%)'
);

INSERT INTO FeedingEvent (PlanID, FeedIndex, ScheduledAt, AmountExpected)
VALUES
  (1, 1, NOW() + INTERVAL 8 HOUR, 70.00),
  (1, 2, NOW() + INTERVAL 13 HOUR, 52.50),
  (1, 3, NOW() + INTERVAL 17 HOUR, 52.50);
-- ===================================
-- FEEDING INSIGHT (AI / Rule-based học từ lịch sử)
-- ===================================
CREATE TABLE IF NOT EXISTS FeedingInsight (
  InsightID INT AUTO_INCREMENT PRIMARY KEY,
  PondID INT NOT NULL,

  FromDate DATE NOT NULL,       -- ví dụ: 2025-11-01
  ToDate   DATE NOT NULL,       -- ví dụ: 2025-11-07

  Days INT NOT NULL,            -- số ngày có dữ liệu trong khoảng
  Samples INT NOT NULL,         -- số FeedingEvent dùng để phân tích

  AvgExpected DECIMAL(10,2) NOT NULL,  -- trung bình AmountExpected (g)
  AvgGiven    DECIMAL(10,2) NOT NULL,  -- trung bình AmountGiven (g, bỏ NULL)
  AvgRatio    DECIMAL(5,2)  NOT NULL,  -- AvgGiven / AvgExpected (vd: 0.92)

  OverfeedDays  INT NOT NULL,  -- số ngày cho ăn >110% expected
  UnderfeedDays INT NOT NULL,  -- số ngày <90% expected
  StableDays    INT NOT NULL,  -- số ngày 90–110%

  GrowthPct DECIMAL(6,2) DEFAULT NULL, -- % tăng cân trung bình (nếu tìm được 2 mốc growth)

  SuggestedDeltaPct DECIMAL(5,2) NOT NULL,  -- gợi ý chỉnh % cho ăn cho lần tới (vd: -8.0, +4.0)
  WarningLevel ENUM('ok','info','warning','danger') DEFAULT 'ok',
  WarningCode  VARCHAR(50) DEFAULT NULL,

  AdviceText TEXT NULL,         -- text cho user (có thể dùng Gemini sinh ra)

  CreatedAt DATETIME DEFAULT CURRENT_TIMESTAMP,

  FOREIGN KEY (PondID) REFERENCES Pond(PondID) ON DELETE CASCADE,
  INDEX (PondID, CreatedAt),
  INDEX (PondID, ToDate)
);

ALTER TABLE FeedingEvent
ADD COLUMN LeftoverFlag TINYINT(1) DEFAULT 0 AFTER Observation;



-- ===================================
-- BÀI VIẾT CỘNG ĐỒNG (MINI FACEBOOK)
-- ===================================
CREATE TABLE IF NOT EXISTS CommunityPost (
  PostID INT AUTO_INCREMENT PRIMARY KEY,
  UserID INT NOT NULL,
  Content TEXT NOT NULL,
  Privacy ENUM('public','followers','private') NOT NULL DEFAULT 'public',
  Status ENUM('active','hidden','deleted') NOT NULL DEFAULT 'active',
  OriginalPostID INT DEFAULT NULL,                 -- nếu là bài share thì trỏ về Post gốc
  CommentCount INT NOT NULL DEFAULT 0,
  ReactionCount INT NOT NULL DEFAULT 0,
  ShareCount INT NOT NULL DEFAULT 0,
  CreatedAt DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UpdatedAt DATETIME DEFAULT NULL,
  FOREIGN KEY (UserID) REFERENCES Users(UserID) ON DELETE CASCADE,
  FOREIGN KEY (OriginalPostID) REFERENCES CommunityPost(PostID) ON DELETE SET NULL,
  INDEX (UserID, CreatedAt),
  INDEX (OriginalPostID),
  INDEX (Status)
);

-- Media đính kèm bài viết (ảnh / video)
CREATE TABLE IF NOT EXISTS CommunityPostMedia (
  MediaID INT AUTO_INCREMENT PRIMARY KEY,
  PostID INT NOT NULL,
  MediaType ENUM('image','video') NOT NULL,
  FilePath VARCHAR(255) NOT NULL,
  ThumbnailPath VARCHAR(255) DEFAULT NULL,
  SortOrder INT DEFAULT 0,
  CreatedAt DATETIME DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (PostID) REFERENCES CommunityPost(PostID) ON DELETE CASCADE,
  INDEX (PostID),
  INDEX (MediaType)
);

-- Reaction cho bài viết
CREATE TABLE IF NOT EXISTS CommunityReaction (
  ReactionID INT AUTO_INCREMENT PRIMARY KEY,
  PostID INT NOT NULL,
  UserID INT NOT NULL,
  Type ENUM('like','love','care','wow','sad','angry') NOT NULL DEFAULT 'like',
  CreatedAt DATETIME DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (PostID) REFERENCES CommunityPost(PostID) ON DELETE CASCADE,
  FOREIGN KEY (UserID) REFERENCES Users(UserID) ON DELETE CASCADE,
  UNIQUE KEY uniq_post_user (PostID, UserID),
  INDEX (PostID),
  INDEX (UserID)
);

-- Bình luận
CREATE TABLE IF NOT EXISTS CommunityComment (
  CommentID INT AUTO_INCREMENT PRIMARY KEY,
  PostID INT NOT NULL,
  UserID INT NOT NULL,
  ParentCommentID INT DEFAULT NULL,  -- cho reply 1 cấp
  Content TEXT NOT NULL,
  Status ENUM('active','hidden','deleted') NOT NULL DEFAULT 'active',
  CreatedAt DATETIME DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (PostID) REFERENCES CommunityPost(PostID) ON DELETE CASCADE,
  FOREIGN KEY (UserID) REFERENCES Users(UserID) ON DELETE CASCADE,
  FOREIGN KEY (ParentCommentID) REFERENCES CommunityComment(CommentID) ON DELETE CASCADE,
  INDEX (PostID),
  INDEX (UserID),
  INDEX (ParentCommentID)
);

-- Reaction cho bình luận (giống facebook, có thể dùng sau)
CREATE TABLE IF NOT EXISTS CommunityCommentReaction (
  ReactionID INT AUTO_INCREMENT PRIMARY KEY,
  CommentID INT NOT NULL,
  UserID INT NOT NULL,
  Type ENUM('like','love','care','wow','sad','angry') NOT NULL DEFAULT 'like',
  CreatedAt DATETIME DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (CommentID) REFERENCES CommunityComment(CommentID) ON DELETE CASCADE,
  FOREIGN KEY (UserID) REFERENCES Users(UserID) ON DELETE CASCADE,
  UNIQUE KEY uniq_comment_user (CommentID, UserID),
  INDEX (CommentID),
  INDEX (UserID)
);

-- Theo dõi người dùng (follower/following)
CREATE TABLE IF NOT EXISTS CommunityFollow (
  FollowerID INT NOT NULL,
  FollowingID INT NOT NULL,
  CreatedAt DATETIME DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (FollowerID, FollowingID),
  FOREIGN KEY (FollowerID) REFERENCES Users(UserID) ON DELETE CASCADE,
  FOREIGN KEY (FollowingID) REFERENCES Users(UserID) ON DELETE CASCADE
);

-- Thông báo
CREATE TABLE IF NOT EXISTS CommunityNotification (
  NotificationID INT AUTO_INCREMENT PRIMARY KEY,
  UserID INT NOT NULL,    -- người nhận thông báo
  ActorID INT DEFAULT NULL, -- ai thực hiện hành động (like, comment…)
  Type ENUM('post_reaction','comment','comment_reaction','share','follow') NOT NULL,
  PostID INT DEFAULT NULL,
  CommentID INT DEFAULT NULL,
  IsRead TINYINT(1) NOT NULL DEFAULT 0,
  CreatedAt DATETIME DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (UserID) REFERENCES Users(UserID) ON DELETE CASCADE,
  FOREIGN KEY (ActorID) REFERENCES Users(UserID) ON DELETE SET NULL,
  FOREIGN KEY (PostID) REFERENCES CommunityPost(PostID) ON DELETE CASCADE,
  FOREIGN KEY (CommentID) REFERENCES CommunityComment(CommentID) ON DELETE CASCADE,
  INDEX (UserID, IsRead),
  INDEX (PostID),
  INDEX (CommentID)
);

-- Báo cáo vi phạm
CREATE TABLE IF NOT EXISTS CommunityReport (
  ReportID INT AUTO_INCREMENT PRIMARY KEY,
  ReporterID INT NOT NULL,
  TargetType ENUM('post','comment') NOT NULL,
  TargetID INT NOT NULL,
  Reason VARCHAR(255) DEFAULT NULL,
  Status ENUM('pending','reviewed','ignored','resolved') NOT NULL DEFAULT 'pending',
  CreatedAt DATETIME DEFAULT CURRENT_TIMESTAMP,
  ResolvedBy INT DEFAULT NULL,
  ResolvedAt DATETIME DEFAULT NULL,
  FOREIGN KEY (ReporterID) REFERENCES Users(UserID) ON DELETE CASCADE,
  FOREIGN KEY (ResolvedBy) REFERENCES Users(UserID) ON DELETE SET NULL,
  INDEX (TargetType, TargetID),
  INDEX (Status)
);

-- Chống brute-force.
CREATE TABLE LoginAttempts (
    AttemptID INT AUTO_INCREMENT PRIMARY KEY,
    IPAddress VARCHAR(45) NOT NULL,
    UserAgent VARCHAR(255) NOT NULL,
    Attempts INT DEFAULT 1,
    LastAttempt TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    LockedUntil TIMESTAMP NULL,
    INDEX (IPAddress),
    INDEX (UserAgent),
    INDEX (LockedUntil)
);
-- Remember me 
CREATE TABLE IF NOT EXISTS RememberTokens (
    TokenID INT AUTO_INCREMENT PRIMARY KEY,
    UserID INT NOT NULL,
    TokenHash VARCHAR(255) NOT NULL,
    ExpiresAt DATETIME NOT NULL,
    CreatedAt DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (UserID) REFERENCES Users(UserID) ON DELETE CASCADE,
    INDEX (UserID),
    INDEX (TokenHash)
);


-- 1) Thêm trạng thái xác minh email
ALTER TABLE Users
  ADD COLUMN EmailVerified TINYINT(1) NOT NULL DEFAULT 0 AFTER Email,
  ADD COLUMN EmailVerifiedAt DATETIME NULL AFTER EmailVerified;

-- 2) Token xác minh email
CREATE TABLE IF NOT EXISTS EmailVerificationTokens (
  TokenID INT AUTO_INCREMENT PRIMARY KEY,
  UserID INT NOT NULL,
  Token VARCHAR(64) NOT NULL,
  ExpiresAt DATETIME NOT NULL,
  UsedAt DATETIME DEFAULT NULL,
  CreatedAt DATETIME DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (UserID) REFERENCES Users(UserID) ON DELETE CASCADE,
  INDEX (Token),
  INDEX (UserID)
);

-- 3) Token reset mật khẩu (quên mật khẩu)
CREATE TABLE IF NOT EXISTS PasswordResetTokens (
  TokenID INT AUTO_INCREMENT PRIMARY KEY,
  UserID INT NOT NULL,
  Token VARCHAR(64) NOT NULL,
  ExpiresAt DATETIME NOT NULL,
  UsedAt DATETIME DEFAULT NULL,
  CreatedAt DATETIME DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (UserID) REFERENCES Users(UserID) ON DELETE CASCADE,
  INDEX (Token),
  INDEX (UserID)
);

-- 4) Đánh dấu các admin hiện tại là đã verify email (tránh bị chặn login)
UPDATE Users
SET EmailVerified = 1, EmailVerifiedAt = NOW()
WHERE Role = 'Admin';


-- ===============================
-- 1) BỔ SUNG CỘT CHO BẢNG PRODUCT
-- ===============================
ALTER TABLE Product
  ADD COLUMN SoldCount INT NOT NULL DEFAULT 0 AFTER Stock,
  ADD COLUMN RatingAverage DECIMAL(3,2) NOT NULL DEFAULT 0.00 AFTER SoldCount,
  ADD COLUMN RatingCount INT NOT NULL DEFAULT 0 AFTER RatingAverage;

-- ============================================
-- 2) (OPTION) BỔ SUNG CỘT CHO BẢNG ORDERS
--     Nếu anh chưa muốn, có thể bỏ đoạn này.
-- ============================================
ALTER TABLE Orders
  ADD COLUMN ReceiverName VARCHAR(100) NULL AFTER UserID;
  -- Lưu ý: hiện Orders đã có ReceiverPhone và ReceiverAddress
  -- ở script ALTER sau này của anh, nên cột này chỉ là bổ sung.

-- ===============================
-- 3) BẢNG PRODUCTIMAGE – GALLERY ẢNH
-- ===============================
CREATE TABLE IF NOT EXISTS ProductImage (
  ProductImageID INT AUTO_INCREMENT PRIMARY KEY,
  ProductID INT NOT NULL,
  ImageURL VARCHAR(255) NOT NULL,
  IsPrimary TINYINT(1) NOT NULL DEFAULT 0,
  SortOrder INT NOT NULL DEFAULT 0,
  CreatedAt DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (ProductID) REFERENCES Product(ProductID) ON DELETE CASCADE,
  INDEX (ProductID),
  INDEX (IsPrimary),
  INDEX (SortOrder)
);

-- ======================================
-- 4) BẢNG PRODUCTREVIEW – ĐÁNH GIÁ SẢN PHẨM
-- ======================================
CREATE TABLE IF NOT EXISTS ProductReview (
  ReviewID INT AUTO_INCREMENT PRIMARY KEY,
  ProductID INT NOT NULL,
  UserID INT NOT NULL,
  Rating TINYINT NOT NULL,           -- 1–5
  Comment TEXT NULL,
  Status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'approved',
  CreatedAt DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UpdatedAt DATETIME DEFAULT NULL,
  FOREIGN KEY (ProductID) REFERENCES Product(ProductID) ON DELETE CASCADE,
  FOREIGN KEY (UserID) REFERENCES Users(UserID) ON DELETE CASCADE,
  INDEX (ProductID),
  INDEX (UserID),
  INDEX (Status),
  INDEX (Rating)
);

ALTER TABLE ProductReview
  ADD CONSTRAINT uniq_product_user_review UNIQUE (ProductID, UserID);

-- ======================================
-- 5) BẢNG WISHLIST – DANH SÁCH YÊU THÍCH
-- ======================================
CREATE TABLE IF NOT EXISTS Wishlist (
  UserID INT NOT NULL,
  ProductID INT NOT NULL,
  CreatedAt DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (UserID, ProductID),
  FOREIGN KEY (UserID) REFERENCES Users(UserID) ON DELETE CASCADE,
  FOREIGN KEY (ProductID) REFERENCES Product(ProductID) ON DELETE CASCADE,
  INDEX (ProductID)
);

-- ==================================================
-- 6) BẢNG ORDERSTATUSHISTORY – LỊCH SỬ TRẠNG THÁI ĐƠN
-- ==================================================
CREATE TABLE IF NOT EXISTS OrderStatusHistory (
  HistoryID INT AUTO_INCREMENT PRIMARY KEY,
  OrderID INT NOT NULL,
  OldStatus VARCHAR(50) NULL,
  NewStatus VARCHAR(50) NOT NULL,
  ChangedAt DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  Note VARCHAR(255) DEFAULT NULL,
  ChangedByUserID INT DEFAULT NULL,
  FOREIGN KEY (OrderID) REFERENCES Orders(OrderID) ON DELETE CASCADE,
  FOREIGN KEY (ChangedByUserID) REFERENCES Users(UserID) ON DELETE SET NULL,
  INDEX (OrderID),
  INDEX (ChangedByUserID),
  INDEX (NewStatus),
  INDEX (ChangedAt)
);


-- 1) Thêm ShopID vào bảng Product (mỗi sản phẩm thuộc 1 shop)
ALTER TABLE Product
  ADD COLUMN ShopID INT NULL AFTER CategoryID,
  ADD INDEX idx_product_shop (ShopID),
  ADD CONSTRAINT fk_product_shop
    FOREIGN KEY (ShopID) REFERENCES Users(UserID) ON DELETE CASCADE;

-- 2) Bổ sung MediaType để lưu cả ảnh / video cho sản phẩm
ALTER TABLE ProductImage
  ADD COLUMN MediaType ENUM('image','video') NOT NULL DEFAULT 'image' AFTER ProductID;



-- ===================================
-- MÃ GIẢM GIÁ (VOUCHER)
-- ===================================
CREATE TABLE IF NOT EXISTS Voucher (
    VoucherID         INT AUTO_INCREMENT PRIMARY KEY,
    Code              VARCHAR(50) NOT NULL,

    Scope             ENUM('system','shop') NOT NULL DEFAULT 'shop',   -- mã hệ thống / mã của shop
    ShopID            INT DEFAULT NULL,                                -- NULL nếu mã hệ thống

    DiscountType      ENUM('percent','fixed') NOT NULL,                -- % hoặc số tiền cố định
    DiscountValue     DECIMAL(10,2) NOT NULL,                          -- 10 (=10%), 50000 (=50k)

    MaxDiscountAmount DECIMAL(10,2) DEFAULT NULL,                      -- trần giảm (cho loại %)
    MinOrderAmount    DECIMAL(10,2) NOT NULL DEFAULT 0,                -- đơn tối thiểu để dùng mã

    StartDate         DATETIME NOT NULL,                               -- thời gian bắt đầu
    EndDate           DATETIME NOT NULL,                               -- thời gian kết thúc

    UsageLimitTotal   INT DEFAULT NULL,                                -- giới hạn tổng lượt dùng (NULL = không giới hạn)
    UsageLimitPerUser INT DEFAULT NULL,                                -- giới hạn mỗi user (NULL = không giới hạn)
    UsedCount         INT NOT NULL DEFAULT 0,                          -- tổng lượt dùng thực tế

    Status            ENUM('active','inactive') NOT NULL DEFAULT 'active',

    CreatedByUserID   INT DEFAULT NULL,                                -- ai tạo mã
    CreatedAt         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UpdatedAt         DATETIME DEFAULT NULL,
    Note              VARCHAR(255) DEFAULT NULL,

    CONSTRAINT uniq_voucher_code UNIQUE (Code),

    FOREIGN KEY (ShopID) REFERENCES Users(UserID) ON DELETE CASCADE,
    FOREIGN KEY (CreatedByUserID) REFERENCES Users(UserID) ON DELETE SET NULL,

    INDEX (Scope),
    INDEX (ShopID),
    INDEX (Status),
    INDEX (StartDate, EndDate)
);

-- ===================================
-- VOUCHER ÁP DỤNG CHO ĐƠN HÀNG
-- ===================================
CREATE TABLE IF NOT EXISTS OrderVoucher (
    OrderVoucherID INT AUTO_INCREMENT PRIMARY KEY,
    OrderID        INT NOT NULL,
    VoucherID      INT NOT NULL,

    CodeSnapshot   VARCHAR(50) NOT NULL,        -- lưu lại code tại thời điểm áp dụng
    DiscountAmount DECIMAL(10,2) NOT NULL,      -- số tiền giảm thực tế
    CreatedAt      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

    FOREIGN KEY (OrderID) REFERENCES Orders(OrderID) ON DELETE CASCADE,
    FOREIGN KEY (VoucherID) REFERENCES Voucher(VoucherID) ON DELETE RESTRICT,

    INDEX (OrderID),
    INDEX (VoucherID)
);


--Bổ sung tối ưu luồng thanh toán
ALTER TABLE Orders
  ADD COLUMN SubTotal DECIMAL(10,2) DEFAULT NULL AFTER TotalAmount,
  ADD COLUMN VoucherDiscount DECIMAL(10,2) NOT NULL DEFAULT 0 AFTER SubTotal,
  ADD COLUMN VoucherCodeSnapshot VARCHAR(50) NULL AFTER VoucherDiscount;


ALTER TABLE Voucher DROP INDEX uniq_voucher_code;
ALTER TABLE Voucher ADD UNIQUE KEY uniq_voucher_code_scope (Code, Scope, ShopID);

ALTER TABLE Orders
-- Thông tin vận chuyển do Shop nhập
ADD COLUMN ShippingCarrier VARCHAR(100) DEFAULT NULL AFTER PaymentStatus, -- Tên nhà xe/ĐVVC
ADD COLUMN ShippingCode VARCHAR(50) DEFAULT NULL AFTER ShippingCarrier,   -- Mã vận đơn/Biển số xe
ADD COLUMN ShippingFeeEstimate DECIMAL(10,2) DEFAULT 0 AFTER ShippingCode, -- Phí ship Shop báo (để hiển thị)
ADD COLUMN DeliveryImage VARCHAR(255) DEFAULT NULL AFTER ShippingFeeEstimate, -- Ảnh chụp bill gửi hàng

-- Thông tin tài chính (Sau khi hoàn thành đơn)
ADD COLUMN PlatformFee DECIMAL(10,2) DEFAULT 0 AFTER DeliveryImage, -- Phí sàn thu được từ đơn này
ADD COLUMN NetEarnings DECIMAL(10,2) DEFAULT 0 AFTER PlatformFee,   -- Số tiền thực nhận của Shop (Total - Fee)
ADD COLUMN CompletedAt DATETIME DEFAULT NULL AFTER NetEarnings;     -- Thời điểm khách bấm "Đã nhận hàng"

-- Thêm cột số dư vào bảng Users (cho đơn giản, đỡ phải join nhiều bảng)
ALTER TABLE Users
ADD COLUMN AccountBalance DECIMAL(15,2) DEFAULT 0.00 AFTER Role; 

-- Bảng lưu lịch sử dòng tiền (Tiền vào, Tiền ra, Trừ phí)
CREATE TABLE IF NOT EXISTS ShopTransactions (
    TransactionID INT AUTO_INCREMENT PRIMARY KEY,
    UserID INT NOT NULL,              -- Shop nhận/trừ tiền
    OrderID INT DEFAULT NULL,         -- Liên quan đến đơn hàng nào (nếu có)
    
    Type ENUM('income', 'fee', 'withdraw', 'refund') NOT NULL, 
    -- income: Tiền bán hàng cộng vào
    -- fee: Phí sàn trừ đi
    -- withdraw: Rút tiền về ngân hàng
    -- refund: Hoàn tiền cho khách
    
    Amount DECIMAL(15,2) NOT NULL,    -- Số tiền (+ hoặc -)
    Description VARCHAR(255),         -- VD: "Thu nhập đơn #10", "Phí sàn đơn #10"
    CreatedAt DATETIME DEFAULT CURRENT_TIMESTAMP,
    
    FOREIGN KEY (UserID) REFERENCES Users(UserID) ON DELETE CASCADE,
    FOREIGN KEY (OrderID) REFERENCES Orders(OrderID) ON DELETE SET NULL,
    INDEX (UserID),
    INDEX (Type)
);

ALTER TABLE Orders
-- Thông tin vận chuyển chi tiết
ADD COLUMN EstimatedArrival DATETIME DEFAULT NULL AFTER ShippingCode,
ADD COLUMN CarrierContact VARCHAR(50) DEFAULT NULL AFTER EstimatedArrival,
ADD COLUMN ShippingNote TEXT DEFAULT NULL AFTER CarrierContact,

-- Thông tin khiếu nại (Dispute)
ADD COLUMN DisputeReason TEXT DEFAULT NULL AFTER ShippingNote,
ADD COLUMN DisputeEvidence VARCHAR(255) DEFAULT NULL AFTER DisputeReason;

ALTER TABLE Orders 
MODIFY COLUMN DisputeEvidence TEXT;

-- ===================================
-- LỊCH SỬ GIAO DỊCH KHÁCH HÀNG
-- ===================================
CREATE TABLE CustomerTransactions (
    TransactionID INT AUTO_INCREMENT PRIMARY KEY,
    UserID INT NOT NULL,
    OrderID INT DEFAULT NULL,
    Type ENUM('payment', 'refund', 'deposit') NOT NULL, 
    -- payment: Thanh toán đơn hàng (Trừ tiền)
    -- refund: Hoàn tiền khiếu nại (Cộng tiền)
    -- deposit: Nạp tiền vào ví (Cộng tiền)
    
    Amount DECIMAL(15,2) NOT NULL,
    Description VARCHAR(255),
    CreatedAt DATETIME DEFAULT CURRENT_TIMESTAMP,

    FOREIGN KEY (UserID) REFERENCES Users(UserID) ON DELETE CASCADE,
    FOREIGN KEY (OrderID) REFERENCES Orders(OrderID) ON DELETE SET NULL,
    INDEX (UserID),
    INDEX (Type)
);

-- ============================================================
-- CẬP NHẬT DATABASE ĐỂ VÁ 5 LỖ HỔNG LOGIC
-- ============================================================

-- 1. Hỗ trợ Lỗ hổng 5 (Yếu tố môi trường/Thời tiết)
-- Thêm cột lưu tình trạng thời tiết lúc tạo kế hoạch để AI học sau này
ALTER TABLE FeedingPlan 
ADD COLUMN WeatherCondition VARCHAR(50) DEFAULT NULL AFTER WaterTemp;
-- Ví dụ values: 'sunny', 'rain', 'storm', 'overcast'

-- 2. Hỗ trợ Lỗ hổng 3 (Chu kỳ kế hoạch - Copy Plan)
-- Thêm cột TemplateID để biết Plan này được clone từ Plan gốc nào (nếu có)
ALTER TABLE FeedingPlan 
ADD COLUMN TemplateID INT DEFAULT NULL AFTER PlanID;

-- 3. Hỗ trợ Lỗ hổng 4 (Dữ liệu cũ - Stale Data)
-- Đảm bảo bảng KoiGrowthHistory có index tốt để query ngày cân gần nhất nhanh chóng
-- (Đã có INDEX(FishID), thêm INDEX(MeasuredAt) để filter ngày nhanh hơn)
ALTER TABLE KoiGrowthHistory
ADD INDEX idx_measured_at (MeasuredAt);

-- 4. Bổ sung cho Lỗ hổng 2 (Time Travel)
-- Thêm cột PlanningDate vào FeedingPlan để biết Plan này dành cho ngày nào
-- (Mặc định là CreatedAt, nhưng có thể user tạo tối nay cho ngày mai)
ALTER TABLE FeedingPlan
ADD COLUMN PlanningDate DATE DEFAULT (CURRENT_DATE) AFTER PondID;