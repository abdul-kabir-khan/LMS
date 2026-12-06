# Online Computer Training Institute Platform

A hybrid online + physical platform for a computer training institute.

The platform is two cooperating systems presented to users as one product:

1. **IMS — Institute Management System** (custom): website, admissions, students, batches, fees, payments, attendance, exams, certificates, reporting, administration.
2. **LMS — Moodle 5.3 LTS** (reused, not rebuilt): courses, content, assignments, quizzes, discussions, learning progress, learning grades.

A student should never need to know which subsystem serves a feature.

## Status

| Item | State |
|---|---|
| Phase 0 — Discovery and architecture | **Complete** (2026-11-11) |
| LMS selected | **Moodle 5.3 LTS** — ADR-001 |
| IMS technology stack | **Laravel 13 / PHP 8.4 / PostgreSQL 16 / Redis** — ADR-002 |
| Phase 1 — engineering foundation | **Built and verified** (2026-11-12) — MFA is implemented and config-gated via `institute.require_mfa`; Sentry DSN and CI first-run are infrastructure tickets not blocking verification |
| Phase 2 — catalog, batches and students | **Built and verified** (2026-11-13) |
| Phase 2.1 — catalog hardening | **One item outstanding** — room and batch-overlap clash detection |
| Phase 3 — admissions and enrollment | **Complete** (2026-11-21) — offers, conversion and the locked price landed; contact/FAQ pages, student CSV import, duplicate detection and staff invitations remain |
| Phase 4 — fees, payments and reporting | **Current phase, mostly built** — fee assignment, discounts with approval, invoices, offline and gateway payment recording with verified webhooks, receipts, two-person refunds, aging and ledger-backed reporting |
| Phases 5–7 — LMS, academics, portals | **Scaffolding only** — controllers and views exist, the schema behind them does not, so their routes are deliberately unregistered and answer 404. Live inside those phases: the audit-log viewer (`platform.audit.view`, branch-scoped), integration issues (`learning.sync.retry`), and the Moodle course-mapping screens (`learning.mapping.manage`, branch-scoped) |
| Implementation | **In progress** — Phase 4: installment scheduling, one live gateway provider and the reconciliation job are left |

Architecture and technology decisions are recorded in `docs/DECISIONS.md`. Treat them as binding until superseded by a new ADR.

## Technology Stack

| Layer | Choice | Version |
|---|---|---|
| IMS language / framework | PHP + Laravel | PHP 8.4, Laravel 13 |
| Admin, instructor and staff UI | Filament | 5.x |
| Interactive UI components | Livewire + Alpine.js | Livewire 4 |
| Styling | Tailwind CSS | 4.x |
| Database | PostgreSQL | 16+ |
| Cache, queues, sessions, locks | Redis | 7.x |
| File storage | S3-compatible object storage (Cloudflare R2 in production, MinIO locally) | — |
| LMS | Moodle | 5.3 LTS |
| IMS ⇄ LMS integration | Moodle Web Services (REST) + OIDC SSO | — |
| Payments | Safepay (the one live provider, ADR-019) + cash/bank transfer | — |
| Email / SMS / WhatsApp | Laravel notification channels behind provider adapters | — |
| Local runtime | Docker Compose | — |
| CI | GitHub Actions (Pint, Larastan, PHPUnit, JS build) | — |
| Error tracking | Sentry (PHP + JS) | — |

Rationale for each choice is in `docs/ARCHITECTURE.md` §3 and `docs/DECISIONS.md`.

## Running locally

Requires Docker Desktop. The whole stack — app, nginx, queue worker, scheduler, PostgreSQL, Redis, MinIO and Mailpit — starts with one command:

```bash
cp .env.example .env
php artisan key:generate          # or: APP_KEY=base64:$(openssl rand -base64 32)
docker compose up -d --build
docker compose exec app php artisan migrate --seed
```

Then open <http://localhost:8080> for the app and <http://localhost:8080/health> for the probe.

The repository is bind-mounted over `/var/www/html`, so the containers run the checkout itself: a served page and `docker compose exec app …` read the same files that are edited and tested here. The image contains only PHP and its extensions — `vendor/` and `public/build/` come from the host, so run `composer install` and `npm ci && npm run build` before the first start (and after changing dependencies or front-end sources). PHP and Blade edits need no rebuild; php-fpm revalidates the mount within a couple of seconds.

