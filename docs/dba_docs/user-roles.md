# User roles and access model

BTA-SPOT has a single HTTP entry point with separate public and administrative route families, separate MariaDB/MySQL application connections, and individual application accounts. It uses PHP native sessions for student and administrator authentication.

## Roles

| Role | Responsibilities | Access |
| --- | --- | --- |
| Guest | Submit a student registration and use the password reset flow | Guest auth routes and registration |
| Student | Browse the found-item catalog and supporting lookups, manage profile, submit lost reports, view account report and claim history, submit claims, receive notifications | Student session routes after account approval; ownership checks on reports, claims, and images |
| Account Reviewer (`ac_reviewer`) | Review student registrations and student ID images; view all student accounts; view dashboard counts | Registration review, student list/detail, student ID images, own admin profile |
| Administrator (`admin`) | Manage found items, review lost reports and claims, review student registrations, view student accounts and ID images, view dashboard counts | Admin API routes except administrator management and settings |
| Super Administrator (`super_admin`) | All administrator work plus administrator account management and integration settings | Admin API routes plus `super_admin` routes |
| MariaDB/MySQL administrator | Create the database, run schema/data/user scripts, and maintain database users | Setup and maintenance only; not an application connection |

Students are created through registration but cannot log in until the registration is approved. The required-data SQL script inserts the first Super Administrator and a bootstrap Account Reviewer; additional administrators are created by a Super Admin.

## Registration review

1. A guest submits a registration with a unique student number, contact details, password, and exactly one student ID image. The account is stored with `registration_status = 'pending'`; no student session is created.
2. A pending account cannot log in. `POST /api/public/auth/login` returns HTTP 403 with a pending-review message.
3. An `ac_reviewer`, `admin`, or `super_admin` reviews the pending list and the student ID image, then approves or rejects the registration.
4. Approval sets `registration_status = 'approved'`, records `reviewed_by` and `reviewed_at`, and permits login. The student ID image is purged from storage and the database.
5. Rejection sets `registration_status = 'rejected'`, records the reviewer, and purges the student ID image. The student can register again with the same student number; the existing row is reset to `pending`, the password and contact details are replaced, a new student ID image is stored, and the previous review metadata is cleared.
6. Approval and rejection create an in-app notification and attempt an email or SMS notice through the student's `default_contact_pref`.
7. When a claim is approved or rejected, the claimant's student ID image is purged again if one was uploaded after registration.

## Authentication

Student accounts store a unique student number, name, optional email and phone number, a contact preference, a password hash, registration status, and the review decision. Registration requires exactly one student ID image. Login accepts an email address or student number and succeeds only for `approved` accounts. Student sessions use `user_id` and `user` keys. Protected public routes re-read the account, clear the session if the account is missing, and return HTTP 403 if the account is no longer `approved`.

A student who forgets a password can request a single-use six-digit code. The server sends it through the account's preferred contact channel, falling back to the other stored channel when needed. Only a SHA-256 hash is stored, codes expire after 10 minutes, and a successful reset invalidates all other outstanding codes for that account. The request response is the same for unknown, pending, rejected, and approved accounts.

Administrator accounts store a name, a password hash, and a role. Login uses the administrator name and password. Admin sessions use `admin_id` and `admin` keys. Administrator names are unique at the application level, even though the database does not have a unique constraint on `admins.name`.

The public and admin interfaces can run on different ports but share PHP's session storage for the same host. Namespaced session keys let a student session and an admin session coexist without being mistaken for one another.

Lost-report and found-item dates and times cannot be later than the current time in `Asia/Manila`. The API rejects a future date, and it rejects a future time when the date is today. Search filters are not subject to this rule.

## Route protection

