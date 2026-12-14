# Security Requirements

The teaching panel shares staff login controls, including email verification and the staff MFA configuration. Only active accounts with attendance marking rights may enter. Instructors are restricted to their assigned batches on both reads and writes. Coordinators and branch administrators can cover their branch. Super administrators have institute scope. The applicant form also excludes dual-role instructors. Writes validate the roster against the session and record changed statuses in the audit log.

The student receipt route requires a verified session, an active account, a valid short-lived signature and a matching student owner in the account's branch. The controller checks ownership through the recorded payment and enrollment. Forwarding the student link to a second signed-in applicant is covered by ApplicationConversionTest.

**Local implementation notes** · The applicant password form accepts active applicant accounts only and excludes staff roles. Staff sign in through the panel. The prepared local demo has staff MFA disabled. Enable and verify MFA before use with real records. Applicant financial details require a verified account linked by user ID and branch. Imports take branch ownership from the active staff account and reject conflicting CSV branch IDs. The demo publishes service ports to loopback only and delivers mail to Mailpit. Keep demo credentials and the local environment file private.

Target standard: **OWASP ASVS Level 2**, with ASVS Level 3 controls for authentication and financial integrity where feasible.

Security is enforced in layers (see `ARCHITECTURE.md` §8). Frontend hiding is never a control.

## 1. Authentication

| Control | Requirement |
|---|---|
| Password hashing | Argon2id via Laravel's default `argon2id` driver; memory 64 MB, time 4, threads 2 |
| Password policy | Minimum 10 characters; reject the top 10k breached passwords and any password containing the user's name or email local-part |
| Email verification | Required before applying, paying, or accessing learning |
| Session storage | Redis; session ID rotated on login and on privilege change (prevents fixation) |
| Session lifetime | Idle timeout 120 min for staff, 480 min for students; absolute 12 h |
| Remember-me | Not offered to staff roles |
| MFA | **TOTP mandatory for all staff roles** (super admin, branch admin, admissions, accountant, coordinator, support); recoverable via 8 one-time codes shown once at enrolment. A `local` environment may set `INSTITUTE_REQUIRE_MFA=false` so a developer can sign in without an authenticator; staging and production must keep it `true` |
| MFA for students | Optional, offered in profile |
| Login throttling | 5 failed attempts per IP+identity per minute, then exponential lockout up to 30 min; all failures logged with the attempted identifier |
| Password reset | Single-use token, 30 min expiry, invalidates all sessions on use |
| Credential stuffing | Rate limit + breached-password check + optional CAPTCHA after 3 failures |
| Account deactivation | Immediately invalidates sessions and tokens and enqueues a Moodle suspension (ADR-012) |

## 2. SSO (OIDC)

- Authorization code flow with PKCE (S256) only.
- `redirect_uri` exact-match allowlist per environment; no wildcards.
- `state` required and single-use; authorization codes expire in 60 s and are single-use.
- ID tokens signed with an asymmetric key; key rotation supported; `iss`, `aud`, `exp`, `iat` all validated.
- No access token or refresh token stored in browser `localStorage`.
- Logout propagates to the LMS; suspension in the IMS blocks LMS re-login within one sync cycle.
- Automated tests: code replay rejected, wrong redirect rejected, expired token rejected, tampered signature rejected.

## 3. Authorization

### 3.1 Model

RBAC with branch scoping. A user has one or more roles; a role has permissions; **every** permission check is contextualised by branch.

Permission naming: `module.entity.action` — e.g. `finance.invoice.create`, `academics.result.publish`, `platform.audit.view`.

#### Role-grant ceiling

Holding `platform.role.manage` is not enough to grant any role. A role may only be granted by an account whose own highest role ranks at least as high (`App\Modules\Platform\Support\RoleHierarchy`):

| Rank | Roles |
|---|---|
| 100 | `super_admin` |
| 90 | `institute_owner` |
| 80 | `branch_admin` |
| 60 | `admission_officer`, `accountant` |
| 50 | `course_coordinator` |
| 40 | `support` |
| 30 | `instructor` |
| 10 | `student` |
| 0 | `applicant` |

Equal ranks may be granted, so a branch admin can appoint another branch admin. Anything above the ceiling is rejected server-side on submit, not merely hidden from the role select. Unknown roles rank at 0, so a typo never confers seniority.

### 3.2 Role Matrix (v1)

