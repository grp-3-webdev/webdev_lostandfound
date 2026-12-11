# System architecture

BTA-SPOT is a native PHP and MariaDB/MySQL application with a single HTTP entry point, `public/index.php`. It serves both the student-facing public API and the administrative API. It does not use a PHP framework, ORM, or build step. Browser HTML, CSS, and JavaScript live under `public/`.

## High-level structure

~~~text
Browser
  |-- Portal UI: public/portal.html + public/js/bta-*.js + public/css/bta-spot.css
  |       |-- /api/public/...
  |       |-- public/index.php -> PublicController -> public database role
  |
  |-- Staff console (same portal, role-gated)
          |-- /api/admin/...
          |-- public/index.php -> AdminController -> admin database role

Controllers -> Services -> Repositories -> MariaDB
                    |             |
                    |             +-> image metadata
                    +-> ImageService -> storage/
                    +-> TextBee / EmailJS clients
                    +-> CloudflareEmbeddingClient -> Cloudflare Workers AI
                    +-> MatchScorer -> weighted 0-100 score
~~~

`public/index.php` is the only API entry point. It selects `PublicController` with the restricted public database connection for `/api/public/` paths and `AdminController` with the admin connection for `/api/admin/` paths. The controllers receive every request, call services, and return JSON or stream an image. Services hold business rules and coordinate repositories, file storage, notifications, and matching. Repositories contain prepared SQL and persistence logic.

## Main folders

| Path | Responsibility |
| --- | --- |
| `public/` | Student-facing page and the combined API entry point |
| `src/controllers/` | Route matching, session guards, JSON responses, image streaming |
| `src/services/` | Account, password reset, registration review, item, report, claim, evidence, image, settings, notification, and matching logic |
| `src/repositories/` | PDO queries for every table and lookup |
| `src/entities/` | User, Admin, Item, LostReport, Claim, and ClaimEvidence value objects |
| `src/db/` | Reads `.env` and creates the public and admin PDO connections |
| `src/integrations/` | TextBee, EmailJS, and semantic matching clients |
| `src/utils/` | Request parsing, session helpers, integration configuration, and response helpers |
| `sql/` | Schema, required data, role grants, and demonstration data |
| `storage/` | Uploaded image files grouped by image type |
| `semantic_service/` | Legacy local Python matcher (not used; Cloudflare Workers AI handles embeddings) |
| `docs/` | Design brief, ERD, and project documentation |

## Entry points and authentication

`public/index.php` loads both controller stacks and selects the matching controller and connection from the request path. `/api/admin/` uses `Connection::getAdminConnection()`; `/api/public/` uses `Connection::getPublicConnection()`.

Authentication uses PHP native sessions through `src/utils/sessionUtils.php`:

- Students register with a student number, name, contact details, password, and exactly one student ID image. The account starts as `pending` and creates no session. Login accepts an email address or student number only after approval; `pending` and `rejected` accounts get HTTP 403. Passwords use `password_hash()` and `password_verify()`.
- Password reset is code-based. `POST /api/public/auth/forgot-password` sends a single-use six-digit code through the student's preferred email or SMS channel, and `POST /api/public/auth/reset-password` consumes it. Only a SHA-256 hash is stored, codes expire after 10 minutes, and the request response does not reveal whether an account exists.
- Reviewers can view the student ID image while a registration is pending. The image is purged after approval or rejection, and again after a claim is approved or rejected.
- Administrators log in with their name and password. Admin accounts have the role `admin`, `ac_reviewer`, or `super_admin`. The `ac_reviewer` role is limited to registration review, student account viewing, and student ID images.
- Student and admin sessions use separate keys (`user`, `user_id`, `admin`, `admin_id`) so both can coexist in the same PHP session store.
- `SessionUtils::requireUser()` checks for a student session. Protected public routes then call `UserService::requireApprovedStudent()`, which re-reads the account from `users`, clears stale sessions, and rejects accounts that are no longer `approved`. `SessionUtils::requireAdmin()` protects the admin controller by default. The controller then limits `ac_reviewer` to the registration review, student list/detail, student ID image, and self-profile routes. `super_admin` is required for administrator management and settings.
- The single entry point shares PHP session storage across both route families. The namespaced keys prevent a student login from being treated as an admin login, or the reverse.