- Catalog browsing, item images, search, categories, locations, and evidence questions require an approved student session.
- Lost-report creation, account history, report detail, cancellation, match lists, and match deletion require an approved student session. Detail, cancellation, and match routes are limited to the report owner.
- Claim creation, account claim history, claim detail, claim images, evidence images, notifications, profile changes, and student ID access require an approved student session. Claim detail and images are limited to the claim owner.
- Public routes do not accept `report_code` or `claim_code` for owner lookups. The codes remain reference values in responses.
- All admin routes require an administrator session except admin login and logout.
- Registration review routes (`GET /api/admin/registration-requests` and `PATCH /api/admin/registration-requests/approve/{id}` or `/reject/{id}`), the student list and detail routes, and student ID image streaming are available to `ac_reviewer`, `admin`, and `super_admin`.
- An `ac_reviewer` can also reach the admin self-profile and logout routes. Every other admin route, including claims, items, reports, settings, administrator management, and dashboard, returns HTTP 403 for that role.
- Administrator management and settings require `super_admin`.
- Deleting student accounts and administrator accounts requires `super_admin`. Student deletion cascades to lost reports, claims, evidence, notifications, and stored images. Administrator deletion is blocked for the current account and for the last Super Admin.
- The admin self-profile update accepts only name and password. It cannot change the account role.
- The last Super Admin cannot be demoted. An administrator cannot remove their own Super Admin role.

## Image access

| Image type | Guest | Owning student | Account Reviewer | Administrator |
| --- | --- | --- | --- | --- |
| Found-item images | Yes | Yes | No | Yes |
| Lost-report images | No | Yes | No | Yes |
| Claim images | No | Yes | No | Yes |
| Claim-evidence images | No | Yes | No | Yes |
| Student ID images | No | No through public routes | Yes | Yes |

Student ID images are sensitive administrative evidence. Reviewers can view them while a registration is pending. The images are purged from storage and the database after registration review and after claim handling. Keep `storage/` outside the web document root and do not expose filesystem paths in API responses.

## Database connections

- The public route family uses `Connection::getPublicConnection()` with `DB_PUBLIC_USER` and `DB_PUBLIC_PASSWORD`.
- The admin route family uses `Connection::getAdminConnection()` with `DB_USER` and `DB_PASSWORD`.
- The public user is limited to operations needed by student workflows. The user can read shared tables and submit reports, claims, evidence, images, matches, and notifications.
- The public user cannot update `registration_status`, `reviewed_by`, or `reviewed_at`. Approval and rejection belong to the admin role. A rejected student resubmits through the `resubmit_registration()` stored procedure, which performs only the `rejected` to `pending` reset.
- The public user reads `student_id_images` through column-level grants (`user_id`, `storage_key`, `mime_type`, `created_at`), not a table-wide `SELECT`.
- The admin user has broader access for account, settings, item, report, claim, and image management, including deleting student ID images after review.
- No application connection should use MariaDB/MySQL's built-in `root` superuser.

Database grants limit operations, but they do not identify the owner of a report or claim. Services enforce per-record ownership in addition to the database user.

## Deployment boundary

The application uses one HTTP entry point. `public/index.php` routes public requests through the restricted role and administrative requests through the broader role. Administrative authentication and role checks are required. Because the project does not include CSRF tokens, rate limiting, MFA, or enforced HTTPS, the admin routes should also be restricted to the campus private network, a VPN, or an equivalent trusted boundary. If they are exposed publicly, add HTTPS, request throttling, and CSRF protection first. Password reset uses single-use codes delivered by EmailJS or TextBee. The project does not implement email verification or multi-factor authentication.

For local demonstrations, run `php -S 127.0.0.1:8000 -t public` and use `/api/public/` and `/api/admin/` on the same origin. The single server does not create network isolation, so admin routes still need an external network boundary in deployment.

## Credential handling

Keep real database passwords and integration keys in the local `.env` file or in the admin settings table, not in Git. Do not commit `.env`, provider credentials, uploaded personal data, or database dumps. Change the bootstrap Super Administrator and Account Reviewer passwords after the first login. Run the sample role script with private passwords as a MariaDB administrator during setup.

See [setup](setup.md) for configuration, [architecture](architecture.md) for request flow, and [database reference](database.md) for roles and constraints.
