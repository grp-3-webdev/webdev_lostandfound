# API reference

The API is implemented in `src/controllers/publicController.php` and `src/controllers/adminController.php`, with business logic in `src/services/`. Both controllers match HTTP methods and paths, remove query strings before route matching, and return JSON unless an image route streams a file.

Local base URL:

- API: `http://127.0.0.1:8000`

Both route families are served by `public/index.php`. Public routes use `/api/public/` and the restricted public database role; admin routes use `/api/admin/` and the admin database role.

Most endpoints that create or update records accept JSON. Multipart form data is required for image uploads. Public and admin sessions are separate keys in the same PHP session store.

Student ID images are available to reviewers while a registration is pending. The image is deleted from storage and the database after the registration is approved or rejected, and again after a claim is approved or rejected. `GET /api/public/auth/student-id` returns HTTP 404 once the image has been purged.

Every protected public route re-checks the student session against the `users` table. A missing account returns HTTP 401 and clears the session. An account that is no longer `approved` returns HTTP 403 and also clears the session. Owner checks then run against the resolved account, so a valid session cannot read another student's report or claim.

## Public API

| Method | Path | Access | Purpose |
| --- | --- | --- | --- |
| POST | `/api/public/auth/register` | Guest | Submit a student registration with one student ID image; the account waits for review |
| POST | `/api/public/auth/forgot-password` | Guest | Send a single-use password reset code through the student's email or SMS channel |
| POST | `/api/public/auth/reset-password` | Guest | Set a new password with a valid reset code |
| POST | `/api/public/auth/login` | Guest | Log in an approved student with `identifier` (email or student number) and `password` |
| POST | `/api/public/auth/logout` | Student session | Clear the student session |
| GET | `/api/public/auth/me` | Student | Return the current student profile |
| PATCH | `/api/public/auth/profile` | Student | Update name, student number, contact details, contact preference, or password |
| POST | `/api/public/auth/student-id` | Student | Upload or replace the student ID image |
| GET | `/api/public/auth/student-id` | Student | Stream the current student's ID image |
| GET | `/api/public/items` | Student | List unclaimed found items |
| GET | `/api/public/items/search` | Student | Search or filter unclaimed found items |
| GET | `/api/public/items/images/{imageId}` | Student | Stream a found-item image |
| GET | `/api/public/categories` | Student | List categories |
| GET | `/api/public/categories/{id}` | Student | Retrieve one category |
| GET | `/api/public/locations` | Student | List locations |
| GET | `/api/public/locations/{id}` | Student | Retrieve one location |
| POST | `/api/public/lost-reports/add` | Student | Create a lost report, optionally with images |
| GET | `/api/public/lost-reports` | Student | List the current account's lost-report history |
| GET | `/api/public/lost-reports/{id}` | Student owner | Retrieve one owned report |
| PATCH | `/api/public/lost-reports/{id}/cancel` | Student owner | Cancel an owned active report |
| GET | `/api/public/lost-reports/{id}/matches` | Student owner | List potential matches for an owned report |
| DELETE | `/api/public/lost-reports/{id}/matches/{matchId}` | Student owner | Remove a match from an owned report |
| GET | `/api/public/lost-reports/images/{imageId}` | Student owner | Stream a lost-report image |
| GET | `/api/public/claims/evidence-questions` | Student | List the six ownership questions |
| GET | `/api/public/claims` | Student | List the current account's claim history |
| POST | `/api/public/claims/add` | Student | Create a claim with evidence and optional images |
| GET | `/api/public/claims/{id}` | Student owner | Retrieve one owned claim and its evidence |
| GET | `/api/public/claims/images/{imageId}` | Student owner | Stream a claim image |
| GET | `/api/public/claims/evidence-images/{imageId}` | Student owner | Stream a claim-evidence image |
| GET | `/api/public/notifications` | Student | List notifications; optional `status=unread` or `status=read` |
| GET | `/api/public/notifications/unread-count` | Student | Return the unread notification count |
| PATCH | `/api/public/notifications/read-all` | Student | Mark every notification as read |
| PATCH | `/api/public/notifications/read/{notificationId}` | Student owner | Mark one notification as read |

### Registration and login shapes

`POST /api/public/auth/register` is multipart form data:

| Field | Required | Notes |
| --- | --- | --- |
| `full_name` | Yes | Maximum 150 characters |
| `student_number` | Yes | Maximum 50 characters; unique |
| `email` | Conditional | Required when `default_contact_pref` is `email` |
| `phone_number` | Conditional | Required when `default_contact_pref` is `sms` |
| `default_contact_pref` | No | `email` or `sms`; defaults to `email` |
| `password` | Yes | At least 8 characters |
| `confirm_password` | No | Must match `password` when supplied |
| `student_id` or `student_id_image` | Yes | Exactly one JPEG, PNG, or WebP file |

