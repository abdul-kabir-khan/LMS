# Data Ownership and Core Data Model

**Payment recovery** · The additive migration `2026_12_14_000003_track_gateway_recovery` adds `webhook_events.recovery_attempts` with a default of zero. A scheduler claim increments the count and updates `updated_at`. The original `received_at` remains unchanged. The count covers automated recovery dispatches only, separate from a worker's internal retries.

Status: **approved**. The two previously unresolved ownership questions (Attendance, Certificate) are now decided — ADR-005 and ADR-006.

## 1. Principle

Each important entity has exactly one system of record. Do not maintain two competing authoritative records.

Where a system needs data it does not own, it stores a **reference** (`moodle_course_id`, `lms_enrollment_id`) plus a cached read model — never a second authoritative copy.

## 2. System of Record

| Entity | System of record | Notes |
|---|---|---|
| User / authentication identity | **IMS** | IMS is the OIDC provider (ADR-012) |
| Role, permission | IMS | |
| Session, token | IMS | Moodle sessions are Moodle's concern |
| Institute, Branch | IMS | |
| Staff, Instructor (institutional profile) | IMS | |
| Applicant, Application, Application document | IMS | |
| Admission decision, Offer | IMS | |
| Student, Guardian, Student document | IMS | |
| Student status lifecycle | IMS | |
| Program, Course (institutional catalog) | IMS | |
| Batch, Timetable session, Room | IMS | |
| Enrollment (institutional) | IMS | Holds `lms_enrollment_id` |
| **Attendance** | **IMS** | ADR-005. LMS completion is signal, not attendance |
| Fee structure, Fee assignment, Installment | IMS | |
| Discount, Scholarship | IMS | |
| Invoice, Receipt | IMS | |
| Payment, Refund, **Ledger entry** | IMS | Gateway is not truth (ADR-013) |
| Exam, Exam result, Grade | IMS | Institutional assessment |
| **Certificate, Certificate verification** | **IMS** | ADR-006. Serial numbers and public verification |
| Notification, delivery log | IMS | |
| Audit log | IMS | Append-only |
| Learning course, content, activities | **Moodle** | |
| Assignment submission (learning) | Moodle | |
| Quiz/assessment (learning) | Moodle | |
| Question bank | Moodle | |
| Learning progress, activity completion | Moodle | Pulled into IMS read models |
| Learning grade (gradebook) | Moodle | Pulled, never pushed from IMS |
| Discussion/forum | Moodle | |
| Moodle user record | Moodle (derived) | Created and updated from IMS; IMS holds the ID |

**Rule of thumb:** if it affects money, eligibility, or an institute-issued document, the IMS owns it. If it is about learning interaction, Moodle owns it.

## 3. Entity Definitions

Table prefixes identify the module: `plt_` platform, `adm_` admissions, `stu_` students, `aca_` academics, `fin_` finance, `lrn_` learning, `not_` notifications.

### 3.1 Platform (`plt_`)

| Entity | Key fields |
|---|---|
| `users` | id, name, email (citext, unique), password, locale, timezone, status, mfa_secret, mfa_confirmed_at, email_verified_at, last_login_at |
| `roles` / `permissions` / `role_permissions` / `model_has_roles` | Spatie-style RBAC |
| `branches` | id, code, name, address, phone, timezone, currency, is_active |
| `settings` | key, value (jsonb), branch_id nullable, updated_by |
| `audit_logs` | id, actor_id, actor_ip, action, entity_type, entity_id, before (jsonb), after (jsonb), request_id, created_at — **append-only** |
| `files` | id, disk, key, original_name, mime, size, checksum, visibility, uploaded_by, attachable_type/id |
| `sequences` | key (`student_id:2026:B1`), next_value — used inside transactions for student IDs and receipts |
| `outbox_messages` | id, event_type, payload (jsonb), idempotency_key (unique), status, attempts, available_at, last_error |
| `integrations` | provider, config (encrypted), status — e.g. Moodle base URL + token reference |
| `webhook_events` | provider, external_id (unique per provider), payload, signature_valid, processed_at — idempotency guard |

### 3.2 Admissions (`adm_`)

| Entity | Key fields |
|---|---|
| `applications` | id, branch_id, applicant_user_id, course_id, status, source, submitted_at, assigned_officer_id |
| `applicants` | id, user_id, first_name, last_name, dob, gender, phone, cnic, address, city |
| `application_documents` | application_id, file_id, document_type, verified_at, verified_by |
| `admission_decisions` | application_id, decision (approved/rejected), reason_code, notes (applicant-facing), internal_notes (staff-only), decided_by, decided_at |
| `offers` | application_id, batch_id, expires_at, seat_held, accepted_at, declined_at, offered_by |

