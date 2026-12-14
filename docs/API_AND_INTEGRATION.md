# API and Integration Strategy

## Teaching web routes

Authenticated staff use `GET /teaching?day=YYYY-MM-DD` and `GET /teaching/sessions/{session}`. The HTML register posts a CSRF token, roster version and one `marks[enrollment_id]` value per student to the same session URL. Allowed statuses are present, absent, late and excused. A successful save redirects to the register. Out-of-scope and cancelled sessions return 404. Stale, incomplete or future submissions return form errors without recording marks. QR check-in is not exposed.

## Local web routes in the December recovery build

- `GET /apply/receipts/{receipt}` downloads a receipt or credit note linked to the signed-in student's payment. The status page generates ten-minute signed URLs. An unsigned link returns 403 for a verified user. A different account with a valid link receives 404.

- `GET /about`, `GET /faq` and `GET /contact` are public. A validated `POST /contact` queues an admissions enquiry. The local SMTP destination is Mailpit.
- `GET /apply/status` adds the verified account's own course, enrollment and issued or paid invoice information when conversion has linked a student. It accepts no student selector.
- `GET /students/import` and `POST /students/import` are staff routes. Upload a CSV file with first_name, last_name and email. The limits are 5 MiB and 1,000 data rows. Validation errors and duplicate skips are reported by row. A different branch ID aborts the import before insertion.
- No working OIDC callback is exposed. Mapping and outbox management require their own staff permissions.

Status: approved. Implements ADR-007 (Moodle via WS only), ADR-008 (outbox), ADR-012 (OIDC), ADR-013 (gateway adapters).

## 1. Surfaces

| Surface | Consumer | Auth | Versioning |
|---|---|---|---|
| First-party UI (Filament, Livewire, Blade) | Staff, students, instructors | Session + CSRF | Not versioned; ships with the app |
| IMS public API `/api/v1` | Mobile later, accountant exports, partner tools | Sanctum ability-scoped tokens | Path-versioned |
| OIDC provider `/oauth/*` | Moodle (and future systems) | Authorization code + PKCE | Stable contract |
| Payment webhooks `/api/webhooks/{provider}` | Gateway | Provider signature (HMAC) | Provider-defined |
| Moodle Web Services (outbound) | IMS → Moodle | Moodle token per service | Moodle-managed |
| Certificate verification `/verify/{serial}` | Public, unauthenticated | None | No-store. UUID serial, 60 requests per minute. Unknown serial returns 404. |
| Student PDFs `/apply/results/{enrollment}/{document}` | Verified enrollment owner | Ten-minute signature | Transcript or current certificate with matching serial |
| Class check-in `/apply/check-in/{session}` | Verified enrolled account | Signed through the first 30 minutes | GET previews and POST confirms once. Instructor reviews before saving. |
| Teaching results `/teaching/results` | Authorized teaching staff | Staff session | Batch-scoped mark entry, publication and credentials |

The first-party UI is **not** built on the public API. Duplicating a JSON contract for our own pages adds auth surface and latency for no benefit (ADR-004).

## 2. Public API Conventions (`/api/v1`)

### Requests
- JSON only; `Content-Type: application/json` required for bodies.
- Auth: `Authorization: Bearer <sanctum-token>` with explicit abilities (`students:read`, `finance:read`, `reports:read`).
- Branch scoping is derived from the token's owner — **never** from a client-supplied `branch_id`.
- Idempotency: mutating requests accept `Idempotency-Key` (UUID). Repeat with the same key within 24 h returns the original response.

### Responses
- Success: the resource object or `{ "data": [...], "meta": {...} }` for collections.
- Errors use **RFC 9457 problem+json**:

```json
{
  "type": "https://ims.local/errors/validation",
  "title": "Validation failed",
  "status": 422,
  "detail": "The amount must match the invoice outstanding balance.",
  "instance": "/api/v1/invoices/812/payments",
  "errors": { "amount_paisa": ["Mismatch"] },
  "request_id": "01J9Z6K3M9XQ"
}
```

