# System Architecture

The teaching panel at `/teaching` shares the staff authentication and MFA setup. It has its own authenticated routes and does not discover administrative resources. The class register writes through the Academics module. The student status page reads its summaries through StudentAttendance. The Windows installation requires migration 2026_12_13_000002 before serving this build.

> **Implementation note for the LMS2 local build, 13 December 2026.** Sections 1–13 describe the target architecture restored from revision 0825a37. They include planned features. The running Windows profile has nginx, Laravel PHP-FPM, a queue worker, a scheduler, PostgreSQL, Redis, MinIO and Mailpit. Its worker, scheduler and HTTP service share a code image and private storage volume. Rebuild that image after PHP or Blade changes. The normal Compose profile uses the checkout directly. See [the setup notes](../README.md) and [local guide](START_HERE.md).
>
> Accepted offers currently create a student and enrollment tied to the applicant account. The existing invoicing action issues an invoice on staff request. The verified applicant status page reads the linked student's enrollments, issued or paid invoices, net payments and next installment. Fee assignments inherit branch visibility through their enrollment. There is no direct branch column on fee assignments.
>
> Moodle and real payments are off in this local demonstration. An unconfigured Moodle check can be skipped by the readiness endpoint. A healthy local response does not establish that Moodle, SSO, production messaging, deployment, alerting or off-site recovery are ready.


Status: **final for v1**. Supersedes the earlier draft. Decisions referenced as `ADR-nnn` in `docs/DECISIONS.md`.

## 1. System Context

```mermaid
flowchart TB
    Visitor([Visitor / Applicant])
    Student([Student])
    Instructor([Instructor])
    Staff([Admin / Admissions / Finance])

    WEB[Public Website]
    IMS[IMS — Laravel 13]
    MOODLE[Moodle 5.3 LTS]
    PAY[Payment Gateway<br/>PayFast / Safepay]
    MAIL[Email Provider]
    STORE[(S3 / R2 Object Storage)]
    PG[(PostgreSQL 16)]
    REDIS[(Redis 7)]
    SENTRY[Sentry]

    Visitor --> WEB --> IMS
    Student --> IMS
    Instructor --> IMS
    Staff --> IMS

    Student -.->|SSO via OIDC| MOODLE
    Instructor -.->|SSO via OIDC| MOODLE
    Staff -.->|SSO via OIDC| MOODLE

    IMS -->|Web Services REST| MOODLE
    IMS --> PAY
    PAY -->|signed webhook| IMS
    IMS --> MAIL
    IMS --> STORE
    IMS --> PG
    IMS --> REDIS
    MOODLE --> STORE
    MOODLE --> PG
    IMS --> SENTRY
```

The user experiences one product. Internally there are exactly two applications.

## 2. Container Architecture

```mermaid
flowchart TB
    subgraph Edge
        NGINX[Nginx / Traefik<br/>TLS, rate limiting]
    end

    subgraph "IMS host (Docker Compose)"
        APP[app — PHP-FPM<br/>Laravel 13]
        QUEUE[queue-worker<br/>Horizon/queue:work]
        CRON[scheduler<br/>schedule:run every minute]
        PG[(PostgreSQL 16)]
        REDIS[(Redis 7)]
        MOODLE[Moodle 5.3 LTS<br/>PHP 8.3/8.4]
        MOODLECRON[Moodle cron<br/>every minute]
    end

    subgraph External managed
        R2[(S3 / Cloudflare R2)]
        SENTRY[Sentry]
        SMTP[Email provider]
    end

    USERS([Browsers / PWA]) --> NGINX
    NGINX --> APP
    NGINX --> MOODLE
    APP --> PG
    APP --> REDIS
    APP --> R2
    APP --> SMTP
    APP --> SENTRY
    APP -->|WS REST| MOODLE
    QUEUE --> PG
    QUEUE --> REDIS
    QUEUE -->|WS REST| MOODLE
    CRON --> APP
    MOODLE --> PG
    MOODLE --> REDIS
    MOODLE --> R2
    MOODLECRON --> MOODLE
```

Notes:
- One PostgreSQL instance serves both applications, using **separate databases and separate roles**. The IMS role has no grants on the Moodle database and vice versa. Shared instance ≠ shared schema.
- Redis uses separate logical databases/prefixes per app.
- Moodle requires its own cron every minute; it is not optional.

## 3. Technology Stack and Rationale