Status machine: `draft → submitted → under_review → approved/rejected → offer_issued → accepted/declined/expired → converted`.

An application names the course; the intake is the batch, and it is chosen when an offer
is made. That is why `applications` has no `intake_id`: a separate intake table would
duplicate what `batches` already schedules, and an applicant cannot know the batch before
admissions decides one.

### 3.3 Students (`stu_`)

| Entity | Key fields |
|---|---|
| `students` | id, branch_id, student_no (unique), user_id, first_name, last_name, dob, gender, phone, email, cnic, address, status, admitted_at |
| `guardians` | id, name, relationship, phone, email, cnic, occupation |
| `student_guardians` | student_id, guardian_id, is_primary |
| `student_documents` | student_id, file_id, document_type, expires_at, verified_by |

Student status machine: `active → on_hold → active`, `active → graduated`, `active/on_hold → withdrawn`, `→ dismissed`, and `withdrawn/dismissed → active` as a reinstatement on the same record. `graduated` is terminal: a graduate who returns is admitted again as a new record. Transitions are explicit actions, never free-form status writes.

### 3.4 Academics (`aca_`)

| Entity | Key fields |
|---|---|
| `programs` | id, code, name, description, duration_months, is_active |
| `courses` | id, program_id, branch_id, code (unique per branch), name, slug, level, mode (online/physical/hybrid), duration_weeks, sessions_count, syllabus, fee_total_paisa, is_published |
| `batches` | id, course_id, branch_id, code, start_date, end_date, capacity, mode, instructor_id, room, status |
| `timetable_sessions` | id, batch_id, sequence, date, starts_at, ends_at, room, mode, topic, status |
| `enrollments` | id, student_id, batch_id, enrolled_at, status, lms_enrollment_id, lms_user_id, lms_synced_at |
| `attendance_records` | id, branch_id, session_id, enrollment_id, status (present/absent/late/excused), source (manual), marked_by, marked_at, revision, timestamps — **unique (session_id, enrollment_id)** |
| `attendance_tokens` | session_id, token (hashed), expires_at — QR check-in |
| `session_check_ins` | session_id, enrollment_id (unique pair), checked_in_at. Instructor confirmation creates the official attendance record. |
| `exams` | id, batch_id, title, type, exam_date, full_marks, weight_percent, status, revision, submitted_by, submitted_at |
| `exam_results` | exam_id, enrollment_id (unique pair), score, absent, entered_by |
| `published_results` | enrollment_id (unique), basis_points, grade, passed, details, boundaries, published_by, created_at |
| `grade_scales` | id, name, boundaries (jsonb) |
| `certificates` | enrollment_id, published_result_id, serial (unique UUID), student_name, course_name, issued_at, issued_by, template_version, revoked_at, revoked_by, revoked_reason, supersedes_id. One active serial per enrollment. Render PDFs from the issued snapshot on demand. |

Attendance percentages are **computed** from `attendance_records` against sessions with status `held`. Never store a percentage that can drift from the records.

The first complete manual save records the roster and marks the session held. Corrections increment the revision of each changed entry. Sessions with attendance cannot be deleted or rescheduled through timetable management. The legacy `attendances` table remains available for review. The local installation had zero legacy rows. For any other deployment, reconcile legacy rows with enrollment IDs before using attendance figures. No automatic conversion of ambiguous entries is performed.

### 3.5 Finance (`fin_`)

| Entity | Key fields |
|---|---|
| `fee_structures` | id, course_id, version, total_paisa, components (jsonb), effective_from |
| `fee_assignments` | id, enrollment_id, fee_structure_id, base_paisa, discount_paisa, payable_paisa, plan (jsonb) |
| `discounts` | id, student_id/enrollment_id, type (fixed/percent), value, reason, approved_by |
| `invoices` | id, number (unique), enrollment_id, branch_id, issued_at, due_date, amount_paisa, status — **unique (enrollment_id, plan_key)** |
| `invoice_lines` | invoice_id, description, quantity, unit_paisa, total_paisa |
| `installments` | id, invoice_id, sequence, due_date, amount_paisa, paid_paisa, status |
| `payments` | id, invoice_id, method (cash/bank/gateway), amount_paisa, paid_at, reference, gateway_txn_id (unique when present), recorded_by, receipt_file_id, status |
| `refunds` | id, payment_id, amount_paisa, reason, requested_by, approved_by, processed_at, status |
| `receipts` | id, number (unique), payment_id, issued_at, pdf_file_id, emailed_at |
| `ledger_entries` | id, entry_date, account (fee_revenue/refund/gateway_fee), debit_paisa, credit_paisa, reference_type, reference_id, created_at — **append-only, never updated** |

