# Development Roadmap

See [current phase status](COMPLETION_PLAN.md#phase-status-on-14-december-2026) for the distinction between working features and launch approval. The local practice site and recovery utility are documented in [Local recovery](LOCAL_RECOVERY.md). [Institute reports](START_HERE.md#download-a-report) includes downloadable admissions, enrollment, finance, overdue balances, attendance and learning results. Live access still requires provider setup and acceptance.

**14 December 2026 review** · This is the historical phase checklist. See the [completion plan](COMPLETION_PLAN.md) for evidence, remaining work and revised effort, and the [requirements tracker](REQUIREMENTS_TRACKER.md) for sign-off. Checkboxes alone do not establish readiness of the current build.

Estimates assume one experienced full-stack developer with AI assistance, part-time design support, and an available institute stakeholder for decisions. Durations are working weeks, not calendar promises.

Phases are sequential. **Do not start a phase before the previous phase's exit criteria are met.**

---

## Phase 0 — Discovery and Architecture ✅ Complete (2026-11-11)

- [x] Confirm business requirements
- [x] Evaluate LMS candidates and select (Moodle 5.3 LTS — ADR-001)
- [x] Define system boundaries
- [x] Define data ownership, including attendance and certificates (ADR-005, ADR-006)
- [x] Define integration strategy
- [x] Select technology stack (ADR-002 to ADR-004)
- [x] Approve architecture

**Exit criteria:** `DECISIONS.md` contains accepted ADRs; `ARCHITECTURE.md`, `DATA_MODEL.md`, `API_AND_INTEGRATION.md`, `SECURITY.md` are complete and consistent. **Met.**

---

## Phase 1 — Engineering Foundation (2 weeks)

- [x] Git repository, initial commit, `.gitignore` verified (branch protection is set on the remote, not locally)
- [x] Laravel 13 skeleton on PHP 8.4; module directory structure created
- [x] Docker Compose: app, nginx, postgres, redis, minio, mailpit, moodle (dev profile)
- [x] `.env.example` complete and documented
- [x] CI: Pint, Larastan level 6, PHPUnit, JS build; failing pipeline blocks merge
- [x] Authentication: login, logout, password reset, email verification, session hardening
- [x] RBAC: roles, permissions, branch scope, policies, seeded reference data
- [x] MFA (TOTP) for staff + enforcement
- [x] Audit logging service + `plt_audit_logs`
- [x] Base layout: navigation shell, RTL-safe primitives, self-contained error pages
- [x] `Money` value object and `Money` tests (`Settings` service deferred to Phase 2 — see below)
- [x] `/health` endpoint (database, Redis, storage, Moodle). Sentry installed; DSN wiring in staging still open
- [x] Filament panel bootstrapped with roles visible

**Exit criteria:** a seeded super admin can log in with MFA, create a branch and a staff user, and every action appears in the audit log. CI is green and blocks on failure. Compose brings the whole stack up with one command.

**Deferred:** the `Settings` service moves to Phase 2. Phase 1 has no consumer for it — launch defaults live in `config/institute.php`, branch-specific values live on the branch record, and anything else is a constant. Phase 2 is where institutional values first need to change without a deploy (default currency, fee grace days, student-number prefix). Building the store before the features that read it would produce settings nobody exercises, which is exactly the kind of untested surface this project avoids. Recorded here so it is a deliberate deferral rather than a silently dropped checkbox.

---

## Phase 2 — Academic Catalog and Students (2.5 weeks)

- [x] Branches (shipped in Phase 1), programs, courses (with publish state), fee structures (structure only, versioned and append-only)
- [x] Settings service (carried from Phase 1): currency, fee grace days, numbering prefixes, cached and branch-overridable (branch → institute default → shipped config; admin UI still to come)
- [x] Catalog seeders with realistic demo data (3 programs, 6 courses, first fee version each); student demo data arrives with student CRUD
- [x] Batches, timetable session generation and editing (weekly pattern, instructor double-booking rejected, sessions editable)
- [x] Student CRUD, student ID sequence, status lifecycle (branches own their numbering; transitions are explicit moves)
- [x] Guardians and student-guardian links (one primary guardian per student, shared across siblings)
- [x] Document upload with type/expiry and signed download (private disk, short-lived signed links, delete removes the object)
- [x] Student search and list views with branch scoping
- [x] Enrollment into a batch with eligibility checks (seat, branch, student status, duplicate guard) — pulled forward from Phase 3
- [x] Seeders with realistic demo data for students (12 students enrolled across the seeded batches)

**Exit criteria:** staff can create a course, a batch with sessions, add a student with documents, and find that student by name/phone/ID. Cross-branch access tests pass.

---

## Phase 2.1 — Catalog hardening (0.5 week, added 2026-11-13)

Small gaps found while using the Phase 2 screens. None block Phase 3, all get more expensive once real data exists.

- [x] Cross-branch HTTP authorization tests: a branch admin requesting another branch's record receives 404, not merely an invisible link (follow-up 2) — done 2026-11-13, and they found that the staff panel never set the branch context, so its tables were unscoped. Write-side coverage follows the same day: foreign course ids on create, injected branch ids, settings scope and document links
- [x] Manual and weekly scheduling check for overlapping rooms, batches and instructors within the branch. Adjacent classes and reuse of a room name at a different campus are allowed.
- [x] Branch-scoped settings UI: saving writes the actor's branch values, and only a super administrator writes the institute default (follow-up 13, 2026-11-13)
- [x] Explicit audited "move to branch" action for super admins, refused while dependent records exist (2026-11-13)

---

## Phase 3 — Admissions and Enrollment (3 weeks)

- [x] Public catalog: published courses on the home page, `/catalog` listing and a course detail page with fee and syllabus (2026-11-13)
- [x] Public contact and FAQ pages
- [x] Applicant registration with email verification — `/apply`, `/apply/login`, `/apply/status`, signed verification links and resend (2026-11-13)
- [x] Application form with document upload and duplicate guard (2026-11-18)
- [x] Application status tracking for applicants (2026-11-21): decision reason and notes, decision date, offered deadline and date in the applicant's timezone, their own documents with a replacement window before a decision, earlier applications, actionable rejection, approval-without-offer copy, expired-offer recovery, update marker, and a fallback when a decided status has no decision row
- [x] Admissions review queue, decision with reason codes, notifications (2026-11-19)
- [x] Offers with seat hold and expiry job (2026-11-19)
- [x] Capacity enforcement under concurrency (atomic lock test) — 2026-11-21, Postgres-only
- [x] Application → student conversion (idempotent) — 2026-11-21, runs as part of accepting an offer
- [x] Price lock: an enrollment records the fee-structure version and payable amount, so a later price change never rewrites an agreed fee (follow-up 1) — 2026-11-21

**Exit criteria:** a visitor applies, an officer approves, an offer is issued and accepted, and a student with an enrollment is created — end to end, with tests covering duplicate submission, expired offer, offer-interception and conversion rerun. **Met** (2026-11-21): the review queue, decision modal, offer expiry job, accept/decline endpoints, conversion (including its rerun and locked price) and the batch-row locks behind capacity all carry tests; the lock tests run against Postgres in CI.

---

## Phase 4 — Fees, Payments and Reporting

- [ ] Fee assignment, discounts and scholarships with approval
- [x] Invoice generation (idempotent) and installment scheduling
- [x] Offline payment recording with a generated receipt PDF
- [ ] Gateway adapter contract + one live provider + fake adapter for tests
- [x] Payment webhook verification, duplicate prevention, ledger posting and bounded recovery in automated tests
- [x] Receipt numbering, PDF and local email
- [x] Refunds with two-person approval
- [x] Live outstanding fees by installment age and collections by period
- [x] Ledger reconciliation job and variance report

**Exit criteria:** an invoice can be settled offline and online; duplicate webhooks cause no duplicate payments; refunds require two humans; the aging report equals the sum of the ledger for the same filter. Money tests cover rounding and overpayment.

---

## Phase 5 — LMS Integration (3 weeks)

- [ ] Moodle 5.3 LTS instance configured: OIDC-only auth, self-registration off, WS user with allowlisted functions
- [ ] OIDC provider in the IMS (authorization code + PKCE) with security tests
- [x] User provisioning via outbox (create/update/suspend)
- [x] Course mapping UI and `lrn_course_mappings`
- [ ] Enrollment push and revocation on withdrawal/unpaid suspension
- [x] Nightly pull: completion, grades, last access → `lrn_progress_snapshots` — 2026-12-11, one row per enrolment per day; `learning:pull-progress` runs it on demand
- [x] Integration Issues screen: failed/dead jobs with retry — 2026-12-12, the Failed tab shows rows still retrying with their reason, and "Retry now" releases one for the next sync run
- [x] Sync status surfaced per student and per enrollment — 2026-12-11, one service answers both; the student list and the batch roster show it
- [x] Permission-checked course links in the student portal for confirmed enrollments when a Moodle portal is configured
- [ ] Failure-injection tests: Moodle down, timeout, error payload, duplicate enrolment

**Exit criteria:** a student accepts an offer, pays, enrolls, clicks "Start learning" and lands inside the correct Moodle course without a second login; withdrawing them removes access within one sync cycle; a Moodle outage produces dead jobs that can be retried successfully afterwards.

---

## Phase 6 — Attendance, Exams, Results, Certificates (3 weeks)

- [x] Manual register for assigned sessions with four statuses, audited corrections and a mobile layout
- [x] QR check-in with expiring session token
- [x] Attendance percentage computation and threshold alerts
- [x] Exam setup and marks entry with submission lock
- [x] Grade scales, result computation, publication with notification
- [x] Result card PDF
- [x] Certificate eligibility rules (attendance + fees + result)
- [x] Certificate issuance with serial, PDF, and template version
- [x] Public verification, revocation and reissue
- [x] Batch grade distribution and attendance report

**Exit criteria:** attendance can be taken on a phone in under a minute; a student under the attendance threshold cannot be issued a certificate; an unpaid student cannot be issued a certificate; a certificate verifies publicly and fails verification after revocation.

---

## Phase 7 — Portals and Notifications (2.5 weeks)

- [x] Student dashboard, fee statement, attendance detail, results, certificates
- [x] Instructor dashboard, rosters, attendance, marks entry
- [ ] Extend academic notification templates and delivery logging to all remaining events
- [ ] Guardian notifications: same-day absence alerts and fee reminders to the primary guardian over SMS/WhatsApp (follow-up 8)
- [x] Document expiry watch: flag documents expiring within 30 days on the dashboard and by email (follow-up 9)
- [x] Operations dashboard with occupancy, held places, intake this month, expiring documents and overdue invoice counts
- [x] Academic notification centre with persisted read state
- [x] PWA manifest, service worker, offline shell
- [ ] Accessibility pass (WCAG 2.2 AA) on primary flows
- [ ] Mobile QA at 360 px

**Exit criteria:** every role completes its primary daily task on a phone without horizontal scrolling; axe reports no critical issues on primary flows; notification failures are visible to admins.

---

## Phase 8 — Hardening and Launch (2.5 weeks)

- [ ] Performance: index review, N+1 elimination, p95 targets measured and met
- [ ] Security: ASVS L2 self-assessment, penetration test, findings closed
- [ ] Backup automation + documented restore rehearsal
- [x] Audit log viewer: search by actor, entity and date without SQL (follow-up 6)
- [ ] Retention and purge jobs implementing `DATA_MODEL.md` §7, never touching ledger, audit or certificate rows (follow-up 12)
- [ ] Monitoring: uptime, queue depth, outbox dead count, error rate; alerts wired
- [ ] Seed production reference data (roles, permissions, grade scales, document types, branches)
- [ ] Moodle production configuration and content migration plan for existing courses
- [ ] Staff training material and a one-page operations runbook (deploy, rollback, retry sync, restore)
- [ ] Go-live checklist signed off

**Exit criteria:** all NFR targets measured; restore rehearsal passed; no open high/critical security findings; runbook exists and has been followed once by someone other than its author.

---

## Phase 9 — Post-Launch (ongoing)

Ordered by expected value:

- [ ] SMS and WhatsApp channels
- [ ] Parent/guardian portal
- [ ] Advanced analytics dashboard (cohort retention, instructor performance)
- [ ] Accounting export / general ledger integration
- [ ] Multi-branch rollout UI
- [ ] AI learning assistant (only with a validated requirement and cost model)
- [ ] Biometric or ID-card attendance hardware

---

## Milestones

| Milestone | Meaning | Target |
|---|---|---|
| **M1** | Foundation ready — auth, RBAC, audit, CI, Compose | end of Phase 1 |
| **M2** | Institute data model usable — catalog, batches, students | end of Phase 2 |
| **M3** | Admissions live end to end | end of Phase 3 |
| **M4** | Money is trustworthy — invoices, payments, ledger | end of Phase 4 |
| **M5** | Learning connected — SSO and sync working | end of Phase 5 |
| **M6** | Academics complete — attendance, results, certificates | end of Phase 6 |
| **M7** | Production launch | end of Phase 8 |

Total to launch: **~21–22 working weeks** with one developer. The critical path is Phase 3 → 4 → 5; Phases 6 and 7 can partially overlap with Phase 5 if a second pair of hands is available.

## Candidate Follow-ups (ranked 2026-11-13)

Ideas raised while reviewing Phase 2. Scheduled into the phases above where they fit; the rest stay here as candidates. Ranking is by operational value, not effort.

| # | Follow-up | Why it matters | Scheduled |
|---|---|---|---|
| 1 | Price lock at enrollment | Without it, a catalog price change silently rewrites what existing students owe | Phase 3 |
| 2 | Cross-branch HTTP authorization tests | Proves branch scoping is enforced, not just filtered from lists | Phase 2.1 |
| 3 | Room / batch-overlap clash detection | A double-booked room is a daily, visible failure that erodes staff trust | Phase 2.1 |
| 4 | Admissions funnel end to end | The reason the product exists; every later phase depends on it | Phase 3 |
| 5 | Excel/CSV import of existing students | The most common reason this kind of system is abandoned in month two | Phase 3 |
| 6 | Audit log viewer | Auditing has written every change since Phase 1; nobody can read it without SQL | Phase 8 |
| 7 | Duplicate student detection | Two records per person later breaks fees, attendance and certificates | Phase 3 |
| 8 | Guardian notifications | The feature institutes actually mean by "a system": parents hear the same day | Phase 7 |
| 9 | Document expiry watch | Turns a stored expiry date into a service instead of dead data | Phase 7 |
| 10 | Staff invitations | Stops an admin knowing every staff password | Phase 3 |
| 11 | Backup restore rehearsal | An untested backup is a hope, not a backup | Phase 8 (existing item) |
| 12 | Retention and purge jobs | `DATA_MODEL.md` §7 promises retention that nothing enforces yet | Phase 8 |
| 13 | Branch-scoped settings UI | Admins will assume a global change was branch-local | Phase 2.1 |
| 14 | Operations dashboard | Makes capacity and enrollment trends visible to the people running the branch | Phase 7 |

Deliberately not scheduled: a native mobile app (ADR-014 covers it with the PWA) and Moodle integration (Phase 5 needs real enrollments and fees first).

## Sequencing Risks

| Risk | Mitigation |
|---|---|
| Moodle SSO configuration takes longer than estimated | Spike it in week 1 of Phase 5 against staging before building the rest |
| Gateway onboarding/approval delays (KYC, merchant account) | Start merchant onboarding during Phase 3; keep the fake adapter so development never blocks |
| Stakeholder availability for decision points | Book weekly 30-min decision slots from Phase 1 |
| Scope creep from "small" requests | Any addition to `PROJECT.md` §10 requires an ADR and a schedule swap, not an "also" |
| Real content unavailable for Moodle | Author two representative courses in Phase 5 as a template for staff |
