# Local setup

Follow the root [README](../../README.md) for the installation walkthrough; this page adds implementation notes and troubleshooting.

## Requirements

- Git
- PHP 8.0 or later
- MariaDB/MySQL 8.0+
- PHP extensions: `pdo_mysql`, `curl`, `fileinfo`, and `session`
- A database client such as DBeaver, MySQL Workbench, or the mysql CLI
- A browser; Postman or another HTTP client is useful for API checks
- Python 3.12 and `uv` only if you run the semantic matching service

All database steps in this guide work with both MariaDB and MySQL.

TextBee and EmailJS credentials are optional for local browsing and database-backed workflows. They are required for actual provider notifications.

Check the PHP CLI installation:

~~~bash
php -v
php --ini
php -m
~~~

Make sure the required extensions are enabled in the active CLI `php.ini`.

## Clone and initialize

~~~bash
git clone https://github.com/grp05-dba/grp05_lostandfound.git
cd grp05_lostandfound
~~~

Create the database `lostandfounddb`, then run the SQL files in this order:

1. `sql/lostandfounddb_script.sql` creates the seventeen tables, indexes, and the `resubmit_registration` stored procedure.
2. `sql/lostandfounddb_necessary_data_script.sql` inserts categories, locations, the first Super Administrator, and the bootstrap Account Reviewer.
3. `sql/lostandfounddb_role_creation_sample_script.sql` creates the public and admin users. Replace both placeholder passwords before running it as a MariaDB/MySQL administrator.
4. `sql/lostandfounddb_demo_data_script.sql` optionally loads demonstration records.

The schema is a fresh development initializer, not a migration from the older eight-table schema. See [schema.md](../schema.md) for a field-level summary. Use a disposable database for demonstrations and testing.

The required-data script bootstraps these administrator accounts:

- `Super Administrator` with password `ChangeMe123!`, inserted only when the `admins` table is empty.
- `Account Reviewer` with password `ReviewMe123!` and role `ac_reviewer`, inserted only when that name does not exist.
- `Admin User` with password `AdminPass123!` and role `admin`, inserted only when that name does not exist.

Log in and change all passwords after setup. The Account Reviewer can review student registrations, view student accounts, and view student ID images, but cannot review claims, manage items, change settings, or manage administrators. The Admin User can manage items, review claims and lost reports, and review student registrations.

Student registration now creates a `pending` account. A registration cannot log in until an `ac_reviewer`, `admin`, or `super_admin` approves it. The demo script marks its eight `DEMO-` students `approved` and gives them password `Demo123!`. Demo match scores are illustrative and are not produced by the semantic matcher.

## Configure .env

Copy `.env.example` to `.env` in the repository root. The application reads it with PHP `parse_ini_file()`, so use INI-style key/value lines.

~~~bash
cp .env.example .env
~~~

Set the MariaDB/MySQL host, port, and database name, then configure the two application database users:

| Variables | Sample user | Used by |
| --- | --- | --- |
| `DB_PUBLIC_USER`, `DB_PUBLIC_PASSWORD` | `lostandfound_public` | Public API |
| `DB_USER`, `DB_PASSWORD` | `lostandfound_app` | Admin API |

Use the same passwords entered in the role-creation SQL script. Do not use MariaDB/MySQL's built-in `root` superuser for application connections.

TextBee and EmailJS settings are optional. You can leave provider credentials as placeholders in `.env`, or set them through the admin settings page after logging in. Database settings take precedence over `.env` values.

The semantic matching service is required for potential-match detection. Create its environment and start it in a second terminal:

~~~bash
uv venv --python 3.12 semantic_service/.venv
uv pip install --index-strategy unsafe-best-match --python semantic_service/.venv/bin/python -r semantic_service/requirements.txt
semantic_service/.venv/bin/python semantic_service/main.py
~~~

The PHP client uses this address by default:

~~~ini
SEMANTIC_SERVICE_URL=http://127.0.0.1:8100
~~~

The PHP client defaults to `http://127.0.0.1:8100`; set `SEMANTIC_SERVICE_URL` in `.env` only if the service runs elsewhere. If the service is unavailable, report creation, item creation, and matching updates fail with HTTP 503 instead of saving without matches. The service binds to `127.0.0.1:8100` by default, loads the model once, and does not need internet access after the first download.

Never commit `.env`, provider keys, real passwords, uploaded personal data, or database dumps. Keep the `storage/` folder out of the web document root and make it writable by the PHP process.

## Start the application locally

Run one PHP server from the repository root:

~~~bash
php -S 127.0.0.1:8000 -t public public/router.php
~~~