Your host `.env` does not need container hostnames. `docker-compose.yml` overrides `DB_CONNECTION`, `DB_HOST`, `REDIS_HOST`, `CACHE_STORE`, `QUEUE_CONNECTION`, `SESSION_DRIVER` and the S3 endpoint _after_ loading `.env`, so a `.env` set up for `artisan` on the host (`sqlite`, `local` disk, `127.0.0.1`) still produces containers that talk to PostgreSQL, Redis and MinIO. Only `APP_KEY`, credentials and the bucket name are read from `.env` — generate the key first.

Services start in health order: `app` waits for PostgreSQL, Redis and MinIO to report healthy, and `nginx` waits for `app` before accepting traffic. Once `docker compose ps` shows every service `healthy`, the stack is genuinely serving. `app` is probed with PHP-FPM accepting connections on port 9000; `nginx` is probed through Laravel's `/up` route, which proves the request reaches a booted application.

`/health` reports `degraded` while the `lms` profile is off, because `MOODLE_BASE_URL` points at a Moodle service that is not running. That is expected: Moodle is non-critical, so the endpoint still returns 200. Start it with `docker compose --profile lms up -d`.

## Tests

```bash
php artisan test                 # sqlite in memory — fast, runs on every change
bin/test-postgres                # the same suite on Postgres, where the app ships
bin/test-postgres --filter=RefundTest
```

`phpunit.xml` pins the fast suite to in-memory sqlite. That dialect hides defects the app would hit in production: on Postgres `SUM()` arrives as a numeric string, `enum` columns are real CHECK constraints, `LIKE` is case-sensitive and date arithmetic differs. `phpunit.pgsql.xml` (`bin/test-postgres`) runs the identical tests against Postgres instead.

That run uses a dedicated `ims_test` database (`TEST_DATABASE` overrides the name), never the dev database — `RefreshDatabase` runs `migrate:fresh`. The script creates the database on the Compose Postgres when the stack is running and takes host and credentials from the `DB_*` environment; it needs a checkout with the dev dependencies installed, the same one that runs `vendor/bin/phpunit`. CI runs the suite both ways, and `tests/Feature/PostgresDriverTest` fails the Postgres run if the configuration ever falls back to sqlite.

`tests/Feature/UnbuiltFeatureRoutesTest` covers the other direction: every route belonging to a phase whose schema has not landed must answer 404, not a server error, so those URLs only come back when their tables and tests do.

## Documentation

| Document | Contents |
|---|---|
| `PROJECT.md` | Vision, scope, roles, what is deliberately out of scope |
| `docs/REQUIREMENTS.md` | Functional requirements with acceptance criteria; quantified NFRs |
| `docs/LMS_EVALUATION.md` | Scored comparison; selected LMS and rejected alternatives |
| `docs/ARCHITECTURE.md` | System context, containers, module map, deployment, integration design |
| `docs/DATA_MODEL.md` | Entity definitions, system-of-record table, conventions, ERD |
| `docs/API_AND_INTEGRATION.md` | REST conventions, endpoint surface, Moodle API contract, SSO and payment flows |
| `docs/SECURITY.md` | Concrete security controls, RBAC matrix, limits, retention, backups |
| `docs/ROADMAP.md` | Phases, deliverables, exit criteria, sequencing |
| `docs/AI_DEVELOPMENT_RULES.md` | Binding rules and conventions for coding agents |
| `docs/DECISIONS.md` | Architecture decision records |

## Non-Negotiable Constraints

1. **Do not rebuild the LMS.** Learning content, quizzes, assignments and progress stay in Moodle. See `AI_DEVELOPMENT_RULES.md` §2.
2. **No direct Moodle database access.** All LMS interaction goes through Web Services, OIDC and supported extension points.
3. **One system of record per entity.** Documented in `DATA_MODEL.md`; do not duplicate authoritative records.
4. **Money is never a float.** Integer minor units (paisa) only.
5. **Branch scoping is a security boundary**, not a UI filter.
6. **Gateway state is not financial truth.** Payment webhooks are verified, then recorded in the IMS ledger.

## Next Step

Finish Phase 4 in `docs/ROADMAP.md`: installment scheduling, one live gateway provider (merchant onboarding can start in parallel), and the daily ledger reconciliation job with its variance report. Then the room-clash detection left in Phase 2.1 and the remaining Phase 3 items.
