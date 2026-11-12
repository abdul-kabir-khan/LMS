# Online Computer Training Institute Platform

## 1. Project Overview

This project transforms a computer training institute into a modern online + physical/hybrid learning platform.

The platform combines:

1. A custom **Institute Management System (IMS)**
2. A mature open-source **Learning Management System (LMS)** — Moodle 5.3 LTS
3. A public website and online admissions portal
4. Student, instructor, and administration portals
5. Admissions, fees, payments, attendance, examinations, results, certificates, and reporting
6. OIDC single sign-on and REST integration between IMS and LMS

The project **reuses mature LMS functionality instead of rebuilding an LMS**. This is a hard constraint, not a preference.

## 2. Primary Objective

Build a production-ready platform that manages the complete student lifecycle:

Visitor → Course Discovery → Application → Admission → Enrollment → Payment → Batch Assignment → LMS Access → Learning → Assessment → Completion → Certificate → Alumni

## 3. Guiding Principle

| Concern | Owner |
|---|---|
| Learning: content, assignments, quizzes, discussions, progress | **LMS** |
| Institution: people, money, batches, attendance, exams, certificates, reporting | **IMS** |

Do not duplicate mature LMS functionality without a documented architectural reason.

## 4. Selected LMS

**Moodle 5.3 LTS** — released 2026-10-05, security support to 2029-10-01.

Full scoring and rejected alternatives: `docs/LMS_EVALUATION.md`. Decision record: `docs/DECISIONS.md` ADR-001.

The candidate list in earlier drafts included "SLMS" and "Collaborative LMS". Neither could be resolved to a specific, maintained open-source project, so both were dropped from evaluation rather than scored on assumptions.

## 5. Target Users

| Role | Portals | Launch scope |
|---|---|---|
| Super Administrator | Admin | Yes |
| Institute Owner | Admin (read-heavy, financial) | Yes |
| Branch Administrator | Admin, branch-scoped | Yes |
| Admission Officer | Admin, admissions only | Yes |
| Accountant | Admin, finance only | Yes |
| Course Coordinator | Admin, academic + LMS course management | Yes |
| Instructor | Instructor portal + LMS | Yes |
| Student | Student portal + LMS | Yes |
| Support/Staff | Admin, limited | Yes |
| Parent/Guardian | Guardian portal | **Deferred** — guardian data is captured in v1, portal access comes later |

## 6. Core IMS Capabilities

### Admissions
Online application, document upload, application tracking, review queue, approval/rejection with reason, offer and acceptance, conversion to student and enrollment.

### Student Management
Student profile with institute-assigned student ID, guardian records, documents with expiry tracking, status lifecycle, enrollment history, academic record, financial record, communication history.

### Academic Management
Programs, courses (institutional catalog), batches with start/end dates and capacity, instructors and their assignment to batches, timetable sessions with room/mode (physical/online), attendance, exams, results, certificates with public verification.

### Financial Management
Fee structures per course, installment plans, discounts, scholarships, invoices, offline payments (cash/bank transfer with receipt upload), online payments via gateway, receipts, refunds, outstanding balances, aging reports, daily cash reconciliation.

### Learning (via LMS)
Course content, video lessons, documents, assignments, quizzes, exams, question banks, discussions, progress tracking, completion. Accessed through Moodle; surfaced inside the student portal by link, not re-implemented.

### Reporting
Admissions funnel, enrollment by course/batch/branch, attendance rates, outstanding fees and aging, collections by period, exam results, LMS engagement and completion rates.

## 7. Localization

- Country: Pakistan
- Currency: **PKR**, stored as integer paisa (1 PKR = 100 paisa)
- Timezone: `Asia/Karachi`, all timestamps stored in UTC and rendered per-institute timezone
- Calendar: Gregorian
- Languages: **English only at launch**, but the architecture must be translation-ready:
  - All user-facing strings go through translation keys — no hardcoded copy in views/components.
  - **RTL support is required from the first commit**: Tailwind logical properties (`ms-*`, `me-*`, `ps-*`, `pe-*`), no physical `left`/`right` layout assumptions, `dir` attribute driven by locale.
  - Target locales later: Urdu (`ur`, RTL), Pashto (`ps`, RTL).
- Fee and invoice documents must render correctly in both LTR and RTL.

Retrofitting RTL after the UI is built is expensive; treat the above as a build-time requirement, not a later task.

## 8. Architecture Principles

- API-first integration
- Clear system boundaries and one system of record per entity
- SSO across IMS and LMS
- Secure authentication and authorization with branch scoping
- Role-based access control with least privilege
- Immutable audit logging for privileged and financial actions
- Modular monolith (not microservices) at this scale
- Testable code with automated tests for business rules
- Infrastructure as code where practical
- Open-source preference
- Low initial operating cost
- Future scalability without premature distribution

## 9. Technology Stack

Locked. Details, rationale and alternatives in `docs/ARCHITECTURE.md` and `docs/DECISIONS.md`.

- IMS: Laravel 13, PHP 8.4
- UI: Filament 5, Livewire 4, Alpine.js, Tailwind CSS 4
- Data: PostgreSQL 16, Redis 7
- Files: S3-compatible object storage
- LMS: Moodle 5.3 LTS on the same PHP runtime
- Integration: Moodle Web Services REST + OIDC
- Runtime: Docker Compose; CI on GitHub Actions

## 10. Scope Boundaries

### In scope for v1

Single physical branch (multi-branch schema from day one), one public website, admissions, students, batches, timetable, attendance, fees/invoices/payments/refunds, exams and results, certificates, Moodle integration, student and instructor portals, core reporting, email notifications.

### Explicitly out of scope for v1

| Excluded | Why | Revisit |
|---|---|---|
| Parent/guardian portal | Guardian data captured, portal deferred | After v1 |
| Native mobile app | PWA covers the need at lower cost | If retention demands it |
| WhatsApp/SMS at launch | Adds paid third-party contracts and compliance work; email + in-app first | Phase 9 |
| AI tutor / automated support | No validated requirement; cost and risk | Phase 9 |
| Multi-tenant (multiple institutes) | Single institute; do not pay the complexity tax now | Only if it becomes a product |
| Biometric attendance hardware | Manual + QR check-in covers v1 | If hardware is procured |
| Accounting general ledger / tax filing | Invoicing and payments only; export to an accountant | Phase 9 |
| Course marketplace / third-party selling | Out of business model | Never, unless model changes |
| Live video classrooms | Moodle + external meeting links | If synchronous delivery grows |

## 11. Development Rule

Architecture is approved. Implementation proceeds incrementally per `docs/ROADMAP.md`, in the phases defined there, following `docs/AI_DEVELOPMENT_RULES.md`.

Do not begin Phase N+1 before Phase N exit criteria are met.

## 12. Definition of Success

The final product should feel like **one institute platform**:

- One login, one identity, one navigation
- A student cannot tell which subsystem served a page
- A finance officer can reconcile every rupee without touching the LMS
- An instructor can teach without understanding two systems
- An administrator can answer "who owes money and who stopped attending" from one screen
