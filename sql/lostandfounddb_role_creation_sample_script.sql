-- ============================================================
-- BTA-SPOT APPLICATION ROLES (SAMPLE) - MariaDB/MySQL
--
-- Run this script as a MariaDB/MySQL administrator (root or user with GRANT OPTION).
-- Replace both placeholder passwords before running it.
-- ============================================================

-- ADMIN API USER
-- Replace 'enter_your_password_here' with a strong password.
CREATE USER IF NOT EXISTS 'lostandfound_app'@'localhost' IDENTIFIED BY 'enter_your_password_here';

-- Grant full access on the application database
GRANT SELECT, INSERT, UPDATE, DELETE, EXECUTE
ON `lostandfounddb`.*
TO 'lostandfound_app'@'localhost';

-- PUBLIC API USER
-- Replace 'enter_your_password_here' with a strong password.
CREATE USER IF NOT EXISTS 'lostandfound_public'@'localhost' IDENTIFIED BY 'enter_your_password_here';

-- Public browsing, account data, and claim data.
GRANT SELECT ON `lostandfounddb`.`categories` TO 'lostandfound_public'@'localhost';
GRANT SELECT ON `lostandfounddb`.`locations` TO 'lostandfound_public'@'localhost';
GRANT SELECT ON `lostandfounddb`.`items` TO 'lostandfound_public'@'localhost';
GRANT SELECT ON `lostandfounddb`.`item_images` TO 'lostandfound_public'@'localhost';
GRANT SELECT ON `lostandfounddb`.`users` TO 'lostandfound_public'@'localhost';
GRANT SELECT ON `lostandfounddb`.`lost_reports` TO 'lostandfound_public'@'localhost';
GRANT SELECT ON `lostandfounddb`.`lost_report_images` TO 'lostandfound_public'@'localhost';
GRANT SELECT ON `lostandfounddb`.`claims` TO 'lostandfound_public'@'localhost';
GRANT SELECT ON `lostandfounddb`.`claim_images` TO 'lostandfound_public'@'localhost';
GRANT SELECT ON `lostandfounddb`.`claim_evidence` TO 'lostandfound_public'@'localhost';
GRANT SELECT ON `lostandfounddb`.`claim_evidence_images` TO 'lostandfound_public'@'localhost';
GRANT SELECT ON `lostandfounddb`.`potential_matches` TO 'lostandfound_public'@'localhost';
GRANT SELECT ON `lostandfounddb`.`notifications` TO 'lostandfound_public'@'localhost';
GRANT SELECT ON `lostandfounddb`.`settings` TO 'lostandfound_public'@'localhost';
GRANT SELECT ON `lostandfounddb`.`password_reset_tokens` TO 'lostandfound_public'@'localhost';

-- Public submissions.
GRANT INSERT ON `lostandfounddb`.`users` TO 'lostandfound_public'@'localhost';
GRANT INSERT ON `lostandfounddb`.`student_id_images` TO 'lostandfound_public'@'localhost';
GRANT INSERT ON `lostandfounddb`.`lost_reports` TO 'lostandfound_public'@'localhost';
GRANT INSERT ON `lostandfounddb`.`lost_report_images` TO 'lostandfound_public'@'localhost';
GRANT INSERT ON `lostandfounddb`.`claims` TO 'lostandfound_public'@'localhost';
GRANT INSERT ON `lostandfounddb`.`claim_images` TO 'lostandfound_public'@'localhost';
GRANT INSERT ON `lostandfounddb`.`claim_evidence` TO 'lostandfound_public'@'localhost';
GRANT INSERT ON `lostandfounddb`.`claim_evidence_images` TO 'lostandfound_public'@'localhost';
GRANT INSERT ON `lostandfounddb`.`potential_matches` TO 'lostandfound_public'@'localhost';
GRANT INSERT ON `lostandfounddb`.`notifications` TO 'lostandfound_public'@'localhost';
GRANT INSERT ON `lostandfounddb`.`password_reset_tokens` TO 'lostandfound_public'@'localhost';

-- Public updates.
--
-- registration_status, reviewed_by, and reviewed_at are intentionally absent.
-- Account approval is administrative only. Rejected students resubmit through
-- the resubmit_registration() procedure instead.
GRANT UPDATE (full_name, student_number, email, phone_number, default_contact_pref, password)
ON `lostandfounddb`.`users`
TO 'lostandfound_public'@'localhost';

-- Public read of its own student ID image metadata. This is a column-level
-- grant, not a table-wide SELECT: the surrogate key stays private to the
-- administrative interface.
GRANT SELECT (user_id, storage_key, mime_type, created_at)
ON `lostandfounddb`.`student_id_images`
TO 'lostandfound_public'@'localhost';

GRANT UPDATE (storage_key, mime_type, created_at)
ON `lostandfounddb`.`student_id_images`
TO 'lostandfound_public'@'localhost';

-- One narrow write path for rejected registrations.
GRANT EXECUTE ON PROCEDURE `lostandfounddb`.`resubmit_registration`
TO 'lostandfound_public'@'localhost';

GRANT UPDATE (status)
ON `lostandfounddb`.`lost_reports`
TO 'lostandfound_public'@'localhost';

GRANT UPDATE (status)
ON `lostandfounddb`.`notifications`
TO 'lostandfound_public'@'localhost';

GRANT UPDATE (semantic_score)
ON `lostandfounddb`.`potential_matches`
TO 'lostandfound_public'@'localhost';

-- Public removal of irrelevant potential matches.
GRANT DELETE ON `lostandfounddb`.`potential_matches`
TO 'lostandfound_public'@'localhost';

-- Password reset codes are created, read, and consumed by the public API.
-- They are single-use and expire, so the public role also needs DELETE to
-- clear older codes when a new request is made.
GRANT UPDATE (used_at)
ON `lostandfounddb`.`password_reset_tokens`
TO 'lostandfound_public'@'localhost';

GRANT DELETE ON `lostandfounddb`.`password_reset_tokens`
TO 'lostandfound_public'@'localhost';

-- Apply the grants
FLUSH PRIVILEGES;

-- Notes:
-- - If your app connects from a different host, replace 'localhost' with '%' or the specific host/IP.
-- - The public user does not have access to admins table or direct UPDATE on
--   users.registration_status, users.reviewed_by, users.reviewed_at.
--   Resubmission is done via the resubmit_registration procedure.
-- - The admin user has full access to all tables in the application database.