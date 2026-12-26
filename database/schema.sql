-- NexUse — schema
-- Twenty-one tables: the interim scope, messaging, the scheduler, trust scores,
-- condition evidence, email verification, suspicious-activity flags, the
-- rental calendar, follows, search history, the email outbox and account
-- deactivations.
--
-- Run:  mysql -u nexuse_app -p nexuse < database\schema.sql
--
-- Note: the column holding an item's condition is `item_condition`, not `condition`,
-- because CONDITION is a reserved word in MySQL.

USE nexuse;

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS account_suspensions;
DROP TABLE IF EXISTS email_outbox;
DROP TABLE IF EXISTS search_history;
DROP TABLE IF EXISTS follows;
DROP TABLE IF EXISTS listing_availability;
DROP TABLE IF EXISTS user_flags;
DROP TABLE IF EXISTS email_verifications;
DROP TABLE IF EXISTS request_photos;
DROP TABLE IF EXISTS user_trust;
DROP TABLE IF EXISTS task_actions;
DROP TABLE IF EXISTS task_runs;
DROP TABLE IF EXISTS messages;
DROP TABLE IF EXISTS conversations;
DROP TABLE IF EXISTS notifications;
DROP TABLE IF EXISTS complaints;
DROP TABLE IF EXISTS reviews;
DROP TABLE IF EXISTS requests;
DROP TABLE IF EXISTS listing_images;
DROP TABLE IF EXISTS listings;
DROP TABLE IF EXISTS categories;
DROP TABLE IF EXISTS users;
SET FOREIGN_KEY_CHECKS = 1;


-- ---------------------------------------------------------------------------
-- users — every account. Six of the proposal's seven actors are transaction
-- roles, not account types, so only 'admin' and 'member' are stored here.
-- ---------------------------------------------------------------------------
CREATE TABLE users (
  user_id        INT UNSIGNED NOT NULL AUTO_INCREMENT,
  name           VARCHAR(100)  NOT NULL,
  email          VARCHAR(190)  NOT NULL,
  -- Set when the member opens the link sent to them. Until then they can sign
  -- in and look around, but not post, request or message.
  email_verified_at DATETIME   DEFAULT NULL,
  password_hash  VARCHAR(255)  NOT NULL,
  phone          VARCHAR(20)   DEFAULT NULL,
  address        VARCHAR(255)  DEFAULT NULL,
  city           VARCHAR(80)   DEFAULT NULL,
  bio            TEXT          DEFAULT NULL,
  avatar_path    VARCHAR(255)  DEFAULT NULL,
  email_notifications TINYINT(1) NOT NULL DEFAULT 1,  -- 0: in-app only, no emails
  role           ENUM('admin','member')            NOT NULL DEFAULT 'member',
  -- 'suspended' is a temporary deactivation by an administrator; see
  -- account_suspensions for why. Administrators never delete members.
  status         ENUM('active','suspended')        NOT NULL DEFAULT 'active',
  suspended_until DATETIME     DEFAULT NULL,       -- NULL while suspended: until lifted
  created_at     DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id),
  UNIQUE KEY uq_users_email (email),
  KEY idx_users_role (role),
  KEY idx_users_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ---------------------------------------------------------------------------
