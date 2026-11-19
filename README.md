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
| Phase 1 — engineering foundation | **Built and verified** (2026-11-12) — manual MFA sign-in walkthrough and first CI run outstanding |
| Phase 2 — catalog, batches and students | **Built and verified** (2026-11-13) |
| Phase 2.1 — catalog hardening | **Mostly done** — room and batch-overlap clash detection outstanding |
| Implementation | **In progress** — Phase 3: public catalog, applicant accounts, the application form with documents, and the admissions review queue with decisions and applicant email landed; offers next |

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
| Payments | Pakistani aggregator (PayFast / Safepay) + cash/bank transfer | — |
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

Your host `.env` does not need container hostnames. `docker-compose.yml` overrides `DB_CONNECTION`, `DB_HOST`, `REDIS_HOST`, `CACHE_STORE`, `QUEUE_CONNECTION`, `SESSION_DRIVER` and the S3 endpoint _after_ loading `.env`, so a `.env` set up for `artisan` on the host (`sqlite`, `local` disk, `127.0.0.1`) still produces containers that talk to PostgreSQL, Redis and MinIO. Only `APP_KEY`, credentials and the bucket name are read from `.env` — generate the key first.

Services start in health order: `app` waits for PostgreSQL, Redis and MinIO to report healthy, and `nginx` waits for `app` before accepting traffic. Once `docker compose ps` shows every service `healthy`, the stack is genuinely serving. `app` is probed with PHP-FPM accepting connections on port 9000; `nginx` is probed through Laravel's `/up` route, which proves the request reaches a booted application.

`/health` reports `degraded` while the `lms` profile is off, because `MOODLE_BASE_URL` points at a Moodle service that is not running. That is expected: Moodle is non-critical, so the endpoint still returns 200. Start it with `docker compose --profile lms up -d`.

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

Start Phase 1 (Engineering Foundation) in `docs/ROADMAP.md`: repository bootstrap, Docker Compose environment, authentication, RBAC, audit logging, and the design system shell.
