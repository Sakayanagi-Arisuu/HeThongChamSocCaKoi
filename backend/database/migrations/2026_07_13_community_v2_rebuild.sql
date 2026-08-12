ALTER TABLE CommunityPost
    ADD COLUMN IF NOT EXISTS Title VARCHAR(180) NULL AFTER Content,
    ADD COLUMN IF NOT EXISTS PostType ENUM('discussion','question','shop_update','announcement') NOT NULL DEFAULT 'discussion' AFTER Privacy,
    ADD COLUMN IF NOT EXISTS LinkURL VARCHAR(500) NULL AFTER PostType;

CREATE INDEX IF NOT EXISTS idx_community_post_type ON CommunityPost (PostType, CreatedAt);