Open `http://127.0.0.1:8000/` for the unified portal (`public/portal.html`), which handles both students and staff. The same server serves both API families: `/api/public/` uses the restricted public database role, and `/api/admin/` uses the admin database role. `public/index.php` selects the matching controller from the path, and `public/router.php` serves the portal shell and static assets.

Stop the server with Ctrl+C. The command binds to localhost and is suitable for local development.

Student and admin sessions use the same PHP session storage, but the session keys are namespaced. A student login and an admin login can coexist. If a session behaves unexpectedly, clear the browser cookies for the host or use a private window.

## Semantic service

The service is in `semantic_service/` and uses `intfloat/multilingual-e5-small`:

~~~bash
semantic_service/.venv/bin/python semantic_service/main.py
~~~

It listens on `127.0.0.1:8100`, exposes `GET /health`, and scores pairs through `POST /score`. Keep it bound to localhost and run it under a process manager in deployment. Matching requires it: when it is unavailable, write operations that trigger matching return HTTP 503 rather than storing scores from a different algorithm. See `semantic_service/README.md` for the scoring weights and environment variables.

## Quick checks

The catalog requires an approved student session, so this check should return HTTP 401:

~~~bash
curl -i http://127.0.0.1:8000/api/public/items
~~~

Log in as an approved student, keep the session cookie, then check the catalog:

~~~bash
curl -i -c /tmp/pupspot-student.cookies \
  -H 'Content-Type: application/json' \
  -d '{"identifier":"DEMO-2024-001","password":"Demo123!"}' \
  http://127.0.0.1:8000/api/public/auth/login

curl -b /tmp/pupspot-student.cookies http://127.0.0.1:8000/api/public/items
curl -b /tmp/pupspot-student.cookies http://127.0.0.1:8000/api/public/categories
curl -b /tmp/pupspot-student.cookies http://127.0.0.1:8000/api/public/locations
~~~

Check the admin API before login, which should return HTTP 401:

~~~bash
curl -i http://127.0.0.1:8000/api/admin/dashboard
~~~

Log in to the admin API and keep the session cookie:

~~~bash
curl -i -c /tmp/pupspot-admin.cookies \
  -H 'Content-Type: application/json' \
  -d '{"name":"Super Administrator","password":"ChangeMe123!"}' \
  http://127.0.0.1:8000/api/admin/auth/login

curl -b /tmp/pupspot-admin.cookies \
  http://127.0.0.1:8000/api/admin/dashboard
~~~

## Intended deployment

The application uses one HTTP entry point, `public/index.php`. It routes public requests through the restricted public role and administrative requests through the broader admin role. Administrative authentication and role checks are required, but because the project does not include CSRF tokens, rate limiting, MFA, or enforced HTTPS, the admin routes should also be restricted to the campus private network, a VPN, or equivalent network controls. If the admin API is exposed publicly, add HTTPS, request throttling, and CSRF protection first.

Students can request a single-use password reset code through their email or SMS channel. The project does not implement email verification or multi-factor authentication.

## Troubleshooting

| Symptom | Check |
| --- | --- |
| `php` is not recognized | Install PHP or add its executable directory to `PATH` |
| `could not find driver` | Enable `pdo_pgsql` in the active PHP CLI configuration |
| MariaDB connection error | Confirm MariaDB/MySQL is running and check `DB_HOST`, `DB_PORT`, `DB_NAME`, user names, and passwords |
| Missing table or relation | Run the new schema script against the database named in `.env`; older schemas are incompatible |
| Categories or locations do not appear | Run the necessary-data script after the schema |
| Cannot log in as administrator | Use the bootstrap credentials, then change the password after login |
| Student registration fails | Provide a unique student number, one valid ID image, and a contact method matching the preference |
| Student login returns 403 after registering | The account is `pending` or `rejected`; approve it through registration review first |
| Registration resubmission returns 409 | The student number is already `pending` or `approved`, or the account was reviewed again before resubmitting |
| Public route returns 401 | The route requires a student session; log in first |
| Admin route returns 401 or 403 | Log in as an administrator; some routes require `super_admin`, and `ac_reviewer` is limited to registration review |
| Images fail to upload | Check PHP upload limits, the JPEG/PNG/WebP rule, the 5 MB limit, and write permission on `storage/` |
| Image URL returns 404 | Check both the image row and the corresponding file under `storage/` |
| Lost-report or claim image returns 404 | Confirm the signed-in student owns the report or claim |
| Notifications fail | Verify TextBee or EmailJS settings from the admin page or `.env` |
| Semantic score is not used | Start the service, check `GET /health`, and confirm `SEMANTIC_SERVICE_URL` |

A successful page load or health response does not verify every workflow, notification delivery, or production security control.
