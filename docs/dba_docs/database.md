# Database reference

Authoritative schema: [sql/lostandfounddb_script.sql](../../sql/lostandfounddb_script.sql). The application database is `lostandfounddb` on MariaDB/MySQL (InnoDB, utf8mb4).

This schema is a fresh development rewrite. There is no migration script for the previous eight-table version. Create a new database, run the schema script, then load the required data.

## Tables

| Table | Purpose and key fields |
| --- | --- |
| `categories` | `category_id` primary key; unique item and report category name |
| `locations` | `location_id` primary key; unique campus location name |
| `users` | Student accounts; unique `student_number`; name, optional email and phone, contact preference, password hash, registration status, reviewing admin and review timestamp, creation timestamp |
| `admins` | Administrator accounts; `admin_id` primary key; name, password hash, role (`admin`, `ac_reviewer`, or `super_admin`) |
| `student_id_images` | One student ID image per user; unique `user_id` FK; storage key and MIME type |
| `items` | Found items; category and location FKs; title, description, date/time found, status, logging admin, submitted-by text |
| `lost_reports` | Student lost reports; required `user_id`; category and location FKs; unique report code; lost-item details and status |
| `claims` | Student claims; required `user_id`; item FK; unique claim code; status, reviewing admin, review timestamp |
| `claim_evidence` | Ownership answers; claim FK, question ID 1 through 6, optional answer; unique per claim and question |
| `claim_evidence_images` | Photo proof for question 6; evidence FK, storage key, MIME type |
| `potential_matches` | Report and item FKs; final `semantic_score` from 0 to 100; unique per report and item |
| `item_images` | Found-item images; item FK, storage key, MIME type |
| `lost_report_images` | Lost-report images; report FK, storage key, MIME type |
| `claim_images` | General claim images; claim FK, storage key, MIME type |
| `settings` | Integration settings; unique key, value, updating admin, update timestamp |
| `notifications` | In-app student notifications; user FK, description, creation timestamp, `unread` or `read` status |
| `password_reset_tokens` | Single-use password reset codes; user FK, unique SHA-256 token hash, expiry, used timestamp |

## Important columns and constraints

- `users.student_number` is unique and required. `users.email` is not unique in the schema, but `UserService` rejects duplicate email addresses. A user must have an email address or a phone number.
- `users.default_contact_pref` is `email` or `sms` and defaults to `email`.
- `users.registration_status` is `pending`, `approved`, or `rejected` and defaults to `pending`. New registrations stay `pending` until an administrator or account reviewer decides. Login requires `approved`; `pending` and `rejected` accounts are refused. A rejected student can resubmit the same student number, which resets the row to `pending` and clears the previous reviewer.
- `users.reviewed_by` and `users.reviewed_at` record the account review decision. `reviewed_by` references `admins(admin_id)` and is cleared when the row is resubmitted.
- `admins.name` is not unique in the schema, but `AdminService` enforces unique names at the application level. Administrator roles are `admin`, `ac_reviewer`, and `super_admin`.
- `items.status` is `unclaimed`, `claimed`, or `archived` and defaults to `unclaimed`.
- `items.logged_by` references the administrator who recorded the item. `items.submitted_by` is free text for the person or student who handed it in.
- `lost_reports.status` is `active`, `resolved`, or `cancelled` and defaults to `active`.
- `claims.status` is `pending`, `approved`, or `rejected` and defaults to `pending`. `reviewed_by` and `reviewed_at` are set when the claim leaves `pending`.
- `claim_evidence.question_id` is limited to 1 through 6. The labels live in `ClaimEvidenceService`, not in a lookup table.
- `claim_evidence` has `UNIQUE (claim_id, question_id)`, so a student can answer each question once per claim.
- `potential_matches.semantic_score` is a `DECIMAL(5, 2)` from 0 to 100. It stores the score computed by `MatchScorer` from Cloudflare Workers AI embeddings.
- `potential_matches` has `UNIQUE (report_id, item_id)`. Repeated matching updates the existing pair instead of adding a duplicate.
- `student_id_images.user_id` is unique, so each student has one current ID image. Replacing it updates the existing row and removes the old file.
- `settings.settings_key` is unique. Secret values are masked in settings API responses.
- `password_reset_tokens.token_hash` is unique and stores only the SHA-256 hash of the six-digit code. Codes expire after 10 minutes, are marked `used_at` when consumed, and unused rows for the same user are removed when a new code is requested. The raw code is never stored.

