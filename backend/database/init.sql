-- =======================================================================================
-- KOI CARE SYSTEM - MASTER DATABASE SCHEMA
-- Phiên bản: Final Optimized (Đã gộp tất cả ALTER và Patch lỗi Logic)
-- =======================================================================================

CREATE DATABASE IF NOT EXISTS koi_care_system CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE koi_care_system;

-- =======================================================================================
-- 1. NGƯỜI DÙNG & XÁC THỰC (CORE AUTH)
-- =======================================================================================

CREATE TABLE Users (
    UserID INT AUTO_INCREMENT PRIMARY KEY,
    FullName VARCHAR(100) NOT NULL,
    Email VARCHAR(100) UNIQUE NOT NULL,
    PasswordHash VARCHAR(255) NOT NULL,
    Username VARCHAR(50) NOT NULL,
    Phone VARCHAR(20),
    Address VARCHAR(255),
    Role ENUM('Admin', 'Shop', 'Customer') DEFAULT 'Customer',
    
    -- [Tài chính] Tích hợp từ lệnh ALTER cũ
    AccountBalance DECIMAL(15,2) DEFAULT 0.00,

    -- [Social Auth]
    AuthProvider ENUM('local', 'google', 'facebook', 'github') DEFAULT 'local',
    ProviderID VARCHAR(255),
    
    -- [Trạng thái]
    AvatarURL VARCHAR(255),
    IsActive TINYINT(1) DEFAULT 1,
    LastSeen DATETIME DEFAULT NULL,
    
    -- [Xác minh Email] Tích hợp từ lệnh ALTER cũ
    EmailVerified TINYINT(1) NOT NULL DEFAULT 0,
    EmailVerifiedAt DATETIME NULL,

    INDEX (Username),
    INDEX (Email)
);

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

CREATE TABLE RememberTokens (
    TokenID INT AUTO_INCREMENT PRIMARY KEY,
    UserID INT NOT NULL,
    TokenHash VARCHAR(255) NOT NULL,
    ExpiresAt DATETIME NOT NULL,
    CreatedAt DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (UserID) REFERENCES Users(UserID) ON DELETE CASCADE,
    INDEX (UserID),
    INDEX (TokenHash)
);

