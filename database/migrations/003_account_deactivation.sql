-- NexUse — migration 003: temporary account deactivation.
--
-- Administrators no longer edit or delete members. Instead they can deactivate
-- an account for a while, against a complaint, and lift it again. The account,
-- its listings and its history are kept throughout.
--
-- Run:  mysql -u nexuse_app -p nexuse < database\migrations\003_account_deactivation.sql
--
-- What it adds
--   users                 suspended_until — when a deactivation ends by itself
--   account_suspensions   every deactivation: who, why, which complaint, how it ended

USE nexuse;

ALTER TABLE users
  ADD COLUMN suspended_until DATETIME DEFAULT NULL AFTER status;

CREATE TABLE IF NOT EXISTS account_suspensions (
  suspension_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id       INT UNSIGNED NOT NULL,
  admin_id      INT UNSIGNED DEFAULT NULL,
  complaint_id  INT UNSIGNED DEFAULT NULL,
  reason        VARCHAR(500) NOT NULL,
  starts_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  ends_at       DATETIME     DEFAULT NULL,            -- NULL: until an admin lifts it
  lifted_at     DATETIME     DEFAULT NULL,
  lifted_by     INT UNSIGNED DEFAULT NULL,            -- NULL with lifted_at set: ended by the scheduler
  lift_note     VARCHAR(500) DEFAULT NULL,
  PRIMARY KEY (suspension_id),
  KEY idx_suspensions_user (user_id, lifted_at),
  KEY idx_suspensions_due (lifted_at, ends_at),
  CONSTRAINT fk_suspensions_user
    FOREIGN KEY (user_id) REFERENCES users (user_id) ON DELETE CASCADE,
  CONSTRAINT fk_suspensions_admin
    FOREIGN KEY (admin_id) REFERENCES users (user_id) ON DELETE SET NULL,
  CONSTRAINT fk_suspensions_lifted_by
    FOREIGN KEY (lifted_by) REFERENCES users (user_id) ON DELETE SET NULL,
  CONSTRAINT fk_suspensions_complaint
    FOREIGN KEY (complaint_id) REFERENCES complaints (complaint_id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SELECT 'Migration 003 applied.' AS status;