`F` = full · `B` = branch-scoped · `R` = read-only · `O` = own records only · `—` = none

| Capability | Super Admin | Owner | Branch Admin | Admission Officer | Accountant | Coordinator | Instructor | Student | Support |
|---|---|---|---|---|---|---|---|---|---|
| Branch management | F | R | R | — | — | — | — | — | — |
| User & role management | F | R | B | — | — | — | — | — | — |
| Settings | F | R | B | — | — | — | — | — | — |
| Admissions review | F | R | B | B | — | R | — | — | R |
| Application (own) | — | — | — | — | — | — | — | O | — |
| Student records | F | R | B | B (read) | R | B | R (own batches) | O | R |
| Student status change | F | — | B | — | — | — | — | — | — |
| Course & batch setup | F | R | B | — | — | B | — | — | — |
| Timetable | F | R | B | — | — | B | R | O | — |
| Attendance | F | R | B | — | — | B | O (own batches) | O (own) | — |
| Exam marks entry | F | R | B | — | — | B | O (own batches, pre-submission) | — | — |
| Result publication | F | — | B | — | — | B (with approval) | — | — | — |
| Certificate issue / revoke | F | R | B | — | R | B | — | O (download) | — |
| Fee structure | F | R | B | — | B | R | — | — | — |
| Invoice / installment | F | R | B | — | B | — | — | O | — |
| Offline payment recording | F | — | B | — | B | — | — | — | — |
| Refund approval | F | B (approve only) | — | — | B (request only) | — | — | — | — |
| Discount / scholarship | F | B (approve) | B (request) | — | B (request) | — | — | — | — |
| Financial reports | F | R | B | — | B | — | — | — | — |
| LMS mapping | F | R | B | — | — | B | — | — | — |
| LMS sync retry | F | — | B | — | — | B | — | — | B |
| Audit log | F | R | B | — | — | — | — | — | — |

**Separation of duties:** the user who requests a refund cannot approve it; the user who enters marks cannot publish results without a configured approval step when the course requires it. Enforced in the action layer, not only the UI.

### 3.3 Branch Scoping

- Every branch-scoped model has a global scope applied from the authenticated user's branch set.
- `withoutBranchScope()` requires a `// @allow-cross-branch: <reason>` comment and reviewer sign-off; static analysis flags unauthorized use.
- Cross-branch access returns **404**, not 403, to avoid leaking existence.
- Required tests per scoped resource: actor in branch A cannot read/update branch B (404), cannot reference branch B's ID in a payload (422/404), and super admin can read both.

- LMS course mappings: the screens are registered under `learning.mapping.manage` and every route is branch-scoped through `LrnCourseMapping`'s `BelongsToBranch`. A branch actor lists, edits and resets the sync status of their own branch's mappings only; a `{mapping}` outside their branch 404s on binding. The claim reads the branch from `BranchContext`, never from the request, so a `branch_id` a client posts is ignored for a scoped actor; only an institute-level actor names one, and it is validated. `LearningService::claimCourseMapping` re-checks the pair, and refuses a fee structure whose course belongs to another branch, so a mapping cannot be written that no enrolment in that branch could follow.