| Layer | Choice | Why |
|---|---|---|
| Language/runtime | PHP 8.4 (FPM) | Shared with Moodle; broad hosting support; strong typing improvements available |
| IMS framework | Laravel 13 (ADR-002) | Auth, queues, scheduler, mail, storage, policies, migrations in one coherent package |
| Admin/ops UI | Filament 5 | Permission-aware CRUD for ~40 entities without hand-building screens |
| Interactive UI | Livewire 4 + Alpine.js | Server-driven reactivity; no separate API for first-party UI |
| Styling | Tailwind CSS 4 | Logical properties for RTL; design tokens |
| Database | PostgreSQL 16 (ADR-003) | Constraints, window functions, JSONB, Moodle's recommended pairing |
| Cache/queue/locks | Redis 7 | Sessions, cache, Horizon queues, atomic locks for seat allocation |
| File storage | S3-compatible (ADR-009) | Off-box durability; R2 avoids egress cost |
| LMS | Moodle 5.3 LTS (ADR-001) | See `LMS_EVALUATION.md` |
| LMS integration | Moodle Web Services REST | Only supported, upgrade-safe path (ADR-007) |
| SSO | OIDC, IMS as provider (ADR-012) | One credential store |
| PDF | Dompdf or Browsershot | Receipts, invoices, result cards, certificates |
| Spreadsheets | PhpSpreadsheet / Laravel Excel | Reports and bulk import |
| Testing | PHPUnit 12 + Laravel HTTP tests | Uses the skeleton's pinned PHPUnit; Pest currently conflicts with `laravel/pao` |
| Static analysis | Larastan (level 6+), Pint | Enforced in CI |
| Payments | Gateway adapter contract (ADR-013) | Provider portability |
| Observability | Sentry + structured logs + `/health` | Error and health visibility |
| CI/CD | GitHub Actions (ADR-016) | Free, sufficient |
| Local dev | Docker Compose | Parity with production |

Deliberately **not** used: microservices, message broker (Kafka/RabbitMQ), separate SPA, GraphQL, Kubernetes. Each would add operational surface without solving a problem this project has.

## 4. Module Structure (Modular Monolith)

```
app/
  Modules/
    Admissions/     applications, decisions, offers, conversion to student
    Students/       students, guardians, documents, status lifecycle
    Academics/      programs, courses, batches, timetable, attendance, exams, results, certificates
    Finance/        fee structures, invoices, installments, payments, refunds, ledger, receipts
    Learning/       Moodle integration: mapping, provisioning, sync, progress pull
    Notifications/  channels, templates, preferences, delivery log
    Reporting/      read models, exports, dashboards
    Platform/       users, roles, permissions, branches, settings, audit, files, jobs
  Support/          Money, Duration, Result types, base value objects
```

Rules:
- Each module owns its models, migrations, policies, actions, and tests.
- Cross-module interaction only via a module's public **service class** or domain **events**. A controller in `Finance` may not query `Students\Models\Student` directly; it calls `Students\StudentService`.
- One database, one schema, module-prefixed tables (`fin_invoices`, `stu_students`, `aca_batches`).
- Deleting a module must not break others — this is the test for boundary quality.

## 5. Request Lifecycle

```
Browser → Nginx → PHP-FPM → Laravel
  middleware: request-id, session/auth, branch-scope, RBAC policy, rate limit, security headers
  → Filament page or Livewire component / Blade view
  → module service → action → DB transaction (+ outbox row)
  → queued jobs drain outbox → Moodle WS / email
```

Invariants:
- Writes happen inside a database transaction that also writes the outbox row (ADR-008).
- No HTTP call to Moodle inside a user-facing request.
- Every response that includes student or financial data is `no-store` where appropriate.

## 6. Integration Architecture

### 6.1 Anti-Corruption Layer

`Learning` module exposes four deliberate endpoints to the rest of the system:

| Method | Purpose |
|---|---|
| `provisionUser(Student\|Instructor)` | Ensures a Moodle user exists and returns `moodle_user_id` |
| `enroll(student, course, batch)` | Ensures course mapping and manual enrollment exist |
| `revoke(enrollment, reason)` | Suspends or unenrolls without deleting progress |
| `syncProgress(enrollment)` | Pulls completion and grade for read models |

Everything Moodle-specific (function names, field quirks, error codes) is trapped inside this module.

### 6.2 Sync Strategy

| Data | Direction | Mechanism | Frequency |
|---|---|---|---|
| Users | IMS → Moodle | WS `core_user_create_users` / `core_user_update_users` | On change (outbox) |
| Enrollments | IMS → Moodle | WS `enrol_manual_enrol_users` | On change (outbox) |
| Suspension | IMS → Moodle | WS `core_user_update_users` (suspended) / enrol suspend | On change |
| Courses | IMS → Moodle | WS `core_course_create_courses` / manual mapping in admin | On course publish |
| Completion | Moodle → IMS | WS `core_completion_get_activities_completion_status` | Nightly + on demand |
| Grades | Moodle → IMS | WS `gradereport_user_get_grade_items` | Nightly |
| Last access | Moodle → IMS | `core_user_get_users_by_field` / course participants | Nightly |

Rationale: pushes are event-driven for correctness; pulls are scheduled because Moodle has no general outbound webhook (ADR-007).

### 6.3 Failure Model