## Relationships and deletion

| Foreign key | Target | On target deletion |
| --- | --- | --- |
| `users.reviewed_by` | `admins.admin_id` | SET NULL |
| `student_id_images.user_id` | `users.user_id` | CASCADE |
| `items.category_id` | `categories.category_id` | SET NULL |
| `items.location_id` | `locations.location_id` | SET NULL |
| `items.logged_by` | `admins.admin_id` | SET NULL |
| `lost_reports.user_id` | `users.user_id` | CASCADE |
| `lost_reports.category_id` | `categories.category_id` | SET NULL |
| `lost_reports.location_id` | `locations.location_id` | SET NULL |
| `claims.user_id` | `users.user_id` | CASCADE |
| `claims.item_id` | `items.item_id` | CASCADE |
| `claims.reviewed_by` | `admins.admin_id` | SET NULL |
| `claim_evidence.claim_id` | `claims.claim_id` | CASCADE |
| `claim_evidence_images.evidence_id` | `claim_evidence.evidence_id` | CASCADE |
| `potential_matches.report_id` | `lost_reports.lost_report_id` | CASCADE |
| `potential_matches.item_id` | `items.item_id` | CASCADE |
| `item_images.item_id` | `items.item_id` | CASCADE |
| `lost_report_images.report_id` | `lost_reports.lost_report_id` | CASCADE |
| `claim_images.claim_id` | `claims.claim_id` | CASCADE |
| `settings.updated_by` | `admins.admin_id` | SET NULL |
| `notifications.user_id` | `users.user_id` | CASCADE |
| `password_reset_tokens.user_id` | `users.user_id` | CASCADE |

Deleting a category or location sets the related item and report references to `NULL`. Deleting a user removes their reports, claims, notifications, password reset codes, and student ID metadata. Deleting an item removes its claims, images, and potential matches. Files in `storage/` are not deleted by database cascades; application services remove files for explicit image deletion and failed transactions.

## Indexes

The schema adds lookup indexes on common filters and joins:

- `users(registration_status)`
- `items(category_id)`, `items(location_id)`, `items(status)`
- `lost_reports(user_id)`, `lost_reports(status)`
- `claims(user_id)`, `claims(status)`
- `claim_evidence(claim_id)`
- `notifications(user_id)`, `notifications(status)`
- `password_reset_tokens(user_id)`, `password_reset_tokens(expires_at)`

Foreign keys and unique constraints provide the remaining relationship checks.

## Database users and application connections

| Application interface | Environment variables | Sample user | Access level |
| --- | --- | --- | --- |
| Public API | `DB_PUBLIC_USER`, `DB_PUBLIC_PASSWORD` | `lostandfound_public` | Reads shared data; inserts students, reports, claims, evidence, images, matches, notifications, and password reset codes; updates profile, student ID image metadata, report status, notification status, match score, and reset-code use; deletes potential matches and unused reset codes; calls `resubmit_registration()` for rejected accounts |
| Admin API | `DB_USER`, `DB_PASSWORD` | `lostandfound_app` | Full application table access for administrative workflows |

The public user has no access to `admins` or `settings` writes. It can read `settings`, but the public application does not expose settings routes. The admin user is broader because it manages accounts, settings, items, reports, and claims. Use the sample role script as a starting point and replace both placeholder passwords before running it as a MariaDB/MySQL administrator.

Three details keep the public user narrow without breaking student workflows:

- The public user has no direct `UPDATE` on `users.registration_status`, `users.reviewed_by`, or `users.reviewed_at`. Approval and rejection are administrative operations. A rejected student resubmits through `resubmit_registration(INT, VARCHAR, VARCHAR, VARCHAR, VARCHAR, VARCHAR, VARCHAR, OUT BOOLEAN)`, a stored procedure that only moves a row from `rejected` to `pending` while replacing the submitted profile, password, and contact preference. The procedure returns `false` via OUT parameter when the account is not `rejected`, so the service still reports a conflict.
- The public user receives column-level `SELECT` on `student_id_images (user_id, storage_key, mime_type, created_at)` rather than table-wide `SELECT`. The student ID endpoint can resolve its own image metadata, while the surrogate `student_id_image_id` used by administrative image routes stays out of the public grant. Student ID uploads update the existing row and insert only when none exists, because `INSERT ... ON DUPLICATE KEY UPDATE` makes MariaDB require `UPDATE` on every inserted column, including `user_id`.
- The public user can create, read, and consume password reset codes, but the table stores only SHA-256 hashes. The raw code exists only in the email or SMS message; the API never returns it.

`resubmit_registration()` is created by the schema script as a stored procedure and granted to the public user by the role script. The procedure runs with the privileges of its definer, so the schema script must be applied by a user that can update `users`.

Application sessions identify individual students and administrators. Database roles alone do not provide per-record authorization; the services enforce report, claim, and image ownership.

## Initialization scripts

Run these scripts in order:

1. `lostandfounddb_script.sql` creates the seventeen tables, indexes, and the `resubmit_registration()` stored procedure.
2. `lostandfounddb_necessary_data_script.sql` inserts eleven categories, twenty-eight campus locations, the first Super Administrator, and the bootstrap Account Reviewer.
3. `lostandfounddb_role_creation_sample_script.sql` creates the public and admin users and grants.
4. `lostandfounddb_demo_data_script.sql` optionally loads demonstration records.

The required-data script bootstraps these accounts:

- `Super Administrator` with password `ChangeMe123!`. It is inserted only when the `admins` table is empty.
- `Account Reviewer` with password `ReviewMe123!` and role `ac_reviewer`. It is inserted only when that name does not exist.
- `Admin User` with password `AdminPass123!` and role `admin`. It is inserted only when that name does not exist.

Change all bootstrap passwords after the first login. The Account Reviewer can list and view student accounts, open pending registrations, view student ID images, and approve or reject registrations. It cannot review claims, manage items, change settings, or manage administrators. The Admin User can manage items, review claims and lost reports, and review student registrations.

The demo script loads eight students with password `Demo123!`, found items, lost reports, claims, evidence, and potential matches. All demo students are marked `approved` and linked to the first administrator as reviewer. The script removes only records with its own `DEMO-` or `[DEMO]` markers before reloading. Match scores in the demo script are illustrative and were not produced by the matching service. The demo script does not add image records.

The schema script creates tables only. It does not create the database itself. There is no migration framework documented in the repository; changes to the schema should be applied by recreating the development database and updating the application together.

## Image storage relationship

Image metadata is stored in five tables: `student_id_images`, `item_images`, `lost_report_images`, `claim_images`, and `claim_evidence_images`. The matching file is stored under `storage/` using the folder selected by `ImageService`. `storage_key` identifies the relative path and `mime_type` determines the response content type. A database row without its file cannot be served. Backups must include both the database and the storage folder.

Student ID images are temporary review evidence. `AccountReviewService` purges the `student_id_images` row and its file after approval or rejection. `ClaimService` purges the claimant's student ID image again when a claim is approved or rejected, in case the student uploaded one after registration. Reviewers can still view the image while the registration is pending. The admin role performs the purge; the public role has no `DELETE` grant on `student_id_images`.

## Matching data

`PotentialMatchService` writes the score to `potential_matches.semantic_score`. Cloudflare Workers AI (`@cf/baai/bge-m3`) scores title, description, category, location, and date, and PHP stores a match only when the score is 60 or higher. Matching requires the model; if it is unavailable, the write returns HTTP 503 and no score is stored. See [semantic matching](semantic-matching.md) for the model, request flow, scoring math, calibration, and operations.
