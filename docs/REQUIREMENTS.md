# Requirements Specification

Status: approved for implementation. Every requirement has an ID used in commits, tests and PR descriptions (`FR-ADM-03`).

Priority: **P1** = v1 must-have · **P2** = v1 if schedule allows · **P3** = post-v1

---

## 1. Functional Requirements

### 1.1 Public Website (`FR-WEB`)

| ID | Requirement | Priority | Acceptance criteria |
|---|---|---|---|
| FR-WEB-01 | Public home, about, contact pages | P1 | Pages render server-side, are indexable, and load under 2.5 s LCP on a 4G profile |
| FR-WEB-02 | Course catalog listing with filters (category, mode, level, duration) | P1 | Filtering is server-side and produces shareable URLs; only published+active courses appear |
| FR-WEB-03 | Course detail page with fee, duration, syllabus, batch schedule, instructor | P1 | Shows next batch start date and seats remaining; "Apply" CTA carries the course into the application |
| FR-WEB-04 | Instructor public profiles | P2 | Only instructors flagged `public_profile` appear |
| FR-WEB-05 | FAQ and contact form | P1 | Submission stores an enquiry record and notifies admissions; rate-limited to prevent spam |
| FR-WEB-06 | SEO: sitemap, canonical URLs, Open Graph, structured data for courses | P2 | `sitemap.xml` lists all published courses; valid Course schema |
| FR-WEB-07 | Dynamic content editable by staff (pages, banners, FAQs) | P2 | Non-developers can edit copy without a deploy |

### 1.2 Accounts and Admissions (`FR-ADM`)

| ID | Requirement | Priority | Acceptance criteria |
|---|---|---|---|
| FR-ADM-01 | Applicant self-registration with email verification | P1 | Unverified accounts cannot submit an application; verification link expires in 24 h |
| FR-ADM-02 | Online application form per course intake | P1 | Required fields validated server-side; duplicates for the same applicant+course within 24 h are blocked |
| FR-ADM-03 | Document upload (photo, CNIC/B-form, last transcript) | P1 | Accepts PDF/JPG/PNG ≤ 5 MB; stores metadata + checksum; previewable by admissions |
| FR-ADM-04 | Application tracking for the applicant | P1 | Status timeline visible: submitted → under review → decision → offer → enrolled/rejected |
| FR-ADM-05 | Admissions review queue for officers | P1 | Officers see only assigned/branch applications; each decision requires a reason code |
| FR-ADM-06 | Approval creates offer with expiry and seat hold | P1 | Offer expiry defaults to 7 days; expired offers release the held seat automatically |(Done)
| FR-ADM-07 | Rejection with reason and notification | P1 | Applicant is emailed; rejection is final but appealable by an admin (audited) |
| FR-ADM-08 | Seat capacity enforcement per batch | P1 | Concurrent acceptances cannot exceed capacity (transactional check) |
| FR-ADM-09 | Application → Student conversion | P1 | Converting issues a unique student ID, copies verified documents, and is idempotent |
| FR-ADM-10 | Bulk import of walk-in applications | P2 | CSV import with a dry-run preview and per-row error report |

### 1.3 Student Management (`FR-STU`)

| ID | Requirement | Priority | Acceptance criteria |
|---|---|---|---|
| FR-STU-01 | Student profile with demographics, contact, status | P1 | Status lifecycle enforced: applicant → active → on_hold → graduated / withdrawn / dismissed; invalid transitions rejected |
| FR-STU-02 | Institute-assigned student ID | P1 | Format `INS-YYYY-NNNNN`, generated in a transactional sequence, never reused after deletion |
| FR-STU-03 | Guardian records (1–2 per student) | P1 | Guardian may be shared between siblings (one guardian, many students) |
| FR-STU-04 | Document vault with type and expiry | P1 | Expiring documents surface in a report 30 days before expiry |
| FR-STU-05 | Enrollment history and current status | P1 | Shows every enrollment with batch, dates, and LMS sync state |
| FR-STU-06 | Academic record per enrollment | P1 | Exam results and completion status visible in one view |
| FR-STU-07 | Financial record per enrollment | P1 | Outstanding, paid, discounts and refunds reconcile to the ledger |
| FR-STU-08 | Communication history | P2 | Every email/SMS sent to the student is logged with template and status |
| FR-STU-09 | Student search (name, ID, phone, CNIC, email) | P1 | Results in < 500 ms for 10k students; respects branch scoping |
| FR-STU-10 | Student self-service profile update with staff approval | P2 | Sensitive fields (name, CNIC, DOB) require approval and are audited |

### 1.4 Academic Management (`FR-ACA`)

