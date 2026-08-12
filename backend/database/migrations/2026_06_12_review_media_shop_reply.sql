-- Review upgrades for demo:
-- - product review supports image/video media
-- - shop/admin can reply to product reviews
-- - shop review can be updated

ALTER TABLE ProductReviewImage
  ADD COLUMN IF NOT EXISTS MediaType ENUM('image','video') NOT NULL DEFAULT 'image' AFTER ImageURL,
  ADD COLUMN IF NOT EXISTS OriginalName VARCHAR(255) NULL AFTER MediaType,
  ADD COLUMN IF NOT EXISTS FileSize INT NULL AFTER OriginalName;

ALTER TABLE ProductReview
  ADD COLUMN IF NOT EXISTS ShopReply TEXT NULL AFTER Comment,
  ADD COLUMN IF NOT EXISTS ShopReplyAt DATETIME NULL AFTER ShopReply,
  ADD COLUMN IF NOT EXISTS ShopReplyByUserID INT NULL AFTER ShopReplyAt;

ALTER TABLE ShopReview
  ADD COLUMN IF NOT EXISTS UpdatedAt DATETIME NULL AFTER CreatedAt,
  ADD COLUMN IF NOT EXISTS Status ENUM('approved','hidden') NOT NULL DEFAULT 'approved' AFTER UpdatedAt;

CREATE INDEX IF NOT EXISTS idx_product_review_shop_reply_user ON ProductReview (ShopReplyByUserID);
CREATE INDEX IF NOT EXISTS idx_review_media_type ON ProductReviewImage (MediaType);
CREATE INDEX IF NOT EXISTS idx_shop_review_status ON ShopReview (Status);
