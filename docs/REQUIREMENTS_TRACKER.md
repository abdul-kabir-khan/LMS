# LMS2 requirements tracker

**Local progress after the baseline** · These checks apply to the 14 December Windows demonstration build. The counts below preserve the audit at the original revision. Institute acceptance is still pending.

| Requirement | Evidence and remaining work |
|---|---|
| FR-RPT-01/02/03/04/06/11 | InstituteReportTest covers filtered staff reports, cross-branch denial, permission checks, formula-safe exports, signed download expiry and missing progress. ApplicationConversionTest compares the finance export to a payment and refund. |
| FR-LMS-02/04/05/08 | EnrollmentMoodleSyncTest covers withdrawal races and reinstatement. LearningPortalTest checks current ownership, confirmed access, suspension and reading order. ProgressSnapshotPullTest covers the activity response, classroom changes, hidden grades and malformed progress. The local Moodle check compares actual activities and service responses. Live Moodle identity and payment synchronization still need acceptance. |
| FR-WEB-01/02/03/05 | PublicCatalogTest and AdmissionsEnquiryTest cover the new site pages, filters and enquiry handling. Confirm the institute's real course copy, staff details and mailbox before launch. |
| FR-STU-04 | OfficeOverviewTest checks the 30-day document list, role and branch boundaries, verified accounts and duplicate reminders. |
| FR-ADM-10 | StudentImportTest covers importing existing students. Preview and intake of walk-in applications remain separate work. |
| FR-FIN-06/09 | PaymentWebhookTest covers delayed callbacks, recovery limits, mismatched amounts, failed callbacks and duplicate processing. InstituteReportTest covers local-date aging, course and batch scope, legacy invoices, export and offsetting discrepancies. ApplicationConversionTest checks the reopened balance after a refund. Real checkout and merchant settlement are pending. |
| FR-FIN-04/05/08 | ApplicationConversionTest exercises the staff invoice and payment controls, student balances, a second approver and PDF receipts. RefundTest checks reopening installments and ledger variances. Staff select the payment plan before issuing an invoice. Automatic issuance and real payout evidence remain open. |
| FR-POR-01/02/03 | The verified account lists batches, payments, credits, fees, receipts, next class and attendance history. Published grades and certificates have private download links. Moodle access and student usability testing remain open. |
| FR-ACA-02/03/05/07 and FR-POR-05/06 | BatchTest covers schedule conflicts. AttendanceRegisterTest covers access, corrections, stale forms, future sessions and 60 students. AttendancePercentageTest covers the threshold. Confirm the late and excused policy with the institute, time the workflow with an instructor and check email delivery beyond the local mailbox. |
| FR-ACA-06/08–14 and FR-POR-04/07 | AttendanceRegisterTest checks scan eligibility, duplicate refusal, expiry and instructor confirmation. AcademicResultsTest covers marks, review, notices, downloads, verification and reissue. ApplicationConversionTest checks clearance before and after payment and refund. |
| FR-POR-09 | The portal includes a manifest, install icons and an offline fallback. Verify installation across target devices. |

**Baseline · main at db63eb3 · 13 December 2026**

Use with the [completion plan](COMPLETION_PLAN.md) and the exact acceptance criteria in [Requirements](REQUIREMENTS.md). Task codes refer to the plan. On each review, update the disposition and replace the dash in the last column with an owner, issue or PR link, passing test or UAT record and build date. No item has been signed off at this revision.

| Priority | Retest | Partial | Build | Optional | Later | Total |
|---|---:|---:|---:|---:|---:|---:|
| P1 · mandatory | 14 | 34 | 20 | 0 | 0 | 68 |
| P2 · conditional | 0 | 3 | 1 | 12 | 0 | 16 |
| P3 · post-launch | 0 | 0 | 0 | 0 | 4 | 4 |
| **All** | **14** | **37** | **21** | **12** | **4** | **88** |

- **Retest** means the main behavior has code and relevant tests. Verify the entire requirement on a fixed build.
- **Partial** means a usable component exists and there is a known gap or unresolved contract.
- **Build** means the requested workflow still needs to be delivered. Some have drafts, models or controllers to reuse.
- **Optional** and **Later** describe scheduling. P2 items needed by an ADR, a P1 dependency or phase exit retain a work disposition pending scope decisions.