At least one contact channel is required. The registration creates a `pending` account and returns HTTP 201 without a student session. Duplicate student numbers that are `pending` or `approved` and duplicate email addresses return HTTP 409.

`phone_number` accepts the local Philippine mobile format (`09XXXXXXXXX`, for example `09170000101`) or the E.164 format (`+639XXXXXXXXX`, for example `+639170000101`). Digits, `+`, and hyphens are accepted, and the value is stored as entered. Use the same format when updating a profile and when providing contact details for a lost report.

If the same student number belongs to a `rejected` registration, the request replaces that row instead of creating a new one. The row returns to `pending`, the password and contact details are updated, the previous student ID file is replaced, and `reviewed_by` and `reviewed_at` are cleared.

`POST /api/public/auth/login` accepts JSON:

~~~json
{
  "identifier": "student@example.com",
  "password": "Password123!"
}
~~~

`identifier` can be an email address or student number. The response omits the password hash. Only `approved` accounts can log in:

- `pending` returns HTTP 403 with a message that the registration is still under review.
- `rejected` returns HTTP 403 and tells the student they may register again.
- Any other non-approved status is refused.

Successful login regenerates the session ID and stores the student session.

### Password reset

`POST /api/public/auth/forgot-password` accepts JSON:

~~~json
{
  "identifier": "student@example.com"
}
~~~

`identifier` can be an email address or student number. For an `approved` account, the server creates a random single-use six-digit code, stores only its SHA-256 hash in `password_reset_tokens`, and sends the code through `default_contact_pref`. If the preferred channel is unavailable, it tries the other stored contact channel. Codes expire after 10 minutes, and a new request invalidates older unused codes for the same account.

Unknown, pending, rejected, and approved identifiers all get HTTP 200 with the same message, so the route cannot be used to enumerate students. Pending and rejected accounts do not receive a code, and a missing `identifier` returns HTTP 400.

`POST /api/public/auth/reset-password` accepts JSON:

~~~json
{
  "token": "the code from the email or SMS message",
  "password": "NewPassword123!",
  "confirm_password": "NewPassword123!"
}
~~~

`token` is the code from the message; `code` is accepted as an alias. The new password must be at least 8 characters. `confirm_password` is optional but must match when supplied. A valid code can be used once. Success returns HTTP 200 and does not create a session, so the student logs in again with the new password. Missing, expired, already-used, or non-approved account codes return HTTP 400 with `Invalid or expired password reset code.`

Existing PHP sessions are not revoked by a password reset because the application does not maintain a server-side session registry. Request rate limiting is also not implemented, so a public deployment should add throttling in front of both password reset routes.

### Lost reports

`POST /api/public/lost-reports/add` accepts multipart or form data. Required fields are `category_id`, `location_id`, `title`, `description`, `date_lost`, and `time_lost`. `images` is an optional set of up to five images. The server generates `report_code` and takes `user_id` from the session.

`date_lost` and `time_lost` cannot be in the future. The check uses Philippine time (`Asia/Manila`). A date later than today returns HTTP 400. When the date is today, a time later than the current Philippine time also returns HTTP 400. Past dates and times are accepted.

`GET /api/public/lost-reports` returns the account's full lost-report history, including active, resolved, and cancelled reports. `GET /api/public/lost-reports/{id}` returns one owned report. The report ID must belong to the session account; another account's report returns HTTP 404.

`PATCH /api/public/lost-reports/{id}/cancel` cancels an owned active report. The request takes no body. The report ID must belong to the session account.

`GET /api/public/lost-reports/{id}/matches` lists potential matches for an owned report. `DELETE /api/public/lost-reports/{id}/matches/{matchId}` removes one match from that report. Both routes check report ownership and return HTTP 404 for another account's report. `report_code` stays in responses as a reference value only; public routes do not accept it.

### Claims and evidence

`POST /api/public/claims/add` accepts `item_id` plus one or both evidence inputs:

- `evidence`: a JSON array or a JSON string containing objects with `question_id` and `answer`. Question IDs are 1 through 6. Each question may appear once. Answers up to 2000 characters. Question 6 may have a null answer when a photo is attached.
- `evidence_images`: one or more photo-proof files for question 6.
- `images`: optional general claim images.

The claim must be for an unclaimed item. A student cannot create a second pending claim for the same item. The server generates `claim_code` and takes `user_id` from the session. Claim row, answers, and images are saved in one transaction.

Example evidence array:

~~~json
[
  { "question_id": 1, "answer": "Black leather wallet." },
  { "question_id": 3, "answer": "Student ID and two cards." }
]
~~~

`GET /api/public/claims` returns the account's full claim history with every status. `GET /api/public/claims/{id}` returns one owned claim, its evidence, and the claimed item. Another account's claim returns HTTP 404. `claim_code` stays in responses as a reference value only; public routes do not accept it.