| Status | Meaning |
|---|---|
| 400 | Malformed body |
| 401 | Missing/invalid token |
| 403 | Authenticated but not permitted (or wrong branch) |
| 404 | Not found **or out of scope** (do not leak existence across branches) |
| 409 | State conflict (duplicate payment, invalid status transition) |
| 422 | Validation failure |
| 429 | Rate limited (`Retry-After` set) |
| 503 | Dependency unavailable (Moodle); retryable |

- Pagination: `?page=1&per_page=25`, max 100. Cursor pagination for large log endpoints.
- Filtering: explicit allowlisted params only. Sorting: `?sort=-created_at` against an allowlist.
- All responses carry `X-Request-Id`; the same ID appears in logs.

### Endpoint Surface (v1)

| Area | Endpoints |
|---|---|
| Students | `GET/POST /students`, `GET/PATCH /students/{id}`, `GET /students/{id}/enrollments`, `/attendance`, `/results`, `/finance` |
| Admissions | `GET /applications`, `GET /applications/{id}`, `POST /applications/{id}/decision`, `POST /applications/{id}/convert` |
| Academics | `GET /courses`, `GET /batches`, `GET /batches/{id}/roster`, `POST /sessions/{id}/attendance` |
| Finance | `GET /invoices`, `GET /invoices/{id}`, `POST /payments` (offline recording), `POST /refunds`, `GET /reports/outstanding` |
| Learning | `GET /enrollments/{id}/lms-status`, `POST /enrollments/{id}/lms-retry`, `GET /reports/lms-engagement` |
| Platform | `GET /health`, `GET /audit-logs` (admin ability only) |

Every endpoint in this table requires a feature test covering: authorized success, missing ability (403), cross-branch denial (404), and validation failure (422).

## 3. Moodle Integration Contract

### 3.1 Authentication
- A dedicated Moodle **web service user** with a minimum-capability role (`webservice/rest:use` plus the specific functions used).
- Token stored encrypted in `plt_integrations`, never in code or logs.
- Transport: `POST {moodle_url}/webservice/rest/server.php?wstoken=…&wsfunction=…&moodlewsrestformat=json` via the official `moodlehq/moodle-client-php` style client or a thin wrapper.
- Enable the **Moodle mobile web service** only if required; otherwise a custom service with the allowlisted functions below.

### 3.2 Allowlisted Web Service Functions

Only these functions may be called. Adding one requires a documentation update and review.

| Purpose | Function |
|---|---|
| Create user | `core_user_create_users` |
| Update user / suspend | `core_user_update_users` |
| Look up user | `core_user_get_users_by_field` |
| List courses | `core_course_get_courses` |
| Create course | `core_course_create_courses` |
| Enroll, suspend or restore access | `enrol_manual_enrol_users` |
| Withdraw manual enrollment | `enrol_manual_unenrol_users` |
| List enrolments | `core_enrol_get_enrolled_users` |
| Course completion status | `core_completion_get_course_completion_status` |
| Activity completion | `core_completion_get_activities_completion_status` |
| Course grades | `gradereport_user_get_grade_items` |
| Site info | `core_webservice_get_site_info` |

### 3.3 Identity Mapping Rules

| IMS field | Moodle field | Rule |
|---|---|---|
| `students.email` | `email` | Contact address only. Recovery requires an exact match on both username and idnumber. |
| `users.first_name` | `firstname` | |
| `users.last_name` | `lastname` | |
| `students.id` | `username`, `idnumber` | `ims-student-{id}` remains stable across branch moves. Review existing mappings before enabling sync on a legacy site. |
| `branches.code` | course `category` | One Moodle category per branch |
| `courses.code` | `courses.shortname` | `{branch_code}-{course_code}` — must be unique |
| `courses.name` | `courses.fullname` | |
| `enrollments.student_id` | enrolment `userid` | Via `lrn_user_mappings` |

Auth method in Moodle is set to OIDC only; `auth` field for created users is the OIDC plugin name, `password` is never sent.

