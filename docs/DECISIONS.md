# Architecture Decision Records

Binding decisions for this project. A decision changes only by adding a new ADR that supersedes it.

Status values: `Proposed` · `Accepted` · `Superseded by ADR-XXX`

## Index

| ADR | Decision | Status |
|---|---|---|
| 001 | Moodle 5.3 LTS as the LMS | Accepted |
| 002 | Laravel 13 modular monolith for the IMS | Accepted |
| 003 | PostgreSQL 16 + Redis 7 as the data layer | Accepted |
| 004 | Filament 5 / Livewire 4 / Tailwind 4 UI stack | Accepted |
| 005 | IMS is system of record for attendance | Accepted |
| 006 | IMS is system of record for certificates | Accepted |
| 007 | Moodle integration via Web Services REST + OIDC only | Accepted |
| 008 | Transactional outbox + queued sync jobs with idempotency | Accepted |
| 009 | S3-compatible object storage for all files | Accepted |
| 010 | Single branch at launch, multi-branch schema from day one | Accepted |
| 011 | Money as integer minor units; no floats | Accepted |
| 012 | IMS issues OIDC identities for SSO; session auth for first-party UI | Accepted |
| 013 | Gateway adapter pattern; ledger is financial truth | Accepted |
| 014 | Progressive Web App instead of a native mobile app for v1 | Accepted |
| 015 | English at launch, RTL-ready architecture | Accepted |
| 016 | Docker Compose on a single VPS; GitHub Actions CI | Accepted |
| 017 | Community MinIO build for local Compose | Accepted |
| 018 | Branch moves are explicit, super-admin only, and carry a course's batches | Accepted |
| 019 | Safepay as the one live payment provider | Accepted |

---

## ADR-001: Moodle 5.3 LTS as the LMS

**Status:** Accepted · **Date:** 2026-11-11

**Context:** The institute needs course delivery, assessments, and progress tracking. Rebuilding an LMS is out of scope by project principle. Candidates were Moodle and Open edX; two other names in the original list were unverifiable and dropped.

**Decision:** Use Moodle 5.3 LTS (security support to 2029-10-01) as the learning system. It owns courses, content, activities, quizzes, gradebook, learning progress and completion.

**Alternatives:** Open edX (rejected: operational weight and authoring complexity disproportionate to institute scale), custom LMS (rejected: violates the core project principle).

**Reason:** Best weighted score (83.4 vs 73.0), strongest assessment tooling, cheapest to operate, same runtime language as the IMS, and a multi-year support window.

**Consequences:**
- The team must learn Moodle's Web Services surface and admin operations.
- Moodle's theming limits how far the LMS UI can be unified with the IMS; mitigate by deep-linking and consistent navigation rather than rewriting themes.
- Plugin choices become upgrade liabilities; keep the set minimal and documented.
- An annual Moodle upgrade task enters the roadmap.

---

## ADR-002: Laravel 13 modular monolith for the IMS

**Status:** Accepted · **Date:** 2026-11-11

**Context:** The IMS covers admissions, students, academics, finance, attendance, exams, certificates and reporting. Team size is small. Expected load is hundreds of concurrent users, not millions.

**Decision:** Build the IMS as a **single Laravel 13 application on PHP 8.4**, organized internally into modules (Admissions, Students, Academics, Finance, Learning, Notifications, Reporting, Platform) with explicit boundaries: each module owns its models, actions, and migrations.