## Admin API

Every admin route requires an administrator session except `POST /api/admin/auth/login` and `POST /api/admin/auth/logout`. Administrator management and settings require the `super_admin` role. The `ac_reviewer` role is limited to registration review, student account viewing, student ID images, and its own profile; other admin routes return HTTP 403.

| Method | Path | Role | Purpose |
| --- | --- | --- | --- |
| POST | `/api/admin/auth/login` | Guest | Log in with `name` and `password` |
| POST | `/api/admin/auth/logout` | Any | Clear the admin session |
| GET | `/api/admin/auth/me` | Any admin | Return the current administrator |
| PATCH | `/api/admin/auth/profile` | Any admin | Update own name or password; role changes are blocked |
| GET | `/api/admin/dashboard` | Admin, Super Admin | Pending claims, active reports, unclaimed items, pending registrations, and totals |
| GET | `/api/admin/admins` | Admin, Super Admin | List administrators |
| POST | `/api/admin/admins/add` | Super Admin | Create an administrator with role `admin`, `ac_reviewer`, or `super_admin` |
| PATCH | `/api/admin/admins/update/{id}` | Super Admin | Update name, password, or role |
| DELETE | `/api/admin/admins/{id}` | Super Admin | Delete an administrator; blocks self-deletion and removing the last Super Admin |
| GET | `/api/admin/settings` | Super Admin | List integration settings with masked secrets |
| PATCH | `/api/admin/settings` | Super Admin | Update integration settings |
| GET | `/api/admin/registration-requests` | Reviewer, Admin, Super Admin | List student registrations with `pending` status |
| PATCH | `/api/admin/registration-requests/approve/{userId}` | Reviewer, Admin, Super Admin | Approve a pending registration |
| PATCH | `/api/admin/registration-requests/reject/{userId}` | Reviewer, Admin, Super Admin | Reject a pending registration |
| GET | `/api/admin/users` | Reviewer, Admin, Super Admin | List student accounts |
| GET | `/api/admin/users/{id}` | Reviewer, Admin, Super Admin | Retrieve a student, registration status, review metadata, and student ID image |
| DELETE | `/api/admin/users/{id}` | Super Admin | Delete a student account and its related records and stored images |
| GET | `/api/admin/student-ids/images/{imageId}` | Reviewer, Admin, Super Admin | Stream a student ID image |
| GET | `/api/admin/items` | Admin | List all found items |
| GET | `/api/admin/items/{id}` | Admin | Retrieve one item |
| POST | `/api/admin/items/add` | Admin | Create a found item with optional images |
| PATCH | `/api/admin/items/update/{id}` | Admin | Update item fields or status |
| POST | `/api/admin/items/{id}/images` | Admin | Add images to an item |
| DELETE | `/api/admin/items/{id}/images/{imageId}` | Admin | Delete an item image |
| GET | `/api/admin/items/images/{imageId}` | Admin | Stream an item image |
| GET | `/api/admin/lost-reports` | Admin | List all lost reports |
| GET | `/api/admin/lost-reports/{id}` | Admin | Retrieve one lost report |
| GET | `/api/admin/lost-reports/matches/{reportCode}` | Admin | List potential matches for a report |
| PATCH | `/api/admin/lost-reports/update/{id}` | Admin | Update report fields or status |
| GET | `/api/admin/lost-reports/images/{imageId}` | Admin | Stream a lost-report image |
| GET | `/api/admin/claims` | Admin | List all claims |
| GET | `/api/admin/claims/{id}` | Admin | Retrieve one claim and its evidence |
| PATCH | `/api/admin/claims/update/{id}` | Admin | Approve, reject, or reset a claim |
| GET | `/api/admin/claims/images/{imageId}` | Admin | Stream a claim image |
| GET | `/api/admin/claim-evidence/images/{imageId}` | Admin | Stream a claim-evidence image |
| GET | `/api/admin/categories` | Admin | List categories |
| GET | `/api/admin/categories/{id}` | Admin | Retrieve one category |
| GET | `/api/admin/locations` | Admin | List locations |
| POST | `/api/admin/locations/add` | Admin | Create a location |
| GET | `/api/admin/locations/{id}` | Admin | Retrieve one location |
| GET | `/api/admin/sms/stats` | Admin | TextBee gateway statistics |
| GET | `/api/admin/sms/devices` | Admin | TextBee gateway devices |
| GET | `/api/admin/system-health` | Super Admin | Email, SMS, and semantic service status |
| GET | `/api/admin/test` | Admin | Basic admin API response check |

### Admin authentication

`POST /api/admin/auth/login` accepts:

~~~json
{
  "name": "Super Administrator",
  "password": "ChangeMe123!"
}
~~~