These are planning judgments by requirement, with no effort weighting. Do not use them as a percent complete.

## Public website

| Requirement | Priority | Disposition | Task | Next proof or change | Owner and evidence |
|---|---|---|---|---|---|
| FR-WEB-01 · Public home, about, contact pages | P1 | Partial | B4 | Home and contact exist. Add About and confirm anonymous rendering. | — |
| FR-WEB-02 · Course catalog listing with filters (category, mode, level, duration) | P1 | Partial | B4 | Published catalog exists. Add URL filters and active-course checks. | — |
| FR-WEB-03 · Course detail page with fee, duration, syllabus, batch schedule, instructor | P1 | Partial | B4 | Fee, syllabus and Apply link exist. Verify intake, instructor and held-seat availability. | — |
| FR-WEB-04 · Instructor public profiles | P2 | Optional | B4 | Expose only profiles with recorded public consent. | — |
| FR-WEB-05 · FAQ and contact form | P1 | Partial | B4 | Route guests to admissions, throttle and test successful delivery. | — |
| FR-WEB-06 · SEO · sitemap, canonical URLs, Open Graph, structured data for courses | P2 | Optional | B4 | Check canonical metadata, sitemap and course schema. | — |
| FR-WEB-07 · Dynamic content editable by staff (pages, banners, FAQs) | P2 | Optional | B4 | Restrict editing, preview and audit staff updates. | — |

## Admissions

| Requirement | Priority | Disposition | Task | Next proof or change | Owner and evidence |
|---|---|---|---|---|---|
| FR-ADM-01 · Applicant self-registration with email verification | P1 | Retest | B4 | ApplicantRegistrationTest plus 24-hour expiry and unverified denial. | — |
| FR-ADM-02 · Online application form per course intake | P1 | Retest | B4 | ApplicantApplicationTest plus same intake and 24-hour duplicate boundary. | — |
| FR-ADM-03 · Document upload (photo, CNIC/B-form, last transcript) | P1 | Retest | B4 | Test each file type, size limit, checksum and authorized staff preview. | — |
| FR-ADM-04 · Application tracking for the applicant | P1 | Retest | B5 | ApplicantStatusPageTest plus each transition and ownership. | — |
| FR-ADM-05 · Admissions review queue for officers | P1 | Retest | B5 | AdmissionDecisionTest plus reason validation and branch denial. | — |
| FR-ADM-06 · Approval creates offer with expiry and seat hold | P1 | Partial | B5 | Review separate decision and offer actions against automatic issuance and seven-day default. | — |
| FR-ADM-07 · Rejection with reason and notification | P1 | Partial | B5 | Confirm notification, restricted appeal, audit and finality. | — |
| FR-ADM-08 · Seat capacity enforcement per batch | P1 | Partial | B3 | Race staff enrollment against a held offer on PostgreSQL. | — |
| FR-ADM-09 · Application → Student conversion | P1 | Partial | B5 | Rerun conversion and prove role, documents, ID and enrollment transfer. | — |
| FR-ADM-10 · Bulk import of walk-in applications | P2 | Optional | B5 | Walk-in application preview differs from existing student CSV import. | — |

## Students

| Requirement | Priority | Disposition | Task | Next proof or change | Owner and evidence |
|---|---|---|---|---|---|
| FR-STU-01 · Student profile with demographics, contact, status | P1 | Retest | B2 | Exercise valid and forbidden transitions including reinstatement. | — |
| FR-STU-02 · Institute-assigned student ID | P1 | Retest | B2 | Test transactional numbering, rollover, branch moves and non-reuse. | — |
| FR-STU-03 · Guardian records (1–2 per student) | P1 | Retest | B2 | Test sibling sharing, primary designation and limit of two. | — |
| FR-STU-04 · Document vault with type and expiry | P1 | Partial | P3 | Link existing private files to 30-day report and reminder. | — |
| FR-STU-05 · Enrollment history and current status | P1 | Partial | P1 | Show full batch history and sync state together. | — |
| FR-STU-06 · Academic record per enrollment | P1 | Build | A3/P1 | Join published results and Moodle completion per enrollment. | — |
| FR-STU-07 · Financial record per enrollment | P1 | Partial | F4/P1 | Tie paid, discounted, refunded and outstanding figures to ledger. | — |
| FR-STU-08 · Communication history | P2 | Optional | P3 | Show permitted template history and delivery status. | — |
| FR-STU-09 · Student search (name, ID, phone, CNIC, email) | P1 | Partial | B2 | Add authorized CNIC and email search. Benchmark on representative data. | — |
| FR-STU-10 · Student self-service profile update with staff approval | P2 | Optional | P1 | Approve and audit changes to sensitive profile fields. | — |