- Integration Issues scoping: Integration Issues rows are branch-stamped via `outbox.branch_id` (nullable FK to `plt_branches`; null = institute-owned, invisible to branch roles). `User::INSTITUTE_LEVEL_ROLES` (`super_admin`, `institute_owner`) see all branches; other roles see only their own branch; branchless non-institute staff see nothing (`whereRaw('1 = 0')`). Cross-branch single action returns 404; bulk selections silently skip out-of-branch ids. The scope is one definition, `Outbox::visibleTo()`; retry/dismiss are judged by `OutboxPolicy` (the actor holds `learning.sync.retry` and the row is inside the actor's scope; a retry needs a `dead` or `retrying` row, a dismissal a `dead` one — the role is not the test, so every role holding the permission acts on its own branch's rows alike), so a future export or API cannot widen either. An actor that is not a `User` (guest, token identity) sees no rows. Producers stamp `branch_id` from the record the job acts on (the enrolment's branch), not from the actor, so a super admin's action lands in the right branch. `Outbox::enqueue()` has no `BranchContext` fallback: rows of `Outbox::BRANCH_SCOPED_ENTITY_TYPES` (`enrollment_push`, `enrollment_revocation`, `user_mapping`) are refused unless the producer passes an explicit `branch_id`. A row with no branch (an orphaned enrolment, or a non-enrolment type) is institute-level work: institute-level roles can filter to those rows (`branch=none`) and place one on a branch, which is how a branch can act on a dead job about its own student after the enrolment row is gone. Placement is refused for a branch role, for an already-placed row, and for a trashed branch, and is audited as `outbox.branch_assigned` with the before/after branch. Retrying and dismissing a dead row are audited as `outbox.retried` and `outbox.dismissed` with the state transition and, for a dismissal, the reason; the write is conditional on `state = 'dead'`, so a request that loses a race to another action changes nothing and writes no entry. The dismissed rows keep the same scope on their read-only list (`?state=dismissed`, which reads `Outbox::visibleTo()` again, ordered and aged by `dismissed_at`): another branch's dismissal is invisible there too, and because a row that is no longer `dead` is refused with 404 by `authorizeAction()`, no action (retry, dismiss, placement) can revive it from either list.

## 4. Application Security Controls

| Threat | Control |
|---|---|
| SQL injection | Eloquent/query-builder bindings only; raw SQL requires review and must use bindings |
| XSS | Blade/Livewire escaping by default; `{!! !!}` requires a sanitised variable; CSP without `unsafe-inline` in production |
| CSRF | Laravel token on all session-authenticated mutations; webhook routes explicitly excluded and signature-verified instead |
| SSRF | No user-supplied URLs are fetched server-side; gateway/Moodle base URLs come from config only |
| Broken access control | Policies + branch scope + service-layer rechecks; 404 for out-of-scope |
| Mass assignment | Explicit `$fillable`; request DTOs for sensitive writes |
| IDOR | UUIDs in public URLs; every lookup authorised, not just authenticated |
| Open redirect | Only relative redirects or an allowlist |
| File upload abuse | See §5 |
| Clickjacking | `X-Frame-Options: DENY` + `frame-ancestors 'none'` |
| Info disclosure | `APP_DEBUG=false` in production; generic error pages; no stack traces to users |
| Insecure deserialization | No `unserialize()` on user input |
| Session fixation | ID regeneration on login/privilege change |
| Enumeration | Uniform responses for "not found" vs "not permitted"; rate-limited lookups |

### Security headers (production)

```
Strict-Transport-Security: max-age=31536000; includeSubDomains; preload
Content-Security-Policy: default-src 'self'; img-src 'self' data: https:; script-src 'self';
  style-src 'self'; font-src 'self'; connect-src 'self'; frame-ancestors 'none';
  base-uri 'self'; form-action 'self'
X-Content-Type-Options: nosniff
Referrer-Policy: strict-origin-when-cross-origin
Permissions-Policy: camera=(self), microphone=(), geolocation=()
X-Frame-Options: DENY
```

TLS 1.2+ only, HSTS preload, automatic certificate renewal.

## 5. File Uploads

| Rule | Value |
|---|---|
| Allowed types | PDF, JPEG, PNG (documents); WebP for images |
| Max size | 5 MB documents, 2 MB images |
| Validation | Extension + MIME + magic-byte sniffing; reject mismatches |
| Filename | Discarded; stored as `{uuid}.{ext}` under a per-entity prefix |
| Location | Object storage, **never** the web root; no direct public URLs |
| Serving | Signed URL, 5–15 min expiry, `Content-Disposition: attachment` for documents |
| Executables | `.php`, `.phtml`, `.js`, `.svg`, `.html`, archives rejected outright |
| Malware | ClamAV scan before the file is marked `available` (if enabled; otherwise an explicit accepted risk) |
| Quota | 20 MB per student document set; alert on abuse |
| Access control | Download authorises against the owning entity's policy, then mints the URL |

## 6. Financial Security

- Payment amounts and invoice references are computed server-side; client values are ignored.
- Webhook signature verification is mandatory; unverified events are stored for forensics and alert.
- Duplicate gateway transaction IDs are no-ops (unique constraint, not a code path).
- The ledger is append-only: no `UPDATE` or `DELETE` grants on `fin_ledger_entries` for the application role.
- Marking an invoice paid requires either a verified gateway event or an audited manual action with an actor and reference.
- Refunds require two distinct humans (requester ≠ approver).
- Daily reconciliation compares gateway settlement totals against ledger entries; variance raises an alert.
- Every financial mutation writes an audit row with before/after amounts.

## 7. Audit Logging

Logged events (non-exhaustive):
- Authentication: login success/failure, logout, MFA enrolment/reset, password reset
- Authorization: permission denied on sensitive routes, cross-branch attempts
- Student: status changes, record edits of identity fields, document verification
- Academics: attendance edits after the session date, marks edits after submission, result publication, certificate issuance/revocation
- Finance: discounts, scholarships, invoice adjustments, payment recording, refunds, ledger reads by export
- Platform: role/permission changes, settings changes, integration token rotation, manual sync retries

Each entry records: actor id, actor IP, user agent, action, entity type/id, before/after (JSONB, PII-minimised), request id, UTC timestamp.

The audit table is **append-only** with no update/delete path in code and restricted DB grants. Retention: 3 years online.

## 8. Privacy and Data Protection

- Collect only what is required for admission, teaching, and legal record-keeping.
- PII categories: identity (CNIC, DOB), contact (phone, email, address), academic, financial, documents.
- Access to CNIC and documents restricted to admissions, branch admin, and super admin.
- Logs never contain passwords, tokens, full CNIC, full card data, or file contents.
- Exports are signed, time-limited, and audited.
- Consent captured at application time for communication; marketing use is opt-in only.
- Purge schedule in `DATA_MODEL.md` §7.
- Data subject requests: admins can export a student's data; deletion is limited by institutional retention obligations and must be documented when refused.

## 9. Secrets Management

- Never commit: API keys, DB credentials, gateway secrets, Moodle tokens, OIDC signing keys, MFA encryption keys.
- Local: `.env` (gitignored). Never `.env.example` with real values.
- Production: injected as environment variables from the host's secret store; rotated on a schedule and on staff departure.
- Integration tokens (Moodle, gateway) stored encrypted at rest with a dedicated app key.
- Secrets never appear in logs, error tracking payloads, or exception messages (Sentry `before_send` scrubber).
- CI uses short-lived credentials; no long-lived cloud keys in GitHub.

## 10. Backups and Recovery

| Item | Requirement |
|---|---|
| Frequency | IMS database: daily full + WAL archiving if feasible; Moodle: daily |
| Retention | 30 daily, 12 monthly |
| Location | Off-box, separate provider/account from the VPS |
| Encryption | At rest, encrypted; keys stored separately from backups |
| Restoration test | Before go-live, then quarterly, with a written result |
| RPO / RTO | IMS: 24 h / 4 h · Moodle: 1 h / 8 h (NFR-AVL-02/03) |
| Files | Covered by object-storage versioning; not part of DB dumps |

A backup never restored successfully is not a backup.

## 11. Dependency and Supply Chain

- `composer audit` and `npm audit` run in CI; high/critical findings block merge.
- Lockfiles committed; `composer.lock` and `package-lock.json` are authoritative.
- New dependencies require justification in the PR (what the framework cannot do).
- Moodle plugins are pinned, recorded in an inventory with version and source, and reviewed before install.
- Automated dependency updates (Dependabot/Renovate) weekly, with tests gating merge.

## 12. Pre-Launch Security Checklist

- [ ] ASVS L2 self-assessment completed
- [ ] Authorization tests for every branch-scoped resource pass
- [ ] Penetration test (at minimum: auth, IDOR, uploads, payment webhook) completed and findings closed
- [ ] MFA enforced for all staff accounts
- [ ] Production secrets rotated from any value used during development
- [ ] Restore rehearsal documented
- [ ] Rate limits verified under load
- [ ] CSP verified with no console violations on primary flows
- [ ] Sentry scrubbing verified with a test exception containing a fake token
- [ ] Moodle self-registration disabled and guest access reviewed
- [ ] Logs checked for PII leakage

## Academic records

Staff access depends on the active branch, assignment and permission. Courses may require independent publication. Corrections to submitted marks require administrator authority and an audited reason. Published grades are locked. Student PDF requests require a signed URL and a current account-to-enrollment match. Reissue invalidates older download links. Public verification discloses only the holder, course, issue date and validity. Keep verification URLs private when sharing would expose a student's identity.

The service worker stores only the static offline page. It never stores authenticated responses, downloads or forms. The QR code is a time-limited link for a class. Forwarding a code is possible, so instructors verify attendance before it counts.