### 3.4 Field Quirks to Handle Explicitly
- Moodle user `customfields` require the parameter name `customfields[0][type]`, `[value]`, `[shortname]` — a flat array will be silently ignored.
- `enrol_manual_enrol_users` uses `roleid` (numeric, 5 = student by default) and `timestart`/`timeend` as Unix timestamps; `timeend = 0` means no end.
- Suspension is a user-level flag (`suspended = 1`) and also a per-enrolment status; the IMS must set **both** for a full block, and clear both to restore. A reinstatement clears the flag and pushes the still-active enrolments again, because the withdrawal removed them from Moodle.
- For a progress snapshot call `core_completion_get_activities_completion_status`. Count entries under `statuses` with manual or automatic tracking and read `state`. The course completion criteria endpoint is a separate measure. Use the confirmed Moodle classroom when available, even if the fee mapping changed. Preserve prior readings on malformed responses. Omit hidden or date-restricted course grades.
- Completion requires completion tracking enabled at course level; a course created without it reports "unknown". The integration must detect and surface this rather than showing 0%.
- Error responses arrive as HTTP 200 with a JSON `exception`/`errorcode` body — the client must inspect the payload, not the status code.

### 3.5 Push vs Pull

| Direction | Trigger | Guarantee |
|---|---|---|
| Push (user, enrol, suspend) | Domain event → outbox | At-least-once; idempotent by `idempotency_key` |
| Pull (progress, grades) | Nightly scheduled job + manual refresh | Last-write-wins snapshot; failures logged, no partial writes |

Moodle core has **no general outbound webhook**. Do not assume push notifications from the LMS. If real-time LMS events become necessary, the supported path is a small local Moodle plugin that emits to an authenticated IMS endpoint — recorded as a future ADR, not built in v1.

### 3.6 Sync State Machine

```
pending ──claim──> processing ──ok──> succeeded
                       │
                       └──fail──> failed ──retry──> retrying ──> processing
                                                        │
                                                        └─(6 attempts)─> dead
```

- Backoff: 1 m, 5 m, 15 m, 1 h, 6 h, 24 h.
- `dead` requires a human action from the Integration Issues screen (retry with reset attempt counter, or dismiss with a reason).
- Workers claim with `SELECT … FOR UPDATE SKIP LOCKED` to allow multiple workers safely.
- Retries use the **same** idempotency key so a partially applied Moodle operation is not duplicated.

## 4. SSO Flow (OIDC, IMS as Provider)

```mermaid
sequenceDiagram
    participant S as Student browser
    participant M as Moodle
    participant I as IMS (OIDC provider)

    S->>I: Login to IMS (session)
    S->>M: Click "Open course"
    M->>M: No session → redirect to /oauth/authorize (client_id, redirect_uri, PKCE)
    M->>I: GET /oauth/authorize
    I->>I: Validate client + redirect_uri allowlist
    alt IMS session valid
        I-->>M: 302 redirect_uri?code=…&state=…
    else no session
        I-->>S: login page, then continue
    end
    M->>I: POST /oauth/token (code + verifier)
    I-->>M: id_token (sub, email, name, roles) + access_token
    M->>M: Match/create user by idnumber, apply auth plugin
    M-->>S: Dashboard, enrolled courses only
```

Requirements:
- Authorization code + PKCE (S256) only; implicit and password grants disabled.
- `redirect_uri` exact-match allowlist per environment.
- ID token lifetime ≤ 15 min; refresh tokens only if Moodle requires them.
- `state` mandatory; code single-use with a 60 s validity.
- `sub` is the immutable IMS user UUID — email is a convenience claim, never the join key.
- Scope `openid profile email` only; **no** LMS-specific roles beyond student/teacher.
- Logout: IMS logout must also terminate Moodle's session (RP-initiated logout) and, at minimum, suspension in IMS must block re-login within one sync cycle.

## 5. Payment Flow

