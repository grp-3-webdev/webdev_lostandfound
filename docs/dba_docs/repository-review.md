# Repository review December 5, 2026

Source baseline: current working tree. This review summarizes the backend structure and identifies limitations that should remain visible in project documentation.

## Current structure

The repository now contains a fresh seventeen-table MariaDB schema and a backend organized into controllers, services, repositories, entities, integrations, and utilities. The combined entry point selects the public or admin database connection from the route path. The source includes student and administrator authentication, password reset by emailed or texted code, profile management, student ID images, lost-report and claim ownership, claim evidence, locations, in-app notifications, integration settings, image access rules, and potential matching.

The root README documents the database scripts, bootstrap administrator, database roles, environment settings, and the single local server:

- App and API: `php -S 127.0.0.1:8000 -t public public/router.php`

## Important implementation findings

### Authentication and sessions

`SessionUtils` uses PHP native sessions with separate student and admin keys. Students authenticate with an email address or student number. Administrators authenticate with a name and password. The admin controller requires an admin session for every route except login and logout. Super Admin routes protect administrator management and settings. Protected public routes call `UserService::requireApprovedStudent()`, which re-reads the account, clears stale sessions, and rejects accounts that are no longer `approved`.

The self-profile route prevents role changes. Administrator name uniqueness is enforced in `AdminService`, not by a database constraint. The last Super Admin cannot be demoted, and an administrator cannot remove their own Super Admin role.

### Public database connection

`public/index.php` chooses `getPublicConnection()` with `DB_PUBLIC_USER` and `DB_PUBLIC_PASSWORD` for `/api/public/`, and `getAdminConnection()` with `DB_USER` and `DB_PASSWORD` for `/api/admin/`. The role script grants the public role access to shared data and public submission tables, with no admin table access.

### Ownership and image access

Lost-report and claim history, detail, cancellation, matches, and claim images are checked against the signed-in student. Public owner routes use IDs, not `report_code` or `claim_code`. Catalog browsing, item images, categories, locations, and evidence questions require an approved student session. Lost-report, claim, and claim-evidence images are limited to the owning student on public routes. Student ID images are available only through the admin API while a registration is pending. Admin routes can read all image types. Student ID images are purged after registration review and after claim handling.

Lost-report and found-item dates and times are rejected when they are later than the current time in `Asia/Manila`. Phone numbers accept `09XXXXXXXXX` and `+639XXXXXXXXX` input and are stored as entered.

### Claim evidence

`ClaimEvidenceService` defines six ownership questions. Answers are stored one row per question with a unique claim and question pair. Photo proof uses question ID 6 and `claim_evidence_images`. Claim creation, evidence, images, and the claim row are saved in one transaction.

### Potential matches and notifications

`PotentialMatchService` generates candidates at or above its 60-point threshold. The score weights are title 35%, description 25%, category 15%, location 15%, and date 10%, with missing fields excluded and the remaining weights normalized. `potential_matches.semantic_score` stores the final score.

In-app notifications are created for account creation, lost-report creation and cancellation, claim submission and status changes, and potential matches. Email and SMS use the student's contact preference. Actual delivery requires working TextBee or EmailJS configuration.

The demo SQL script inserts sample potential matches directly with illustrative scores. These rows are not results calculated by the matching service.

### Semantic matching

`CloudflareEmbeddingClient` requests `@cf/baai/bge-m3` embeddings from Cloudflare Workers AI over HTTPS, batching up to 50 texts per call. `MatchScorer` combines the returned 1024-dimension vectors with category, location, and date comparisons in PHP, applies the 60-point threshold, and stores qualifying pairs. Missing credentials, timeouts, or invalid responses throw `SemanticMatchException`; the write returns HTTP 503 and stores nothing.

`semantic_service/` and `src/integrations/semanticMatchClient.php` are legacy: the local `intfloat/multilingual-e5-small` service and its `/score` client remain in the tree but are no longer called, and there is no provider switch to enable them.

### Image uploads

`ImageService` accepts JPEG, PNG, and WebP uploads, limits each image to 5 MB, and limits a record to five images. Registration and student ID replacement require exactly one image. Image bytes are stored in `storage/`; the database stores metadata and storage keys. Student ID images are purged after registration review and after claim handling. Backups must include both the database and the storage files.

## Remaining items to verify or improve

- Run the schema, required data, user, and demo scripts against MariaDB and test the main student and admin workflows end to end.
- Verify the public role grants by exercising every public endpoint with `lostandfound_public`.
- Verify TextBee and EmailJS delivery with approved test credentials and record provider responses.
- Test session behavior on the single server with browser cookies and API clients.
- Confirm filesystem permissions, backup and restore procedures, and cleanup behavior for image files.
- Add CSRF protection, request rate limiting, email verification, and session hardening before any production use.
- Verify Cloudflare Workers AI semantic matching with a valid `CF_API_TOKEN`, including the batched embed call and the HTTP 503 path when credentials are missing.
- Keep the SQL schema, API reference, frontend requests, and documentation synchronized as features change.

This review is based on source inspection and PHP syntax checks, not a fresh full runtime test. It does not certify production readiness or course activity completion.
