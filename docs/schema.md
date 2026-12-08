# Database schema (BTA-SPOT)

This file summarizes the current MariaDB/MySQL schema used by BTA-SPOT. The authoritative SQL is [`sql/lostandfounddb_script.sql`](../sql/lostandfounddb_script.sql).

## Overview

- Database: the database named by `DB_NAME` in `.env`
- Engine: MariaDB/MySQL (InnoDB, utf8mb4)
- Total tables: 17
- This is a fresh development schema (not a migration from the older 8-table version).

## Initialization order

Run scripts in order:

1. `sql/lostandfounddb_script.sql` creates tables, indexes, and the `resubmit_registration` stored procedure.
2. `sql/lostandfounddb_necessary_data_script.sql` inserts required categories, locations, the bootstrap Super Administrator, and the bootstrap Account Reviewer.
3. `sql/lostandfounddb_role_creation_sample_script.sql` creates app users and grants (run as a MariaDB/MySQL admin; replace placeholder passwords).
4. `sql/lostandfounddb_demo_data_script.sql` optional demo data.

## Tables

### categories
- `category_id` INT AUTO_INCREMENT PRIMARY KEY
- `name` VARCHAR(100) NOT NULL

### locations
- `location_id` INT AUTO_INCREMENT PRIMARY KEY
- `name` VARCHAR(255) NOT NULL UNIQUE

### users
- `user_id` INT AUTO_INCREMENT PRIMARY KEY
- `full_name` VARCHAR(150) NOT NULL
- `student_number` VARCHAR(50) NOT NULL UNIQUE
- `email` VARCHAR(150) NULL
- `phone_number` VARCHAR(50) NULL (accepts `09XXXXXXXXX` or `+639XXXXXXXXX`; stored as entered)
- `default_contact_pref` VARCHAR(10) NOT NULL DEFAULT `'email'` CHECK (`email` or `sms`)
- `password` VARCHAR(255) NOT NULL (hash)
- `registration_status` VARCHAR(20) NOT NULL DEFAULT `'pending'` CHECK (`pending`, `approved`, `rejected`)
- `reviewed_by` INT NULL REFERENCES `admins(admin_id)` ON DELETE SET NULL
- `reviewed_at` TIMESTAMP NULL
- `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
- CHECK: `email` IS NOT NULL OR `phone_number` IS NOT NULL

### admins
- `admin_id` INT AUTO_INCREMENT PRIMARY KEY
- `name` VARCHAR(150) NOT NULL
- `password` VARCHAR(255) NOT NULL (hash)
- `role` VARCHAR(50) NOT NULL DEFAULT `'admin'` CHECK (`admin`, `ac_reviewer`, or `super_admin`)
- `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP

### student_id_images
- `student_id_image_id` INT AUTO_INCREMENT PRIMARY KEY
- `user_id` INT NOT NULL UNIQUE REFERENCES `users(user_id)` ON DELETE CASCADE
- `storage_key` VARCHAR(100) NOT NULL
- `mime_type` VARCHAR(50) NOT NULL
- `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP

### items
- `item_id` INT AUTO_INCREMENT PRIMARY KEY
- `category_id` INT NULL REFERENCES `categories(category_id)` ON DELETE SET NULL
- `location_id` INT NULL REFERENCES `locations(location_id)` ON DELETE SET NULL
- `title` VARCHAR(255) NOT NULL
- `description` TEXT NULL
- `date_found` DATE NULL (application rejects dates later than today in `Asia/Manila`)
- `time_found` TIME NULL (application rejects a later time when the date is today)
- `status` VARCHAR(50) DEFAULT `'unclaimed'` CHECK (`unclaimed`, `claimed`, `archived`)
- `logged_by` INT NULL REFERENCES `admins(admin_id)` ON DELETE SET NULL
- `submitted_by` VARCHAR(150) NULL
- `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP

### lost_reports
- `lost_report_id` INT AUTO_INCREMENT PRIMARY KEY
- `user_id` INT NOT NULL REFERENCES `users(user_id)` ON DELETE CASCADE
- `category_id` INT NULL REFERENCES `categories(category_id)` ON DELETE SET NULL
- `location_id` INT NULL REFERENCES `locations(location_id)` ON DELETE SET NULL
- `report_code` VARCHAR(50) NOT NULL UNIQUE (reference value; public owner routes use `lost_report_id`)
- `title` VARCHAR(255) NOT NULL
- `description` TEXT NULL
- `date_lost` DATE NULL (application rejects dates later than today in `Asia/Manila`)
- `time_lost` TIME NULL (application rejects a later time when the date is today)
- `status` VARCHAR(50) DEFAULT `'active'` CHECK (`active`, `resolved`, `cancelled`)
- `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP

### claims
- `claim_id` INT AUTO_INCREMENT PRIMARY KEY
- `user_id` INT NOT NULL REFERENCES `users(user_id)` ON DELETE CASCADE
- `item_id` INT NULL REFERENCES `items(item_id)` ON DELETE CASCADE
- `claim_code` VARCHAR(50) NOT NULL UNIQUE (reference value; public owner routes use `claim_id`)
- `status` VARCHAR(50) DEFAULT `'pending'` CHECK (`pending`, `approved`, `rejected`)
- `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
- `reviewed_by` INT NULL REFERENCES `admins(admin_id)` ON DELETE SET NULL
- `reviewed_at` TIMESTAMP NULL

