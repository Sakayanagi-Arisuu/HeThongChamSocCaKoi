-- Order-based review reward ledger for the shopping demo.
-- Reward coins are credited to Users.AccountBalance; this table prevents duplicate review rewards.

CREATE TABLE IF NOT EXISTS ReviewReward (
  RewardID INT AUTO_INCREMENT PRIMARY KEY,
  UserID INT NOT NULL,
  OrderID INT NOT NULL,
  OrderDetailID INT NULL,
  ProductReviewID INT NULL,
  ShopReviewID INT NULL,
  RewardType VARCHAR(40) NOT NULL,
  RewardKey VARCHAR(120) NOT NULL,
  Coins INT NOT NULL DEFAULT 0,
  CreatedAt DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uniq_review_reward_user_key (UserID, RewardKey),
  INDEX idx_review_reward_user_order (UserID, OrderID),
  INDEX idx_review_reward_type (RewardType),
  FOREIGN KEY (UserID) REFERENCES Users(UserID) ON DELETE CASCADE,
  FOREIGN KEY (OrderID) REFERENCES Orders(OrderID) ON DELETE CASCADE,
  FOREIGN KEY (OrderDetailID) REFERENCES OrderDetail(OrderDetailID) ON DELETE SET NULL,
  FOREIGN KEY (ProductReviewID) REFERENCES ProductReview(ReviewID) ON DELETE SET NULL,
  FOREIGN KEY (ShopReviewID) REFERENCES ShopReview(ShopReviewID) ON DELETE SET NULL
);