Money rules:
- All amounts are integers in paisa (ADR-011).
- Invoice `amount_paisa` = sum of `invoice_lines`. Installments sum to invoice amount.
- Payments apply to installments in order; overpayment is an explicit credit, not silent.
- Only `ledger_entries` may be summed for reports — never recomputed from fee structures.

### 3.6 Learning / LMS Integration (`lrn_`)

| Entity | Key fields |
|---|---|
| `course_mappings` | id, course_id (IMS), moodle_course_id, moodle_category_id, created_by — **unique (course_id)** |
| `user_mappings` | id, user_id (IMS), moodle_user_id (unique), created_at |
| `enrollment_mappings` | id, enrollment_id, moodle_user_id, moodle_course_id, moodle_enrolment_id, status, last_synced_at |
| `sync_jobs` | id, job_type, subject_type/id, idempotency_key, status, attempts, available_at, last_error, completed_at |
| `sync_attempts` | sync_job_id, attempted_at, duration_ms, http_status, error_code, response_excerpt |
| `progress_snapshots` | id, enrollment_id, completion_percent, activities_completed, activities_total, course_grade, last_access_at, captured_at |

`progress_snapshots` is a time series of pull results, so engagement trends are answerable without querying Moodle historically (which it cannot do). `captured_at` is the **day's start**, and `(enrollment_id, captured_at)` is unique: a manual refresh replaces that day's reading instead of adding a second one. Completion columns are null when the course tracks no completion (docs `API_AND_INTEGRATION.md` §3.4) — null means "not tracked", never 0%.

### 3.7 Notifications (`not_`)

| Entity | Key fields |
|---|---|
| `notification_templates` | key (unique), channel, locale, subject, body, is_active |
| `notifications` | id, user_id, channel, template_key, payload (jsonb), status (queued/sent/failed), sent_at, error |
| `notification_preferences` | user_id, channel, enabled |

## 4. Relationships (Core)

```mermaid
erDiagram
    BRANCHES ||--o{ COURSES : offers
    BRANCHES ||--o{ STUDENTS : enrolls
    PROGRAMS ||--o{ COURSES : contains
    COURSES ||--o{ BATCHES : runs
    BATCHES ||--o{ TIMETABLE_SESSIONS : schedules
    BATCHES ||--o{ ENROLLMENTS : holds
    STUDENTS ||--o{ ENROLLMENTS : has
    STUDENTS ||--o{ STUDENT_GUARDIANS : has
    GUARDIANS ||--o{ STUDENT_GUARDIANS : linked
    APPLICATIONS ||--|| APPLICANTS : submitted_by
    APPLICATIONS ||--o{ APPLICATION_DOCUMENTS : includes
    APPLICATIONS ||--o| OFFERS : results_in
    APPLICATIONS ||--o| STUDENTS : converts_to
    COURSES ||--o{ FEE_STRUCTURES : prices
    ENROLLMENTS ||--o| FEE_ASSIGNMENTS : billed_by
    FEE_ASSIGNMENTS ||--o{ INVOICES : generates
    INVOICES ||--o{ INVOICE_LINES : contains
    INVOICES ||--o{ INSTALLMENTS : scheduled_as
    INVOICES ||--o{ PAYMENTS : settled_by
    PAYMENTS ||--o| RECEIPTS : produces
    PAYMENTS ||--o{ REFUNDS : refunded_by
    PAYMENTS ||--o{ LEDGER_ENTRIES : posts
    TIMETABLE_SESSIONS ||--o{ ATTENDANCE_RECORDS : records
    ENROLLMENTS ||--o{ ATTENDANCE_RECORDS : receives
    BATCHES ||--o{ EXAMS : assesses
    EXAMS ||--o{ EXAM_RESULTS : grades
    ENROLLMENTS ||--o{ EXAM_RESULTS : scored
    ENROLLMENTS ||--o| PUBLISHED_RESULTS : earns
    PUBLISHED_RESULTS ||--o{ CERTIFICATES : awards
    ENROLLMENTS ||--o| ENROLLMENT_MAPPINGS : synced_as
    COURSES ||--o| COURSE_MAPPINGS : mapped_to
    USERS ||--o{ AUDIT_LOGS : performs
```