- Outbox record states: `pending → processing → succeeded`
- `failed → retrying` with exponential backoff: 1 m, 5 m, 15 m, 1 h, 6 h, then `dead` after 6 attempts
- Dead records appear in an admin "Integration Issues" queue with a manual retry button
- Every attempt is logged with function name, duration, and a truncated response
- Circuit breaker: after 10 consecutive transport failures, pushes pause for 5 minutes to avoid hammering a down Moodle

## 7. Data Architecture

- **Single source of truth** per entity, documented in `DATA_MODEL.md`.
- IMS stores `moodle_user_id`, `moodle_course_id`, and `lms_enrollment_id` as **references only** — never copies of Moodle-owned content.
- Read models (dashboards, reports) may denormalize but are always rebuildable from source tables.
- Append-only tables for money (`fin_ledger_entries`) and audit (`plt_audit_logs`).
- Soft deletes only where business reversal is meaningful (students, courses). Financial and audit records are never deleted.

## 8. Security Architecture

Enforcement layers, each independently sufficient:

1. **Route/panel middleware** — authentication, MFA for staff, verified email
2. **Branch scope** — global query scope + a `BranchScope` service; explicit `withoutBranchScope()` requires a review label
3. **Policies** — per-model ability checks; Filament resources must define them
4. **Service layer** — recomputes authorization for sensitive transitions (refund approval, result publication)
5. **Database** — constraints that make invalid states impossible (unique attendance per student/session, unique invoice per enrollment+plan, FK integrity)
6. **Audit** — append-only record of who did what, with before/after for financial and privileged changes

See `SECURITY.md` for concrete controls.

## 9. Deployment Topology

```mermaid
flowchart LR
    GH[GitHub main] -->|CI: Pint, Larastan, PHPUnit, build| BUILD
    BUILD -->|deploy job, manual approval| VPS
    subgraph VPS[Single VPS — Docker Compose]
        direction TB
        PROXY[Traefik + TLS]
        APP2[app x1]
        Q2[queue x1]
        SCH[scheduler]
        PG2[(Postgres)]
        RD[(Redis)]
        MD[Moodle]
    end
    PG2 -->|nightly dump| OFF[(Off-box backup storage)]
    APP2 --> R2[(R2)]
    MD --> R2
```

- Deploy = build image, run migrations, restart app + queue, clear caches in order, health check, automatic rollback on failed health check.
- Migrations must be **backward compatible** for one release (add column → deploy → backfill → use), so rollback is safe.
- Environments: `local` (Compose), `staging` (same topology, staging Moodle), `production`.

## 10. Environments and Configuration

| Concern | local | staging | production |
|---|---|---|---|
| IMS DB | Compose Postgres | Compose Postgres | Compose Postgres, off-box backups |
| Moodle | Compose Moodle | Separate Moodle instance | Separate Moodle instance |
| Storage | MinIO | R2 bucket (staging prefix) | R2 bucket |
| Payments | Fake gateway adapter | Gateway sandbox | Live with verified webhooks |
| Email | Mailpit (captured) | Real, low volume | Real |
| Errors | Log only | Sentry | Sentry |
| Debug | on | off | **off**, `APP_DEBUG=false` |

Configuration is environment-driven; nothing branch- or institute-specific is hardcoded (NFR-LOC-04).

> **Local storage image:** `minio/minio` and `minio/mc` were removed from Docker Hub in September 2026 and Quay now requires authentication, so Compose uses the community rebuild `ghcr.io/coollabsio/minio` (ADR-017). It is development-only and its provenance is not ours; staging and production storage remain R2 (ADR-009).

## 11. Observability

- **Health**: `/health` checks DB, Redis, queue heartbeat, storage write, Moodle reachability → used by the deploy gate.
- **Logs**: JSON lines, request ID propagated into jobs and outbound calls.
- **Metrics to watch**: p95 latency, queue depth and oldest job age, outbox `dead` count, Moodle WS error rate, payment webhook rejections, login failures.
- **Alerts**: queue backlog > 100 or oldest > 15 min, `dead` outbox > 0, Moodle WS error rate > 10% over 5 min, disk > 80%, backup missing.

## 12. Scalability Path

Ordered, each step only when measured need appears:

1. Add queue workers; move sessions fully to Redis.
2. Add a second app container behind the proxy; move Moodle off-box.
3. Move PostgreSQL to managed/external; add a read replica for reporting.
4. Cache report read models; add materialized views for aging and attendance.
5. Only then consider service extraction (starting with `Reporting`).

## 13. Architecture Constraints (Enforced in Review)

1. No direct SQL to Moodle.
2. No business logic in controllers or Filament resources — actions/services only.
3. No money math outside `Money`.
4. No cross-module Eloquent access.
5. No synchronous third-party HTTP in a request cycle.
6. No hardcoded user-facing strings (ADR-015).
7. No `left`/`right` layout utilities (RTL).
8. No deletion of audit or ledger rows.
9. No new dependency without stating why the framework cannot do it.