**Alternatives:** Microservices (rejected: distributed-systems cost with no scaling need), NestJS/TypeScript backend (rejected: splits the team's language across two runtimes and forfeits PHP-side Moodle reuse), Django (viable, but second-best on ecosystem fit for this domain).

**Reason:** One deployable, one database, one language shared with Moodle, mature first-party support for auth, queues, mail, storage, scheduling, and payments. Module boundaries keep a future extraction option open without paying for it now.

**Consequences:**
- Module boundaries must be enforced by review and static analysis, not by the network.
- The app must scale vertically first; Redis cache, queue workers and read optimization are the scaling levers.
- Cross-module access goes through service classes/events, never by reaching into another module's Eloquent models from a controller.

---

## ADR-003: PostgreSQL 16 + Redis 7 as the data layer

**Status:** Accepted · **Date:** 2026-11-11

**Context:** Financial records, branch scoping, reporting queries and Moodle coexistence all need a single relational store.

**Decision:** PostgreSQL 16+ as the only relational database. Redis 7 for cache, queues, sessions, and locks.

**Alternatives:** MySQL/MariaDB (rejected: weaker window functions/JSON handling for reporting, and PostgreSQL is Moodle's recommended pairing at this version), SQLite (rejected for production; acceptable only for throwaway local checks).

**Reason:** Strong constraints, transactional integrity, excellent aggregate/reporting queries, native JSONB, and one operational model shared with Moodle.

**Consequences:**
- Use PostgreSQL-specific features deliberately (partial indexes, generated columns, `citext` for emails) and document them.
- Redis is not durable storage; nothing authoritative may live only in Redis.

---

## ADR-004: Filament 5 / Livewire 4 / Tailwind 4 UI stack

**Status:** Accepted · **Date:** 2026-11-11

**Context:** The IMS is CRUD-heavy with ~40 entities and 8 roles. Admin productivity matters more than front-end novelty. A separate SPA would require a second API contract and a second auth story.

**Decision:** Server-driven UI. **Filament 5** panels for admin/staff/instructor operations, **Livewire 4 + Alpine.js** with **Tailwind CSS 4** for the public site and student portal.

**Alternatives:** Inertia + React (rejected: more moving parts for little gain here), separate Next.js frontend (rejected: duplicates auth, adds a deployable, complicates branch scoping), plain Blade (rejected: no reactivity for tables/forms).

**Reason:** Fastest path to a working, permission-aware admin surface; one language end to end; no separate API to secure and version for the first-party UI.

**Consequences:**
- Heavy interactivity should stay in Livewire components; avoid custom JS sprawl.
- Filament resource policies are the enforcement point for admin authorization — every resource gets a policy.
- Tailwind 4 logical utilities are mandatory for RTL readiness (ADR-015).

---

## ADR-005: IMS is system of record for attendance

**Status:** Accepted · **Date:** 2026-11-11

**Context:** Attendance was marked "TBD" between systems. The institute runs physical classes where attendance is taken at the door and online classes where engagement happens in the LMS. Two competing records would make reporting meaningless.

**Decision:** **IMS owns attendance.** Records are per student per timetable session (physical, online, or hybrid), with statuses: present, absent, late, excused, and source: manual, QR check-in, imported.

LMS activity completion is **signal, not attendance**: the IMS may read it to flag low engagement, but it never creates or overrides an attendance record.

**Alternatives:** LMS owns attendance (rejected: cannot represent physical sessions or room-level check-in), dual ownership (rejected: violates single-source-of-truth).

**Reason:** Attendance drives fee eligibility, certificate eligibility, and institute compliance reporting — all IMS concerns. The IMS knows the timetable; Moodle does not.

**Consequences:**
- The IMS needs its own timetable and check-in screens, including a phone-friendly QR check-in page.
- Attendance percentages are computed in the IMS and must be reproducible/auditable.
- For online sessions, staff may review LMS completion as supporting evidence; the attendance edit is still an explicit IMS action (audited).

---

## ADR-006: IMS is system of record for certificates

**Status:** Accepted · **Date:** 2026-11-11

**Context:** Certificates were marked "TBD". Moodle can auto-issue course certificates; the institute issues its own branded, verifiable certificates with serial numbers.

**Decision:** **IMS owns certificate issuance, numbering and verification.** A certificate is created only when IMS eligibility rules pass (attendance threshold, fee clearance, result status). Each certificate has a unique serial and a public verification endpoint.

Moodle completion certificates are optional learning artefacts and are **not** authoritative; if enabled, they must be visually distinguishable from institute certificates.

**Alternatives:** LMS owns certificates (rejected: no fee clearance, no institute serial sequence, no public verification), both issue authoritative certificates (rejected: confusing, unforgeable claim ambiguity).

**Reason:** Eligibility depends on finance and attendance data that only the IMS holds. A verifiable serial + public lookup is the anti-fraud requirement.

**Consequences:**
- Certificate revocation is a first-class operation (revoked certificates must fail verification).
- PDF generation and template versioning belong to the IMS (store the template version on the certificate record).
- Certificates already issued are immutable; corrections are re-issues that reference the original.

---

## ADR-007: Moodle integration via Web Services REST + OIDC only

**Status:** Accepted · **Date:** 2026-11-11

**Context:** Direct database access to Moodle would be fast to write and catastrophic to maintain: it breaks on upgrade, bypasses validation, and corrupts caches.

**Decision:** All LMS interaction uses, in order of preference: (1) Moodle Web Services (REST, token auth), (2) OIDC for SSO, (3) supported plugin extension points, (4) core events observed from a small local plugin. **Direct SQL against Moodle's schema is prohibited.**

**Alternatives:** Direct DB (rejected), full Moodle-as-headless via a custom plugin API (deferred: only if the WS surface proves insufficient).

**Reason:** Upgrade safety, validation integrity, and auditability. Moodle's WS layer is stable and documented.

**Consequences:**
- Some desired data may require several WS calls or be unavailable; these become pull jobs, not schema hacks.
- The integration layer needs an anti-corruption layer translating IMS concepts to Moodle WS payloads (see `API_AND_INTEGRATION.md`).
- Every WS function used must be recorded in the integration doc.
- **One client, one binding.** `MoodleWebService` is bound to `HttpMoodleWebService` in `AppServiceProvider`, so the drain and any future caller share a single transport and a test can swap it. Code never instantiates the HTTP client itself.
- **The roster is the producer.** `EnrollmentMoodleObserver` queues a push when an enrolment is created active and a revocation when it is withdrawn or cancelled; `StudentMoodleObserver` queues a revocation on each active enrolment when the student becomes withdrawn or dismissed. The panel writes status columns directly, so a service call is not a path every change takes — the observer is. Both only write outbox rows; nothing calls Moodle in-request.

---

## ADR-008: Transactional outbox + queued sync jobs with idempotency

**Status:** Accepted · **Date:** 2026-11-11

**Context:** Enrollment in the IMS must create a Moodle enrollment. Moodle may be down, slow, or reject the call. Doing this synchronously inside the HTTP request creates a system where a Moodle outage blocks admissions.

**Decision:** Domain actions write an **outbox record inside the same database transaction**. A queued worker drains the outbox, calls Moodle, and records the outcome. Every sync job carries an idempotency key — required, and unique in the database — and moves through an explicit state machine (`pending → processing → succeeded`, or `processing → retrying → dead`, and `dead → pending | dismissed` by staff).

**Alternatives:** Synchronous in-request calls (rejected: availability coupling), event bus/broker (rejected: new infrastructure for no added need at this scale).

**Reason:** Guarantees "no lost enrollment" without adding infrastructure; failures are inspectable and manually retryable by staff.

**Consequences:**
- Sync is eventually consistent; the UI must show per-student LMS state as a status, never assume success.
- Workers must be run as supervised processes; queue backlog is an operational metric with an alert.
- Every integration write path needs an idempotency key stored on the IMS side.
- **Retries follow a real ladder.** A failed attempt is not ready again until its row's `next_attempt_at`, which is set from 1 m, 5 m, 15 m, 1 h, 6 h, 24 h — seven attempts, so a day-long outage is a delay rather than a permanent failure. A run attempts each row at most once, and the attempt list lives only in memory, so the job is `$tries = 1` and unique: the queue must not replay a run seconds later.
- **Delivery is at-least-once, deliberately.** A call that outlives the 15-minute claim lease is reclaimed and re-run, so a handler may see the same row twice. Handlers must therefore be idempotent at the Moodle side (`enrol_manual_enrol_users` updates rather than duplicates; `enrol_manual_unenrol_users` is a no-op on a missing enrolment), and `tests/Feature/OutboxReplayContractTest` pins that the reclaimed row is delivered again.
- **A failure explains itself.** `last_error` is written by whichever code records the failure and is shown on the Integration Issues screen, alongside pagination, filters by entity type and age, and bulk retry/dismiss. `dead` rows are never pruned; `succeeded` and `dismissed` rows are pruned after 90 days.
- **A dismissal stays readable.** Dismissing a row is permanent — no worker claims it again — so the reason and actor would be the only evidence of why the sync was abandoned, and they used to be unreachable: the screen listed `dead` rows only. The Integration Issues screen therefore has a second, read-only list (`?state=dismissed`) under the same `Outbox::visibleTo()` scope, ordered by `dismissed_at` and filterable the same way, which shows the reason, the actor, the attempt count and the last error. It offers no actions, because a dismissed row's work is over. The list is a state of the existing screen rather than a new page so the branch scope and the placement rules are not duplicated; retention is stated on the screen instead of being changed.
- **The drain is watched.** `/health` reports the age of the oldest ready row and the number of dead rows, and degrades when either passes its limit; the job logs its own death so a queue-level failure is not inferred from silence.
- **Claim order is priority then FIFO.** Revocations carry a higher priority than pushes, so a backlog of enrolments cannot delay a withdrawn student losing access.
- **Deduplication covers the work still owed, not the whole history.** `enqueue` returns the existing row while it is `pending`, `processing` or `retrying`; once it is `succeeded`, `dead` or `dismissed` the occurrence is over, so the finished row keeps its history under `superseded:{id}` and the key moves to a new row. Returning the finished row instead would silently drop a re-enrolment after an outage, or a second withdrawal of the same enrolment.

---

## ADR-009: S3-compatible object storage for all files

**Status:** Accepted · **Date:** 2026-11-11

**Context:** Applications upload CNIC scans, photos, transcripts, payment receipts and generated PDFs. Local disk on a single VPS does not survive resizing and complicates backup.

**Decision:** All user files go to **S3-compatible storage** — Cloudflare R2 in production, MinIO in local Docker Compose. The database stores metadata only (key, size, mime, checksum, uploader, visibility).

**Alternatives:** Local disk (rejected: backup/scale coupling), database BLOBs (rejected: bloat and slow backups).

**Reason:** Cheap, durable, off-box, and independent of application host lifecycle. R2 avoids egress fees.

**Consequences:**
- Private files are served through short-lived signed URLs, never public buckets.
- Uploads are validated before storage and virus-scanned where enabled.
- Deleting a file is a soft delete of metadata plus a lifecycle-policy purge, so audit records survive.

---

## ADR-010: Single branch at launch, multi-branch schema from day one

**Status:** Accepted · **Date:** 2026-11-11

**Context:** The institute starts with one physical location but the requirements list branches, branch administrators and future expansion.

**Decision:** Every branch-scoped entity carries a non-null `branch_id` from the first migration. v1 enables exactly one active branch; multi-branch UI is enabled later without a data migration.

**Alternatives:** No branch concept until needed (rejected: retrofitting tenancy into finance and attendance is a rewrite), full multi-tenant with tenant isolation (rejected: unnecessary complexity and cost).

**Reason:** Branch is both an operational and a security boundary. Adding the column later means backfilling every table and auditing every query.

**Consequences:**
- A global scope / policy layer enforces branch filtering; no query may bypass it without an explicit, reviewed exception.
- Branch administrators are hard-scoped; super admins may act across branches with audit logging.

---

## ADR-011: Money as integer minor units; no floats

**Status:** Accepted · **Date:** 2026-11-11

**Context:** Fees, installments, discounts, partial payments and refunds must reconcile exactly. Floating-point rounding produces unaccountable one-paisa errors.

**Decision:** All monetary values are stored and computed as **integers in paisa** (1 PKR = 100 paisa). Currency is stored alongside. Formatting to `Rs 1,234.50` happens only at the presentation layer. Discounts and percentages are computed with explicit rounding rules and the resulting amount is stored, not recomputed later.

**Alternatives:** `DECIMAL(12,2)` (acceptable but chosen against for uniformity with JS/PHP arithmetic), floats (rejected outright).

**Reason:** Exact arithmetic, trivial equality/f reconciliation, no drift.

**Consequences:**
- Helper value objects (`Money`) are the only way to do arithmetic.
- Reports never re-derive historical amounts; they sum stored values.
- Rounding rule must be documented once and applied everywhere (half-up to the paisa).

---

## ADR-012: IMS issues OIDC identities for SSO; session auth for first-party UI

**Status:** Accepted · **Date:** 2026-11-11

**Context:** Students and staff must reach both IMS and Moodle with one login, and Moodle must not hold its own credential store.

**Decision:** The IMS is the identity source. It exposes an **OIDC provider** (authorization code + PKCE) consumed by Moodle's OIDC login plugin. First-party IMS pages use Laravel's session guard; API integrations use scoped tokens (Sanctum); the OIDC provider issues short-lived tokens for Moodle only.

**Alternatives:** Keycloak/Authentik as a separate IdP (rejected: another service to run and secure; revisit if a third system appears), SAML (rejected: heavier and worse tooling), local Moodle accounts (rejected: two credential stores, divergent password policy).

**Reason:** One credential, one MFA policy, one deactivation path. Revoking a user in the IMS terminates LMS access.

**Consequences:**
- Moodle self-registration and manual accounts are disabled.
- Deactivation must also suspend the Moodle account (outbox job, ADR-008).
- The OIDC implementation is security-critical: tests must cover code replay, PKCE verification, redirect-URI allowlisting, and token expiry.

---

## ADR-013: Gateway adapter pattern; ledger is financial truth

**Status:** Accepted · **Date:** 2026-11-11

**Context:** Online payments will come from at least one Pakistani aggregator, plus cash and bank transfer recorded by staff. Gateways retry, duplicate, and lie about state.

**Decision:** Define a `PaymentGateway` contract (initiate, verify signature, parse callback, refund status). Implement adapters per provider. A verified callback **never** writes a payment directly; it enqueues an idempotent command keyed by gateway transaction ID which appends to the IMS payment ledger. Client-supplied amounts/statuses are never trusted.

**Alternatives:** Direct gateway SDK calls scattered in controllers (rejected: untestable, unauditable), external subscription billing (rejected: not the business model).

**Reason:** Testability, provider portability, and a single audited write path for money.

**Consequences:**
- Amounts are validated against the stored invoice before crediting.
- Duplicate callbacks are no-ops.
- Manual payments require an actor, a reference, and an optional receipt file; all are audited.

---

## ADR-014: Progressive Web App instead of a native mobile app for v1

**Status:** Accepted · **Date:** 2026-11-11

**Context:** Students will mostly use phones. A native app means two more codebases and app-store operations.

**Decision:** Ship a responsive, installable **PWA** (manifest, service worker, offline shell for previously viewed pages). Moodle's official app covers off-platform learning.

**Alternatives:** React Native/Flutter app (deferred), do nothing (rejected: mobile is the primary channel).

**Reason:** One codebase, instant updates, no store review.

**Consequences:**
- No offline writes; offline shows cached shell plus a clear "you are offline" state.
- Push notifications are out of scope for v1; email and in-app remain the channels.

---

## ADR-015: English at launch, RTL-ready architecture

**Status:** Accepted · **Date:** 2026-11-11

**Context:** Users are primarily Urdu speakers; the institute wants English first and Urdu/Pashto later. Both later languages are RTL.

**Decision:** English is the only active locale in v1, but every user-facing string is a translation key, and all layout uses RTL-safe primitives (Tailwind logical properties, `dir` on `<html>` from locale). No physical `left`/`right` utilities in new code.

**Alternatives:** Hardcode English and retrofit (rejected: RTL retrofits touch every view), launch multilingual (rejected: doubles content QA with no validated demand).

**Reason:** The cost is near-zero now and very high later.

**Consequences:**
- Reviewers reject PRs introducing hardcoded UI strings or physical direction utilities.
- Numbers, dates and currency use a single formatting layer (`intl`/Carbon) so locale switching is central.
- Generated PDFs must be tested in both directions once RTL is enabled.

---

## ADR-016: Docker Compose on a single VPS; GitHub Actions CI

**Status:** Accepted · **Date:** 2026-11-11

**Context:** Low initial operating cost is an explicit project principle. Expected traffic is modest and predictable.

**Decision:** One VPS runs Docker Compose: app (PHP-FPM + Nginx), queue worker, scheduler, PostgreSQL, Redis, and Moodle. Object storage and error tracking are external managed services. CI on GitHub Actions runs Pint, Larastan, PHPUnit, the front-end build, and an integration job that hits `/health` against real Postgres, Redis and MinIO service containers; deploys are automated from `main` after green CI with a manual approval gate.

**Alternatives:** Kubernetes (rejected: enormous overhead at this scale), managed PaaS for both apps (viable but costlier and constrains Moodle's cron/storage), shared hosting (rejected: no queue workers, no control).

**Reason:** Reproducible environments, cheap, and portable to a bigger box or a managed provider later without rewriting anything.

**Consequences:**
- The VPS is a single point of failure: off-box database backups and R2 file storage are mandatory mitigations.
- Compose files are the deployment contract and must be committed.
- Scaling beyond one box requires revisiting this ADR (move Postgres out, then app horizontal scaling).

---

## ADR-017: Community MinIO build for local Compose

**Status:** Accepted · **Date:** 2026-11-12

**Context:** ADR-009 specifies MinIO for local object storage. The stack pinned `minio/minio:latest` and `minio/mc:latest`, which no longer exist: MinIO deleted both repositories from Docker Hub around 12 September 2026, and the same images on `quay.io` began refusing anonymous pulls on 24 September 2026. MinIO's community edition is source-only and archived, so no official image is coming back. `docker compose up` failed with `pull access denied for minio/minio`, which reads like an authentication problem but is not one.

**Decision:** Local development uses `ghcr.io/coollabsio/minio:latest`, a community rebuild of the MinIO server that also ships the `mc` client the bucket-init service needs. This affects the local environment only: staging and production keep using Cloudflare R2 (ADR-009), and no application code changed.

**Alternatives:** Build MinIO from source in our own Dockerfile (rejected: a Go toolchain and build minutes for a dev-only dependency); use a local-disk disk in development (rejected: S3 semantics — path-style URLs, signed URLs, bucket policies — would go untested until staging, where they are hardest to debug); substitute another S3-compatible server such as SeaweedFS (viable, but moves the dev environment further from production for no benefit while a MinIO rebuild exists).

**Reason:** Keeps local storage behaviour identical to production S3, at zero maintenance cost, and unblocks the stack immediately.

**Consequences:**
- We do not control that build. It is unofficial, AGPL-licensed, and not maintained by MinIO Inc., so local MinIO is **development-only**. It publishes host ports 9000/9001 — never run this stack on a publicly reachable host.
- The image reports `RELEASE.2025-10-15T17-29-55Z`, which is the release that fixes **CVE-2025-62506** (GHSA-jjjj-jwhf-8rgr, CVSS 8.1 — a service-account and STS session-policy bypass leading to privilege escalation), so this build is not knowingly exposed to it. Beware the trap: the *official* Docker Hub tags froze at `RELEASE.2025-09-07T16-13-09Z`, **before** the fix, so restoring an old `minio/minio` tag from a mirror or cache would reintroduce the vulnerability while looking like a harmless rollback.
- The image reference is **pinned by digest** — `ghcr.io/coollabsio/minio:latest@sha256:69b55a1c1c5dc285ce04db96689f5b2102317fc77a50680a1874ca6efd1c87f9` — rather than floated on `:latest`. On an unmaintained repository the tag can be deleted or repointed; a digest is the only reference that cannot change underneath us. The pinned value is the multi-arch **manifest list**, so amd64 CI runners and Apple Silicon machines both resolve it. Bumping it is a deliberate commit, reviewed like any other dependency change.
- GitHub Actions exercises `/health` against real Postgres, Redis and MinIO service containers (the `integration` job), so this configuration is proven on every pull request instead of only by whoever runs Compose locally.
- Revisit this ADR once a supported local S3 server is chosen. Production is unaffected either way.

---

## ADR-018: Branch moves are explicit, super-admin only, and carry a course's batches

**Status:** Accepted (2026-11-13)

**Context:** A record's branch decides who can see it. Making `branch_id` editable would let any branch-scoped edit move students, courses and staff across campuses, and picking a branch from a hidden field is not a permission check. But moves are real operations: a campus closes, a course is taken over by another branch, or a record was filed in the wrong branch.

**Decision:** Branch changes happen only through an explicit "Move to another branch" table action on courses, batches and students, enforced in `BranchMoveService` for super administrators only. The edit forms keep the branch fixed. A course may be moved together with its batches, but only while none of those batches has enrolments. A batch or student with enrolments cannot move at all, and a move is refused when the target branch already uses the course code/slug, batch code or student number. Soft-deleted records cannot be moved, and their identifiers stay reserved: the unique indexes still cover trashed rows, so a live record cannot take a deleted record's code, slug or student number. Every move is audited through the model observers with a before/after `branch_id`.

**Alternatives:** Leave `branch_id` editable for super admins (rejected: it turns a rare, consequential operation into an unnoticed form save with no dependant checks); refuse all course moves until batches are closed (rejected as the only behaviour: it forces staff to delete or fake historical batches, which corrupts the record more than a supervised move); move enrolled batches and their students silently (rejected: an enrolment ties a student to a campus and to fee history, so it needs its own decision).

**Reason:** Keeps the branch a server-enforced boundary with one deliberate, auditable way through it, and makes the batch relationship explicit instead of pretending it can be ignored.

**Consequences:**
- Moving an enrolled cohort means withdrawing/creating enrolments first, which is a future feature rather than a hidden side effect of this action.
- Users cannot be moved yet; staff moves also re-scope sessions and audit history and deserve their own slice.
- The action moves each batch with its own `update()`, so the audit trail has one entry per affected record inside a single transaction.
- Trashed records are history staff cannot see or act on, so a move of one is refused rather than silently changing ownership of unreachable data.
- Reserving the identifiers of deleted records is deliberate: reuse would make a student number or course code ambiguous in audit trails and reports that still reference the deleted row. The consequence is that a target-branch trashed row blocks the move; that is the policy, not an accident.
- Because the guard query cannot see trashed rows, that collision is caught from the database and re-thrown as the same validation error, so staff never see a 500 for an identifier clash. The mapping recognises the Postgres/MySQL constraint name and, where a driver reports only columns (SQLite), matches those instead.
- A unique-index collision that gets past the guard through a genuine race — a row inserted between the check and the write — is mapped the same way.
- The same-branch check runs twice: once on the caller's copy for a fast refusal, and again on the locked row, so a move that a concurrent request already made is refused instead of silently re-applied.
- Batch locks are taken in ascending id order, and the transaction is retried on a concurrency error (`40P01`, `40001`), so a transient lock conflict becomes a replayed move rather than a 500. When the move runs inside a caller's own transaction, or when every retry loses, a deadlock is returned as a retryable validation error instead, because Laravel cannot safely replay a nested transaction. The ordering is defensive: a batch belongs to exactly one course and the course row is locked first, so two moves cannot currently share batch rows.
- A batch may legitimately sit in a branch other than its course's: a course owned by one campus is often delivered as a batch at another, and the batch's branch is what scopes its timetable, room and enrolments. Batch-only moves therefore stay allowed across branches. What must never happen is the reverse — batches stranded when their course leaves — and that is already refused: a course with batches cannot be moved unless the batches move with it (`platform.branch.batches_require_course_move`).
- The dependant checks run inside that transaction after `FOR UPDATE` locks on the record and its batches. An insert into `enrollments` takes a KEY SHARE lock on those rows and therefore waits behind the move, so a cohort cannot acquire its first student between the guard and the write.

---

## ADR-019: Safepay as the one live payment provider

**Status:** Accepted (2026-12-03)

**Context:** Phase 4 cannot be exited until an invoice can be settled online (FR-FIN-06), and ADR-013 deliberately left the provider open behind an adapter contract. Merchant KYC is the longest external lead time in the project, so the choice and the onboarding packet have to exist before the rest of Phase 4 finishes — otherwise the exit criteria wait on an account nobody applied for.

Three candidates were considered. **Safepay** publishes its pricing, issues sandbox keys on self-signup, and signs webhooks with an HMAC over the raw body. **PayFast (Pakistan)** onboards in 3–4 working days but its hosted-checkout IPN is an unsigned form post to the merchant's `CHECKOUT_URL`; accepting it as a payment instruction needs a second, outbound status call, which the current contract (verify a signature, parse a body) does not model. **JazzCash/Easypaisa direct** sign their callbacks (`pp_SecureHash`) but require a bank account and per-wallet onboarding, and cover wallets only rather than cards plus wallets.

**Decision:** Safepay is the single live provider. `SafepayGateway` implements `PaymentGateway` (name, `verifySignature`, `parseCallback`), is selected only by `PAYMENT_GATEWAY_DRIVER=safepay`, and is bound in `AppServiceProvider` next to the fake adapter. Callbacks are verified as `sha256=<hex>` HMAC-SHA256 over `<X-SFPY-TIMESTAMP>.<raw body>`, with the secret as issued and base64-decoded, plus the legacy body-only scheme; a timestamp older than the tolerance (300 s) is refused. Amounts arrive in PKR and are converted to paisa on the digits, never by float multiplication. The invoice is matched on `data.metadata.order_id`, falling back to `data.reference`; `data.tracker` is the idempotency key.

**Alternatives:** PayFast (rejected: unsigned IPN forces an outbound confirmation the contract does not have, and a provider-specific status call inside signature verification would be untestable); a direct wallet integration (rejected: wallets only, longer onboarding, and one gateway already covers cards, wallets and Raast); Stripe/PayPal (rejected: no local merchant onboarding for a Pakistani institute).

**Reason:** It satisfies ADR-013's "verified callback, never trust client state" rule with a documented signature scheme, can be integrated in the sandbox today, and charges per transaction rather than a setup fee.

**Consequences:**
- Signup is digital: NTN, CNIC of the signatory, a bank account in the institute's name, and a utility bill as proof of address. Sandbox credentials arrive on signup; production approval is the external delay and is tracked as the Phase 4 lead item.
- The adapter is proven against fixture payloads in `SafepayGatewayTest`; it is **not** proven against a live delivery until the sandbox secret is in place. The first sandbox webhook must be checked against the stored `webhook_events` row before `PAYMENT_GATEWAY_DRIVER` changes in production.
- Checkout initiation (create tracker → session URL) is not part of this slice; the portal action that redirects a student lands with the student portal, and needs the API keys the sandbox already has.
- The webhook secret is per environment. A sandbox secret in production would accept sandbox callbacks, so the secret is a deploy-time variable, never a default.
- Refunds stay manual (started in the dashboard) until the gateway refund API is wrapped; the IMS refund flow records the approved refund offline as it does today.
- Reconciliation still compares settlement reports by hand until the daily variance job lands.