Administrator names are unique at the application level. The last Super Admin cannot be demoted. An administrator cannot remove their own Super Admin role through the self-profile route.

The bootstrap accounts are `Super Administrator` (`ChangeMe123!`, role `super_admin`) and `Account Reviewer` (`ReviewMe123!`, role `ac_reviewer`). Change both passwords after the first login.

### Registration review

`GET /api/admin/registration-requests` returns every `pending` student registration, ordered by creation time:

~~~json
[
  {
    "user_id": 9,
    "full_name": "Review One",
    "student_number": "REV-2026-001",
    "email": "review.one@example.com",
    "phone_number": "09170000101",
    "default_contact_pref": "email",
    "registration_status": "pending",
    "reviewed_by": null,
    "reviewed_at": null,
    "created_at": "2026-12-03 17:53:33.358837"
  }
]
~~~

`GET /api/admin/users/{id}` adds `student_id_image` with `student_id_image_id`, `mime_type`, `created_at`, and the admin image URL.

`PATCH /api/admin/registration-requests/approve/{userId}` and `PATCH /api/admin/registration-requests/reject/{userId}` take no body. They only act on a `pending` registration; an already-reviewed account returns HTTP 409. The response contains the updated student and sets `registration_status`, `reviewed_by`, and `reviewed_at`.

Approval and rejection write an in-app notification and attempt an external notice through `default_contact_pref`:

- `email` uses EmailJS and `users.email`.
- `sms` uses TextBee and `users.phone_number`.

A rejected student can submit `/api/public/auth/register` again with the same student number. The existing row is reused and reset to `pending`.

### Settings

`GET /api/admin/settings` returns entries with `key`, masked `value`, `is_set`, `is_secret`, `source` (`database`, `environment`, or `unset`), `updated_by`, and `updated_at`. Supported keys:

- `textbee_api_key`
- `textbee_base_url`
- `emailjs_base_url`
- `emailjs_service_id`
- `emailjs_template_id`
- `emailjs_public_key`

`PATCH /api/admin/settings` accepts either a flat object or `{ "settings": { ... } }`. Set a value to an empty string or `null` to remove the database override and fall back to `.env`. Database values take precedence over environment values. API keys are masked in responses.

### Item and report field rules

Item status is `unclaimed`, `claimed`, or `archived`. Report status is `active`, `resolved`, or `cancelled`. Claim status is `pending`, `approved`, or `rejected`. Updating a claim to approved marks its item as claimed and removes the item's potential matches. Updating a claim away from `pending` records `reviewed_by` and `reviewed_at`.

Changing item or report fields that participate in matching refreshes stored matches. Changing an item to claimed or archived removes its matches. Changing a report to resolved or cancelled removes its matches.

## Request and response behavior

- Route matching runs on the URL path without its query string. The item-search route parses query parameters as filters.
- Services validate required fields, category and location references, dates and times, statuses, contact preferences, and ownership.
- Lost-report and found-item dates and times cannot be later than the current Philippine time. Search filters still accept future dates for querying.
- Missing records return JSON with HTTP 404. Validation errors use HTTP 400, missing sessions use 401, role failures use 403, and duplicate student numbers, emails, admin names, pending claims, or already-reviewed registrations use 409.
- Student login returns HTTP 403 for `pending` and `rejected` accounts. Every protected public route re-checks that the session account still exists and is `approved`; a stale session is cleared and returns 401 or 403. `ac_reviewer` requests to non-review admin routes return HTTP 403.
- Successful creates use HTTP 201 where the service sets it. Other successful writes generally return a message and the updated record or count.
- Image uploads accept JPEG, PNG, and WebP, at most 5 MB per file. A record supports up to five images. Student registration and replacement require exactly one student ID image.
- Image responses set the stored MIME type, content length, `X-Content-Type-Options: nosniff`, and cache headers. Student ID, lost-report, claim, and evidence images are private; item images are public.
- In-app notifications are created for registration approval or rejection, report creation and cancellation, claim submission and review, and new potential matches. Registration approval and rejection also attempt email or SMS using the student's contact preference. Provider delivery requires TextBee or EmailJS configuration.
- Semantic matching is required. The PHP client defaults to the local multilingual-e5-small service and checks `GET /health` before a matching pass. If the service is unreachable or returns invalid data, matching writes return HTTP 503 instead of using a rule-based score.

## Source files

- Controllers: `src/controllers/publicController.php`, `src/controllers/adminController.php`
- Services: `src/services/`
- Repositories: `src/repositories/`
- Session guards: `src/utils/sessionUtils.php`
- Request parsing and validation: `src/utils/requestUtils.php`
- Integration settings: `src/utils/integrationConfig.php`, `src/services/settingService.php`
- Entry points: `public/index.php`

Check the controller and service source before relying on an undocumented response field or exact validation message.