## Academics

| Requirement | Priority | Disposition | Task | Next proof or change | Owner and evidence |
|---|---|---|---|---|---|
| FR-ACA-01 · Program and course catalog management | P1 | Retest | B2 | CatalogTest and FeeStructureTest plus published and draft cases. | — |
| FR-ACA-02 · Batch creation with schedule, capacity, mode, instructor | P1 | Partial | B3 | Confirm conflict checks at creation and generation. | — |
| FR-ACA-03 · Timetable sessions (date, start/end, room, mode) | P1 | Partial | B3 | Cover generation and edits using identical conflict rules. | — |
| FR-ACA-04 · Enrollment into a batch | P1 | Partial | B3/F5 | Add active-branch, grace and held-seat checks to direct enrollment. | — |
| FR-ACA-05 · Attendance capture per session | P1 | Build | A1 | Replace boolean-only semantics and enforce one entry per enrollment/session. | — |
| FR-ACA-06 · QR self check-in per session | P2 | Optional | A2 | Expire 30 minutes after start and reject duplicate scans. | — |
| FR-ACA-07 · Attendance percentage and threshold alerts | P1 | Build | A2 | Use held sessions and alert once on threshold breach. | — |
| FR-ACA-08 · Exams per batch with date, type, marks, weight | P1 | Build | A3 | Persist assessments and validate total weight or explicit partial assessment. | — |
| FR-ACA-09 · Marks entry by instructor, with submission lock | P1 | Build | A3 | Enforce roster completeness, locks and authorized corrections. | — |
| FR-ACA-10 · Result computation and publication | P1 | Build | A3 | Version boundaries and notify only on publication. | — |
| FR-ACA-11 · Transcript / result card PDF | P2 | Optional | A3 | Deliver a private signed PDF for published marks. | — |
| FR-ACA-12 · Institute certificate issuance | P1 | Build | A4 | Check attendance, settled balance and result together. Serialize issuance. | — |
| FR-ACA-13 · Public certificate verification | P1 | Build | A4 | Use the specified public URL with minimal fields and three states. | — |
| FR-ACA-14 · Certificate revocation and re-issue | P1 | Build | A4 | Keep original serial, reason and replacement link. | — |

## Finance

| Requirement | Priority | Disposition | Task | Next proof or change | Owner and evidence |
|---|---|---|---|---|---|
| FR-FIN-01 · Fee structure per course (total, components) | P1 | Retest | F1 | Validate component total and immutability after repricing. | — |
| FR-FIN-02 · Installment plan generation | P1 | Retest | F1 | InstallmentSchedulingTest plus future dates and exact remainder allocation. | — |
| FR-FIN-03 · Discounts and scholarships | P1 | Partial | F1 | Prove scholarship approval, reason, rounding and audit. | — |
| FR-FIN-04 · Invoice generation on enrollment | P1 | Partial | F1 | Connect automatic issuance to enrollment and retry the same plan. | — |
| FR-FIN-05 · Offline payment recording (cash/bank transfer) | P1 | Partial | F2 | Prove collector, reference, paid date, private proof and posting. | — |
| FR-FIN-06 · Online payment via gateway | P1 | Partial | F3 | Complete checkout and signed sandbox delivery with duplicate handling. | — |
| FR-FIN-07 · Receipt PDF and email | P1 | Retest | F2 | ReceiptTest plus branch-year sequence, authorized PDF and email failure. | — |
| FR-FIN-08 · Refund processing with approval | P1 | Partial | F2 | Prove net-paid limit, separation, payout evidence and installment reopening. | — |
| FR-FIN-09 · Outstanding balance and aging report | P1 | Partial | F4 | Test all aging boundaries and reopened balances. | — |
| FR-FIN-10 · Daily collection and cash reconciliation | P2 | Partial | F4 | Phase exit needs reconciliation. Validate method totals and settlement independently. | — |
| FR-FIN-11 · Financial ledger (append-only) | P1 | Partial | F4/H1 | Verify all financial postings, restricted database writes and immutable history. | — |
| FR-FIN-12 · Fee waiver for staff/dependents | P3 | Later | 9 | Reconsider with a written waiver policy. | — |