CREATE TABLE EmailVerificationTokens (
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

CREATE TABLE PasswordResetTokens (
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

-- =======================================================================================
-- 2. HỆ THỐNG E-COMMERCE (SHOP, PRODUCT, ORDER)
-- =======================================================================================

CREATE TABLE Category (
    CategoryID INT AUTO_INCREMENT PRIMARY KEY,
    CategoryName VARCHAR(100) NOT NULL
);

CREATE TABLE Product (
    ProductID INT AUTO_INCREMENT PRIMARY KEY,
    CategoryID INT NOT NULL,
    -- [Shop] Tích hợp ShopID
    ShopID INT NULL, 
    Name VARCHAR(100) NOT NULL,
    Description TEXT,
    Price DECIMAL(10,2) NOT NULL,
    Stock INT DEFAULT 0,
    ImageURL VARCHAR(255),
    
    -- [Thống kê] Tích hợp SoldCount, Rating
    SoldCount INT NOT NULL DEFAULT 0,
    RatingAverage DECIMAL(3,2) NOT NULL DEFAULT 0.00,
    RatingCount INT NOT NULL DEFAULT 0,
    
    FOREIGN KEY (CategoryID) REFERENCES Category(CategoryID) ON DELETE CASCADE,
    FOREIGN KEY (ShopID) REFERENCES Users(UserID) ON DELETE CASCADE,
    INDEX (CategoryID),
    INDEX (ShopID)
);

CREATE TABLE ProductImage (
    ProductImageID INT AUTO_INCREMENT PRIMARY KEY,
    ProductID INT NOT NULL,
    ImageURL VARCHAR(255) NOT NULL,
    -- [Media] Tích hợp MediaType
    MediaType ENUM('image','video') NOT NULL DEFAULT 'image',
    IsPrimary TINYINT(1) NOT NULL DEFAULT 0,
    SortOrder INT NOT NULL DEFAULT 0,
    CreatedAt DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (ProductID) REFERENCES Product(ProductID) ON DELETE CASCADE,
    INDEX (ProductID)
);

CREATE TABLE ProductReview (
    ReviewID INT AUTO_INCREMENT PRIMARY KEY,
    ProductID INT NOT NULL,
    UserID INT NOT NULL,
    Rating TINYINT NOT NULL, -- 1–5
    Comment TEXT NULL,
    Status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'approved',
    CreatedAt DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UpdatedAt DATETIME DEFAULT NULL,
    FOREIGN KEY (ProductID) REFERENCES Product(ProductID) ON DELETE CASCADE,
    FOREIGN KEY (UserID) REFERENCES Users(UserID) ON DELETE CASCADE,
    CONSTRAINT uniq_product_user_review UNIQUE (ProductID, UserID),
    INDEX (ProductID),
    INDEX (Status)
);

CREATE TABLE Wishlist (
    UserID INT NOT NULL,
    ProductID INT NOT NULL,
    CreatedAt DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (UserID, ProductID),
    FOREIGN KEY (UserID) REFERENCES Users(UserID) ON DELETE CASCADE,
    FOREIGN KEY (ProductID) REFERENCES Product(ProductID) ON DELETE CASCADE
);

CREATE TABLE Cart (
    CartID INT AUTO_INCREMENT PRIMARY KEY,
    UserID INT NOT NULL,
    ProductID INT NOT NULL,
    Quantity INT DEFAULT 1,
    AddedAt DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (UserID) REFERENCES Users(UserID) ON DELETE CASCADE,
    FOREIGN KEY (ProductID) REFERENCES Product(ProductID) ON DELETE CASCADE,
    INDEX (UserID)
);

CREATE TABLE Voucher (
    VoucherID INT AUTO_INCREMENT PRIMARY KEY,
    Code VARCHAR(50) NOT NULL,
    Scope ENUM('system','shop') NOT NULL DEFAULT 'shop',
    ShopID INT DEFAULT NULL,
    DiscountType ENUM('percent','fixed') NOT NULL,
    DiscountValue DECIMAL(10,2) NOT NULL,
    MaxDiscountAmount DECIMAL(10,2) DEFAULT NULL,
    MinOrderAmount DECIMAL(10,2) NOT NULL DEFAULT 0,
    StartDate DATETIME NOT NULL,
    EndDate DATETIME NOT NULL,
    UsageLimitTotal INT DEFAULT NULL,
    UsageLimitPerUser INT DEFAULT NULL,
    UsedCount INT NOT NULL DEFAULT 0,
    Status ENUM('active','inactive') NOT NULL DEFAULT 'active',
    CreatedByUserID INT DEFAULT NULL,
    CreatedAt DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UpdatedAt DATETIME DEFAULT NULL,
    Note VARCHAR(255) DEFAULT NULL,
    
    CONSTRAINT uniq_voucher_code_scope UNIQUE (Code, Scope, ShopID),
    FOREIGN KEY (ShopID) REFERENCES Users(UserID) ON DELETE CASCADE,
    FOREIGN KEY (CreatedByUserID) REFERENCES Users(UserID) ON DELETE SET NULL,
    INDEX (ShopID),
    INDEX (StartDate, EndDate)
);

-- Bảng Orders: Đã gộp tất cả các cột Shipping, Finance, Dispute vào đây
CREATE TABLE Orders (
    OrderID INT AUTO_INCREMENT PRIMARY KEY,
    UserID INT NOT NULL,
    OrderDate DATETIME DEFAULT CURRENT_TIMESTAMP,
    
    -- [Người nhận]
    ReceiverName VARCHAR(100) NULL,
    ReceiverPhone VARCHAR(20) NULL,
    ReceiverAddress VARCHAR(255) NULL,
    
    -- [Tài chính đơn hàng]
    SubTotal DECIMAL(10,2) DEFAULT NULL,
    VoucherDiscount DECIMAL(10,2) NOT NULL DEFAULT 0,
    VoucherCodeSnapshot VARCHAR(50) NULL,
    TotalAmount DECIMAL(12,2),
    
    -- [Trạng thái]
    Status VARCHAR(50) DEFAULT 'Pending',
    PaymentMethod ENUM('vnpay','vietqr') NULL,
    PaymentStatus ENUM('PENDING','PAID','FAILED','CANCELLED') DEFAULT 'PENDING',
    
    -- [Vận chuyển]
    ShippingCarrier VARCHAR(100) DEFAULT NULL,
    ShippingCode VARCHAR(50) DEFAULT NULL,
    ShippingFeeEstimate DECIMAL(10,2) DEFAULT 0,
    DeliveryImage VARCHAR(255) DEFAULT NULL,
    EstimatedArrival DATETIME DEFAULT NULL,
    CarrierContact VARCHAR(50) DEFAULT NULL,
    ShippingNote TEXT DEFAULT NULL,
    
    -- [Tài chính sàn]
    PlatformFee DECIMAL(10,2) DEFAULT 0,
    NetEarnings DECIMAL(10,2) DEFAULT 0,
    CompletedAt DATETIME DEFAULT NULL,
    
    -- [Khiếu nại]
    DisputeReason TEXT DEFAULT NULL,
    DisputeEvidence TEXT DEFAULT NULL,

    FOREIGN KEY (UserID) REFERENCES Users(UserID) ON DELETE CASCADE,
    INDEX (UserID)
);

CREATE TABLE OrderDetail (
    OrderDetailID INT AUTO_INCREMENT PRIMARY KEY,
    OrderID INT NOT NULL,
    ProductID INT NOT NULL,
    Quantity INT NOT NULL,
    UnitPrice DECIMAL(10,2) NOT NULL,
    FOREIGN KEY (OrderID) REFERENCES Orders(OrderID) ON DELETE CASCADE,
    FOREIGN KEY (ProductID) REFERENCES Product(ProductID),
    INDEX (OrderID)
);

CREATE TABLE OrderVoucher (
    OrderVoucherID INT AUTO_INCREMENT PRIMARY KEY,
    OrderID INT NOT NULL,
    VoucherID INT NOT NULL,
    CodeSnapshot VARCHAR(50) NOT NULL,
    DiscountAmount DECIMAL(10,2) NOT NULL,
    CreatedAt DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (OrderID) REFERENCES Orders(OrderID) ON DELETE CASCADE,
    FOREIGN KEY (VoucherID) REFERENCES Voucher(VoucherID) ON DELETE RESTRICT,
    INDEX (OrderID)
);

CREATE TABLE OrderStatusHistory (
    HistoryID INT AUTO_INCREMENT PRIMARY KEY,
    OrderID INT NOT NULL,
    OldStatus VARCHAR(50) NULL,
    NewStatus VARCHAR(50) NOT NULL,
    ChangedAt DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    Note VARCHAR(255) DEFAULT NULL,
    ChangedByUserID INT DEFAULT NULL,
    FOREIGN KEY (OrderID) REFERENCES Orders(OrderID) ON DELETE CASCADE,
    FOREIGN KEY (ChangedByUserID) REFERENCES Users(UserID) ON DELETE SET NULL,
    INDEX (OrderID)
);

CREATE TABLE Payment (
    PaymentID INT AUTO_INCREMENT PRIMARY KEY,
    UserID INT NOT NULL,
    OrderID INT NOT NULL,
    PaymentDate DATETIME DEFAULT CURRENT_TIMESTAMP,
    PaidAt DATETIME NULL,
    PaymentMethod VARCHAR(50) DEFAULT NULL,
    Provider ENUM('vnpay','vietqr') DEFAULT 'vnpay',
    PaymentStatus VARCHAR(50) DEFAULT 'Pending',
    Amount DECIMAL(10,2) DEFAULT NULL,
    GatewayTxnId VARCHAR(100) DEFAULT NULL,
    Reference VARCHAR(255) DEFAULT NULL,
    Bank VARCHAR(100) DEFAULT NULL,
    PaymentLink VARCHAR(255) DEFAULT NULL,
    SignatureVerified TINYINT(1) DEFAULT 0,
    FOREIGN KEY (UserID) REFERENCES Users(UserID) ON DELETE CASCADE,
    FOREIGN KEY (OrderID) REFERENCES Orders(OrderID) ON DELETE CASCADE,
    INDEX (GatewayTxnId),
    INDEX (Reference)
);

CREATE TABLE ShopTransactions (
    TransactionID INT AUTO_INCREMENT PRIMARY KEY,
    UserID INT NOT NULL,
    OrderID INT DEFAULT NULL,
    Type ENUM('income', 'fee', 'withdraw', 'refund') NOT NULL,
    Amount DECIMAL(15,2) NOT NULL,
    Description VARCHAR(255),
    CreatedAt DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (UserID) REFERENCES Users(UserID) ON DELETE CASCADE,
    FOREIGN KEY (OrderID) REFERENCES Orders(OrderID) ON DELETE SET NULL,
    INDEX (UserID),
    INDEX (Type)
);

CREATE TABLE CustomerTransactions (
    TransactionID INT AUTO_INCREMENT PRIMARY KEY,
    UserID INT NOT NULL,
    OrderID INT DEFAULT NULL,
    Type ENUM('payment', 'refund', 'deposit') NOT NULL,
    Amount DECIMAL(15,2) NOT NULL,
    Description VARCHAR(255),
    CreatedAt DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (UserID) REFERENCES Users(UserID) ON DELETE CASCADE,
    FOREIGN KEY (OrderID) REFERENCES Orders(OrderID) ON DELETE SET NULL,
    INDEX (UserID)
);

-- =======================================================================================
-- 3. QUẢN LÝ HỒ CÁ & KOI (CORE FEATURE)
-- =======================================================================================

CREATE TABLE Pond (
    PondID INT AUTO_INCREMENT PRIMARY KEY,
    UserID INT NOT NULL,
    PondName VARCHAR(100) NOT NULL,
    Volume DECIMAL(10,2) NOT NULL,
    Depth DECIMAL(5,2),
    Type VARCHAR(50),
    DrainCount INT DEFAULT NULL,
    SkimmerCount INT DEFAULT NULL,
    PumpingCapacity DECIMAL(10,2) DEFAULT NULL,
    CreatedAt DATE DEFAULT (CURRENT_DATE),
    Notes TEXT,
    ImageURL VARCHAR(255),
    FOREIGN KEY (UserID) REFERENCES Users(UserID) ON DELETE CASCADE,
    INDEX (UserID)
);

CREATE TABLE KoiFish (
    FishID INT AUTO_INCREMENT PRIMARY KEY,
    PondID INT NOT NULL,
    Name VARCHAR(100) NOT NULL,
    Age INT,
    Length DECIMAL(5,2),
    Weight DECIMAL(5,2),
    Sex ENUM('Male', 'Female', 'Unknown') DEFAULT 'Unknown',
    Variety VARCHAR(100),
    Color VARCHAR(100),
    HealthStatus VARCHAR(100),
    PondSince DATE DEFAULT CURRENT_DATE,
    Breeder VARCHAR(100),
    PurchasePrice DECIMAL(11,2) DEFAULT NULL,
    Remarks TEXT,
    GrowthHistory TEXT, -- Json/Text cũ
    ImageURL VARCHAR(255),
    FOREIGN KEY (PondID) REFERENCES Pond(PondID) ON DELETE CASCADE,
    INDEX (PondID)
);

-- [Fix Logic] Đã thêm index idx_measured_at để fix lỗi Stale Data
CREATE TABLE KoiGrowthHistory (
    GrowthID INT AUTO_INCREMENT PRIMARY KEY,
    FishID INT NOT NULL,
    MeasuredAt DATE DEFAULT (CURRENT_DATE),
    Length DECIMAL(5,2),
    Weight DECIMAL(5,2),
    Note VARCHAR(255),
    FOREIGN KEY (FishID) REFERENCES KoiFish(FishID) ON DELETE CASCADE,
    INDEX (FishID),
    INDEX (MeasuredAt)
);

CREATE TABLE FeedingSchedule (
    FeedID INT AUTO_INCREMENT PRIMARY KEY,
    FishID INT NOT NULL,
    FeedTime DATETIME NOT NULL,
    FoodType VARCHAR(100),
    Amount DECIMAL(5,2),
    FOREIGN KEY (FishID) REFERENCES KoiFish(FishID) ON DELETE CASCADE,
    INDEX (FishID)
);

-- [Water Parameter] Đã gộp toàn bộ cột Nitrite, Salt... vào đây
CREATE TABLE WaterParameter (
    ParameterID INT AUTO_INCREMENT PRIMARY KEY,
    PondID INT NOT NULL,
    RecordedAt DATETIME DEFAULT CURRENT_TIMESTAMP,
    pH DECIMAL(3,1),
    Temperature DECIMAL(4,1),
    Ammonia DECIMAL(4,2),
    Nitrite DECIMAL(4,2),
    Nitrate DECIMAL(4,2),
    Phosphate DECIMAL(4,2),
    Hardness DECIMAL(5,2),
    Salt DECIMAL(5,2),
    Oxygen DECIMAL(5,2),
    CO2 DECIMAL(5,2),
    CH DECIMAL(5,2),
    GH DECIMAL(5,2),
    Note TEXT,
    FOREIGN KEY (PondID) REFERENCES Pond(PondID) ON DELETE CASCADE,
    INDEX (PondID),
    INDEX (PondID, RecordedAt) -- Index tối ưu truy vấn lịch sử
);

-- =======================================================================================
-- 4. MODULE TÍNH MUỐI (SALT CALCULATOR & PLANNER)
-- =======================================================================================
CREATE TABLE SaltCalculation (
    SaltID INT AUTO_INCREMENT PRIMARY KEY,
    PondID INT NOT NULL,
    DateCalculated DATETIME DEFAULT CURRENT_TIMESTAMP,
    SaltRequired DECIMAL(8,2),
    Note TEXT,
    FOREIGN KEY (PondID) REFERENCES Pond(PondID) ON DELETE CASCADE
);

-- [Fix Logic] Đã thêm SourceWaterSalinity, FishCountSnapshot, AvgWeightSnapshot
CREATE TABLE SaltPlan (
    PlanID INT AUTO_INCREMENT PRIMARY KEY,
    PondID INT NOT NULL,
    Mode ENUM('main','hospital','dip') NOT NULL DEFAULT 'main',
    Purpose ENUM('stabilize','nitrite','treat','prophylaxis','dip') NOT NULL DEFAULT 'stabilize',
    HasFry TINYINT(1) NOT NULL DEFAULT 0,
    HasPlants TINYINT(1) NOT NULL DEFAULT 0,
    VolumeLiters DECIMAL(10,2) NOT NULL,
    
    -- Snapshot thông tin cá (Fix logic)
    FishCountSnapshot INT DEFAULT 0 COMMENT 'Số lượng cá tại thời điểm lập kế hoạch',
    AvgWeightSnapshot DECIMAL(6,2) DEFAULT 0 COMMENT 'Trọng lượng cá TB (kg) lúc lập plan',
    
    StartPercent DECIMAL(5,2) NOT NULL DEFAULT 0,
    TargetPercent DECIMAL(5,2) NOT NULL,
    SourceWaterSalinity DECIMAL(5,2) DEFAULT 0.00 COMMENT 'Độ mặn của nước nguồn thay vào',
    
    StepPercent DECIMAL(5,2) NOT NULL DEFAULT 0.10,
    IntervalHours INT NOT NULL DEFAULT 12,
    Status ENUM('active','done','cancelled') NOT NULL DEFAULT 'active',
    StartAt DATETIME DEFAULT CURRENT_TIMESTAMP,
    EndAt DATETIME DEFAULT NULL,
    Note TEXT NULL,
    CreatedAt DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (PondID) REFERENCES Pond(PondID) ON DELETE CASCADE,
    INDEX (PondID),
    INDEX (Status)
);

-- [Fix Logic] Đã thêm cột Note
CREATE TABLE SaltDoseStep (
    StepID INT AUTO_INCREMENT PRIMARY KEY,
    PlanID INT NOT NULL,
    StepIndex INT NOT NULL,
    ScheduledAt DATETIME NOT NULL,
    DeltaPercent DECIMAL(5,2) NOT NULL,
    ExpectedSaltGrams DECIMAL(10,2) NOT NULL,
    ExpectedPercentAfter DECIMAL(5,2) DEFAULT NULL,
    ExecutedAt DATETIME DEFAULT NULL,
    AddedSaltGrams DECIMAL(10,2) DEFAULT NULL,
    WaterChangeLiters DECIMAL(10,2) DEFAULT NULL,
    MeasuredPercent DECIMAL(5,2) DEFAULT NULL,
    Note TEXT DEFAULT NULL COMMENT 'Ghi chú khi thực hiện bước này',
    ParameterID INT DEFAULT NULL,
    CreatedAt DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (PlanID) REFERENCES SaltPlan(PlanID) ON DELETE CASCADE,
    FOREIGN KEY (ParameterID) REFERENCES WaterParameter(ParameterID) ON DELETE SET NULL,
    INDEX (PlanID),
    INDEX (ScheduledAt)
);

-- =======================================================================================
-- 5. MODULE CHO ĂN (FEEDING PLANNER & AI)
-- =======================================================================================

-- [Fix Logic] Đã thêm PlanningDate, TemplateID, WeatherCondition
CREATE TABLE FeedingPlan (
    PlanID INT AUTO_INCREMENT PRIMARY KEY,
    PondID INT NOT NULL,
    PlanningDate DATE DEFAULT (CURRENT_DATE), -- Hỗ trợ lỗ hổng Time Travel
    Objective ENUM('growth','maintenance','color','recovery','custom') DEFAULT 'growth',
    TemplateID INT DEFAULT NULL, -- Hỗ trợ Copy Plan
    FeedRatePct DECIMAL(5,2) NOT NULL,
    DailyFeedGrams DECIMAL(10,2) NOT NULL,
    FishCount INT DEFAULT NULL,
    AvgWeight DECIMAL(6,3) DEFAULT NULL,
    ProteinPct DECIMAL(5,2) DEFAULT NULL,
    WaterTemp DECIMAL(4,1) DEFAULT NULL,
    WeatherCondition VARCHAR(50) DEFAULT NULL, -- Hỗ trợ yếu tố môi trường
    FeedType ENUM('floating','sinking','mixed') DEFAULT 'floating',
    Source ENUM('ai','manual') DEFAULT 'ai',
    Status ENUM('active','done','cancelled') DEFAULT 'active',
    Note TEXT NULL,
    CreatedAt DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (PondID) REFERENCES Pond(PondID) ON DELETE CASCADE,
    INDEX (PondID)
);

CREATE TABLE FeedingEvent (
    EventID INT AUTO_INCREMENT PRIMARY KEY,
    PlanID INT NOT NULL,
    FeedIndex INT NOT NULL,
    ScheduledAt DATETIME NOT NULL,
    AmountExpected DECIMAL(10,2) NOT NULL,
    AmountGiven DECIMAL(10,2) DEFAULT NULL,
    ExecutedAt DATETIME DEFAULT NULL,
    Observation TEXT NULL,
    LeftoverFlag TINYINT(1) DEFAULT 0, -- Cờ báo thừa thức ăn
    WaterTempSnapshot DECIMAL(4,1) DEFAULT NULL,
    MeasuredWeight DECIMAL(6,3) DEFAULT NULL,
    AutoFeedFlag TINYINT(1) DEFAULT 0,
    AIAdjusted TINYINT(1) DEFAULT 0,
    CreatedAt DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (PlanID) REFERENCES FeedingPlan(PlanID) ON DELETE CASCADE,
    INDEX (PlanID),
    INDEX (ScheduledAt)
);

CREATE TABLE FeedingInsight (
    InsightID INT AUTO_INCREMENT PRIMARY KEY,
    PondID INT NOT NULL,
    FromDate DATE NOT NULL,
    ToDate DATE NOT NULL,
    Days INT NOT NULL,
    Samples INT NOT NULL,
    AvgExpected DECIMAL(10,2) NOT NULL,
    AvgGiven DECIMAL(10,2) NOT NULL,
    AvgRatio DECIMAL(5,2) NOT NULL,
    OverfeedDays INT NOT NULL,
    UnderfeedDays INT NOT NULL,
    StableDays INT NOT NULL,
    GrowthPct DECIMAL(6,2) DEFAULT NULL,
    SuggestedDeltaPct DECIMAL(5,2) NOT NULL,
    WarningLevel ENUM('ok','info','warning','danger') DEFAULT 'ok',
    WarningCode VARCHAR(50) DEFAULT NULL,
    AdviceText TEXT NULL,
    CreatedAt DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (PondID) REFERENCES Pond(PondID) ON DELETE CASCADE,
    INDEX (PondID)
);

-- =======================================================================================
-- 6. CỘNG ĐỒNG (SOCIAL NETWORK MINI)
-- =======================================================================================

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
  ALTER TABLE CommunityPost 
  ADD COLUMN IsReported TINYINT(1) DEFAULT 0 AFTER ShareCount,
  ADD COLUMN ReportCount INT DEFAULT 0 AFTER IsReported,
  ADD COLUMN IsHiddenByAdmin TINYINT(1) DEFAULT 0 AFTER ReportCount,
  ADD COLUMN HiddenByAdminID INT DEFAULT NULL AFTER IsHiddenByAdmin,
  ADD COLUMN HiddenReason TEXT DEFAULT NULL AFTER HiddenByAdminID,
  ADD COLUMN HiddenAt DATETIME DEFAULT NULL AFTER HiddenReason,   
  ADD COLUMN IsLocked TINYINT(1) DEFAULT 0 AFTER HiddenAt,
  ADD COLUMN LockedByAdminID INT DEFAULT NULL AFTER IsLocked,
  ADD COLUMN LockReason TEXT DEFAULT NULL AFTER LockedByAdminID,
  ADD COLUMN LockedAt DATETIME DEFAULT NULL AFTER LockReason,
  ADD FOREIGN KEY (HiddenByAdminID) REFERENCES Users(UserID) ON DELETE SET NULL,
  ADD FOREIGN KEY (LockedByAdminID) REFERENCES Users(UserID) ON DELETE SET NULL,
  ADD INDEX (IsReported),
  ADD INDEX (IsHiddenByAdmin),
  ADD INDEX (IsLocked),
  ADD COLUMN IsPinned TINYINT(1) DEFAULT 0 AFTER IsLocked,
  ADD COLUMN PinnedByAdminID INT DEFAULT NULL AFTER IsPinned,
  ADD COLUMN PinnedAt DATETIME DEFAULT NULL AFTER PinnedByAdminID,
  ADD COLUMN UnpinnedAt DATETIME DEFAULT NULL AFTER PinnedAt,
  ADD COLUMN PinReason TEXT DEFAULT NULL AFTER UnpinnedAt,
  ADD FOREIGN KEY (PinnedByAdminID) REFERENCES Users(UserID) ON DELETE SET NULL,
  ADD INDEX idx_pinned (IsPinned, PinnedAt),
  ADD COLUMN is_original_deleted TINYINT(1) DEFAULT 0 
  COMMENT 'Đánh dấu bài gốc đã bị xóa (chỉ áp dụng cho bài chia sẻ)',
  ADD COLUMN original_content TEXT NULL AFTER is_original_deleted,
  ADD COLUMN original_created_at DATETIME NULL AFTER original_content,
  ADD COLUMN original_user_id INT NULL AFTER original_created_at,
  ADD COLUMN original_username VARCHAR(100) NULL AFTER original_user_id,
  ADD COLUMN original_fullname VARCHAR(255) NULL AFTER original_username,
  ADD COLUMN original_avatar VARCHAR(500) NULL AFTER original_fullname,
  ADD COLUMN original_role VARCHAR(50) NULL AFTER original_avatar,
  ADD INDEX idx_pinned_by_admin (PinnedByAdminID);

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
  Type ENUM('like','love','care','haha','wow','sad','angry') NOT NULL DEFAULT 'like',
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

ALTER TABLE CommunityComment 
ADD COLUMN ImageURL VARCHAR(500) DEFAULT NULL AFTER Content,
ADD COLUMN HasImage TINYINT(1) DEFAULT 0 AFTER ImageURL;

-- Reaction cho bình luận (giống facebook, có thể dùng sau)
CREATE TABLE IF NOT EXISTS CommunityCommentReaction (
  ReactionID INT AUTO_INCREMENT PRIMARY KEY,
  CommentID INT NOT NULL,
  UserID INT NOT NULL,
  Type ENUM('like','love','care','haha','wow','sad','angry') NOT NULL DEFAULT 'like',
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
  CREATE TABLE CommunityNotification (
    NotificationID INT AUTO_INCREMENT PRIMARY KEY,
    UserID INT NOT NULL,   
    ActorID INT DEFAULT NULL, 
    Type ENUM(
      'post_reaction',
      'comment', 
      'comment_reaction', 
      'share', 
      'follow', 
      'comment_reported',    
      'comment_deleted',      
      'user_banned',
      'post_reported',        -- THÊM
      'user_warned',          -- THÊM
      'ban_appeal',
      'post_pinned',          
      'post_unpinned'
    ) NOT NULL,
    PostID INT DEFAULT NULL,
    CommentID INT DEFAULT NULL,
    Message TEXT DEFAULT NULL,
    IsRead TINYINT(1) NOT NULL DEFAULT 0,
    CreatedAt DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (UserID) REFERENCES Users(UserID) ON DELETE CASCADE,
    FOREIGN KEY (ActorID) REFERENCES Users(UserID) ON DELETE SET NULL,
    FOREIGN KEY (PostID) REFERENCES CommunityPost(PostID) ON DELETE CASCADE,
    FOREIGN KEY (CommentID) REFERENCES CommunityComment(CommentID) ON DELETE CASCADE,
    INDEX (UserID, IsRead),
    INDEX (PostID),
    INDEX (CommentID),
    INDEX (Type)
  );
-- Thêm bảng này vào database
CREATE TABLE IF NOT EXISTS CommunityHiddenComment (
    HiddenID INT AUTO_INCREMENT PRIMARY KEY,
    UserID INT NOT NULL,           -- Người dùng ẩn comment
    CommentID INT NOT NULL,        -- Comment bị ẩn
    HiddenAt DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (UserID) REFERENCES Users(UserID) ON DELETE CASCADE,
    FOREIGN KEY (CommentID) REFERENCES CommunityComment(CommentID) ON DELETE CASCADE,
    UNIQUE KEY uniq_user_comment (UserID, CommentID),
    INDEX (UserID),
    INDEX (CommentID)
);
-- 1. BẢNG BÁO CÁO COMMENT
CREATE TABLE IF NOT EXISTS CommunityReport (
    ReportID INT AUTO_INCREMENT PRIMARY KEY,
    CommentID INT NOT NULL,
    ReporterID INT NOT NULL,
    Reason TEXT NOT NULL,
    ReportType ENUM('spam', 'abuse', 'inappropriate', 'other') DEFAULT 'other',
    Status ENUM('pending', 'reviewed', 'dismissed') DEFAULT 'pending',
    AdminNotes TEXT DEFAULT NULL,
    ReviewedBy INT DEFAULT NULL,
    ReviewedAt DATETIME DEFAULT NULL,
    CreatedAt DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (CommentID) REFERENCES CommunityComment(CommentID) ON DELETE CASCADE,
    FOREIGN KEY (ReporterID) REFERENCES Users(UserID) ON DELETE CASCADE,
    FOREIGN KEY (ReviewedBy) REFERENCES Users(UserID) ON DELETE SET NULL,
    INDEX (Status),
    INDEX (CommentID),
    INDEX (ReporterID)
);
-- 2. BẢNG CẤM CHAT USER
-- ===================================
-- CẤM NGƯỜI DÙNG VÀ KHIẾU NẠI
-- ===================================
CREATE TABLE IF NOT EXISTS UserBan (
    BanID INT AUTO_INCREMENT PRIMARY KEY,
    UserID INT NOT NULL,
    BannedBy INT NOT NULL,
    Reason TEXT NOT NULL,
    BanType ENUM('comment_only', 'post_only', 'full_ban') DEFAULT 'comment_only',
    BanDuration INT NOT NULL DEFAULT 7 COMMENT 'Số ngày bị cấm (0 = vĩnh viễn)',
    Message TEXT DEFAULT NULL,
    AppealReason TEXT DEFAULT NULL,
    AppealStatus ENUM('none', 'pending', 'reviewed', 'approved', 'rejected') DEFAULT 'none',
    AppealResponse TEXT DEFAULT NULL,
    AppealSubmittedAt DATETIME DEFAULT NULL,
    AppealReviewedAt DATETIME DEFAULT NULL,
    AppealReviewedBy INT DEFAULT NULL,
    HasAppeal TINYINT(1) DEFAULT 0,
    Scope ENUM('community', 'chat', 'all') DEFAULT 'community',
    IsTemporary TINYINT(1) DEFAULT 1,
    IsActive TINYINT(1) DEFAULT 1,
    PostID INT DEFAULT NULL,
    CommentID INT DEFAULT NULL,
    BannedAt DATETIME DEFAULT CURRENT_TIMESTAMP,
    CreatedAt DATETIME DEFAULT CURRENT_TIMESTAMP,
    ExpiresAt DATETIME DEFAULT NULL,
    UnbanAt DATETIME GENERATED ALWAYS AS (
        CASE 
            WHEN BanDuration = 0 THEN NULL
            ELSE DATE_ADD(BannedAt, INTERVAL BanDuration DAY)
        END
    ) STORED,
    FOREIGN KEY (UserID) REFERENCES Users(UserID) ON DELETE CASCADE,
    FOREIGN KEY (BannedBy) REFERENCES Users(UserID) ON DELETE CASCADE,
    FOREIGN KEY (AppealReviewedBy) REFERENCES Users(UserID) ON DELETE SET NULL,
    FOREIGN KEY (PostID) REFERENCES CommunityPost(PostID) ON DELETE SET NULL,
    FOREIGN KEY (CommentID) REFERENCES CommunityComment(CommentID) ON DELETE SET NULL,
    INDEX (UserID),
    INDEX (IsActive),
    INDEX (BanType),
    INDEX (Scope),
    INDEX idx_appeal_status (AppealStatus),
    INDEX idx_has_appeal (HasAppeal)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Xóa bảng UserChatBan cũ nếu tồn tại (sau khi đã sao lưu dữ liệu nếu cần)
DROP TABLE IF EXISTS UserChatBan;
CREATE TABLE IF NOT EXISTS AdminActionLog (
    LogID INT AUTO_INCREMENT PRIMARY KEY,
    AdminID INT NOT NULL,
    ActionType ENUM('delete_comment', 'ban_user', 'dismiss_report', 'delete_and_ban', 'report_created') NOT NULL,
    TargetUserID INT DEFAULT NULL,
    CommentID INT DEFAULT NULL,
    ReportID INT DEFAULT NULL,
    Details TEXT,
    CreatedAt DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (AdminID) REFERENCES Users(UserID) ON DELETE CASCADE,
    FOREIGN KEY (TargetUserID) REFERENCES Users(UserID) ON DELETE SET NULL,
    FOREIGN KEY (CommentID) REFERENCES CommunityComment(CommentID) ON DELETE SET NULL,
    FOREIGN KEY (ReportID) REFERENCES CommunityReport(ReportID) ON DELETE SET NULL,
    INDEX (AdminID),
    INDEX (TargetUserID),
    INDEX (CreatedAt)
);
-- CẬP NHẬT BẢNG AdminActionLog
  ALTER TABLE AdminActionLog 
  MODIFY COLUMN ActionType ENUM(
      'delete_comment', 
      'ban_user', 
      'dismiss_report', 
      'delete_and_ban',
      'report_created',
      'delete_post',
      'hide_post',
      'lock_post',
      'unlock_post',
      'warn_user',
      'delete_post_report',
      'dismiss_post_report',
      'ban_appeal_created',    
      'ban_appeal_reviewed',
      'pin_post',       
      'unpin_post'   
  ) NOT NULL;

  ALTER TABLE AdminActionLog
  ADD COLUMN PostID INT DEFAULT NULL AFTER CommentID,
  ADD FOREIGN KEY (PostID) REFERENCES CommunityPost(PostID) ON DELETE SET NULL;

-- Quản lý báo cáo bài viết
CREATE TABLE IF NOT EXISTS CommunityPostReport (
    ReportID INT AUTO_INCREMENT PRIMARY KEY,
    PostID INT NOT NULL,
    ReporterID INT NOT NULL,
    Reason TEXT NOT NULL,
    ReportType ENUM('spam', 'abuse', 'inappropriate', 'copyright', 'other') DEFAULT 'other',
    Status ENUM('pending', 'reviewed', 'dismissed') DEFAULT 'pending',
    AdminNotes TEXT DEFAULT NULL,
    ReviewedBy INT DEFAULT NULL,
    ReviewedAt DATETIME DEFAULT NULL,
    CreatedAt DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (PostID) REFERENCES CommunityPost(PostID) ON DELETE CASCADE,
    FOREIGN KEY (ReporterID) REFERENCES Users(UserID) ON DELETE CASCADE,
    FOREIGN KEY (ReviewedBy) REFERENCES Users(UserID) ON DELETE SET NULL,
    UNIQUE KEY uniq_user_post_report (ReporterID, PostID),
    INDEX (Status),
    INDEX (PostID),
    INDEX (ReporterID)
);
-- Cảnh cáo người dùng
CREATE TABLE IF NOT EXISTS UserWarning (
    WarningID INT AUTO_INCREMENT PRIMARY KEY,
    UserID INT NOT NULL,
    AdminID INT NOT NULL,
    WarningType ENUM('post_violation', 'comment_violation', 'spam', 'inappropriate_content', 'harassment', 'other') NOT NULL,
    PostID INT DEFAULT NULL,
    CommentID INT DEFAULT NULL,
    Reason TEXT NOT NULL,
    Severity ENUM('low', 'medium', 'high', 'critical') DEFAULT 'medium',
    IsAcknowledged TINYINT(1) DEFAULT 0,
    AcknowledgedAt DATETIME DEFAULT NULL,
    ExpiresAt DATETIME DEFAULT NULL,
    CreatedAt DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (UserID) REFERENCES Users(UserID) ON DELETE CASCADE,
    FOREIGN KEY (AdminID) REFERENCES Users(UserID) ON DELETE CASCADE,
    FOREIGN KEY (PostID) REFERENCES CommunityPost(PostID) ON DELETE SET NULL,
    FOREIGN KEY (CommentID) REFERENCES CommunityComment(CommentID) ON DELETE SET NULL,
    INDEX (UserID),
    INDEX (IsAcknowledged),
    INDEX (ExpiresAt)
);

-- =======================================================================================
-- 7. CÁC TÍNH NĂNG KHÁC (TIN TỨC, AI)
-- =======================================================================================

CREATE TABLE News (
    NewsID INT AUTO_INCREMENT PRIMARY KEY,
    Title VARCHAR(255) NOT NULL,
    Content TEXT,
    Author VARCHAR(100),
    PublishedDate DATETIME DEFAULT CURRENT_TIMESTAMP,
    Category VARCHAR(100),
    ImageURL VARCHAR(255)
);

CREATE TABLE AI_Analysis (
    AnalysisID INT AUTO_INCREMENT PRIMARY KEY,
    UserID INT,
    FishID INT,
    AnalysisType VARCHAR(50),
    Result TEXT,
    CreatedAt DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (UserID) REFERENCES Users(UserID) ON DELETE CASCADE,
    FOREIGN KEY (FishID) REFERENCES KoiFish(FishID) ON DELETE CASCADE
);

CREATE TABLE ChatHistory (
    ChatID INT AUTO_INCREMENT PRIMARY KEY,
    UserID INT,
    Message TEXT,
    Response TEXT,
    SentAt DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (UserID) REFERENCES Users(UserID) ON DELETE CASCADE
);

-- =======================================================================================
-- 8. DỮ LIỆU MẪU (INITIAL DATA)
-- =======================================================================================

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

-- =======================================================================================
-- 9. TRIGGERS & PROCEDURES (QUAN TRỌNG)
-- =======================================================================================

-- Trigger cho module Salt: Gộp thông minh kết quả đo vào WaterParameter
-- [FIX] Đã tích hợp Logic lấy v_PondID từ bảng cha để tránh lỗi #1054
DELIMITER $$

DROP TRIGGER IF EXISTS after_salt_step_update$$

CREATE TRIGGER after_salt_step_update
AFTER UPDATE ON SaltDoseStep
FOR EACH ROW
BEGIN
    DECLARE v_RecentParameterID INT DEFAULT NULL;
    DECLARE v_PondID INT DEFAULT NULL;
    
    IF NEW.ExecutedAt IS NOT NULL AND NEW.MeasuredPercent IS NOT NULL AND OLD.ExecutedAt IS NULL THEN
        -- Lấy PondID từ bảng SaltPlan
        SELECT PondID INTO v_PondID FROM SaltPlan WHERE PlanID = NEW.PlanID LIMIT 1;
        
        -- Tìm bản ghi đo nước gần nhất trong 4h
        SELECT ParameterID INTO v_RecentParameterID
        FROM WaterParameter
        WHERE PondID = v_PondID 
          AND RecordedAt >= (NEW.ExecutedAt - INTERVAL 4 HOUR)
        ORDER BY RecordedAt DESC 
        LIMIT 1;

        IF v_RecentParameterID IS NOT NULL THEN
            UPDATE WaterParameter
            SET Salt = NEW.MeasuredPercent,
                Note = CONCAT(COALESCE(Note, ''), ' | Salt check (Plan #', NEW.PlanID, ')')
            WHERE ParameterID = v_RecentParameterID;
        ELSE
            INSERT INTO WaterParameter (PondID, RecordedAt, Salt, Note)
            VALUES (
                v_PondID, 
                NEW.ExecutedAt, 
                NEW.MeasuredPercent, 
                CONCAT('Auto-log: Salt plan #', NEW.PlanID, ' - Step ', NEW.StepIndex)
            );
        END IF;
    END IF;
END$$

DELIMITER ;


-- CHẠY TRONG phpMyAdmin HOẶC MySQL CLI
USE koi_care_system;

-- XÓA TRIGGER CŨ NẾU CÓ
DROP TRIGGER IF EXISTS after_salt_step_update;

-- TẠO TRIGGER MỚI (ĐÃ SỬA LỖI LOGIC)
DELIMITER $$

CREATE TRIGGER after_salt_step_update
AFTER UPDATE ON SaltDoseStep
FOR EACH ROW
BEGIN
    DECLARE v_PondID INT DEFAULT NULL;
    DECLARE v_PlanID INT DEFAULT NULL;
    DECLARE v_StepIndex INT DEFAULT NULL;
    
    -- Chỉ kích hoạt khi bước được đánh dấu hoàn thành và có kết quả đo
    IF NEW.ExecutedAt IS NOT NULL AND NEW.MeasuredPercent IS NOT NULL AND OLD.ExecutedAt IS NULL THEN
        
        -- Lấy thông tin từ bảng SaltPlan
        SELECT sp.PondID, sp.PlanID INTO v_PondID, v_PlanID
        FROM SaltPlan sp 
        WHERE sp.PlanID = NEW.PlanID
        LIMIT 1;
        
        SET v_StepIndex = NEW.StepIndex;
        
        -- Kiểm tra xem đã có bản ghi WaterParameter trong 6 giờ gần đây chưa
        SET @recent_id = NULL;
        
        SELECT ParameterID INTO @recent_id
        FROM WaterParameter
        WHERE PondID = v_PondID 
          AND RecordedAt >= (NEW.ExecutedAt - INTERVAL 6 HOUR)
        ORDER BY RecordedAt DESC 
        LIMIT 1;
        
        IF @recent_id IS NOT NULL THEN
            -- Cập nhật bản ghi cũ
            UPDATE WaterParameter
            SET Salt = NEW.MeasuredPercent,
                Note = CONCAT(
                    COALESCE(Note, ''),
                    ' | Cập nhật muối (Kế hoạch #', v_PlanID, ' Bước ', v_StepIndex, ')'
                )
            WHERE ParameterID = @recent_id;
        ELSE
            -- Tạo bản ghi mới
            INSERT INTO WaterParameter (PondID, RecordedAt, Salt, Note)
            VALUES (
                v_PondID,
                NEW.ExecutedAt,
                NEW.MeasuredPercent,
                CONCAT('Tự động: Kế hoạch muối #', v_PlanID, ' - Bước ', v_StepIndex)
            );
        END IF;
        
    END IF;
END$$

DELIMITER ;

-- KIỂM TRA TRIGGER ĐÃ TẠO
SHOW TRIGGERS LIKE 'SaltDoseStep';


-- RUN THIS IN PHPMYADMIN OR MYSQL CLI
USE koi_care_system;

-- 1. ADD SOURCE WATER SALINITY TO SaltPlan
ALTER TABLE SaltPlan 
ADD COLUMN IF NOT EXISTS SourceWaterSalinity DECIMAL(5,2) DEFAULT 0.00 
COMMENT 'Độ mặn của nước nguồn thay vào';

-- 2. ADD ENVIRONMENT SNAPSHOT COLUMNS
ALTER TABLE SaltPlan 
ADD COLUMN IF NOT EXISTS WeatherSnapshot JSON NULL 
COMMENT 'Dữ liệu thời tiết snapshot khi tạo kế hoạch';

ALTER TABLE SaltPlan 
ADD COLUMN IF NOT EXISTS EnvironmentSnapshot JSON NULL 
COMMENT 'Dữ liệu môi trường snapshot khi tạo kế hoạch';

-- 3. ADD SOURCE SALINITY TO SaltDoseStep (for water change steps)
ALTER TABLE SaltDoseStep 
ADD COLUMN IF NOT EXISTS SourceSalinity DECIMAL(5,2) DEFAULT 0.00 
COMMENT 'Độ mặn nước nguồn cho bước thay nước';

-- 4. ADD NOTE TO SaltDoseStep (for feedback)
ALTER TABLE SaltDoseStep 
ADD COLUMN IF NOT EXISTS Note TEXT NULL 
COMMENT 'Ghi chú khi thực hiện bước';

-- 5. CREATE INDEXES FOR PERFORMANCE
CREATE INDEX IF NOT EXISTS idx_saltplan_pond_status ON SaltPlan(PondID, Status);
CREATE INDEX IF NOT EXISTS idx_saltplan_created ON SaltPlan(CreatedAt);
CREATE INDEX IF NOT EXISTS idx_saltdosestep_plan ON SaltDoseStep(PlanID, StepIndex);
CREATE INDEX IF NOT EXISTS idx_saltdosestep_executed ON SaltDoseStep(ExecutedAt);

-- 6. CREATE SAFETY AUDIT LOG TABLE
CREATE TABLE IF NOT EXISTS SaltSafetyAudit (
    AuditID INT AUTO_INCREMENT PRIMARY KEY,
    PlanID INT NOT NULL,
    UserID INT NOT NULL,
    ActionType ENUM('create', 'update', 'complete', 'cancel', 'warning_override') NOT NULL,
    SafetyLevel ENUM('safe', 'warning', 'danger') DEFAULT 'safe',
    ValidationWarnings TEXT NULL,
    OverrideReason TEXT NULL,
    CreatedAt DATETIME DEFAULT CURRENT_TIMESTAMP,
    INDEX (PlanID),
    INDEX (UserID),
    INDEX (SafetyLevel),
    FOREIGN KEY (PlanID) REFERENCES SaltPlan(PlanID) ON DELETE CASCADE,
    FOREIGN KEY (UserID) REFERENCES Users(UserID) ON DELETE CASCADE
);

-- 7. CREATE ENVIRONMENT DATA TABLE (optional)
CREATE TABLE IF NOT EXISTS PondEnvironmentLog (
    LogID INT AUTO_INCREMENT PRIMARY KEY,
    PondID INT NOT NULL,
    RecordedAt DATETIME DEFAULT CURRENT_TIMESTAMP,
    Temperature DECIMAL(4,1) NULL,
    Oxygen DECIMAL(5,2) NULL,
    Ammonia DECIMAL(4,2) NULL,
    Nitrite DECIMAL(4,2) NULL,
    pH DECIMAL(3,1) NULL,
    Salt DECIMAL(5,2) NULL,
    WeatherData JSON NULL,
    Note TEXT NULL,
    INDEX (PondID, RecordedAt),
    FOREIGN KEY (PondID) REFERENCES Pond(PondID) ON DELETE CASCADE
);

-- 8. UPDATE EXISTING TRIGGER FOR BETTER LOGGING
DELIMITER $$

DROP TRIGGER IF EXISTS after_salt_step_update $$

CREATE TRIGGER after_salt_step_update
AFTER UPDATE ON SaltDoseStep
FOR EACH ROW
BEGIN
    DECLARE v_PondID INT DEFAULT NULL;
    DECLARE v_PlanID INT DEFAULT NULL;
    
    -- Only trigger when step is marked as done with measurement
    IF NEW.ExecutedAt IS NOT NULL AND NEW.MeasuredPercent IS NOT NULL AND OLD.ExecutedAt IS NULL THEN
        
        -- Get PondID from SaltPlan
        SELECT sp.PondID, sp.PlanID INTO v_PondID, v_PlanID
        FROM SaltPlan sp 
        WHERE sp.PlanID = NEW.PlanID
        LIMIT 1;
        
        IF v_PondID IS NOT NULL THEN
            -- Check for recent water parameter record (within 4 hours)
            SET @recent_id = NULL;
            
            SELECT ParameterID INTO @recent_id
            FROM WaterParameter
            WHERE PondID = v_PondID 
              AND RecordedAt >= (NEW.ExecutedAt - INTERVAL 4 HOUR)
            ORDER BY RecordedAt DESC 
            LIMIT 1;
            
            IF @recent_id IS NOT NULL THEN
                -- Update existing record
                UPDATE WaterParameter
                SET Salt = NEW.MeasuredPercent,
                    Note = CONCAT(
                        COALESCE(Note, ''),
                        ' | Cập nhật muối (Kế hoạch #', v_PlanID, ' Bước ', NEW.StepIndex, ')'
                    )
                WHERE ParameterID = @recent_id;
            ELSE
                -- Create new record
                INSERT INTO WaterParameter (PondID, RecordedAt, Salt, Note)
                VALUES (
                    v_PondID,
                    NEW.ExecutedAt,
                    NEW.MeasuredPercent,
                    CONCAT('Tự động: Kế hoạch muối #', v_PlanID, ' - Bước ', NEW.StepIndex)
                );
            END IF;
            
            -- Log safety audit if significant deviation
            IF NEW.MeasuredPercent IS NOT NULL AND NEW.ExpectedPercentAfter IS NOT NULL THEN
                SET @deviation = ABS(NEW.MeasuredPercent - NEW.ExpectedPercentAfter) / NEW.ExpectedPercentAfter * 100;
                
                IF @deviation > 30 THEN
                    INSERT INTO SaltSafetyAudit (PlanID, UserID, ActionType, SafetyLevel, ValidationWarnings)
                    SELECT 
                        v_PlanID,
                        p.UserID,
                        'warning_override',
                        'warning',
                        CONCAT('Độ lệch lớn khi hoàn thành bước: ', ROUND(@deviation, 1), '% (Dự tính: ', NEW.ExpectedPercentAfter, '%, Thực tế: ', NEW.MeasuredPercent, '%)')
                    FROM SaltPlan sp
                    JOIN Pond p ON sp.PondID = p.PondID
                    WHERE sp.PlanID = v_PlanID;
                END IF;
            END IF;
        END IF;
    END IF;
END$$

DELIMITER ;

-- 9. VIEW FOR EXPERT SYSTEM MONITORING
CREATE OR REPLACE VIEW SaltExpertMonitor AS
SELECT 
    sp.PlanID,
    p.PondName,
    sp.TargetPercent,
    sp.SourceWaterSalinity,
    sp.Status,
    sp.StartAt,
    sp.EndAt,
    sp.FishCountSnapshot,
    sp.AvgWeightSnapshot,
    (SELECT COUNT(*) FROM SaltDoseStep sds WHERE sds.PlanID = sp.PlanID) AS TotalSteps,
    (SELECT COUNT(*) FROM SaltDoseStep sds WHERE sds.PlanID = sp.PlanID AND sds.ExecutedAt IS NOT NULL) AS CompletedSteps,
    (SELECT AVG(ABS(sds.MeasuredPercent - sds.ExpectedPercentAfter) / sds.ExpectedPercentAfter * 100) 
     FROM SaltDoseStep sds 
     WHERE sds.PlanID = sp.PlanID AND sds.MeasuredPercent IS NOT NULL) AS AvgDeviationPct,
    CASE 
        WHEN sp.TargetPercent > 0.7 THEN 'danger'
        WHEN sp.TargetPercent > 0.3 THEN 'warning'
        ELSE 'safe'
    END AS SafetyLevel
FROM SaltPlan sp
JOIN Pond p ON sp.PondID = p.PondID
ORDER BY sp.StartAt DESC;

-- VERIFY ALL CHANGES
SELECT 
    'SaltPlan Columns' AS TableName,
    COLUMN_NAME,
    DATA_TYPE,
    COLUMN_COMMENT
FROM INFORMATION_SCHEMA.COLUMNS 
WHERE TABLE_SCHEMA = 'koi_care_system' 
  AND TABLE_NAME = 'SaltPlan'
  AND COLUMN_NAME IN ('SourceWaterSalinity', 'WeatherSnapshot', 'EnvironmentSnapshot')
UNION ALL
SELECT 
    'SaltDoseStep Columns',
    COLUMN_NAME,
    DATA_TYPE,
    COLUMN_COMMENT
FROM INFORMATION_SCHEMA.COLUMNS 
WHERE TABLE_SCHEMA = 'koi_care_system' 
  AND TABLE_NAME = 'SaltDoseStep'
  AND COLUMN_NAME IN ('SourceSalinity', 'Note');

-- CHECK TRIGGER
SHOW TRIGGERS LIKE 'SaltDoseStep';

-- Thêm cột SourceSalinity vào bảng SaltDoseStep nếu chưa có
ALTER TABLE SaltDoseStep 
ADD COLUMN IF NOT EXISTS SourceSalinity DECIMAL(5,2) DEFAULT 0.00 
COMMENT 'Độ mặn nước nguồn cho bước thay nước';

-- Thêm cột Note vào SaltDoseStep nếu chưa có
ALTER TABLE SaltDoseStep 
ADD COLUMN IF NOT EXISTS Note TEXT NULL 
COMMENT 'Ghi chú khi thực hiện bước';

-- Thêm cột ReduceByWaterChange vào bảng SaltPlan
ALTER TABLE SaltPlan 
ADD COLUMN ReduceByWaterChange TINYINT(1) DEFAULT 0 
COMMENT '1 nếu giảm độ mặn bằng cách thay nước';

-- Kiểm tra xem đã thêm chưa
DESCRIBE SaltPlan;

-- Thêm cột IsDeleted để hỗ trợ xóa mềm (Soft Delete) cho Feeding
ALTER TABLE FeedingPlan 
ADD COLUMN IF NOT EXISTS IsDeleted TINYINT(1) DEFAULT 0 
COMMENT '0: Active, 1: Deleted by user';

-- Index để tối ưu query khi lọc IsDeleted
CREATE INDEX IF NOT EXISTS idx_feedingplan_deleted ON FeedingPlan(IsDeleted);


USE koi_care_system;

-- 1. Bảng Thông Báo Hệ Thống
CREATE TABLE IF NOT EXISTS SystemNotifications (
    NotiID INT AUTO_INCREMENT PRIMARY KEY,
    UserID INT NOT NULL,
    Type ENUM('danger', 'warning', 'success', 'info') DEFAULT 'info',
    Title VARCHAR(100) NOT NULL,
    Message TEXT,
    Link VARCHAR(255) DEFAULT NULL,
    IsRead TINYINT(1) DEFAULT 0,
    CreatedAt DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (UserID) REFERENCES Users(UserID) ON DELETE CASCADE,
    INDEX (UserID, IsRead),
    INDEX (CreatedAt)
);

-- 2. Index hỗ trợ truy vấn "Latest Known Value" nhanh
-- Giúp tìm nhanh bản ghi mới nhất có chứa giá trị cụ thể
CREATE INDEX idx_water_val_lookup ON WaterParameter(PondID, RecordedAt);

-- 3. Thêm cột IsDeleted cho FeedingPlan (nếu chưa chạy ở bước trước)
ALTER TABLE FeedingPlan ADD COLUMN IF NOT EXISTS IsDeleted TINYINT(1) DEFAULT 0;



USE koi_care_system;

-- 1. TẠO BẢNG GIỐNG CÁ (KOI VARIETIES) - Theo đề xuất cải tiến Part 2
CREATE TABLE IF NOT EXISTS KoiVarieties (
    VarietyID INT AUTO_INCREMENT PRIMARY KEY,
    VarietyName VARCHAR(50) NOT NULL UNIQUE,
    Description TEXT,
    Origin VARCHAR(100) DEFAULT 'Japan'
);

-- Seed dữ liệu giống cá phổ biến
INSERT IGNORE INTO KoiVarieties (VarietyName, Description) VALUES 
('Kohaku', 'Nền trắng khoang đỏ'),
('Showa', 'Nền đen có khoang đỏ và trắng'),
('Sanke', 'Nền trắng khoang đỏ và đốm đen'),
('Tancho', 'Trắng toàn thân, có điểm đỏ ở đầu'),
('Chagoi', 'Màu trà, thân thiện, dẫn đàn'),
('Benigoi', 'Đỏ toàn thân'),
('Shiro Utsuri', 'Nền đen khoang trắng'),
('Hi Utsuri', 'Nền đen khoang đỏ');

-- 2. TRIGGER TỰ ĐỘNG CẬP NHẬT KÍCH THƯỚC CÁ KHI ĐO
DROP TRIGGER IF EXISTS trg_UpdateKoiSize_AfterGrowthInsert;
DELIMITER $$
CREATE TRIGGER trg_UpdateKoiSize_AfterGrowthInsert
AFTER INSERT ON KoiGrowthHistory
FOR EACH ROW
BEGIN
    UPDATE KoiFish 
    SET Length = NEW.Length, 
        Weight = NEW.Weight 
    WHERE FishID = NEW.FishID;
END$$
DELIMITER ;

INSERT INTO Category (CategoryName) VALUES ('Khác');


-- =================================================================
-- 1. BỔ SUNG TÍNH NĂNG CHAT (SHOP <-> KHÁCH)
-- Thay vì dùng chung bảng ChatHistory (của AI), ta tách riêng
-- =================================================================

-- Bảng quản lý cuộc hội thoại (giống Inbox)
CREATE TABLE IF NOT EXISTS Conversations (
    ConversationID INT AUTO_INCREMENT PRIMARY KEY,
    ShopID INT NOT NULL,      -- Người bán
    CustomerID INT NOT NULL,  -- Người mua
    LastMessage TEXT NULL,    -- Hiển thị ở danh sách chat cho nhanh
    LastMessageAt DATETIME DEFAULT CURRENT_TIMESTAMP,
    UnreadCountShop INT DEFAULT 0, -- Số tin Shop chưa đọc
    UnreadCountCus INT DEFAULT 0,  -- Số tin Khách chưa đọc
    
    -- Ràng buộc: Mỗi cặp Shop-Khách chỉ có 1 hội thoại duy nhất
    UNIQUE KEY uniq_conversation (ShopID, CustomerID),
    FOREIGN KEY (ShopID) REFERENCES Users(UserID) ON DELETE CASCADE,
    FOREIGN KEY (CustomerID) REFERENCES Users(UserID) ON DELETE CASCADE
);

-- Bảng chi tiết tin nhắn
CREATE TABLE IF NOT EXISTS Messages (
    MessageID INT AUTO_INCREMENT PRIMARY KEY,
    ConversationID INT NOT NULL,
    SenderID INT NOT NULL,    -- Ai gửi (Shop hoặc Khách)
    Content TEXT NOT NULL,
    MsgType ENUM('text', 'image', 'product_link') DEFAULT 'text',
    AttachmentURL VARCHAR(255) NULL, -- Nếu là ảnh
    IsRead TINYINT(1) DEFAULT 0,
    CreatedAt DATETIME DEFAULT CURRENT_TIMESTAMP,
    
    FOREIGN KEY (ConversationID) REFERENCES Conversations(ConversationID) ON DELETE CASCADE,
    FOREIGN KEY (SenderID) REFERENCES Users(UserID) ON DELETE CASCADE,
    INDEX (ConversationID, CreatedAt) -- Index để load lịch sử chat nhanh
);

-- =================================================================
-- 2. CẬP NHẬT BẢNG USERS (FIX LỖI & OTP)
-- =================================================================

-- Thêm ví Ký quỹ (Giải quyết vấn đề Số dư âm/Phạt)
-- Nếu cột chưa tồn tại thì lệnh này sẽ thêm vào
SET @exist := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS 
    WHERE TABLE_NAME = 'Users' AND COLUMN_NAME = 'DepositBalance' AND TABLE_SCHEMA = DATABASE());
SET @sql := IF(@exist = 0, 
    'ALTER TABLE Users ADD COLUMN DepositBalance DECIMAL(15,2) DEFAULT 0.00 AFTER AccountBalance', 
    'SELECT "Column DepositBalance already exists"');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Thêm cờ xác thực SĐT (Giải quyết vấn đề Spam đơn/Địa chỉ ảo)
SET @exist := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS 
    WHERE TABLE_NAME = 'Users' AND COLUMN_NAME = 'IsPhoneVerified' AND TABLE_SCHEMA = DATABASE());
SET @sql := IF(@exist = 0, 
    'ALTER TABLE Users ADD COLUMN IsPhoneVerified TINYINT(1) DEFAULT 0 AFTER Phone', 
    'SELECT "Column IsPhoneVerified already exists"');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- =================================================================
-- 3. CẬP NHẬT BẢNG ORDERS (TÀI CHÍNH & VOUCHER SÀN)
-- =================================================================

-- Thêm cột để lưu số tiền Sàn tài trợ (Platform Discount)
-- Giúp tính NetEarnings chính xác: Net = (Total + PlatformVoucher) - Fee
SET @exist := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS 
    WHERE TABLE_NAME = 'Orders' AND COLUMN_NAME = 'PlatformVoucherAmount' AND TABLE_SCHEMA = DATABASE());
SET @sql := IF(@exist = 0, 
    'ALTER TABLE Orders ADD COLUMN PlatformVoucherAmount DECIMAL(10,2) DEFAULT 0.00 AFTER VoucherDiscount', 
    'SELECT "Column PlatformVoucherAmount already exists"');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- =================================================================
-- 4. BỔ SUNG CẤU HÌNH HỆ THỐNG (TÙY CHỌN NHƯNG KHUYẾN NGHỊ)
-- Thay vì Hardcode tỷ lệ phạt 2% hay đòn bẩy 1:50, nên lưu vào đây
-- =================================================================

CREATE TABLE IF NOT EXISTS SystemSettings (
    SettingKey VARCHAR(50) PRIMARY KEY,
    SettingValue TEXT NOT NULL,
    Description VARCHAR(255) NULL
);

-- Insert các cấu hình mặc định (Dùng INSERT IGNORE để không lỗi nếu đã có)
INSERT IGNORE INTO SystemSettings (SettingKey, SettingValue, Description) VALUES 
('deposit_leverage_ratio', '50', 'Tỷ lệ đòn bẩy ký quỹ (1 đồng cọc bán được 50 đồng hàng)'),
('dispute_penalty_rate', '0.02', 'Tỷ lệ phạt khi Shop thua kiện (2%)'),
('auto_cancel_days', '3', 'Số ngày tự động hủy đơn treo (Processing)'),
('platform_fee_percent', '0.05', 'Phí sàn mặc định (5%)');

-- =================================================================
-- 5. TRIGGER CẬP NHẬT TIN NHẮN MỚI
-- Khi có tin nhắn mới -> Cập nhật bảng Conversations
-- =================================================================

DROP TRIGGER IF EXISTS trg_AfterMessageInsert;
DELIMITER $$
CREATE TRIGGER trg_AfterMessageInsert
AFTER INSERT ON Messages
FOR EACH ROW
BEGIN
    -- Cập nhật tin nhắn cuối cùng và thời gian
    UPDATE Conversations 
    SET LastMessage = NEW.Content,
        LastMessageAt = NEW.CreatedAt,
        -- Nếu người gửi là Shop -> Tăng biến đếm chưa đọc của Khách
        UnreadCountCus = CASE WHEN NEW.SenderID = ShopID THEN UnreadCountCus + 1 ELSE UnreadCountCus END,
        -- Nếu người gửi là Khách -> Tăng biến đếm chưa đọc của Shop
        UnreadCountShop = CASE WHEN NEW.SenderID = CustomerID THEN UnreadCountShop + 1 ELSE UnreadCountShop END
    WHERE ConversationID = NEW.ConversationID;
END$$
DELIMITER ;

-- 1. Tạo bảng Attachments để hỗ trợ gửi nhiều file
CREATE TABLE IF NOT EXISTS Attachments (
    AttachmentID INT AUTO_INCREMENT PRIMARY KEY,
    MessageID INT NOT NULL,
    FileName VARCHAR(255) NOT NULL,
    FilePath VARCHAR(255) NOT NULL, -- Đường dẫn web (ví dụ: /uploads/...)
    FileType VARCHAR(50) NOT NULL, -- 'image', 'file', 'video'
    FileSize INT DEFAULT 0,
    CreatedAt DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (MessageID) REFERENCES Messages(MessageID) ON DELETE CASCADE
);

-- 2. Cập nhật bảng Messages để đảm bảo tính nhất quán (nếu chưa có cột HasAttachment)
-- Nếu đã có cột AttachmentURL cũ, ta vẫn giữ để backward compatibility hoặc migration
SET @exist := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_NAME = 'Messages' AND COLUMN_NAME = 'HasAttachment' AND TABLE_SCHEMA = DATABASE());
SET @sql := IF(@exist = 0, 'ALTER TABLE Messages ADD COLUMN HasAttachment TINYINT(1) DEFAULT 0', 'SELECT "Column HasAttachment already exists"');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

