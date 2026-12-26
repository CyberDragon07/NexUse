-- NexUse — migration 004: quantity, for selling or giving away several of one item.
--
-- A member with twenty identical items lists them once, with a quantity,
-- rather than twenty times. A request asks for some of them.
--
-- Run:  mysql -u nexuse_app -p nexuse < database\migrations\004_quantity.sql
--
-- What it adds
--   listings.quantity  how many the owner still has to hand over. Sales and
--                      donations only; rentals and loans are always 1, since
--                      each unit would need its own booking calendar.
--   requests.quantity  how many this request asks for.
--
-- Accepting a request holds its units; completing it takes them off
-- listings.quantity; cancelling it lets them go. A listing is reserved when
-- every unit is held, and completed when none are left.

USE nexuse;

ALTER TABLE listings
  ADD COLUMN quantity INT UNSIGNED NOT NULL DEFAULT 1 AFTER price;

ALTER TABLE requests
  ADD COLUMN quantity INT UNSIGNED NOT NULL DEFAULT 1 AFTER request_type;