| ID | Requirement | Priority | Acceptance criteria |
|---|---|---|---|
| FR-ACA-01 | Program and course catalog management | P1 | A course has a code, duration, sessions, fee structure, and publish state |
| FR-ACA-02 | Batch creation with schedule, capacity, mode, instructor | P1 | Cannot create a batch whose sessions overlap an instructor's existing batch |
| FR-ACA-03 | Timetable sessions (date, start/end, room, mode) | P1 | Generated from a recurring pattern, then individually editable |
| FR-ACA-04 | Enrollment into a batch | P1 | Blocked when the batch is full, the student is inactive, or fees are unpaid past a configured grace |
| FR-ACA-05 | Attendance capture per session | P1 | Supports present/absent/late/excused; one record per student per session (DB-enforced unique) |
| FR-ACA-06 | QR self check-in per session | P2 | Token is session-bound and expires 30 min after session start; one check-in per student |
| FR-ACA-07 | Attendance percentage and threshold alerts | P1 | Percentage computed from sessions held (not scheduled); students under 75% flagged |
| FR-ACA-08 | Exams per batch with date, type, marks, weight | P1 | Total weight must equal 100 or be explicitly marked partial |
| FR-ACA-09 | Marks entry by instructor, with submission lock | P1 | Instructors may edit before submission; after approval only admins edit (audited) |
| FR-ACA-10 | Result computation and publication | P1 | Grade boundaries are configurable; publication is an explicit action that notifies students |
| FR-ACA-11 | Transcript / result card PDF | P2 | Signed download link; shows enrollment, exams, marks, grade |
| FR-ACA-12 | Institute certificate issuance | P1 | Requires attendance ≥ threshold, fees cleared, result published; serial is unique and immutable |
| FR-ACA-13 | Public certificate verification | P1 | `/verify/{serial}` returns valid / revoked / not-found without exposing personal data beyond name, course, date |
| FR-ACA-14 | Certificate revocation and re-issue | P1 | Revocation requires a reason; re-issue references the original serial |

### 1.5 Finance (`FR-FIN`)

| ID | Requirement | Priority | Acceptance criteria |
|---|---|---|---|
| FR-FIN-01 | Fee structure per course (total, components) | P1 | Components sum exactly to the total; changing a structure never alters existing invoices |
| FR-FIN-02 | Installment plan generation | P1 | Plan sums to the payable amount; due dates ordered and in the future at creation |
| FR-FIN-03 | Discounts and scholarships | P1 | Fixed or percentage, with reason, approver, and audit trail; percentage rounding documented |
| FR-FIN-04 | Invoice generation on enrollment | P1 | Idempotent: re-running never duplicates an invoice for the same enrollment+plan |
| FR-FIN-05 | Offline payment recording (cash/bank transfer) | P1 | Requires collector, date, reference, and optional receipt file; posts to ledger |
| FR-FIN-06 | Online payment via gateway | P1 | Verified callback only; amount must match an outstanding invoice; duplicate callbacks are no-ops |
| FR-FIN-07 | Receipt PDF and email | P1 | Receipt number is unique and sequential per branch per year |
| FR-FIN-08 | Refund processing with approval | P1 | Refund cannot exceed net paid; requires approval by a role other than the requester |
| FR-FIN-09 | Outstanding balance and aging report | P1 | Buckets: current, 1–30, 31–60, 60+ days |
| FR-FIN-10 | Daily collection and cash reconciliation | P2 | Total by method per day reconciles against ledger with zero unexplained variance |
| FR-FIN-11 | Financial ledger (append-only) | P1 | Every financial mutation writes a ledger entry; entries are never updated or deleted |
| FR-FIN-12 | Fee waiver for staff/dependents | P3 | Deferred |

### 1.6 Learning / LMS Integration (`FR-LMS`)

| ID | Requirement | Priority | Acceptance criteria |
|---|---|---|---|
| FR-LMS-01 | Single sign-on into Moodle | P1 | Logged-in IMS user reaches their Moodle dashboard without re-entering credentials |
| FR-LMS-02 | Moodle user provisioning | P1 | Creating an active student/user enqueues a Moodle user creation; retried until success |
| FR-LMS-03 | Course mapping (IMS course ↔ Moodle course) | P1 | One IMS course maps to exactly one Moodle course per delivery mode; mapping is unique |
| FR-LMS-04 | Enrollment provisioning and revocation | P1 | Enrolling adds the student to the mapped Moodle course; withdrawal/unpaid suspension removes access |
| FR-LMS-05 | Suspend on non-payment, restore on payment | P2 | Suspension is reversible and preserves Moodle progress |
| FR-LMS-06 | Progress and grade pull | P1 | Daily sync stores completion % and course grade; never writes grades back to Moodle from the IMS |
| FR-LMS-07 | Visible sync status per student | P1 | UI shows `not_linked / pending / active / failed` with a manual retry action |
| FR-LMS-08 | Deep links into learning | P1 | Student portal links directly to the mapped Moodle course, not a generic Moodle home |
| FR-LMS-09 | Integration audit log | P1 | Every outbound call records function, payload hash, response status, duration |
| FR-LMS-10 | Demo/sandbox Moodle environment | P2 | Staging IMS points to staging Moodle; never to production data |