ALTER TABLE Messages ADD COLUMN IsRecalled TINYINT(1) DEFAULT 0;


-- Cập nhật bảng Users để hỗ trợ Profile mới
USE koi_care_system;

-- 1. Thêm ảnh bìa (Cover Photo)
ALTER TABLE Users 
ADD COLUMN IF NOT EXISTS CoverURL VARCHAR(255) DEFAULT NULL AFTER AvatarURL;

-- 2. Thêm giới thiệu bản thân (Bio)
ALTER TABLE Users 
ADD COLUMN IF NOT EXISTS Bio TEXT DEFAULT NULL AFTER Address;

-- 3. Thêm danh hiệu/Tagline (VD: Koi Master)
ALTER TABLE Users 
ADD COLUMN IF NOT EXISTS Title VARCHAR(100) DEFAULT 'Thành viên mới' AFTER Bio;

-- 4. Thêm link mạng xã hội (Tùy chọn cho mở rộng sau này)
ALTER TABLE Users 
ADD COLUMN IF NOT EXISTS SocialLinks JSON DEFAULT NULL AFTER Title;

ALTER TABLE Users ADD COLUMN CreatedAt DATETIME DEFAULT CURRENT_TIMESTAMP;

ALTER TABLE KoiFish ADD COLUMN IsFeatured TINYINT(1) DEFAULT 0;