-- categories — item categories, managed by admin
-- ---------------------------------------------------------------------------
CREATE TABLE categories (
  category_id  INT UNSIGNED NOT NULL AUTO_INCREMENT,
  name         VARCHAR(80)  NOT NULL,
  slug         VARCHAR(80)  NOT NULL,
  created_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (category_id),
  UNIQUE KEY uq_categories_slug (slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ---------------------------------------------------------------------------
-- listings — items offered to sell, rent, share or donate.
-- listing_type is what lets one table serve all four exchange types.
-- ---------------------------------------------------------------------------
CREATE TABLE listings (
  listing_id      INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id         INT UNSIGNED NOT NULL,
  category_id     INT UNSIGNED DEFAULT NULL,
  title           VARCHAR(150) NOT NULL,
  description     TEXT         NOT NULL,
  -- Required on every new listing ("None that I know of" is an answer). NULL
  -- only on listings made before the field existed.
  defects         TEXT         DEFAULT NULL,
  item_condition  ENUM('new','like_new','good','fair','poor')   NOT NULL DEFAULT 'good',
  item_age        ENUM('under_6m','6_12m','1_2y','2_5y','over_5y') DEFAULT NULL,
  usage_level     ENUM('unused','light','regular','heavy')         DEFAULT NULL,
  warranty_info   VARCHAR(255) DEFAULT NULL,   -- optional, in the owner's words
  proof_path      VARCHAR(255) DEFAULT NULL,   -- optional receipt photo, owner and admin only
  listing_type    ENUM('sell','rent','share','donate')          NOT NULL,
  price           DECIMAL(10,2) DEFAULT NULL,  -- sale price, or rent per day
  -- How many the owner still has to hand over (sales and donations; rentals
  -- and loans are always 1). See migration 004.
  quantity        INT UNSIGNED NOT NULL DEFAULT 1,
  location        VARCHAR(120) DEFAULT NULL,
  status          ENUM('available','reserved','completed','removed') NOT NULL DEFAULT 'available',
  is_hidden       TINYINT(1)   NOT NULL DEFAULT 0,   -- owner hid it from Browse
  -- Written by the content filter. 'flagged' stays public until an admin looks;
  -- 'held' and 'rejected' are visible only to the owner and administrators.
  moderation_status ENUM('clear','flagged','held','rejected') NOT NULL DEFAULT 'clear',
  moderation_note VARCHAR(500) DEFAULT NULL,
  flagged_at      DATETIME     DEFAULT NULL,
  -- When the owner was last asked whether this is still available, so the
  -- scheduler asks once rather than every hour.
  stale_notified_at DATETIME   DEFAULT NULL,
  created_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (listing_id),
  KEY idx_listings_user (user_id),
  KEY idx_listings_category (category_id),
  KEY idx_listings_status (status),
  KEY idx_listings_type (listing_type),
  KEY idx_listings_visible (is_hidden, status),
  KEY idx_listings_moderation (moderation_status),
  CONSTRAINT fk_listings_user
    FOREIGN KEY (user_id) REFERENCES users (user_id) ON DELETE CASCADE,
  CONSTRAINT fk_listings_category
    FOREIGN KEY (category_id) REFERENCES categories (category_id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ---------------------------------------------------------------------------
-- listing_images — uploaded photos. image_path is always relative.
-- ---------------------------------------------------------------------------
CREATE TABLE listing_images (
  image_id    INT UNSIGNED NOT NULL AUTO_INCREMENT,
  listing_id  INT UNSIGNED NOT NULL,
  image_path  VARCHAR(255) NOT NULL,
  is_primary  TINYINT(1)   NOT NULL DEFAULT 0,
  created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (image_id),
  KEY idx_images_listing (listing_id),
  CONSTRAINT fk_images_listing
    FOREIGN KEY (listing_id) REFERENCES listings (listing_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ---------------------------------------------------------------------------
-- requests — buy, rent, borrow and donation requests against a listing.
-- Status flow: pending -> accepted -> completed
--              pending -> rejected | withdrawn
-- ---------------------------------------------------------------------------
CREATE TABLE requests (
  request_id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  listing_id         INT UNSIGNED NOT NULL,
  requester_id       INT UNSIGNED NOT NULL,
  owner_id           INT UNSIGNED NOT NULL,
  request_type       ENUM('buy','rent','borrow','donation') NOT NULL,
  quantity           INT UNSIGNED NOT NULL DEFAULT 1,   -- how many this request asks for
  message            TEXT         DEFAULT NULL,
  -- 'expired' is what the scheduler sets on a request nobody answered. It is
  -- not the same as 'withdrawn', and the difference matters when you are
  -- reading somebody's history.
  -- 'withdrawn' is the requester calling it off; 'cancelled' is the owner
  -- calling off one they had accepted. Both read as "Cancelled" on screen.
  status             ENUM('pending','accepted','rejected','withdrawn','cancelled','completed','expired')
                       NOT NULL DEFAULT 'pending',
  start_date         DATE         DEFAULT NULL,
  return_date        DATE         DEFAULT NULL,
  actual_return_date DATE         DEFAULT NULL,
  return_condition   ENUM('as_given','minor_damage','major_damage','not_returned')
                       DEFAULT NULL,
  -- The scheduler's own state. reminder_stage is how far the automatic chase
  -- has gone for this request, so each step fires once and once only. overdue_at
  -- starts the grace period that ends in a complaint. responded_at is how
  -- quickly the owner answered, which feeds their trust score.
  reminder_stage     ENUM('none','due_soon','due_today','overdue','escalated')
                       NOT NULL DEFAULT 'none',
  overdue_at         DATETIME     DEFAULT NULL,
  responded_at       DATETIME     DEFAULT NULL,
  pending_reminded_at DATETIME    DEFAULT NULL,  -- owner nudged about an unanswered request
  owner_note         VARCHAR(500) DEFAULT NULL,
  created_at         DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at         DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (request_id),
  KEY idx_requests_listing (listing_id),
  KEY idx_requests_requester (requester_id),
  KEY idx_requests_owner (owner_id),
  KEY idx_requests_status (status),
  CONSTRAINT fk_requests_listing
    FOREIGN KEY (listing_id) REFERENCES listings (listing_id) ON DELETE CASCADE,
  CONSTRAINT fk_requests_requester
    FOREIGN KEY (requester_id) REFERENCES users (user_id) ON DELETE CASCADE,
  CONSTRAINT fk_requests_owner
    FOREIGN KEY (owner_id) REFERENCES users (user_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ---------------------------------------------------------------------------
-- reviews — one review per reviewer per completed request.
-- ---------------------------------------------------------------------------
CREATE TABLE reviews (
  review_id    INT UNSIGNED NOT NULL AUTO_INCREMENT,
  request_id   INT UNSIGNED NOT NULL,
  reviewer_id  INT UNSIGNED NOT NULL,
  reviewee_id  INT UNSIGNED NOT NULL,
  rating       TINYINT UNSIGNED NOT NULL,
  comment      TEXT         DEFAULT NULL,
  created_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (review_id),
  UNIQUE KEY uq_review_per_request (request_id, reviewer_id),
  KEY idx_reviews_reviewee (reviewee_id),
  CONSTRAINT fk_reviews_request
    FOREIGN KEY (request_id) REFERENCES requests (request_id) ON DELETE CASCADE,
  CONSTRAINT fk_reviews_reviewer
    FOREIGN KEY (reviewer_id) REFERENCES users (user_id) ON DELETE CASCADE,
  CONSTRAINT fk_reviews_reviewee
    FOREIGN KEY (reviewee_id) REFERENCES users (user_id) ON DELETE CASCADE,
  CONSTRAINT chk_reviews_rating CHECK (rating BETWEEN 1 AND 5)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ---------------------------------------------------------------------------
-- complaints — disputes reported against a user or listing.
-- The platform records and routes them; it does not mediate (proposal, §3).
-- ---------------------------------------------------------------------------
CREATE TABLE complaints (
  complaint_id     INT UNSIGNED NOT NULL AUTO_INCREMENT,
  complainant_id   INT UNSIGNED NOT NULL,
  against_user_id  INT UNSIGNED DEFAULT NULL,
  listing_id       INT UNSIGNED DEFAULT NULL,
  subject          VARCHAR(150) NOT NULL,
  description      TEXT         NOT NULL,
  status           ENUM('open','reviewing','resolved','dismissed') NOT NULL DEFAULT 'open',
  admin_note       VARCHAR(500) DEFAULT NULL,
  created_at       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (complaint_id),
  KEY idx_complaints_complainant (complainant_id),
  KEY idx_complaints_against (against_user_id),
  KEY idx_complaints_status (status),
  CONSTRAINT fk_complaints_complainant
    FOREIGN KEY (complainant_id) REFERENCES users (user_id) ON DELETE CASCADE,
  CONSTRAINT fk_complaints_against
    FOREIGN KEY (against_user_id) REFERENCES users (user_id) ON DELETE SET NULL,
  CONSTRAINT fk_complaints_listing
    FOREIGN KEY (listing_id) REFERENCES listings (listing_id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ---------------------------------------------------------------------------
-- notifications — per-user alerts raised by system events and admin broadcasts.
-- ---------------------------------------------------------------------------
CREATE TABLE notifications (
  notification_id  INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id          INT UNSIGNED NOT NULL,
  type             ENUM('request','accepted','rejected','withdrawn','returned',
                        'review','complaint','broadcast','message','system',
                        'reminder','listing','follow')
                     NOT NULL DEFAULT 'system',
  title            VARCHAR(150) NOT NULL,
  message          VARCHAR(500) DEFAULT NULL,
  link             VARCHAR(255) DEFAULT NULL,
  is_read          TINYINT(1)   NOT NULL DEFAULT 0,
  created_at       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (notification_id),
  KEY idx_notifications_user_read (user_id, is_read),
  KEY idx_notifications_created (created_at),
  CONSTRAINT fk_notifications_user
    FOREIGN KEY (user_id) REFERENCES users (user_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ---------------------------------------------------------------------------
-- conversations — one message thread per (listing, interested member).
-- The other party is always the listing owner, whichever exchange type it is.
-- ---------------------------------------------------------------------------
CREATE TABLE conversations (
  conversation_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  listing_id      INT UNSIGNED NOT NULL,
  buyer_id        INT UNSIGNED NOT NULL,
  owner_id        INT UNSIGNED NOT NULL,
  created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  last_message_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (conversation_id),
  UNIQUE KEY uq_conversation (listing_id, buyer_id),
  KEY idx_conversations_buyer (buyer_id),
  KEY idx_conversations_owner (owner_id),
  KEY idx_conversations_recent (last_message_at),
  CONSTRAINT fk_conversations_listing
    FOREIGN KEY (listing_id) REFERENCES listings (listing_id) ON DELETE CASCADE,
  CONSTRAINT fk_conversations_buyer
    FOREIGN KEY (buyer_id) REFERENCES users (user_id) ON DELETE CASCADE,
  CONSTRAINT fk_conversations_owner
    FOREIGN KEY (owner_id) REFERENCES users (user_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ---------------------------------------------------------------------------
-- messages — the lines inside a conversation.
-- ---------------------------------------------------------------------------
CREATE TABLE messages (
  message_id      INT UNSIGNED NOT NULL AUTO_INCREMENT,
  conversation_id INT UNSIGNED NOT NULL,
  sender_id       INT UNSIGNED NOT NULL,
  body            VARCHAR(2000) NOT NULL,
  is_read         TINYINT(1) NOT NULL DEFAULT 0,
  created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  -- A sender may correct a message until the other person has read it, and may
  -- take one back for a few minutes after sending. Both leave a mark: the
  -- thread says "edited", and a taken-back message leaves a tombstone rather
  -- than a hole in the conversation.
  edited_at       DATETIME DEFAULT NULL,
  deleted_at      DATETIME DEFAULT NULL,
  PRIMARY KEY (message_id),
  KEY idx_messages_conversation (conversation_id, created_at),
  KEY idx_messages_unread (conversation_id, sender_id, is_read),
  CONSTRAINT fk_messages_conversation
    FOREIGN KEY (conversation_id) REFERENCES conversations (conversation_id) ON DELETE CASCADE,
  CONSTRAINT fk_messages_sender
    FOREIGN KEY (sender_id) REFERENCES users (user_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ---------------------------------------------------------------------------
-- task_runs — one row per run of the scheduler (cron.php or the admin button).
--
-- This is the record that answers "what does this system do on its own?".
-- ---------------------------------------------------------------------------
CREATE TABLE task_runs (
  run_id      INT UNSIGNED NOT NULL AUTO_INCREMENT,
  trigger_by  ENUM('schedule','manual','web') NOT NULL DEFAULT 'schedule',
  started_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  finished_at DATETIME DEFAULT NULL,
  actions     INT UNSIGNED NOT NULL DEFAULT 0,
  summary     VARCHAR(500) DEFAULT NULL,
  PRIMARY KEY (run_id),
  KEY idx_task_runs_when (started_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ---------------------------------------------------------------------------
-- task_actions — every individual thing the scheduler did, so it is auditable
-- rather than invisible.
-- ---------------------------------------------------------------------------
CREATE TABLE task_actions (
  action_id  INT UNSIGNED NOT NULL AUTO_INCREMENT,
  run_id     INT UNSIGNED NOT NULL,
  task       VARCHAR(40)  NOT NULL,
  subject    VARCHAR(40)  NOT NULL,
  subject_id INT UNSIGNED DEFAULT NULL,
  note       VARCHAR(255) NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (action_id),
  KEY idx_task_actions_run (run_id),
  KEY idx_task_actions_subject (subject, subject_id),
  CONSTRAINT fk_task_actions_run
    FOREIGN KEY (run_id) REFERENCES task_runs (run_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ---------------------------------------------------------------------------
-- user_trust — the computed trust score.
--
-- Every column here is derived from behaviour the system recorded itself, and
-- the parts are stored as well as the total so a profile can show its working.
-- ---------------------------------------------------------------------------
CREATE TABLE user_trust (
  user_id        INT UNSIGNED NOT NULL,
  score          TINYINT UNSIGNED NOT NULL DEFAULT 0,
  band           ENUM('new','building','trusted','highly_trusted') NOT NULL DEFAULT 'new',
  completed      INT UNSIGNED NOT NULL DEFAULT 0,
  on_time        INT UNSIGNED NOT NULL DEFAULT 0,
  returns_due    INT UNSIGNED NOT NULL DEFAULT 0,
  avg_rating     DECIMAL(3,2) DEFAULT NULL,
  response_hours DECIMAL(6,2) DEFAULT NULL,
  disputes       INT UNSIGNED NOT NULL DEFAULT 0,
  computed_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id),
  KEY idx_user_trust_score (score),
  CONSTRAINT fk_user_trust_user
    FOREIGN KEY (user_id) REFERENCES users (user_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ---------------------------------------------------------------------------
-- request_photos — what the item looked like at handover and at return.
--
-- The evidence that settles "it was already like that", which is the thing
-- that stops people lending to strangers.
-- ---------------------------------------------------------------------------
CREATE TABLE request_photos (
  photo_id    INT UNSIGNED NOT NULL AUTO_INCREMENT,
  request_id  INT UNSIGNED NOT NULL,
  stage       ENUM('handover','return') NOT NULL,
  uploaded_by INT UNSIGNED NOT NULL,
  image_path  VARCHAR(255) NOT NULL,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (photo_id),
  KEY idx_request_photos (request_id, stage),
  CONSTRAINT fk_request_photos_request
    FOREIGN KEY (request_id) REFERENCES requests (request_id) ON DELETE CASCADE,
  CONSTRAINT fk_request_photos_user
    FOREIGN KEY (uploaded_by) REFERENCES users (user_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ---------------------------------------------------------------------------
-- email_verifications — the one live verification link for a member. Only a
-- hash of the token is stored, so a copy of the database cannot verify anyone.
-- ---------------------------------------------------------------------------
CREATE TABLE email_verifications (
  user_id     INT UNSIGNED NOT NULL,
  token_hash  CHAR(64)     NOT NULL,
  expires_at  DATETIME     NOT NULL,
  created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id),
  UNIQUE KEY uq_email_verifications_token (token_hash),
  CONSTRAINT fk_email_verifications_user
    FOREIGN KEY (user_id) REFERENCES users (user_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ---------------------------------------------------------------------------
-- user_flags — repeated suspicious activity, raised automatically for an
-- administrator to look at. One open flag per member per reason.
-- ---------------------------------------------------------------------------
CREATE TABLE user_flags (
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


-- ---------------------------------------------------------------------------
-- listing_availability — the periods an owner offers a rental or loan for.
-- A rental with no periods is available on any date from today. Accepted
-- requests are the bookings; this table is only what the owner offers.
-- ---------------------------------------------------------------------------
CREATE TABLE listing_availability (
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


-- ---------------------------------------------------------------------------
-- follows — member follows member, to hear about their new listings.
-- ---------------------------------------------------------------------------
CREATE TABLE follows (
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


-- ---------------------------------------------------------------------------
-- search_history — a member's recent searches, one row per distinct query.
-- ---------------------------------------------------------------------------
CREATE TABLE search_history (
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


-- ---------------------------------------------------------------------------
-- email_outbox — emails the scheduler sends, for anything going to many
-- people at once (a new listing to every follower), so no page waits on it.
-- ---------------------------------------------------------------------------
CREATE TABLE email_outbox (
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


-- ---------------------------------------------------------------------------
-- account_suspensions — every temporary deactivation, kept after it ends, so
-- an administrator can see a member's history before deciding again.
-- ---------------------------------------------------------------------------
CREATE TABLE account_suspensions (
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


SELECT 'NexUse schema created — 21 tables.' AS status;