### claim_evidence
- `evidence_id` INT AUTO_INCREMENT PRIMARY KEY
- `claim_id` INT NOT NULL REFERENCES `claims(claim_id)` ON DELETE CASCADE
- `question_id` INT NOT NULL CHECK (`question_id` BETWEEN 1 AND 6)
- `answer` TEXT NULL
- UNIQUE (`claim_id`, `question_id`)

### claim_evidence_images
- `ev_image_id` INT AUTO_INCREMENT PRIMARY KEY
- `evidence_id` INT NOT NULL REFERENCES `claim_evidence(evidence_id)` ON DELETE CASCADE
- `storage_key` VARCHAR(100) NOT NULL
- `mime_type` VARCHAR(50) NOT NULL
- `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP

### potential_matches
- `match_id` INT AUTO_INCREMENT PRIMARY KEY
- `report_id` INT NOT NULL REFERENCES `lost_reports(lost_report_id)` ON DELETE CASCADE
- `item_id` INT NOT NULL REFERENCES `items(item_id)` ON DELETE CASCADE
- `semantic_score` DECIMAL(5,2) NOT NULL DEFAULT 0 CHECK (`semantic_score` BETWEEN 0 AND 100)
- `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
- UNIQUE (`report_id`, `item_id`)

### item_images
- `item_image_id` INT AUTO_INCREMENT PRIMARY KEY
- `item_id` INT NOT NULL REFERENCES `items(item_id)` ON DELETE CASCADE
- `storage_key` VARCHAR(100) NOT NULL
- `mime_type` VARCHAR(50) NOT NULL
- `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP

### lost_report_images
- `lost_report_image_id` INT AUTO_INCREMENT PRIMARY KEY
- `report_id` INT NOT NULL REFERENCES `lost_reports(lost_report_id)` ON DELETE CASCADE
- `storage_key` VARCHAR(100) NOT NULL
- `mime_type` VARCHAR(50) NOT NULL
- `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP

### claim_images
- `claim_image_id` INT AUTO_INCREMENT PRIMARY KEY
- `claim_id` INT NOT NULL REFERENCES `claims(claim_id)` ON DELETE CASCADE
- `storage_key` VARCHAR(100) NOT NULL
- `mime_type` VARCHAR(50) NOT NULL
- `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP

### settings
- `settings_id` INT AUTO_INCREMENT PRIMARY KEY
- `settings_key` VARCHAR(100) NOT NULL UNIQUE
- `settings_val` TEXT NULL
- `updated_by` INT NULL REFERENCES `admins(admin_id)` ON DELETE SET NULL
- `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP

### notifications
- `notification_id` INT AUTO_INCREMENT PRIMARY KEY
- `user_id` INT NOT NULL REFERENCES `users(user_id)` ON DELETE CASCADE
- `description` TEXT NOT NULL
- `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
- `status` VARCHAR(20) NOT NULL DEFAULT `'unread'` CHECK (`unread`, `read`)

### password_reset_tokens
- `password_reset_token_id` INT AUTO_INCREMENT PRIMARY KEY
- `user_id` INT NOT NULL REFERENCES `users(user_id)` ON DELETE CASCADE
- `token_hash` VARCHAR(64) NOT NULL UNIQUE (SHA-256 of the six-digit code; raw codes are never stored)
- `expires_at` TIMESTAMP NOT NULL (10 minutes after creation)
- `used_at` TIMESTAMP NULL (single-use marker)
- `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP

## Indexes (from script)

- `idx_users_registration_status` (users.registration_status)
- `idx_items_category` (items.category_id)
- `idx_items_location` (items.location_id)
- `idx_items_status` (items.status)
- `idx_lost_reports_user` (lost_reports.user_id)
- `idx_lost_reports_status` (lost_reports.status)
- `idx_claims_user` (claims.user_id)
- `idx_claims_status` (claims.status)
- `idx_claim_evidence_claim` (claim_evidence.claim_id)
- `idx_notifications_user` (notifications.user_id)
- `idx_notifications_status` (notifications.status)
- `idx_password_reset_tokens_user` (password_reset_tokens.user_id)
- `idx_password_reset_tokens_expires` (password_reset_tokens.expires_at)

## Stored Procedures (from script)

- `resubmit_registration(p_user_id, p_full_name, p_student_number, p_email, p_phone_number, p_default_contact_pref, p_password, OUT p_resubmitted)` returns `BOOLEAN` via OUT parameter. Moves a `rejected` account back to `pending`, replaces the submitted profile, and clears `reviewed_by` / `reviewed_at`. Returns `false` when the row is not `rejected`. The public user gets `EXECUTE` on this procedure instead of direct `UPDATE` on the review columns.

## Notes

- File uploads are stored in `storage/` (not in the database). DB rows store `storage_key` + `mime_type`.
- `student_id_images` rows are purged after registration approval or rejection, and after claim approval or rejection.
- `potential_matches.semantic_score` is the final score used by the app (0-100).
- `password_reset_tokens` stores only SHA-256 hashes, expires six-digit codes after 10 minutes, marks them used once, and removes older unused codes when a new request is made.
- Role/password values in the sample role script are placeholders and must be replaced before running.

## Verification (quick)

- Schema contains 17 `CREATE TABLE` statements: `grep -n "^CREATE TABLE" sql/lostandfounddb_script.sql`
- Required data inserts categories, locations, a bootstrap Super Admin (`ChangeMe123!`, inserted only when `admins` is empty), and an Account Reviewer (`ReviewMe123!`).
- Demo script is safe to re-run in a demo DB because it removes only its own demo records first. It marks all `DEMO-` students as `approved` with review metadata.
