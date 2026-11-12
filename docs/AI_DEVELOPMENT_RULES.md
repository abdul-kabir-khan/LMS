# AI Development Rules

Binding rules for every AI coding agent working on this project. A violation is a defect, even if the code runs.

Stack: Laravel 13 / PHP 8.4 · Filament 5 · Livewire 4 · Tailwind 4 · PostgreSQL 16 · Redis 7 · Moodle 5.3 LTS. Decisions: `docs/DECISIONS.md`.

---

## 1. Inspect Before Modifying

Before changing code:

- Read the relevant files and the module's README.
- Check existing tests for the behaviour you are touching.
- Identify callers (`code_search`) and cross-module dependencies.
- State side effects before making the change.

Never overwrite a file you have not read.

## 2. Do Not Rebuild the LMS

Before implementing anything about courses, lessons, assignments, quizzes, discussions, grades, or progress: **check whether Moodle already does it.** It does.

- Prefer a deep link, a Moodle activity, or a sync over a new IMS feature.
- Do not build a video player, quiz engine, gradebook, or file-based course viewer in the IMS.
- The IMS may *display* LMS-derived data (completion, grade, last access) read-only.

If a genuine gap exists, write the reasoning in the PR; do not silently substitute.

## 3. Small, Verifiable Changes

Every task states:

- **Objective** — one sentence
- **Scope** — files/modules touched
- **Acceptance criteria** — observable behaviour
- **Tests** — what proves it

If a task cannot be expressed that way, it is too large. Split it.

## 4. No Silent Architectural Changes

Do not introduce a framework, database, auth system, queue driver, state manager, UI library, or infrastructure component without:

1. Stating why the existing stack cannot do it.
2. Adding an ADR to `docs/DECISIONS.md`.
3. Getting explicit approval.

Adding a dependency for something the framework already provides is a defect.

## 5. Security First

Every change touching auth, authorization, input, uploads, money, or PII must answer:

- Who can call this, and is that enforced **server-side**?
- Is it branch-scoped, and does a cross-branch request fail with 404?
- Is input validated with a Form Request / DTO before use?
- Are uploads type/size checked and stored off the web root?
- Are secrets out of code, logs, and error reports?
- Is the action rate-limited if it is public or expensive?
- Is the action audited if it is privileged or financial?

See `docs/SECURITY.md`. Unanswered questions are blockers.

## 6. Database Safety

- All schema changes via migrations. **No manual SQL in production.**
- Never edit an applied migration.
- Migrations must be backward compatible for one deploy: add nullable → backfill in a job → tighten later.
- Use transactions for multi-write operations, including the outbox row.
- Never delete `fin_ledger_entries`, `plt_audit_logs`, or issued certificates.
- Never drop a column or table without an explicit note about data loss and a retention justification.
- Seeders must be idempotent (`updateOrCreate`), never `truncate` in non-local environments.

## 7. Testing

- Feature tests for every business rule and every endpoint listed in `API_AND_INTEGRATION.md` §2.
- Unit tests for: money arithmetic, attendance percentage, grade computation, certificate eligibility, invoice/installment sums, idempotency keys.
- Each branch-scoped resource test includes a cross-branch denial case.
- Use `RefreshDatabase`; factories for all models; no reliance on seeded production data.
- **Never** claim a feature works without running the relevant test.
- Do not weaken or skip a test to make CI pass. Fix the cause, or report the failure.
- Coverage target: ≥ 70% overall, ≥ 90% on `Finance`, admissions eligibility, and certificate rules.

## 8. Documentation

Update alongside the code:

| Change | Document to update |
|---|---|
| New/changed entity or column | `DATA_MODEL.md` |
| New endpoint, WS function, webhook | `API_AND_INTEGRATION.md` |
| New component, boundary, or environment change | `ARCHITECTURE.md` |
| New decision or reversal | `DECISIONS.md` |
| New/changed requirement | `REQUIREMENTS.md` |
| Setup, deploy, or runbook change | `README.md` / runbook |
| Security control change | `SECURITY.md` |

## 9. Code Quality and Conventions

### Structure

```
app/
  Modules/<Module>/
    Models/  Actions/  Services/  Policies/  Http/  Livewire/  Filament/
    Migrations/  Jobs/  Events/  Tests/
  Support/            # Money, Result, value objects
```

