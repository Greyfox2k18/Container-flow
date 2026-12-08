-- Upload queue: remembers photo uploads the server already accepted, so a phone that
-- retries after a lost reply never creates a duplicate. Safe to run more than once.
CREATE TABLE IF NOT EXISTS container_photo_uploads (
    client_upload_id VARCHAR(64) NOT NULL PRIMARY KEY,
    container_id     INT NOT NULL,
    photo_id         INT NULL,
    created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_created (created_at)
);