## Learning integration

| Requirement | Priority | Disposition | Task | Next proof or change | Owner and evidence |
|---|---|---|---|---|---|
| FR-LMS-01 · Single sign-on into Moodle | P1 | Build | L2 | Replace ticket/client flow with tested IMS provider and Moodle session. | — |
| FR-LMS-02 · Moodle user provisioning | P1 | Retest | L1/L3 | MoodleProvisioningOutboxTest plus actual create, update and suspension. | — |
| FR-LMS-03 · Course mapping (IMS course ↔ Moodle course) | P1 | Partial | L3 | Resolve fee-version key versus course and mode. Test repricing. | — |
| FR-LMS-04 · Enrollment provisioning and revocation | P1 | Partial | L3 | Test access across withdrawal, failed jobs and unpaid suspension. | — |
| FR-LMS-05 · Suspend on non-payment, restore on payment | P2 | Partial | F5/L3 | Define reversible nonpayment behavior and verify preserved progress. | — |
| FR-LMS-06 · Progress and grade pull | P1 | Partial | L4 | Restore schedule. Validate actual activity, grade and roster responses. | — |
| FR-LMS-07 · Visible sync status per student | P1 | Retest | L4 | LearningSyncStatusTest and IntegrationIssuesScreenTest plus operator retry. | — |
| FR-LMS-08 · Deep links into learning | P1 | Build | L4 | Complete learner-owned launch and return to mapped course. | — |
| FR-LMS-09 · Integration audit log | P1 | Partial | L4 | Record function, request ID, sanitized hash, response status and duration. | — |
| FR-LMS-10 · Demo/sandbox Moodle environment | P2 | Partial | L1 | Staging is needed to prove the integration before release. | — |

## Portals

| Requirement | Priority | Disposition | Task | Next proof or change | Owner and evidence |
|---|---|---|---|---|---|
| FR-POR-01 · Student dashboard · enrollment, next class, dues, attendance %, result, LMS link | P1 | Build | P1 | Consolidate drafts and test all cards at 360 px with bounded queries. | — |
| FR-POR-02 · Student fee statement and receipts | P1 | Partial | P1 | Expose only own posted payments and receipts. | — |
| FR-POR-03 · Student attendance detail | P1 | Build | P1 | Show dated session history matching attendance report. | — |
| FR-POR-04 · Student announcements/notifications | P2 | Optional | P3 | Persist per-user read state across devices. | — |
| FR-POR-05 · Instructor dashboard · today's sessions, rosters, pending marks | P1 | Build | P2 | Prove assigned-only sessions, rosters and outstanding marks. | — |
| FR-POR-06 · Instructor attendance marking (mobile-first) | P1 | Build | A1/P2 | Time a full roster on a mobile device. | — |
| FR-POR-07 · Instructor marks entry and submission | P1 | Build | A3/P2 | Require marks or absence for every learner before locking. | — |
| FR-POR-08 · Instructor profile/availability self-service | P3 | Later | 9 | Reassess availability management after rollout. | — |
| FR-POR-09 · PWA install and offline shell | P2 | Build | P5 | ADR-014 includes an installable shell with safe offline behavior. | — |

## Notifications

| Requirement | Priority | Disposition | Task | Next proof or change | Owner and evidence |
|---|---|---|---|---|---|
| FR-NOT-01 · Transactional email (verification, offer, receipt, result, certificate) | P1 | Partial | P3 | Existing messages need complete event coverage, retry tracking and recovery. | — |
| FR-NOT-02 · Templated, localized messages | P1 | Partial | P3 | Remove hardcoded messages and check locale fallback. | — |
| FR-NOT-03 · In-app notification centre | P2 | Optional | P3 | Show unread count and persist read state. | — |
| FR-NOT-04 · SMS channel | P3 | Later | 9 | Keep adapter boundary at launch. Defer paid delivery. | — |
| FR-NOT-05 · WhatsApp channel | P3 | Later | 9 | Defer live provider, templates and messaging. | — |

