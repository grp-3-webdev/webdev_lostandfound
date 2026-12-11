# BTA-SPOT project documentation

This folder documents the current BTA-SPOT campus Lost and Found system, reviewed against the working tree on December 5, 2026. The application is a PHP and MariaDB project with a single API entry point, public and admin route families, student and administrator authentication, and semantic matching through Cloudflare Workers AI embeddings with scoring in PHP.

## Documentation map

| Page | Contents |
| --- | --- |
| [Setup](setup.md) | Requirements, database initialization, environment configuration, local startup, and basic checks |
| [API reference](api.md) | Public and admin routes, access rules, payloads, uploads, and behavior |
| [Architecture](architecture.md) | Frontend/backend structure, request flow, authentication, services, matching, and security boundaries |
| [Database](database.md) | Seventeen tables, constraints, roles, image metadata, and initialization scripts |
| [Schema](../../docs/schema.md) | Quick field-level schema reference for all seventeen tables |
| [User roles](user-roles.md) | Student, admin, Super Admin, and guest responsibilities and route protection |
| [Development history](development-history.md) | Implementation milestones and verification limits |
| [Repository review](repository-review.md) | Current implementation notes and remaining verification work |
| [Semantic matching](semantic-matching.md) | Model, request flow, scoring, calibration, performance, and operations |
| [Branch workflow](branch-workflow.md) | How to maintain and publish this documentation branch |

## Current system at a glance

- Public routes: student registration and login, password reset, approved-student catalog browsing and search, profile management, student ID upload, account-based lost-report history and cancellation, potential matches, account-based claim history, claims with ownership evidence, notifications, categories, and locations.
- Admin routes: administrator login and roles, dashboard counts, item management, lost-report review, claim review, student account and ID image viewing, locations, integration settings, and SMS gateway diagnostics.
- Backend: native PHP using PDO and MariaDB, organized into controllers, services, repositories, entities, integrations, and utilities.
- Accounts: student passwords and administrator passwords use `password_hash()` and `password_verify()`. Sessions use PHP native sessions with namespaced student and admin keys. Protected public routes re-check that the account exists and is still `approved`.
- Images: JPEG, PNG, and WebP uploads, at most 5 MB each and five per record. Student ID images, report images, claim images, and evidence images have private access rules. Student ID images are purged after registration review and after claim handling.
- Dates: lost and found dates and times cannot be later than the current time in `Asia/Manila`. Phone numbers accept `09XXXXXXXXX` or `+639XXXXXXXXX` and are stored as entered.
- Matching: Cloudflare Workers AI (`@cf/baai/bge-m3`) scores pairs; the PHP client requires it and returns HTTP 503 when it is unavailable.
- Notifications: in-app notifications are stored in MariaDB. TextBee and EmailJS read database settings first and `.env` second.
- Local deployment: one server on port 8000 serving `/api/public/` and `/api/admin/` from `public/index.php`.

## Documentation scope

These pages describe behavior found in the repository. They do not certify that every workflow has been tested against a live MariaDB database or that external notifications are delivered. Runtime verification is still required.

`public/index.php` selects the public controller with the public database credentials for `/api/public/` and the admin controller with administrative credentials for `/api/admin/`. Database grants limit operations, and services enforce per-record ownership.

Keep secrets, real provider credentials, local `.env` files, uploaded user data, and database dumps out of Git.

Update these pages whenever implementation changes affect routes, schema, setup, or user-visible behavior.
