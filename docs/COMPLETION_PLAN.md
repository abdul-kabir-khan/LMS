# LMS2 completion plan

**14 December 2026 · Local demonstration available. Hold public deployment.** See [Start here](START_HERE.md) for the working installation. This update supersedes the original build blockers below. The original tables and estimates are a baseline for the work that follows.

The Windows installation has eight healthy services. The student account now shows its linked enrollment, invoice, net payments, balance and next installment. The conversion test covers a three-part invoice, partial and final payments, a separately approved refund and isolation from another applicant. Staff can search and import students, check the audit trail and use the reconciliation report. Course availability accounts for held seats. The site has working contact, FAQ and about pages.

The local Moodle practice site has a learner and instructor in two courses. Browser checks confirmed both exercises, separate editing rights and recorded views. Suspending the Web course preserved access to the IT course, and restoring Web access preserved progress. The practice site uses its own passwords. Next verify the complete flow with institute staff using sample data, provision a learner through the institute integration and demonstrate restricted access and revocation with single sign-on. Test Safepay in its sandbox before enabling real payments. The teaching register, QR check-in, gradebook, published cards, eligibility checks, serial verification and academic notices are connected. See [staff instructions](START_HERE.md#try-exams-and-certificates).

### Phase status on 14 December 2026

“Core complete” means the local workflow is implemented. Production approval requires a separate pilot and launch review. The historical checklists below describe the original baseline.

| Phase | Current status | What works and what remains |
|---|---|---|
| 0 · Discovery and architecture | Complete | Requirements, architecture and ownership decisions recorded. |
| 1 · Engineering foundation | Core complete | Login, permissions, branch isolation, audit, health checks, Docker and automated tests. Confirm staff MFA enforcement, monitoring and deployment controls on staging. |
| 2 · Catalog and students | Core complete | Courses, fees, batches, timetables, students, guardians, documents and search. Verify imported institute records before launch. |
| 2.1 · Catalog safeguards | Core complete | Cross-branch denial, scheduling conflicts, branch settings and guarded transfers. |
| 3 · Admissions | Core complete | Application through offer, acceptance and enrollment works locally. Walk-in intake, import preview and staff acceptance remain. |
| 4 · Finance | In progress | Invoices, installments, offline payments, receipts, refunds, ledger reconciliation, signed reports, live aging and stalled payment recovery are available. Finish student checkout, verify Safepay settlement and agree discount and invoice policies. |
| 5 · Moodle | In progress | Test courses, provisioning and sync code, progress import and course access checks. Verify service credentials, end-to-end enrollment, single sign-on, withdrawal and outage recovery on staging. |
| 6 · Academics | Implemented, awaiting acceptance | Attendance, QR, marks, results and verifiable certificates. Time a phone register with staff and confirm academic rules and templates. |
| 7 · Portals and notifications | In progress | Student, instructor and office views, exports and installable portal. Finish delivery recovery, accessibility and role-by-role phone testing. Guardian messaging needs a provider decision. |
| 8 · Launch preparation | In progress | Local encrypted backups and a restore rehearsal succeeded. Off-device and Moodle recovery, monitoring, performance, security review, training and signed pilot remain. |
| 9 · Post-launch | Planned | Prioritize guardian access, analytics and accounting integration after the pilot. |

### Work remaining after this build

1. **Institute acceptance** · Confirm attendance and grading defaults, certificate layout, reviewer policy and invoice timing. Time a complete mobile register and review correction, refund and reissue examples with sample data.
2. **Integration checks** · Complete the F and L scenarios below with sandbox accounts, including checkout reconciliation and revocation of Moodle access. Keep production providers disabled pending those checks.
3. **Portal and office work** · Complete delivery recovery for all message types, the accessibility review and the device matrix. Only a static connection reminder is available offline.
4. **Release checks** · Complete H1–H5 below. Rehearse full off-device recovery including Moodle, measure performance, review retention and permissions, validate monitoring, train staff and obtain pilot approval. No public deployment or real student data before acceptance.

### Additional local work

The staff panel now includes filtered admissions, enrollment, finance, attendance and learning reports with signed downloads. The Windows backup utility restored the sample database in an isolated container and checked its private file. Production backup storage and recovery sign-off remain open. See [local recovery](LOCAL_RECOVERY.md). Moodle and payment-provider acceptance remain separate launch gates.

### 14 December verification

The staff dashboard now links to the expiring document list. The scheduled command `php artisan students:expiry-reminders --dry-run` previews eligible reminders without sending them. OfficeOverviewTest covers the 30-day window, repeat runs, branch isolation and role restrictions. ApplicationConversionTest covers overdue invoice counts and clearance after payment and refund.

The 14 December teaching build passed GitHub's four checks after upgrading Predis to 3.8.1. The main test job passed 541 tests and skipped 18 environment-dependent tests. A separate PostgreSQL job passed ten attendance and result tests. Edge displayed the batch list and gradebook at 360 pixels without horizontal overflow. A disconnected local test server returned only the static offline page.

### Earlier recovery verification record

| Check | Observed result |
|---|---|
| Application | The launcher, all eight containers, ten local HTTP checks and twelve staff sign-in assets passed. The admin password matched the local configuration and the account passed the panel access check. |
| SQLite | 546 tests, 528 passed and 18 skipped, with no failures. After the staff form correction, 73 focused tests passed. The expanded individual conversion test also passed with 36 assertions after adding receipt downloads. |
| PostgreSQL | 545 tests, 542 passed and 3 skipped on the recovery snapshot. After the final receipt changes 35 focused tests passed with 198 assertions. The focused runs overlap with the full suites. |
| Staff and student flow | ApplicationConversionTest uses the staff panel to issue a three-part invoice and record cash, then checks the balance, paid status, approval by a different user, original and credit receipts, a successful PDF download, unsigned-link rejection and denial to another student. |
| Build | Vite and static analysis passed. All 433 PHP files outside Blade parsed. Pint originally flagged brace formatting in an applied migration. The repository now preserves that file and passes the style check. |

The applied OIDC migration now has a byte-for-byte regression test against revision db63eb3. Pint leaves that single file untouched. All migrations still run during database tests.

These checks cover local operation and automated workflows. Institute acceptance, a real Moodle connection and provider tests remain outstanding. The original review follows.

This review covers `main` at `db63eb3`. Use the [requirements tracker](REQUIREMENTS_TRACKER.md) to assign work and attach evidence, the [requirements](REQUIREMENTS.md) for exact acceptance criteria and the [roadmap](ROADMAP.md) for historical milestones. This plan proposes work and estimates. It does not change accepted [decisions](DECISIONS.md) or [launch scope](../PROJECT.md).

## 1. What the review established

I reviewed the project brief, README, all nine existing documents, Git history, routes, module boundaries, key actions and services, migrations, views, configuration, tests, Compose and CI. The checkout contains 252 files under seven application modules, 48 migrations, 35 views and 64 PHP test files. The connected repository returned no open issues or pull requests in the open-item search. The tracker therefore starts from the approved specification and repository evidence.

| Check | Result and consequence |
|---|---|
| PHP 8.4.27 syntax scan | 428 tracked PHP files excluding Blade templates. Four failed. This does not compile views or exercise Laravel. |
| Local PHPUnit | All three `GuardDbConnectionTest` checks passed for SQLite, memory and array cache. The suite stopped at the first application feature test because dotenv rejected whitespace in a multi-word value. No full pass, coverage figure or runnable UI verified. |
| GitHub Actions | [Previous push 91465a6](https://github.com/abdul-kabir-khan/LMS/actions/runs/49072425301) passed. [Current push db63eb3](https://github.com/abdul-kabir-khan/LMS/actions/runs/49124020432) passed the frontend build only. Quality, integration and audit jobs failed at dependency installation. The [quality job](https://github.com/abdul-kabir-khan/LMS/actions/runs/49124020432/job/151111549683) reports Laravel package discovery failing at `routes/web.php:337`. This gives a regression boundary. |
| Verification limits | No local PostgreSQL suite, deployed-stack smoke test, live Moodle session, Safepay delivery, restore, load test or security assessment was completed here. Remote branch protection, production credentials, merchant approval and course readiness remain unknown. No application files, environment settings or databases were changed by this review. |

**Read the phase labels as evidence of implementation.** A test file is evidence of intent. The current revision needs fresh passing results before a milestone can be signed off. A percentage complete would hide the difference between implemented services and usable end-to-end processes.

| Original phase | Evidence to retain | Remaining work and exit |
|---|---|---|
| 0 · Discovery | Approved scope, Moodle evaluation, ADR-001–019 and ownership rules | Discovery complete. Restore the damaged architecture document and reconcile contradictory contracts in R4. |
| 1 · Foundation · M1 | Laravel/Filament, staff login and reset, configurable TOTP, roles, policies, branch context, audit observers, Money, health, Compose, CI | Previously built. Current build blocked. Recheck mandatory MFA, staff actions and operational gates with R1–R4 and B1. |
| 2 · Catalog and students · M2 | Programs, published courses, fee versions, batches, sessions, students, guardians, signed files, settings, branch moves and seeders | Retain. Close search, inactive-branch, concurrency and timetable gaps with B2–B3. |
| 2.1 · Hardening | Cross-branch tests, settings UI and moves exist. `SessionScheduler` already checks rooms during generation. | Partial. Prove same-batch and manual-edit conflict handling as well as generation. |
| 3 · Admissions · M3 | Registration through offers, expiry, conversion and price lock have code and tests. Contact, FAQ and CSV routes also exist. | Previous core milestone recorded as met. Recheck all public and staff paths, seat holds, role and document transfer, duplicate handling and notifications in B3–B5. |
| 4 · Finance · M4 | Fee assignments, discounts, invoices, installment schedules, cash/bank, Safepay callback parsing, queued posting, PDF receipts, refunds, reports and reconciliation code | Current unfinished gate. Close invoice creation, refunds, checkout, daily balancing and access decisions with F1–F5. |
| 5 · Learning · M5 | Outbox, mapping UI, user and enrollment observers, withdrawal/reinstatement work, progress snapshots, manual retry and failure tests | Substantial early work. Prove IMS-issued SSO, permissions, course mapping, payment changes, deep links and recovery in L1–L4. |
| 6 · Academics · M6 | Attendance migration plus controllers and model scaffolds for attendance, exams and certificates | No usable academic flow established. Build data integrity, rules, workflows, reports and public verification in A1–A4. |
| 7 · Portals | Student and instructor drafts, some transactional notifications and delivery storage | Dashboards remain unrouted. Connect role-specific experiences, reporting, delivery tracking, accessibility and PWA in P1–P5. |
| 8 · Launch · M7 | Read-only audit viewer, health checks, outbox reporting, partial retention and backup jobs | Finish operations, recovery, hardening, migration and pilot in H1–H5. Launch only after signed evidence. |
| 9 · Later | Candidates recorded in roadmap | Keep separate from v1. Re-rank after real usage. |

## 2. First work week and recovery gate

Work on a branch. Compare against `91465a6` without resetting the checkout. Keep useful fixtures and provisioning changes. Make each repair independently reviewable. Do not run scheduled purges or test against the institute database.

| Order | Objective and scope | Acceptance and proof |
|---|---|---|
| R1 · Day 1 | Restore boot. Quote the local multi-word dotenv value privately and document safe placeholders in `.env.example`. Repair [web routes](../routes/web.php#L337), [console schedules](../routes/console.php#L256), [profile action](../app/Modules/Learning/Actions/SyncUserProfilesFromMoodle.php#L208) and [translations](../lang/en/learning.php#L80). The web file also contains a second escaped closure and mismatched structure. | All PHP parses, Composer discovery succeeds, views compile and routes and schedules list successfully. Restore the prior 02:30 progress pull with overlap protection and document its timezone. Hold the truncated profile sync and unregistered command until ownership and tests are clear. |
| R2 · Days 1–2 | Contain unintended writes. Keep unfinished callback, mock endpoint and OIDC administration routes unavailable. Remove runtime environment-file writes, displayed secrets and unverified ticket fallback from the release path. Keep secrets injected or encrypted. | Tests prove production has no mock routes, config pages never return secrets, unauthorized writes fail and the login flow cannot accept a test ticket. Review whether any real credentials were exposed and rotate affected values if necessary. |
| R3 · Days 2–3 | Protect [CSV imports](../app/Modules/Students/Http/Controllers/StudentImportController.php) and [retention](../app/Modules/Admissions/Jobs/PurgeRejectedApplicants.php) before enabling workers. GET and POST import routes currently lack explicit auth, permission and branch context. The first CSV row supplies the branch. Purge targets `applicant_documents` while migrations create `application_documents`, and its document filter uses age alone. | Disable import until staff authorization, actor-derived branch and row validation pass. Deny guests, unauthorized roles and mixed-branch files. Keep the purge unscheduled until H2 proves eligibility with a dry run. No deletion on startup. |
| R4 · Days 3–5+ | Restore continuous checks and trustworthy docs. Put PHP lint before Composer scripts, then run the checks below. Compare `git show 0825a37:docs/ARCHITECTURE.md` with current code. Recover the missing architecture sections, then update ownership, queue, deployment and failure paths. | Fresh checkout builds, local and hosted checks pass, reviewer verifies required checks on main. README and roadmap state the actual phase. Architecture diagrams match current routes, service calls and schema. Record decisions from §3 with owners. |

**Verification sequence after repair** · Run in isolated test environments with development dependencies installed. Confirm no cached production configuration or external mail, gateway or Moodle endpoints. Never run a database reset against an existing institute database.

```sh
php artisan route:list
php artisan schedule:list
php artisan view:cache
php vendor/bin/phpunit -c phpunit.xml --filter=GuardDbConnectionTest --fail-on-empty-test-suite
php vendor/bin/phpunit -c phpunit.xml
php vendor/bin/phpunit -c phpunit.pgsql.xml
php vendor/bin/pint --test
php vendor/bin/phpstan analyse --no-progress --memory-limit=1G
npm ci
npm run build
composer audit
npm audit --audit-level=high
```

Use PHP 8.4 on PATH or the local Windows executable at `.tools/php/php.exe`. Provision a disposable PostgreSQL **ims_test** and isolate its cache, queue, mail and disks before running the PostgreSQL line. Verify the driver with `PostgresDriverTest`. The workflow currently selects specific PostgreSQL suites. Make the full PostgreSQL run mandatory, including capacity, real deadlock and outbox-claim tests, and record platform-specific skips. Add a separate MFA-enabled browser run because the fast suite forces it off. Preserve the 404 assertions in `UnbuiltFeatureRoutesTest` until each route has a schema, policy and positive and negative tests.

## 3. Decisions and dependencies to settle early

The institute owner should name one approver per row. These are recommended defaults for discussion. Record actual choices before dependent work. Changes to architecture or approved scope require the project’s ADR and approval process.

| Owner · due | Decision or external dependency | Recommended handling |
|---|---|---|
| Owner and accountant · before F1 | Invoice timing, scholarships, grace days, partial payment, refunds and access for students in several courses | Create one invoice per agreed enrollment/plan, preserving the price lock. Define the amount that unlocks learning, grace start, exemptions, refund impact and who may override. Distinguish a course debt from a full withdrawal. Write a state table and examples. |
| Accountant · start now | Safepay onboarding, separate sandbox and live credentials, settlement files, manual versus API refunds | Follow ADR-019. Obtain test deliveries, settlement samples and refund evidence. Document the approved operational refund path against API §5. Do not mark a refund as returned solely because two staff approved it. |
| Admissions lead · before B4 | Intake, separate approval/offer steps, appeal authority, legacy records and documents | Decide whether approval must issue an offer immediately. Define verified-document carryover and handling of returning students. Supply anonymized imports and opening balances. Student import and walk-in application import are distinct workflows. |
| Academic lead · before L1 and A1 | Moodle course inventory, online/physical modes, attendance denominator, late/excused rules, pass marks, certificate eligibility | Prepare two representative courses and staff accounts. Confirm the default 75% threshold, grading boundaries, partial exams and whether a pass is required beyond publication. Specify certificate signatories and approved template. |
| Technical lead · before L1 | Identity and mappings | Keep IMS as issuer and identity authority under ADR-012. Introduce an immutable user UUID for the OIDC subject. Document a stable crosswalk to student numbers and Moodle IDs. Resolve course plus delivery mode versus branch plus fee version before migrating existing mappings. |
| Owner and technical lead · during R4 | Public API and optional scope | Budget the documented v1 API unless formally deferred. Keep the ADR-014 PWA and mandatory phase exits in the baseline. Defer guardian SMS/WhatsApp to Phase 9 under PROJECT §10. Decide optional features individually using the tracker. |
| Operations lead · start now | Staging, production hosting, domains/TLS, sender domain, object storage, monitoring, off-box backup account and staff availability | Book weekly decisions, a restore rehearsal and a pilot cohort. Collect access and approvals outside the repository. Keep staging data and credentials isolated. |

## 4. Delivery backlog in dependency order

Each row defines a work package, the owning code or role, and evidence needed to close it. Split it into reviewable tasks using [the project task template](AI_DEVELOPMENT_RULES.md#13-task-template). Use the tracker for requirement IDs. A package closes only after tests, review and documentation updates. Do not start a later phase to work around a failed exit. External onboarding and preparation can continue while implementation waits.

### B · Revalidate foundation, catalog and admissions in order

| ID | Work and scope | Observable exit and tests |
|---|---|---|
| B1 · M1 | Platform, staff and applicant sessions. Enforce active accounts, appropriate role, staff MFA and role-grant ceilings on Filament and standalone pages. Verify password policy, resets, timeouts, recovery codes and invitation flow. Check audit and settings permissions. | From a clean Compose start, a seeded super admin uses MFA to create a branch and staff user. Both changes are audited. Staff cannot avoid MFA via applicant sign-in. Deactivation and resets revoke access. Test denied and cross-branch cases in addition to `AuthorizationTest` and `AuditLogTest`. |
| B2 · M2 | Catalog and Students. Finish permission-scoped CNIC/email search alongside name, number and phone. Validate guardian limits, ID uniqueness, statuses and signed document downloads. Check branch settings, branding, timezone and cache invalidation. | Operator creates a course, batch, student, guardian and private document and can find the student. Another branch gets 404. Deactivating a branch preserves history and blocks new enrollment. Re-run catalog, settings, branch move, document and write-protection suites. |
| B3 · 2.1 | Academics and Admissions. Share one collision check for generation and editing, and one locked availability calculation for public seats, direct enrollment and offers. `IssueAdmissionOfferAction` counts held offers while `Batch::remainingSeats()` counts active enrollments only. | Test adjacent versus overlapping times, same room in different branches, instructor and same-batch overlaps, edited session excluding itself, and concurrent inserts. A live hold protects the last seat from walk-ins. Acceptance consumes its own hold once. Expiry releases it. Run races on PostgreSQL. |
| B4 · 3 | Public site and applicant experience. Build About and shareable catalog filters. Show schedule, instructor, next start and available seats. Keep selected course through registration. Fix guest enquiry routing to the launch branch, throttle submissions and notify admissions. Check Blade namespace resolution on FAQ, contact and import. | Guest can browse published courses, submit a contact request, receive verification and apply on a phone. Test spam limit, unpublished course, expired verification, upload type/size, replaced documents, duplicate applications and private downloads. |
| B5 · M3 | Admissions, student records and legacy intake. Complete audited appeals, agreed offer behavior, idempotent conversion, student-role access, verified file linkage, duplicate review and safe import preview. No automatic merging of ambiguous people. | `ApplicationConversionTest`, offer, status and import tests plus a full role-based journey. Rerun creates no duplicate student, enrollment or documents. Wrong applicant cannot accept. Test resubmission, rejected/expired cases and row errors. Reconcile imported counts. |

### F · Phase 4 finance

| ID | Work and scope | Observable exit and tests |
|---|---|---|
| F1 | Finance and Academics. Trace both direct enrollment and offer acceptance into `CreateInvoicingForEnrollmentAction`. The current explicit caller is the invoice list page. Link the agreed trigger and approval rules for discounts/scholarships. Handle missing fee versions and zero balances deliberately. | One locked price and invoice per plan even under retries. Components, discounts, ordered future due dates and installments total exactly in paisa. Test awkward remainders, price changes, concurrent requests and reruns with `FinanceTest` and `InstallmentSchedulingTest`. |
| F2 | Complete cashier, receipt and two-person refund paths in `FinanceService`. Verify collector/reference, optional private proof, receipt numbering, email retry and credit note. Reallocate installment balances when a refund reopens an invoice. | Cash and transfer settle correctly. Reject excess payment, self-approval and excess or concurrent refunds. A partial refund reopens the right amount in installments, statement, aging and access rules. Test with `ReceiptTest`, `RefundTest` and the example below. |
| F3 | Finish Safepay initiation and callback processing. Add an owner-authorized payment action, server-computed balance, durable checkout attempt and queued provider session creation. Preserve a recoverable path for stored events when dispatch fails. Align accepted callback response and partial-payment policy with the contract. | Sandbox checkout from an actual invoice through signed webhook, one posting and one receipt. Run `SafepayGatewayTest` and `PaymentWebhookTest` plus wrong currency/amount, stale or invalid signature, duplicate, late success, interrupted worker and retry. The browser return cannot mark an invoice paid. |
| F4 | Repair [LedgerReconciliation](../app/Modules/Finance/Support/LedgerReconciliation.php) and unify CLI, report and aging totals. The query excludes paid invoices and filters `paid_at` on invoices although the migration puts it on payments. Its expected refund debit differs from the two postings in [FinanceService](../app/Modules/Finance/Services/FinanceService.php#L449). Compare external settlement, fees and net deposits separately. | Test paid, part-paid, void, refunded, day boundary and two branches on PostgreSQL. Clean data balances. Seed a known variance in a test fixture and require the exact amount, failed command and visible alert. Accountant signs the daily close by method. |
| F5 · M4 | Have Finance expose a single enrollment balance and grace decision for academic eligibility, Moodle and certificates. Define how unpaid, waived, paid, refunded and withdrawn records change eligibility. | In a staged demonstration, admissions creates the enrollment, finance collects offline and online, refunds with two people and closes the day. Repeat events without changing totals. No unexplained differences between source transactions, ledger, report, outstanding and settlement. |

**Accountant’s worked acceptance case.** Start with a Rs 12,000 invoice in three equal installments. Receive Rs 4,000 cash and Rs 8,000 online. There should be two receipts and zero due. Replay the online callback. The totals and receipt count must stay the same. Approve and complete a Rs 1,000 refund with a separate approver. Under the current reopen-on-refund rule, net collection is Rs 11,000 and Rs 1,000 is due again. The statement, installment totals and aging must agree. Record one credit note, keep both original receipts and check the grace decision. Reconcile provider fees separately from student debt.

### L · Phase 5 learning integration

| ID | Work and scope | Observable exit and tests |
|---|---|---|
| L1 | Provision isolated Moodle staging and document installation, pinned release/plugin versions, scheduled tasks, data persistence and service permissions. The Compose profile points at a PHP 8.3 Apache image. Verify the actual Moodle application and runtime against the project target. Review the worker’s `enrol_manual_unenrol_users` call missing from API §3.2 before authorizing use. | Rebuild staging from the runbook. Confirm OIDC-only access for learners, no self-registration, least-privilege service account, test roles and two courses. Capture sanitized success/error fixtures from each approved service. |
| L2 | Implement the IMS provider defined by ADR-012 and API §4. Existing controller and ticket callback act like a client. Keep the issuer direction fixed. Use a reviewed implementation with approval for any new dependency. Connect Moodle login, signing key distribution/rotation, stable subject, session termination and audit. | Test one-use 60-second codes, S256 PKCE, exact redirects, state, nonce, issuer/audience, signature, expiry, logout and suspended accounts. No email-based identity match or credentials in URLs/logs. Existing student and instructor return to the correct course without a second password. |
| L3 | Learning and Finance. Reconcile branch/fee mapping with course and mode. Backfill verified mappings without losing historic enrollment targets. Use F5 for provisioning and course access. `EnrollmentMoodleObserver` currently requests a push on active creation. Cover mapping added later, fee changes, withdrawal, nonpayment and reinstatement. | A new price alone cannot break a course link. Test a student with two enrollments, grace boundaries, restored payment and out-of-order work. Loss of one entitlement preserves unrelated access and prior progress. Full withdrawal blocks login within one sync cycle. |
| L4 · M5 | Replace the unmatched `/oauth/moodle-login` helper with a permission-checked course launch from the signed-in learner’s enrollment. Verify outbox replay, daily progress, grades, last access, retry ownership and sanitized outbound audit. | Demonstrate apply → accept → pay → open correct course → complete activity → see snapshot → withdraw → reinstate. Verify unknown versus zero completion. Disconnect staging Moodle and test timeout, HTTP 200 error body, duplicate push, worker interruption, dead-job visibility and successful replay. Admissions and payments remain available. |

### A · Phase 6 academic delivery

| ID | Work and scope | Observable exit and tests |
|---|---|---|
| A1 | Reconcile the existing boolean, polymorphic `attendances` table with session/enrollment identity, branch and four attendance statuses. Use additive migrations, orphan review and backfill. Add instructor-scoped roster and audited corrections. | Database rejects duplicate session/enrollment pairs. Concurrent saves, unassigned instructors and wrong-branch writes covered. Mark a 60-person roster on a phone in under a minute. |
| A2 | Compute attendance from held sessions using the agreed late/excused rules. Add 75% default alert, attendance reports and optional session-bound QR check-in. | Test zero held, cancellations, exact threshold and below it. Report and portal agree. If QR ships, verify enrollment, repeated check-in and expiry 30 minutes after start. |
| A3 | Create exam, marks, grade-scale and published-result schema, policies, services and UI. Enforce weights, explicit absences, submission lock, reviewer authority, notifications and batch reporting. Keep Moodle grades read-only. | Test partial weights, missing marks, boundary grades, locked submission, audited correction and publication. Students see only published results. Report distribution agrees with the roster. Result-card PDF is P2. |
| A4 · M6 | Issue immutable versioned certificates with unique serial, private PDF and minimal public `/verify/{serial}`. Use one eligibility service for attendance, settled balance and published outcome. Revoke with reason and link reissues. | Deny each missing condition independently. Concurrent issuance cannot duplicate a serial. Verify eligible, unknown, revoked and reissued cases. Public details limited to name, course and date. Preserve every issued record. |

### P · Phase 7 portals, communication and administration

| ID | Work and scope | Observable exit and tests |
|---|---|---|
| P1 | Consolidate the two student dashboard drafts. Show next class, all enrollments, balance, pay/receipt links, attendance, results, certificates and mapped Moodle launch. | A converted student signs in, completes each task on a phone and sees accurate history. Deny another student’s records and expired links. Assert bounded query counts. |
| P2 | Connect instructor dashboard, today’s sessions, roster, attendance and locked marks entry to A1–A3. | Two instructors see only their own assignments. Reassignment removes stale access. Validate mobile completion with a real instructor. |
| P3 | Centralize localized, queued verification, offers, decisions, receipts, results, certificates, absence and expiry notifications. Track deliveries, retries, operator recovery and duplicate prevention. | Force delivery failure, verify three retries, visible final failure and safe resend. Trigger 30-day document warning once. Keep SMS/WhatsApp delivery deferred. |
| P4 | Deliver admissions funnel, enrollment export, attendance, finance, results and operational dashboards. Complete roles, branch settings and audit filters. Highlight seat utilization, monthly intake, overdue accounts, attendance risk and expiring documents with permission-aware drill-down. | Compare each report against a fixed two-branch dataset with date boundaries. A manager can identify students overdue and absent. A restricted user cannot retrieve financial or identity fields outside their role. |
| P5 | Complete installable PWA and offline shell under ADR-014. Test translated content, direction, layout, keyboard, focus, validation, destructive confirmations and printable forms. | At 360×640 primary tasks have no horizontal scrolling. Accessibility checks and keyboard walkthrough meet WCAG 2.2 AA. Offline shell exposes no student data after logout. Test the browser matrix in the tracker. |

### API · Deliver with each owning phase

[API §2](API_AND_INTEGRATION.md#2-public-api-conventions-apiv1) names a versioned public surface. [The current API routes](../routes/api.php) register a payment webhook only. Keep the first-party UI on its session-based path. If v1 API scope stands, implement each group after its service is ready and include its tests in that phase’s exit.

- **V1** · Platform, Students and Admissions. Set up approved ability-scoped tokens, branch enforcement, request IDs, throttling, pagination, error responses and 24-hour idempotency. Add health/audit, student records and application actions.
- **V2** · Finance and Learning. Cover invoices, offline payments, refunds, outstanding reports, enrollment sync status/retry and engagement. Reuse the service rules and two-person checks.
- **V3** · Academics and reporting. Complete course, batch, roster, attendance, result and remaining student subresources. Generate and validate the OpenAPI description against registered routes.

For every endpoint prove authorized success, authentication denial, missing ability (403), foreign record (404), invalid input (422 where applicable), throttling and repeat-write behavior. Record any approved reductions in the API contract and ADRs before removing work from estimates.

### H · Phase 8 release and operations

| ID | Work and scope | Proof required for launch |
|---|---|---|
| H1 | Complete CI and deployment gates, production reference seeders, environment separation, dependency review, staff MFA, headers, upload validation, rate limits, privacy controls and independent assessment against [Security §12](SECURITY.md#12-pre-launch-security-checklist). | Green release commit, approved deploy, no high/critical findings, no demo data or default credentials, secrets rotated, sensitive payloads scrubbed. Verify denial tests and append-only grants for audit and ledger. |
| H2 | Implement real encrypted off-box backups. [CreateBackup](../app/Modules/Platform/Jobs/CreateBackup.php) records a processing row but produces no dump. Include IMS data, supported Moodle backup of database and course files, private storage versions and separate keys. Rework lifecycle jobs to [retention §7](DATA_MODEL.md#7-data-retention). | Restore an isolated environment, time it and verify sample logins, documents, balances, receipts, course content and certificates. Meet IMS 24 h recovery point / 4 h restore and Moodle 1 h / 8 h. Daily-only Moodle copying cannot meet that point. Keep 30 daily and 12 monthly copies, rehearse quarterly. Dry-run purges with mixed accepted/rejected histories and shared files. Never delete ledger, audit or issued certificates. |
| H3 | Measure the tracker’s performance, availability and accessibility budgets with representative data. Set alarms for availability, scheduler, delivery failures, queue depth/age, dead jobs, reconciliation differences, backup age and application errors. Record request IDs across jobs. | Attach test results, query plans and an alert drill. Simulate a paused worker and Moodle downtime. Recover pending work without loss, observe the incident and verify notifications reach a named responder. |
| H4 | Rehearse legacy migration and go-live on staging. Map existing IDs, students, contacts, enrollments, balances, private files, staff roles and Moodle content. Reconcile counts and totals by course and branch. Train operations, admissions, teaching and finance. | Repeat import safely, resolve duplicate exceptions, verify historical balances and sign off with department leads. Another operator follows the one-page deploy, rollback, restore and retry runbook unaided. |
| H5 · M7 | Pilot one representative batch after all earlier gates. Capture defects, fix and retest. Obtain owner, academic lead, finance and operations sign-off before opening further cohorts. | Record release revision, migration manifest, last backup and named go/no-go owner. Require signed acceptance of the journeys below and no unresolved blockers. Review daily for the first week, then weekly for the first month. |

## 5. Release acceptance sheet

Record tester, date, build, environment and a link to redacted evidence for every row. Use synthetic records on staging. A real pilot needs the same privacy and money controls as production.

- [ ] **Administrator** creates a branch and staff member, verifies MFA and audit, removes access and demonstrates a denied cross-branch request.
- [ ] **Admissions officer** handles a guest enquiry, accepts an eligible application and tests a rejection, an expired offer and competing requests for the last seat.
- [ ] **Accountant** performs the worked example, checks reports and signs a zero-unexplained-variance close. A separate approver completes the refund.
- [ ] **Student** uses a phone to enter the intended Moodle course with one login, checks progress, pays, downloads a receipt and sees only their own records.
- [ ] **Instructor and coordinator** mark attendance, enter and approve results, deny an ineligible certificate, then issue, verify, revoke and reissue an eligible one.
- [ ] **Operations** handles a Moodle outage, failed notification and stopped worker, replays safely, restores backups and rehearses rollback.
- [ ] **Owner** reviews branch reporting, opening balances, course readiness, support coverage, outstanding optional scope and launch sign-off.

**Cutover.** Freeze legacy writes, capture the final snapshot, import the delta once, balance totals, verify private files and run role-based smoke checks. Release to the pilot first. Stop expansion on a wrong balance, unauthorized disclosure, duplicate posting, broken login or unrecoverable sync. Restrict affected writes, preserve incoming event records, revert to the previously tested compatible release, reconcile all intervening payments and replay jobs by idempotency key. A database restore requires an incident decision and an explicit plan to preserve subsequent transactions. Never run the development reset script for recovery.

## 6. Effort and sequencing

Planning estimate for one experienced full-time developer with AI assistance, part-time design and operations help, available reviewers and weekly institute decisions. These are **remaining working weeks** from this revision. They are estimates based on scope and missing integration proof. No delivery date or team capacity was supplied.

| Sequence | Effort | What earns the milestone |
|---|---:|---|
| R · Recover and establish baseline | 1–2 | Builds and tests repeatably |
| B · Confirm M1 → M2 → M3 | 2–3 | Protected staff, catalog, intake and conversion |
| F · M4 | 3–5 | Closed and reconciled fee lifecycle |
| L · M5 | 3–5 | Real course access and outage recovery |
| A · M6 | 4–6 | Attendance through certificate verification |
| P · Portals and operations views | 3–5 | Daily role workflows accepted on mobile |
| H · M7 | 3–4 | Measured readiness, restore and signed pilot |
| **Core subtotal** | **19–30** | Excludes the public API allocation below |
| V · Documented API distributed across owning phases | 3–5 | Contract, generated documentation and access tests |
| **Baseline with documented API** | **22–35** | Re-estimate after R4, the first Safepay settlement and staging SSO |

The original 21–22 weeks was a whole-project estimate made before these findings. Do not subtract elapsed calendar time from it. The range above includes required phase exits, the PWA and integration staging. It excludes other discretionary P2 additions, post-launch work, external approval queues and major redesign. Estimate selected extras before committing to a date. The main calendar risks are merchant approval, Moodle plugin compatibility, legacy data quality, course authoring and availability of staff to test.

**Weekly control.** Demonstrate one end-to-end improvement, record passing evidence and blockers in the tracker, update the next forecast and confirm the next acceptance owner. For each change update the relevant API, data model, security, architecture or setup documentation. Keep applied migrations intact, use additive changes with backfills, and keep logic in module services. New architecture and dependencies need the existing review process.

**After launch.** Review first-month support volume, missed classes, payment exceptions, failed syncs and course completion before prioritizing guardian messaging and portal access, analytics, accounting exports, multi-branch rollout, instructor self-service, fee waivers, hardware or AI features. Preserve Moodle ownership of learning and IMS ownership of people, fees and institute records.