```mermaid
sequenceDiagram
    participant S as Student
    participant I as IMS
    participant G as Gateway

    S->>I: Pay invoice (POST /payments/initiate)
    I->>I: Authorize ownership + compute outstanding (server-side)
    I->>G: Create session with amount, reference, callback URL
    G-->>I: Session token
    I-->>S: Redirect/hosted checkout
    S->>G: Complete payment
    G->>I: POST /api/webhooks/{provider} (signed)
    I->>I: Verify signature → store webhook_event (unique txn id)
    I->>I: Enqueue ApplyGatewayPayment command (idempotent)
    I->>I: Re-check amount vs invoice → post payment + ledger entry
    I->>I: Issue receipt, notify student
```

Rules:
1. Amount is always derived from the invoice server-side; a client-sent amount is ignored/rejected.
2. Signature verification failure → `401`, event stored as `invalid`, alert.
3. Duplicate `gateway_txn_id` → `200` no-op (idempotency).
4. Underpayment is recorded as a partial payment, never silently accepted as full.
5. Refunds go through the gateway API when the original was a gateway payment; offline payments refund offline.
6. A reconciliation job compares gateway settlement reports with the ledger daily and reports variance.

## 6. Webhooks (Inbound)

| Provider | Endpoint | Verification |
|---|---|---|
| Payment gateway — Safepay (live, ADR-019) / fake (dev) | `/api/webhooks/payment` | HMAC-SHA256 signature header + timestamp freshness + amount/currency check |

Requirements for all inbound webhooks:
- CSRF exempt, but signature-verified before any parsing side effect.
- Body size limit 64 KB.
- Raw payload stored for replay/debugging (PII-minimised).
- The endpoint returns `202` for newly accepted payments and `200` for duplicates or ignored callbacks. The worker checks the configured provider, successful status and original event and transaction identifiers before applying the payment. A transaction can be reused only for the same invoice, amount and method.
- Every five minutes `finance:recover-payments` checks up to 100 verified confirmations left in `received` for at least ten minutes. Each atomic claim allows ten minutes for processing. After three recovery attempts and one more waiting period the command logs a warning and exits nonzero. Review the provider settlement, invoice, payment, ledger, receipt and failed jobs before intervening. Never enter a second manual payment to clear a warning. Use `php artisan finance:recover-payments --dry-run` to inspect counts without changing records. Ignored, invalid, processed and failed events are excluded.
- Never trust `status` or `amount` in a browser redirect (return URL) — only the signed webhook counts.

## 7. Outbound Notifications

| Channel | Provider | Status |
|---|---|---|
| Email | SMTP/API (transactional provider) | v1 |
| In-app | Database-backed notification centre | v1 (P2) |
| SMS | Adapter interface only | Post-v1 |
| WhatsApp | Adapter interface only (Meta Cloud API) | Post-v1 |

All channels implement one `Notifiable` contract with `send(Message) → DeliveryResult`, so adding a provider never touches business logic.

## 8. Documentation and Testing of Integrations

- Public API documented via generated OpenAPI (`knuckles.wtf/laravel-openapi` or Scribe) — generated from code, not hand-written.
- Moodle contract documented here; the integration module keeps a fixture per WS function response shape.
- Contract tests run against a **staging Moodle**, never production.
- Failure injection test: Moodle unavailable, Moodle returns an error payload, Moodle times out, duplicate webhook, invalid signature. Each must have a passing automated test.

## Learning access and reports

`GET /apply/courses/{enrollment}` checks the verified owner, branch, student status, confirmed account and course, and overdue installments. It redirects to the HTTPS Moodle portal only when configured. A course redirect alone does not provide OIDC. Every 15 minutes configured workers compare confirmed courses with the branch grace period. An unpaid installment is late after its due date plus the branch grace period. A payment or approved refund changes the next reconciliation. This policy assumes that finance has issued an invoice. An unbilled enrollment has no overdue installment. Certificate clearance remains stricter.

`GET /admin/reports` provides current admissions stages, enrollments, held-class attendance, finance totals in paisa and Moodle engagement. Export links bind the filters, staff account and format for ten minutes. The download checks current permissions and records the event without names or marks.
