-- Active warehouse: one row per user who has picked a warehouse on their account page
CREATE TABLE IF NOT EXISTS user_active_warehouse (
    user_id      INT NOT NULL PRIMARY KEY,
    warehouse_id INT NOT NULL,
    updated_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);
