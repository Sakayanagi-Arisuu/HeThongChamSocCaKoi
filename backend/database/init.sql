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