### 1.7 Student and Instructor Portals (`FR-POR`)

| ID | Requirement | Priority | Acceptance criteria |
|---|---|---|---|
| FR-POR-01 | Student dashboard: enrollment, next class, dues, attendance %, result, LMS link | P1 | Loads in one query set; no N+1; works at 360 px width |
| FR-POR-02 | Student fee statement and receipts | P1 | Downloadable receipts only for payments actually recorded |
| FR-POR-03 | Student attendance detail | P1 | Per-session history with dates and statuses |
| FR-POR-04 | Student announcements/notifications | P2 | Read/unread state persisted in-app |
| FR-POR-05 | Instructor dashboard: today's sessions, rosters, pending marks | P1 | Instructor sees only assigned batches (policy-enforced) |
| FR-POR-06 | Instructor attendance marking (mobile-first) | P1 | Mark a full roster in under 60 seconds on a phone |
| FR-POR-07 | Instructor marks entry and submission | P1 | Submission locks editing; requires all roster students to have marks or an explicit absent |
| FR-POR-08 | Instructor profile/availability self-service | P3 | Deferred |
| FR-POR-09 | PWA install and offline shell | P2 | Installable; previously viewed pages show a cached shell when offline |

### 1.8 Notifications (`FR-NOT`)

| ID | Requirement | Priority | Acceptance criteria |
|---|---|---|---|
| FR-NOT-01 | Transactional email (verification, offer, receipt, result, certificate) | P1 | Sent via queue; failures retried 3× then logged and surfaced to admins |
| FR-NOT-02 | Templated, localized messages | P1 | Templates use translation keys; no hardcoded English in code |
| FR-NOT-03 | In-app notification centre | P2 | Unread count in header; mark-as-read |
| FR-NOT-04 | SMS channel | P3 | Requires provider contract; adapter interface exists at launch |
| FR-NOT-05 | WhatsApp channel | P3 | Requires Meta Cloud API credentials and template approval |

### 1.9 Reporting and Administration (`FR-RPT`)

| ID | Requirement | Priority | Acceptance criteria |
|---|---|---|---|
| FR-RPT-01 | Admissions funnel report | P1 | Counts by stage, course, date range, branch |
| FR-RPT-02 | Enrollment report by course/batch/branch/period | P1 | Exportable to CSV/XLSX |
| FR-RPT-03 | Attendance report (student, batch, instructor) | P1 | Percentages match per-student views exactly |
| FR-RPT-04 | Financial reports: collections, outstanding, aging, refunds | P1 | Totals equal ledger sums for the same filter |
| FR-RPT-05 | Results report per batch | P1 | Pass/fail counts, averages, grade distribution |
| FR-RPT-06 | LMS engagement report | P2 | Completion % and last access per enrolled student |
| FR-RPT-07 | Role and permission management | P1 | Changes take effect immediately and are audited |
| FR-RPT-08 | Branch management | P1 | Deactivating a branch blocks new enrollments but preserves history |
| FR-RPT-09 | Audit log viewer | P1 | Filterable by actor, entity, action, date; read-only |
| FR-RPT-10 | System settings (fees grace period, thresholds, timezone, branding) | P1 | Persisted, validated, and cached with explicit invalidation |
| FR-RPT-11 | Data export for backups/accountant | P2 | Signed, time-limited export of students and finance for a period |

---

## 2. Non-Functional Requirements

Quantified so they can be tested. Targets are for a single VPS deployment.

### 2.1 Performance (`NFR-PERF`)

| ID | Requirement |
|---|---|
| NFR-PERF-01 | p95 server response < 400 ms for authenticated page loads; < 800 ms for report pages |
| NFR-PERF-02 | Public pages: LCP < 2.5 s, CLS < 0.1 on a 4G/mid-range mobile profile |
| NFR-PERF-03 | Student search returns in < 500 ms at 10,000 students |
| NFR-PERF-04 | Roster attendance page renders ≤ 60 students in < 700 ms |
| NFR-PERF-05 | PDF generation (receipt, certificate) completes in < 3 s, run on a queue when batched |
| NFR-PERF-06 | No N+1 queries in any list view; query count asserted in tests for critical screens |
| NFR-PERF-07 | Sustains 200 concurrent authenticated users with p95 < 1 s |