USE koi_care_system;

-- =======================================================================================
-- TÍNH NĂNG VÍ: BẢNG YÊU CẦU RÚT TIỀN (CHỦ YẾU DÀNH CHO SHOP)
-- =======================================================================================

CREATE TABLE IF NOT EXISTS WithdrawalRequests (
    RequestID INT AUTO_INCREMENT PRIMARY KEY,
    UserID INT NOT NULL,
    Amount DECIMAL(15,2) NOT NULL,
    
    -- Thông tin tài khoản nhận tiền
    BankName VARCHAR(100) NOT NULL,
    AccountName VARCHAR(100) NOT NULL,
    AccountNumber VARCHAR(50) NOT NULL,
    
    -- Trạng thái yêu cầu
    Status ENUM('Pending', 'Processing', 'Completed', 'Rejected') NOT NULL DEFAULT 'Pending',
    
    -- Giao dịch liên quan (tạo sau khi Completed)
    TransactionID INT DEFAULT NULL, 
    
    RequestedAt DATETIME DEFAULT CURRENT_TIMESTAMP,
    ProcessedAt DATETIME DEFAULT NULL,
    ProcessedByAdminID INT DEFAULT NULL,
    AdminNote TEXT NULL,
    
    FOREIGN KEY (UserID) REFERENCES Users(UserID) ON DELETE CASCADE,
    -- Giả định có TransactionID trong ShopTransactions sau khi rút thành công
    -- FOREIGN KEY (TransactionID) REFERENCES ShopTransactions(TransactionID) ON DELETE SET NULL,
    FOREIGN KEY (ProcessedByAdminID) REFERENCES Users(UserID) ON DELETE SET NULL,
    INDEX (UserID),
    INDEX (Status)
);

ALTER TABLE Users
ADD COLUMN IsDeleted TINYINT(1) NOT NULL DEFAULT 0 AFTER LastSeen,
ADD COLUMN DeletedAt DATETIME NULL AFTER IsDeleted;

CREATE INDEX idx_user_isdeleted ON Users(IsDeleted);