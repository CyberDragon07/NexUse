-- NexUse — migration 001: listing quality and member trust.
--
-- For a database created before this change. A fresh install does not need it:
-- schema.sql already contains everything below.
--
-- Run:  mysql -u nexuse_app -p nexuse < database\migrations\001_listing_quality_and_trust.sql
--
-- What it adds
--   listings              defects, age, usage, warranty and proof of purchase,
--                         and the moderation state the content filter writes
--   users                 email_verified_at
--   email_verifications   one pending verification link per member
--   user_flags            repeated suspicious activity, for an administrator

USE nexuse;

-- ------------------------------------------------------------- listings ----
ALTER TABLE listings
  ADD COLUMN defects           TEXT         DEFAULT NULL AFTER description,
  ADD COLUMN item_age          ENUM('under_6m','6_12m','1_2y','2_5y','over_5y') DEFAULT NULL AFTER item_condition,
  ADD COLUMN usage_level       ENUM('unused','light','regular','heavy')         DEFAULT NULL AFTER item_age,
  ADD COLUMN warranty_info     VARCHAR(255) DEFAULT NULL AFTER usage_level,
  ADD COLUMN proof_path        VARCHAR(255) DEFAULT NULL AFTER warranty_info,
  ADD COLUMN moderation_status ENUM('clear','flagged','held','rejected') NOT NULL DEFAULT 'clear' AFTER is_hidden,
  ADD COLUMN moderation_note   VARCHAR(500) DEFAULT NULL AFTER moderation_status,
  ADD COLUMN flagged_at        DATETIME     DEFAULT NULL AFTER moderation_note,
  ADD KEY idx_listings_moderation (moderation_status);

-- ---------------------------------------------------------------- users ----
ALTER TABLE users
  ADD COLUMN email_verified_at DATETIME DEFAULT NULL AFTER email;

-- Accounts that already exist were made before verification did. Treat them as
-- verified rather than lock every current member out of posting.
UPDATE users SET email_verified_at = created_at WHERE email_verified_at IS NULL;

-- -------------------------------------------------- email_verifications ----
CREATE TABLE IF NOT EXISTS email_verifications (
  user_id     INT UNSIGNED NOT NULL,
  token_hash  CHAR(64)     NOT NULL,
  expires_at  DATETIME     NOT NULL,
  created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id),
  UNIQUE KEY uq_email_verifications_token (token_hash),
  CONSTRAINT fk_email_verifications_user
    FOREIGN KEY (user_id) REFERENCES users (user_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------- user_flags ----
CREATE TABLE IF NOT EXISTS user_flags (
  flag_id     INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id     INT UNSIGNED NOT NULL,
  reason      ENUM('repeated_reports','flagged_listings','listing_burst',
                   'repeated_overdue','low_ratings') NOT NULL,
  detail      VARCHAR(255) NOT NULL,
  status      ENUM('open','cleared','actioned') NOT NULL DEFAULT 'open',
  admin_note  VARCHAR(500) DEFAULT NULL,
  created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  resolved_at DATETIME     DEFAULT NULL,
  PRIMARY KEY (flag_id),
  KEY idx_user_flags_status (status),
  KEY idx_user_flags_user (user_id, reason, status),
  CONSTRAINT fk_user_flags_user
    FOREIGN KEY (user_id) REFERENCES users (user_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SELECT 'Migration 001 applied.' AS status;