## Reporting and administration

| Requirement | Priority | Disposition | Task | Next proof or change | Owner and evidence |
|---|---|---|---|---|---|
| FR-RPT-01 · Admissions funnel report | P1 | Build | P4 | Compare stages by date, course and branch to fixed admissions data. | — |
| FR-RPT-02 · Enrollment report by course/batch/branch/period | P1 | Build | P4 | Test filter totals and permission-scoped spreadsheet export. | — |
| FR-RPT-03 · Attendance report (student, batch, instructor) | P1 | Build | A2/P4 | Match student, instructor and batch views. | — |
| FR-RPT-04 · Financial reports · collections, outstanding, aging, refunds | P1 | Partial | F4 | Tie collections, aging and refunds to the same branch/date scope. | — |
| FR-RPT-05 · Results report per batch | P1 | Build | A3/P4 | Validate pass counts, mean and grade distribution. | — |
| FR-RPT-06 · LMS engagement report | P2 | Optional | P4 | Report daily completion and last access with unknown values explicit. | — |
| FR-RPT-07 · Role and permission management | P1 | Partial | B1 | Test immediate, audited permission changes and role ceilings. | — |
| FR-RPT-08 · Branch management | P1 | Partial | B2 | Test inactive branch refusal and readable history. | — |
| FR-RPT-09 · Audit log viewer | P1 | Partial | P4 | Existing viewer filters by actor, entity and date. Add action filter. | — |
| FR-RPT-10 · System settings (fees grace period, thresholds, timezone, branding) | P1 | Partial | B2 | Extend settings beyond grace and threshold to branding and timezone. | — |
| FR-RPT-11 · Data export for backups/accountant | P2 | Optional | P4 | Authorize, audit and expire student and financial export links. | — |

## Non-functional verification

All 40 numbered checks and the browser requirement below are open for release evidence. Test during development, then verify on the release candidate. Monthly availability remains a continuing obligation.