## 5. Conventions

### Keys and columns
- Primary keys: `bigint` auto-increment for internal tables (compact indexes); **UUID** for anything referenced in a public URL (certificate verification, signed links) to prevent enumeration.
- Every table: `created_at`, `updated_at`. Append-only tables get `created_at` only.
- Every branch-scoped table: `branch_id` NOT NULL with an indexed FK, even when only one branch exists (ADR-010).
- Soft deletes (`deleted_at`) only on `students`, `courses`, `batches`, `guardians`. **Never** on financial, audit, certificate, or attendance tables.
- Status columns are strings with a PHP enum backing them and a DB `CHECK`/enum constraint. No magic integers.

### Money and dates
- `*_paisa` columns: `bigint`, never nullable-by-default-zero without intent.
- Timestamps: `timestamptz` in UTC. Display via single formatting layer.
- Dates without time (exam date, due date): `date`.

### Naming
- Tables plural, snake_case, module-prefixed.
- FKs `<singular>_id`. Unique indexes named `uq_<table>_<columns>`, indexes `ix_<table>_<columns>`.

### Enforced constraints (not just app-level)
| Constraint | Table |
|---|---|
| Unique email | `users` |
| Unique student number per branch | `students` |
| Unique attendance per session per enrollment | `attendance_records` |
| Unique invoice per enrollment + plan key | `invoices` |
| Unique gateway transaction ID | `payments` |
| Unique certificate serial | `certificates` |
| Unique idempotency key | `outbox_messages`, `sync_jobs`, `webhook_events` |
| Payments ≤ invoice amount (excluding explicit credit) | enforced in action + ledger check |

### Indexing targets
- `students`: `(branch_id, status)`, `lower(first_name, last_name)`, `phone`, `student_no`, `cnic`
- `attendance_records`: `(session_id)`, `(enrollment_id, status)`
- `invoices`: `(branch_id, status, due_date)`; `installments`: `(due_date, status)`
- `payments`: `(paid_at)`, `(invoice_id)`
- `ledger_entries`: `(entry_date, account)`
- `sync_jobs`: `(status, available_at)`
- `audit_logs`: `(entity_type, entity_id)`, `(actor_id, created_at)`

## 6. Migration Policy

1. Every schema change is a migration; no manual production SQL (`AI_DEVELOPMENT_RULES.md` §6).
2. Migrations must be **backward compatible for one release**: add nullable column → deploy → backfill in a job → add NOT NULL in a later migration.
3. Destructive changes (drop column/table) require an explicit note in the PR and a data-retention justification.
4. Never edit an already-applied migration.
5. Seeders are for reference data (roles, permissions, grade scales, document types) and must be idempotent.
6. Each module's migrations live with the module and are reviewed for cross-module FK direction (a module may reference `plt_branches`, not the reverse).

## 7. Data Retention

| Data | Retained | Reason |
|---|---|---|
| Student academic record, certificates | Indefinite | Institutional record, verification |
| Financial records, ledger | 10 years minimum | Audit/legal |
| Audit logs | 3 years online, then archive | Investigations |
| Application data of rejected applicants | 2 years | Re-application, then purge PII |
| Uploaded documents | Life of the student record + 2 years | GCSE-equivalent record-keeping |
| Notification delivery logs | 1 year | Troubleshooting |
| Sync attempts | 90 days | Troubleshooting |
| Progress snapshots | 2 years | Engagement trends |

Purging is a scheduled, logged job. It never touches ledger, audit, or certificate rows.

## Student notifications

The delivery log supports optional user and branch ownership, a batch code for class messages, and a read timestamp independent of email delivery. Academic notices use the linked verified account. Document reminders key each delivery by document, expiry date, branch and user. The daily job locks each eligible document before checking for a previous delivery. Retry the failed queue job to reuse its delivery record. A changed deadline creates a separate reminder.

Confirmed Moodle enrollment writes record the delivered course ID in `enrollments.learning_course_id` and fee suspension in `learning_suspended`. Null means the new confirmation has not been recorded. A price change does not redirect a previously confirmed course. Review historical mappings and replay approved enrollments before enabling course links.
