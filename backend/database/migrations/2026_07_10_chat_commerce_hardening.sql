-- Chat commerce hardening: configurable auto replies and typing indicator.

CREATE TABLE IF NOT EXISTS ShopChatSettings (
    ShopID INT NOT NULL PRIMARY KEY,
    AutoReplyEnabled TINYINT(1) NOT NULL DEFAULT 1,
    GreetingMessage VARCHAR(500) NULL,
    QuickRepliesJson LONGTEXT NULL CHECK (QuickRepliesJson IS NULL OR JSON_VALID(QuickRepliesJson)),
    StockTemplate VARCHAR(500) NULL,
    ShippingTemplate VARCHAR(500) NULL,
    PromoTemplate VARCHAR(500) NULL,
    CreatedAt DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UpdatedAt DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (ShopID) REFERENCES Users(UserID) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS ChatTypingStatus (
    ConversationID INT NOT NULL,
    UserID INT NOT NULL,
    UpdatedAt DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (ConversationID, UserID),
    FOREIGN KEY (ConversationID) REFERENCES Conversations(ConversationID) ON DELETE CASCADE,
    FOREIGN KEY (UserID) REFERENCES Users(UserID) ON DELETE CASCADE,
    INDEX idx_chat_typing_active (ConversationID, UpdatedAt)
);
