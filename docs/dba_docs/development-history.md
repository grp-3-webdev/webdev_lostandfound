# Development history and verification notes

Documentation reviewed December 5, 2026 against the working tree. This page records repository milestones and implementation visible in source. It does not claim that every workflow has passed end-to-end testing.

## Repository milestones

| Date | Change | Observed result |
| --- | --- | --- |
| October 27-28 | Initial controller, service, and repository work | PDO connectivity, item listing, and category retrieval established |
| October 28 | SMS service and TextBee gateway-information routes | TextBee client and service foundation added |
| October 29 | EmailJS client | Email integration foundation added |
| October 29-30 | Admin retrieval routes and entity classes | Staff-side item, report, and claim retrieval; Claim, Item, and LostReport classes added |
| October 31 | Documentation folder and documentation branch | Setup, API, architecture, schema, and workflow pages introduced |
| November 4 | Public potential-match removal | Public API gained a DELETE route scoped by report code and match ID |
| November 5 | README setup revisions | Root setup guide updated for public and admin interfaces on ports 8000 and 8001 |
| December 2 | Backend expansion | New sixteen-table schema, student and admin authentication, profiles, student ID images, locations, claim evidence, notifications, settings, image ownership, and initial semantic matching scaffolding |
| December 3 | Privacy purge and single entry point | Student ID images are purged after registration review and claim handling; `public/index.php` now serves both API families |
| December 4 | Account history and validation guards | Public report and claim routes use account IDs instead of codes; protected routes re-check approved accounts; future lost and found dates are rejected in `Asia/Manila` |
| December 5 | Password reset by contact channel | Single-use six-digit reset codes are delivered by EmailJS or TextBee, stored as SHA-256 hashes, expire after 10 minutes, and are consumed through the public auth routes |
| December 5 | Catalog restricted to students | Found-item browsing, search, item images, categories, locations, and evidence questions now require an approved student session |

## Current implementation

The repository includes public and admin HTML/JavaScript interfaces; PHP controllers, services, repositories, and entities; a MariaDB schema for accounts, items, lost reports, claims, evidence, potential matches, images, settings, notifications, categories, and locations; image upload and local file storage; report and claim tracking; potential-match generation and removal; and TextBee/EmailJS integration.

The public controller supports registration, login, logout, password reset by emailed or texted code, profile management, student ID images, approved-student catalog browsing and search, categories, locations, lost-report creation and account-based history/detail/cancellation, potential-match listing and removal by report ID, claim creation and account-based history/detail, claim evidence, notifications, and image access. Protected public routes re-check that the session account exists and is approved. Lost-report and found-item dates and times later than the current Philippine time are rejected.

The admin controller supports administrator login and roles, dashboard counts, administrator management, settings, student account and student ID viewing, item management and images, lost-report management and matches, claim review and evidence images, locations, categories, and SMS gateway diagnostics.

Semantic matching currently uses Cloudflare Workers AI `@cf/baai/bge-m3` embeddings with scoring applied in PHP. The local Python service (`semantic_service/main.py`, `intfloat/multilingual-e5-small` over HTTP) was the original design and remains in the tree as legacy code, but the application no longer calls it and there is no provider switch to enable it. Model failures return HTTP 503 rather than falling back to a rule-based score.

## Verification status and limits

This documentation review checked the README, entry points, controllers, services, repositories, schema, role script, required data, and demonstration data. PHP syntax checks were run on the PHP source. A full MariaDB integration test was not completed because no application database user was available in the development environment.

The documentation does not certify that database setup succeeds on every machine, every browser workflow works, SMS or email messages are delivered, image uploads work under every PHP configuration, or the semantic matcher is complete. Provider integration code does not establish successful external delivery.

The password reset flow was exercised against the local MariaDB database on December 5 with a temporary approved account. The checks covered the generic response for unknown accounts, SHA-256 hash storage, invalid and expired code rejection, single-use consumption, login with the new password, rejection of the old password, and cleanup of the temporary rows. EmailJS returned HTTP 200 during the test, but the test address was not a real inbox, so this is not proof of delivery.

The demo SQL script inserts illustrative potential-match scores directly. Those records do not demonstrate that the matching service calculated them.

## Keeping the record current

When implementation changes, record the date and inspect the affected controllers, services, repositories, SQL, and frontend scripts. Update route, schema, and setup pages as needed. Distinguish source inspection from tests actually run. Never present an earlier test result as verification of a later revision.