The admin self-profile route cannot change the account role. The last `super_admin` cannot be demoted, and an administrator cannot remove their own Super Admin role.

Student lost reports and claims are listed and opened by account. `GET /api/public/lost-reports` and `GET /api/public/claims` return the session account's history, while `GET /api/public/lost-reports/{id}` and `GET /api/public/claims/{id}` require ownership and return HTTP 404 for another account's record. Cancellation and potential-match routes use the report ID. `report_code` and `claim_code` remain reference values in responses but are not required by public routes.

## Request lifecycle

1. A browser loads the relevant HTML page and sends an API request to `/api/public/` or `/api/admin/`.
2. `public/index.php` loads dependencies, selects the controller from the path, and opens the matching MariaDB PDO connection.
3. The controller strips query parameters from the route path and checks session authorization for protected routes.
4. Request data is read as JSON or multipart form data. Uploaded files are passed to the relevant service.
5. The service validates fields and references, rejects future lost and found dates in Philippine time, coordinates transactions, saves image files, refreshes potential matches, and creates notifications.
6. Repositories execute prepared SQL. The controller encodes the result as JSON or streams an image with its stored MIME type.

Catalog item images require an approved student session. Lost-report, claim, and claim-evidence images require the owning student account. Student ID images are admin-only and are purged after registration review and after claim handling. Admin image routes can read all image types.

## Database model

The schema has seventeen tables:

- Accounts: `users`, `admins`, `student_id_images`, `password_reset_tokens`
- Lost and found records: `items`, `lost_reports`, `claims`, `claim_evidence`, `claim_evidence_images`
- Matching and images: `potential_matches`, `item_images`, `lost_report_images`, `claim_images`
- Configuration and messaging: `settings`, `notifications`
- Lookups: `categories`, `locations`

Found items reference one category and one location. `items.logged_by` records the administrator who logged the item; `items.submitted_by` records the student or person who handed it in. Lost reports and claims require a `user_id`, so they can only be created by an authenticated student. Claims reference the item being claimed and store the reviewing administrator and review timestamp. Claim evidence answers use application-defined question IDs 1 through 6, with a unique answer per claim and question.

Student accounts carry `registration_status` (`pending`, `approved`, or `rejected`), plus `reviewed_by` and `reviewed_at`. Registration creates a `pending` row and no session. Approval or rejection records the reviewing administrator. A rejected student can resubmit the same student number, which reuses the row, clears the review metadata, and returns it to `pending`. Resubmission runs through the `resubmit_registration()` stored procedure, so the public user never receives direct `UPDATE` access to the review columns. `AccountReviewService` owns this workflow and commits the status change together with the in-app notification; email and SMS notices run after the commit and cannot roll it back.

Potential matches are unique per report and item. `potential_matches.semantic_score` stores the score computed by `MatchScorer` from Cloudflare embeddings. Settings have unique keys. Notifications belong to a student and have an `unread` or `read` status. Password reset codes belong to a student, store only a unique SHA-256 hash, expire after 10 minutes, and are marked used when consumed.

## Image handling

`ImageService` validates and stores uploads and `ImageRepository` maps image types to their tables. Image types are:

| Type | Table | Storage folder | Access |
| --- | --- | --- | --- |
| `items` | `item_images` | `storage/items/` | Approved student, admin |
| `lost-reports` | `lost_report_images` | `storage/lost-reports/` | Owner student, admin |
| `claims` | `claim_images` | `storage/claims/` | Owner student, admin |
| `claim-evidence` | `claim_evidence_images` | `storage/claim-evidence/` | Owner student, admin |
| `student-id` | `student_id_images` | `storage/student-id/` | Account Reviewer, admin |

Uploads must be JPEG, PNG, or WebP, at most 5 MB each, and at most five images per record. Registration and student ID replacement require exactly one image. Database rows store the relative storage key and MIME type; API responses expose image URLs instead of filesystem paths. Database transactions are paired with file cleanup when a save fails.

## Claim evidence

Claim answers are stored in `claim_evidence`, one row per question. The questions are defined in `ClaimEvidenceService::QUESTIONS`:

1. Describe the item.
2. Describe its physical characteristics.
3. What was inside the item?
4. List any unique identifiers.
5. Do you have a receipt or other document? Describe it.
6. Photo proof.