| ID | Acceptance target | Task | Evidence to capture | Owner and result |
|---|---|---|---|---|
| NFR-PERF-01 | p95 server response &lt; 400 ms for authenticated page loads, &lt; 800 ms for report pages | H3 | Load report by endpoint with p95 | — |
| NFR-PERF-02 | Public pages · LCP &lt; 2.5 s, CLS &lt; 0.1 on a 4G/mid-range mobile profile | H3 | Mobile page traces | — |
| NFR-PERF-03 | Student search returns in &lt; 500 ms at 10,000 students | B2/H3 | Seeded search timings | — |
| NFR-PERF-04 | Roster attendance page renders ≤ 60 students in &lt; 700 ms | A1/H3 | Timed roster traces | — |
| NFR-PERF-05 | PDF generation (receipt, certificate) completes in &lt; 3 s, run on a queue when batched | F2/A4/H3 | Timed render and queue run | — |
| NFR-PERF-06 | No N+1 queries in any list view, query count asserted in tests for critical screens | P1/H3 | Query-count tests on different list sizes | — |
| NFR-PERF-07 | Sustains 200 concurrent authenticated users with p95 &lt; 1 s | H3 | Concurrent load report | — |
| NFR-AVL-01 | Target availability 99.5% monthly for the IMS, planned maintenance off-peak | H3 | Uptime monitor and maintenance calendar | — |
| NFR-AVL-02 | RPO 24 h, RTO 4 h for the IMS database | H2 | Measured isolated IMS restore | — |
| NFR-AVL-03 | RPO 1 h, RTO 8 h for Moodle (course content changes are less frequent but authoring is expensive to reproduce) | H2 | Measured Moodle and content restore | — |
| NFR-AVL-04 | A restore rehearsal is performed and documented before go-live, then quarterly | H2 | Signed rehearsal log and next date | — |
| NFR-AVL-05 | A Moodle outage must not block IMS admissions, enrollment or payment recording (outbox decoupling) | L4 | Outage demonstration | — |
| NFR-AVL-06 | Queue/worker outage delays sync but never loses outbox records, backlog alarms at 100 pending jobs or 15 min age | L4/H3 | Worker stop, alarm and replay | — |
| NFR-SEC-01 | Argon2id password hashing, minimum 10 characters, breached-password check at registration | B1 | Registration and hashing tests | — |
| NFR-SEC-02 | TOTP MFA mandatory for all staff roles, optional for students | B1 | Staff and student sign-in matrix | — |
| NFR-SEC-03 | Every mutating request authorized server-side, frontend hiding is never the control | R3/B1 | Route and action denial suite | — |
| NFR-SEC-04 | Branch scoping enforced in query layer and policies, with tests proving cross-branch denial | R3/B2 | Two-branch read and write tests | — |
| NFR-SEC-05 | Uploads · allowlisted types, 5 MB documents / 2 MB images, content-sniffed, stored off the web root | B4/H1 | Content, size and storage tests | — |
| NFR-SEC-06 | Rate limits · login 5/min per IP+identity, API 60/min per token, OTP 3/min, public forms 10/min | B1/V1/H1 | Limit and recovery tests | — |
| NFR-SEC-07 | Audit log is append-only, privileged and financial actions record actor, IP, before/after | B1/H1 | Actor trail and database grant check | — |
| NFR-SEC-08 | No secret in source control, `.env` only for local, production secrets injected | R2/H1 | Secret review and rotation evidence | — |
| NFR-SEC-09 | Security headers · HSTS, CSP (no `unsafe-inline` in production), X-Content-Type-Options, Referrer-Policy, frame-ancestors 'none' | H1 | Production-like header and browser checks | — |
| NFR-SEC-10 | Dependency audit (`composer audit`, `npm audit`) blocks merge on high/critical | R4/H1 | Passing required audit jobs | — |
| NFR-UX-01 | WCAG 2.2 AA for the public site, portals and admin forms (contrast, focus, labels, keyboard) | P5 | Automated and manual walkthrough | — |
| NFR-UX-02 | Fully usable at 360×640, no horizontal scroll on primary flows | P5 | Role-by-role mobile recordings | — |
| NFR-UX-03 | Instructor attendance and student dashboard are thumb-reachable on a phone | P5 | Real phone usability test | — |
| NFR-UX-04 | Every destructive action requires confirmation and states what will be affected | P5 | Confirmation and cancellation tests | — |
| NFR-UX-05 | All user-facing strings live in translation files (RTL readiness, ADR-015) | P3/P5 | Language key and layout review | — |
| NFR-UX-06 | Forms preserve input on validation failure and show field-level errors | P5 | Invalid submission tests | — |
| NFR-MNT-01 | PHPUnit test suites · feature tests for every business rule, unit tests for money, attendance %, grading, eligibility | R4/A4 | Business-rule and endpoint test map | — |
| NFR-MNT-02 | Line coverage ≥ 70% overall, ≥ 90% on `Finance`, `Admissions` eligibility and certificate rules | R4/H1 | CI coverage reports with enforced thresholds | — |
| NFR-MNT-03 | Larastan level 6+ passing, Pint clean | R4 | Required quality jobs | — |
| NFR-MNT-04 | All schema changes via migrations, no manual production SQL | H1 | Fresh and upgrade migration logs | — |
| NFR-MNT-05 | Every module has a README stating responsibilities and public service classes | R4 | Module documentation review | — |
| NFR-MNT-06 | API documented with OpenAPI/Scribe, generated from code | V3 | Generated contract versus routes | — |
| NFR-MNT-07 | Structured JSON logs with request ID propagation to queue jobs | L4/H3 | Trace one request through a queued action | — |
| NFR-LOC-01 | Timestamps stored in UTC, rendered in `Asia/Karachi` | B2/H3 | Date boundary and statement tests | — |
| NFR-LOC-02 | Money stored as integer paisa, displayed as `Rs 1,234.50` | F1/F4 | Rounding and format assertions | — |
| NFR-LOC-03 | Layout uses logical properties, enabling an RTL locale must not require markup changes | P5 | RTL screenshots and PDF samples | — |
| NFR-LOC-04 | Locale, currency and timezone are configurable per branch | B2 | Override and cache invalidation tests | — |
| NFR-BRS | Last two Chrome, Edge, Firefox and Safari versions, Android Chrome 120+, iOS Safari 16+ | P5 | Browser/device test matrix and known limitations | — |