### 2.2 Availability and Recovery (`NFR-AVL`)

| ID | Requirement |
|---|---|
| NFR-AVL-01 | Target availability 99.5% monthly for the IMS; planned maintenance off-peak |
| NFR-AVL-02 | **RPO 24 h**, **RTO 4 h** for the IMS database |
| NFR-AVL-03 | **RPO 1 h**, **RTO 8 h** for Moodle (course content changes are less frequent but authoring is expensive to reproduce) |
| NFR-AVL-04 | A restore rehearsal is performed and documented before go-live, then quarterly |
| NFR-AVL-05 | A Moodle outage must not block IMS admissions, enrollment or payment recording (outbox decoupling) |
| NFR-AVL-06 | Queue/worker outage delays sync but never loses outbox records; backlog alarms at 100 pending jobs or 15 min age |

### 2.3 Security (`NFR-SEC`)

Target: **OWASP ASVS Level 2**. Full detail in `docs/SECURITY.md`.

| ID | Requirement |
|---|---|
| NFR-SEC-01 | Argon2id password hashing; minimum 10 characters; breached-password check at registration |
| NFR-SEC-02 | TOTP MFA mandatory for all staff roles; optional for students |
| NFR-SEC-03 | Every mutating request authorized server-side; frontend hiding is never the control |
| NFR-SEC-04 | Branch scoping enforced in query layer and policies, with tests proving cross-branch denial |
| NFR-SEC-05 | Uploads: allowlisted types, 5 MB documents / 2 MB images, content-sniffed, stored off the web root |
| NFR-SEC-06 | Rate limits: login 5/min per IP+identity, API 60/min per token, OTP 3/min, public forms 10/min |
| NFR-SEC-07 | Audit log is append-only; privileged and financial actions record actor, IP, before/after |
| NFR-SEC-08 | No secret in source control; `.env` only for local; production secrets injected |
| NFR-SEC-09 | Security headers: HSTS, CSP (no `unsafe-inline` in production), X-Content-Type-Options, Referrer-Policy, frame-ancestors 'none' |
| NFR-SEC-10 | Dependency audit (`composer audit`, `npm audit`) blocks merge on high/critical |

### 2.4 Usability and Accessibility (`NFR-UX`)

| ID | Requirement |
|---|---|
| NFR-UX-01 | WCAG 2.2 AA for the public site, portals and admin forms (contrast, focus, labels, keyboard) |
| NFR-UX-02 | Fully usable at 360×640; no horizontal scroll on primary flows |
| NFR-UX-03 | Instructor attendance and student dashboard are thumb-reachable on a phone |
| NFR-UX-04 | Every destructive action requires confirmation and states what will be affected |
| NFR-UX-05 | All user-facing strings live in translation files (RTL readiness, ADR-015) |
| NFR-UX-06 | Forms preserve input on validation failure and show field-level errors |

### 2.5 Maintainability (`NFR-MNT`)

| ID | Requirement |
|---|---|
| NFR-MNT-01 | PHPUnit test suites: feature tests for every business rule; unit tests for money, attendance %, grading, eligibility |
| NFR-MNT-02 | Line coverage ≥ 70% overall; ≥ 90% on `Finance`, `Admissions` eligibility and certificate rules |
| NFR-MNT-03 | Larastan level 6+ passing; Pint clean |
| NFR-MNT-04 | All schema changes via migrations; no manual production SQL |
| NFR-MNT-05 | Every module has a README stating responsibilities and public service classes |
| NFR-MNT-06 | API documented with OpenAPI/Scribe, generated from code |
| NFR-MNT-07 | Structured JSON logs with request ID propagation to queue jobs |

### 2.6 Portability and Localization (`NFR-LOC`)

| ID | Requirement |
|---|---|
| NFR-LOC-01 | Timestamps stored in UTC; rendered in `Asia/Karachi` |
| NFR-LOC-02 | Money stored as integer paisa; displayed as `Rs 1,234.50` |
| NFR-LOC-03 | Layout uses logical properties; enabling an RTL locale must not require markup changes |
| NFR-LOC-04 | Locale, currency and timezone are configurable per branch |

### 2.7 Browser Support (`NFR-BRS`)

Last 2 versions of Chrome, Edge, Firefox, Safari; Android Chrome 120+; iOS Safari 16+. Internet Explorer is unsupported.

---

## 3. Out of Scope for v1

See `PROJECT.md` §10. Any request for these must first amend that table via an ADR.