A claim must include at least one text answer or a photo. Photo proof uses question ID 6 and stores files through `claim_evidence_images`. Claim creation, evidence, images, and the claim row are written in one transaction.

## Matching and the embedding boundary

The matching flow compares an active lost report with eligible unclaimed items using normalized weights:

- Title: 35%
- Description: 25%
- Category: 15%
- Location: 15%
- Date: 10%

Title and description are scored with Cloudflare Workers AI `@cf/baai/bge-m3` embeddings; category and location are exact comparisons; date uses a proximity formula. Fields that are missing on either side are excluded and the remaining weights are normalized. Pairs scoring 60 or higher are stored. Item creation checks active reports; lost-report creation checks eligible items. Updating matching fields refreshes stored matches. Marking an item claimed or archiving it removes its matches; cancelling or resolving a report removes its matches.

Embeddings come from Cloudflare Workers AI. `CloudflareEmbeddingClient` sends report and item text to `@cf/baai/bge-m3` over HTTPS in batches of up to 50 strings and returns one 1024-dimension vector per text. `MatchScorer` then computes the weighted score in PHP from those vectors, so no Python runtime, model download, or local service is required on the host. If credentials are missing or the model call fails, the client throws `SemanticMatchException`, the write returns HTTP 503, and no partial match rows are stored; PHP never substitutes a different scoring algorithm.

`semantic_service/` is a legacy local Python implementation. `src/integrations/semanticMatchClient.php` still references it, but neither is wired into matching and there is no configuration switch that selects it.

`potential_matches.semantic_score` holds the final score from the embedding-based pair comparison.

## Notifications and integration settings

In-app notifications are written for registration approval or rejection, lost-report creation and cancellation, claim submission, claim approval or rejection, and new potential matches. Registration decisions also attempt an external notice: `email` uses EmailJS and the student's email address, while `sms` uses TextBee and the student's phone number. Other notifications continue to use the same `default_contact_pref` rule. A failed provider call is logged and does not undo the review decision.

`AccountReviewService` coordinates registration decisions. Approval and rejection only work while the account is `pending`; the repository guards the update so a second reviewer cannot overwrite an earlier decision.

TextBee and EmailJS clients read settings from the database first and fall back to `.env`. Super Admins can edit these values in the staff Settings tab; non-secret fields are prefilled from the current source, while secret fields stay blank and are only overwritten when a new value is entered. The supported setting keys are:

- `textbee_api_key`
- `textbee_base_url`
- `emailjs_base_url`
- `emailjs_service_id`
- `emailjs_template_id`
- `emailjs_public_key`

API key values are masked in settings responses. The database setting takes precedence over the environment value. `CF_ACCOUNT_ID`, `CF_API_TOKEN`, and the cosine calibration values are read from `.env` only because they are not part of the editable settings set.

## Security boundaries and known limits

- Administrative routes require an admin session and role checks. Network restriction of the admin server is still recommended.
- `ac_reviewer` accounts are restricted in the controller to registration review, student account viewing, student ID images, and self-profile routes. Treat them as trusted reviewers with access to sensitive student ID evidence.
- Student ownership checks protect lost reports, claims, and their private images. Account history and detail routes verify the current account and check ownership on every request.
- Lost-report and found-item dates and times are rejected when they are later than the current time in `Asia/Manila`. Search filters do not apply this restriction.
- The public database user is restricted but still needs read access to shared lookup and account tables. Application-level guards provide the per-record ownership checks.
- Password reset is implemented with a single-use code delivered by EmailJS or TextBee. Existing PHP sessions are not revoked because there is no server-side session registry. The project does not implement CSRF tokens, request rate limiting, email verification, or multi-factor authentication.
- Student ID images are sensitive. Keep `storage/` out of the web document root and back it up with the database.
- Semantic scoring depends on Cloudflare Workers AI. If the token is missing, the daily free quota is exhausted, or Cloudflare is unreachable, matching writes fail with HTTP 503 instead of storing a different algorithm's score. Monitor it from the Super Admin system health panel.

See [semantic matching](semantic-matching.md) for the model, request flow, scoring math, calibration, performance, and operations.

See [user roles](user-roles.md), [database reference](database.md), [API reference](api.md), and [setup](setup.md) for the related details.
