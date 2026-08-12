-- Shopping demo foundation migration
-- Run this once after backend/database/init.sql on the demo database.

ALTER TABLE Orders
  MODIFY COLUMN PaymentMethod ENUM('vnpay','vietqr','koipay','free') NULL;

ALTER TABLE Payment
  MODIFY COLUMN Provider ENUM('vnpay','vietqr','koipay','free') DEFAULT 'vnpay';

CREATE TABLE IF NOT EXISTS SystemNotifications (
  NotiID INT AUTO_INCREMENT PRIMARY KEY,
  UserID INT NOT NULL,
  Type VARCHAR(30) NOT NULL DEFAULT 'info',
  Title VARCHAR(255) NOT NULL DEFAULT 'Thông báo hệ thống',
  Message TEXT NOT NULL,
  Link VARCHAR(500) NULL,
  IsRead TINYINT(1) NOT NULL DEFAULT 0,
  CreatedAt DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  ReadAt DATETIME NULL,
  FOREIGN KEY (UserID) REFERENCES Users(UserID) ON DELETE CASCADE,
  INDEX idx_system_notifications_user_read (UserID, IsRead, CreatedAt)
);

CREATE TABLE IF NOT EXISTS ProductVariant (
  VariantID INT AUTO_INCREMENT PRIMARY KEY,
  ProductID INT NOT NULL,
  SKU VARCHAR(100) NULL,
  VariantName VARCHAR(255) NOT NULL,
  AttributesJson JSON NULL,
  Price DECIMAL(15,2) NOT NULL,
  Stock INT NOT NULL DEFAULT 0,
  ImageURL VARCHAR(500) NULL,
  IsDefault TINYINT(1) NOT NULL DEFAULT 0,
  Status VARCHAR(30) NOT NULL DEFAULT 'active',
  CreatedAt DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UpdatedAt DATETIME NULL,
  FOREIGN KEY (ProductID) REFERENCES Product(ProductID) ON DELETE CASCADE,
  INDEX idx_product_variant_product (ProductID),
  INDEX idx_product_variant_status (Status)
);

ALTER TABLE Cart
  ADD COLUMN IF NOT EXISTS VariantID INT NULL AFTER ProductID;

ALTER TABLE OrderDetail
  ADD COLUMN IF NOT EXISTS VariantID INT NULL AFTER ProductID,
  ADD COLUMN IF NOT EXISTS VariantNameSnapshot VARCHAR(255) NULL AFTER UnitPrice,
  ADD COLUMN IF NOT EXISTS VariantAttributesSnapshot TEXT NULL AFTER VariantNameSnapshot,
  ADD COLUMN IF NOT EXISTS SkuSnapshot VARCHAR(100) NULL AFTER VariantAttributesSnapshot;

ALTER TABLE ProductReview
  ADD COLUMN IF NOT EXISTS OrderID INT NULL AFTER UserID,
  ADD COLUMN IF NOT EXISTS OrderDetailID INT NULL AFTER OrderID,
  ADD COLUMN IF NOT EXISTS IsVerifiedPurchase TINYINT(1) NOT NULL DEFAULT 1 AFTER Comment;

CREATE TABLE IF NOT EXISTS ProductReviewImage (
  ReviewImageID INT AUTO_INCREMENT PRIMARY KEY,
  ReviewID INT NOT NULL,
  ImageURL VARCHAR(500) NOT NULL,
  SortOrder INT NOT NULL DEFAULT 0,
  CreatedAt DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (ReviewID) REFERENCES ProductReview(ReviewID) ON DELETE CASCADE,
  INDEX idx_review_image_review (ReviewID)
);

CREATE TABLE IF NOT EXISTS ShopReview (
  ShopReviewID INT AUTO_INCREMENT PRIMARY KEY,
  ShopID INT NOT NULL,
  UserID INT NOT NULL,
  OrderID INT NOT NULL,
  ServiceRating TINYINT NOT NULL,
  ShippingRating TINYINT NOT NULL,
  PackingRating TINYINT NOT NULL,
  Comment TEXT NULL,
  CreatedAt DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (ShopID) REFERENCES Users(UserID) ON DELETE CASCADE,
  FOREIGN KEY (UserID) REFERENCES Users(UserID) ON DELETE CASCADE,
  FOREIGN KEY (OrderID) REFERENCES Orders(OrderID) ON DELETE CASCADE,
  UNIQUE KEY uniq_shop_review_order (ShopID, UserID, OrderID),
  INDEX idx_shop_review_shop (ShopID)
);

CREATE TABLE IF NOT EXISTS OrderTrackingEvent (
  TrackingEventID INT AUTO_INCREMENT PRIMARY KEY,
  OrderID INT NOT NULL,
  EventType VARCHAR(50) NOT NULL DEFAULT 'general',
  StatusCode VARCHAR(50) NULL,
  Title VARCHAR(255) NOT NULL,
  Description TEXT NULL,
  LocationName VARCHAR(255) NULL,
  Latitude DECIMAL(10,7) NULL,
  Longitude DECIMAL(10,7) NULL,
  EvidenceURL VARCHAR(500) NULL,
  WaterTempC DECIMAL(5,2) NULL,
  OxygenNote VARCHAR(255) NULL,
  HandlerName VARCHAR(255) NULL,
  EventTime DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CreatedByUserID INT NULL,
  CreatedAt DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (OrderID) REFERENCES Orders(OrderID) ON DELETE CASCADE,
  FOREIGN KEY (CreatedByUserID) REFERENCES Users(UserID) ON DELETE SET NULL,
  INDEX idx_tracking_order_time (OrderID, EventTime),
  INDEX idx_tracking_type (EventType)
);

INSERT INTO ProductVariant (ProductID, SKU, VariantName, Price, Stock, ImageURL, IsDefault, Status)
SELECT
  p.ProductID,
  CONCAT('P', p.ProductID, '-DEFAULT'),
  'Mặc định',
  p.Price,
  p.Stock,
  p.ImageURL,
  1,
  'active'
FROM Product p
WHERE NOT EXISTS (
  SELECT 1
  FROM ProductVariant pv
  WHERE pv.ProductID = p.ProductID
);
