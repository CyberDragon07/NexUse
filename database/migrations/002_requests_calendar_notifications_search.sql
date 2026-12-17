-- NexUse — migration 002: request management, rental calendar, notifications
-- and search.
--
-- For a database created before this change. A fresh install does not need it:
-- schema.sql already contains everything below.
--
-- Run:  mysql -u nexuse_app -p nexuse < database\migrations\002_requests_calendar_notifications_search.sql
--
-- What it adds
--   requests              'cancelled' (the owner called off an accepted request),
--                         and when the owner was last reminded about a pending one
--   notifications         reminder, listing, follow and message types
--   users                 email_notifications — a member may turn emails off
--   listing_availability  the periods an owner offers a rental or loan for
--   follows               members following members, for new-listing alerts
--   search_history        what a member searched for, for suggestions
--   email_outbox          emails waiting for the scheduler (bulk sends)

USE nexuse;

ALTER TABLE requests
  MODIFY COLUMN status ENUM('pending','accepted','rejected','withdrawn','cancelled','completed','expired')
    NOT NULL DEFAULT 'pending',
  ADD COLUMN pending_reminded_at DATETIME DEFAULT NULL AFTER responded_at;

ALTER TABLE notifications
  MODIFY COLUMN type ENUM('request','accepted','rejected','withdrawn','returned',
                          'review','complaint','broadcast','message','system',
                          'reminder','listing','follow')
    NOT NULL DEFAULT 'system';

ALTER TABLE users
  ADD COLUMN email_notifications TINYINT(1) NOT NULL DEFAULT 1 AFTER avatar_path;

CREATE TABLE IF NOT EXISTS listing_availability (
  period_id   INT UNSIGNED NOT NULL AUTO_INCREMENT,
  listing_id  INT UNSIGNED NOT NULL,
  start_date  DATE NOT NULL,
  end_date    DATE NOT NULL,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (period_id),
  KEY idx_availability_listing (listing_id, start_date),
  CONSTRAINT fk_availability_listing
    FOREIGN KEY (listing_id) REFERENCES listings (listing_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS follows (
  follower_id INT UNSIGNED NOT NULL,
  followed_id INT UNSIGNED NOT NULL,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (follower_id, followed_id),
  KEY idx_follows_followed (followed_id),
  CONSTRAINT fk_follows_follower
    FOREIGN KEY (follower_id) REFERENCES users (user_id) ON DELETE CASCADE,
  CONSTRAINT fk_follows_followed
    FOREIGN KEY (followed_id) REFERENCES users (user_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS search_history (
  search_id   INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id     INT UNSIGNED NOT NULL,
  query       VARCHAR(100) NOT NULL,
  searched_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (search_id),
  UNIQUE KEY uq_search_history (user_id, query),
  KEY idx_search_history_recent (user_id, searched_at),
  CONSTRAINT fk_search_history_user
    FOREIGN KEY (user_id) REFERENCES users (user_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS email_outbox (
  email_id    INT UNSIGNED NOT NULL AUTO_INCREMENT,
  to_email    VARCHAR(190) NOT NULL,
  to_name     VARCHAR(100) NOT NULL,
  subject     VARCHAR(200) NOT NULL,
  body_text   TEXT NOT NULL,
  body_html   MEDIUMTEXT DEFAULT NULL,
  attempts    TINYINT UNSIGNED NOT NULL DEFAULT 0,
  last_error  VARCHAR(500) DEFAULT NULL,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  sent_at     DATETIME DEFAULT NULL,
  PRIMARY KEY (email_id),
  KEY idx_email_outbox_pending (sent_at, attempts)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SELECT 'Migration 002 applied.' AS status;