- **Controllers and Filament resources orchestrate; they never hold business logic.** Logic lives in an Action (`CreateInvoiceAction`) or Service.
- One public entry point per module (`FinanceService`) for cross-module calls. Never reach into another module's models from outside it.
- Table prefix per module: `plt_`, `adm_`, `stu_`, `aca_`, `fin_`, `lrn_`, `not_`.

### PHP

- `declare(strict_types=1);` in all new PHP files.
- Typed properties and return types everywhere; no `mixed` without a reason.
- Enums for statuses (`EnrollmentStatus`, `PaymentMethod`), never raw strings scattered in code.
- Explicit `$fillable`; request DTOs for sensitive writes.
- Dates via Carbon in UTC; never `date()`/`strtotime()` directly.
- No `env()` outside `config/`. Ever.

### Money

- Integer paisa only, via `Money`. No floats, no `round()` on money outside `Money`.
- Store amounts; never recompute historical amounts from current fee structures.
- Formatting (`Rs 1,234.50`) only in the presentation layer.

### UI

- Tailwind **logical** utilities only: `ms-*`, `me-*`, `ps-*`, `pe-*`, `start-*`, `end-*`. No `ml-*`, `mr-*`, `left-*`, `right-*` (ADR-015).
- No hardcoded user-facing strings — use `__('module.key')` with translation files.
- Reach for Livewire before writing custom JavaScript.
- Every destructive action: confirmation modal naming what will be affected.
- Test at 360 px width; no horizontal scroll on primary flows.

### Naming

- Actions: verb-first (`CreateInvoiceAction`, `MarkAttendanceAction`).
- Events: past tense (`EnrollmentCreated`).
- Jobs: `Sync<Thing>Job`, `Pull<Thing>Job`.
- Tests: `it_does_the_thing_under_condition()`.

## 10. Integration Rules

- Moodle access **only** through `Learning` module services. No `Http::` calls to Moodle elsewhere.
- No synchronous third-party HTTP in a request cycle. Write an outbox row; let a worker do it (ADR-008).
- Every outbound call: idempotency key, explicit timeout (10 s connect / 30 s total), one retry on transport error only, full logging with request id.
- Every inbound webhook: verify signature **before** parsing; store the raw event; process asynchronously; be idempotent.
- Only Web Service functions listed in `API_AND_INTEGRATION.md` §3.2 may be called. Adding one requires a doc update.

## 11. AI Honesty

- If something was not tested, say so — plainly.
- If a dependency's behaviour is uncertain, verify it (docs, source, a throwaway script) before relying on it.
- If a requirement is ambiguous, name the ambiguity and the assumption chosen.
- Do not invent APIs, method names, or capabilities. Moodle and Laravel have real, checkable surfaces.
- Do not report a check as passing if it did not run.

## 12. Definition of Done

A feature is done only when **all** of the following are true:

- [ ] Code exists, in the right module, with no logic in controllers
- [ ] Authorization enforced server-side, branch-scoped, tested
- [ ] Validation on all input
- [ ] Tests written and passing (including the denial cases)
- [ ] Pint and Larastan clean
- [ ] Migrations backward compatible, with no data loss
- [ ] Audit logging present for privileged/financial actions
- [ ] Error states handled and visible to the user
- [ ] Strings translated; layout RTL-safe; works at 360 px
- [ ] Documentation updated per §8
- [ ] Acceptance criteria from the task satisfied
- [ ] No new dependency without justification

## 13. Task Template

Use this when receiving or writing a task:

```
Objective:      <one sentence>
Scope:          <modules/files>
Not in scope:   <explicit exclusions>
Acceptance:     <observable behaviour, numbered>
Tests:          <what will prove it>
Risks:          <what could break>
Docs:           <files to update>
```

## 14. Forbidden Actions

- Direct SQL against the Moodle database
- Reimplementing LMS features in the IMS
- Storing money as float or decimal-as-string without `Money`
- Reading `env()` outside `config/`
- Committing secrets, `.env`, credentials, or tokens
- Disabling CSRF, auth middleware, or policies to "make it work"
- `withoutBranchScope()` without a review comment
- Dropping audit, ledger, or certificate rows
- Editing an applied migration
- Force-pushing `main` or committing to it directly
- Merging with a red pipeline
- Adding tests that assert nothing, or skipping tests to pass CI
