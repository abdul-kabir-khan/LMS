# LMS Evaluation

## Decision

**Selected LMS: Moodle 5.3 LTS**

- Released 2026-10-05 as the current Long-Term Support branch
- General support to 2027-10-04, security support to 2029-10-01
- Requires PHP 8.3+ (aligned with the IMS stack)
- Weighted score: **83.4 / 100**

Rejected: **Open edX** (73.0 / 100).

Status: accepted, recorded as ADR-001 in `docs/DECISIONS.md`.

## Candidates Considered

| Candidate | Outcome |
|---|---|
| **Moodle** | Evaluated, selected |
| **Open edX** | Evaluated, rejected |
| SLMS | Dropped — no specific maintained open-source project could be identified from the name |
| Collaborative LMS | Dropped — same reason; not a verifiable product |

Candidates were not scored on popularity. Unverifiable candidates were removed rather than guessed at.

## Evaluation Criteria and Scores

Ratings are 1–10. Weighted score = Σ (weight × rating / 10).

| Criterion | Weight | Moodle | Open edX | Notes |
|---|---:|---:|---:|---|
| Course management | 10 | 9 | 8 | Moodle: activities/resources model, native. Open edX: strong but studio-centric. |
| Assessments / quizzes | 10 | 9 | 7 | Moodle question bank + 15+ question types, per-attempt policies. Open edX: solid ORA but less flexible quizzing. |
| Assignments | 8 | 9 | 7 | Moodle assignment with rubric, annotate PDF, group submit. |
| Student learning experience | 10 | 8 | 9 | Moodle 5.3 adds linear course navigation and refreshed UI; Open edX is ahead on polished learner UX. |
| Instructor experience | 8 | 9 | 6 | Moodle authoring is direct. Open edX Studio has a steeper learning curve for non-technical staff. |
| API / integration | 10 | 8 | 6 | Moodle: documented Web Services REST with token auth, stable function surface. Open edX: broader service sprawl, more moving parts. |
| SSO / authentication | 8 | 8 | 7 | Moodle: OAuth 2 / OIDC login plugin, SAML via plugin. Open edX: OAuth2 provider, more configuration. |
| Plugin / ecosystem maturity | 8 | 10 | 6 | Moodle: largest LMS plugin ecosystem; payments, attendance, certificates all available. |
| Customization | 8 | 9 | 6 | Moodle: PHP plugins run on the same runtime as the IMS; cheap to extend. Open edX: Django microservices + React MFEs. |
| Mobile support | 6 | 8 | 8 | Both have solid mobile apps; Moodle app is long-established. |
| Scalability | 6 | 7 | 8 | Open edX is designed for very large cohorts. Not needed at institute scale. |
| Localization | 4 | 9 | 6 | Moodle has extensive community language packs, Urdu included. |
| Hosting / operations | 4 | 7 | 3 | Moodle: LAMP-style single app + DB. Open edX: ~10+ services, Kubernetes-recommended, heavy ops. |
| Documentation / community | 6 | 10 | 7 | Moodle docs and community answers are unmatched for this domain. |
| **Weighted total** | **100** | **83.4** | **73.0** | |

## Required Analysis — Moodle

1. **Strengths** — Purpose-built for course delivery; complete assessment toolkit; enormous plugin ecosystem; cheap to host; same PHP runtime as the IMS so one team can maintain both; LTS branch gives a stable target for years.
2. **Weaknesses** — Dated information architecture in places; core UI customization can fight the theme layer; performance tuning (cron, caching, sessions) needs care; not designed for institutional finance or admissions.
3. **Architecture** — Monolithic PHP application (Moodle 5.3 has React in core and Composer support). Web Services layer exposes ~400 functions over REST/SOAP. Pluggable auth, enrolment, course format, activity, and local plugins.
4. **API capabilities** — REST/JSON Web Services with token auth. Key surface: users, courses, enrolments, completion, grades, groups, calendar. No generic outbound webhook in core; pull-based sync plus event observers in a plugin where push is required.
5. **Authentication / SSO** — First-class OAuth 2 services configuration; OIDC login available via a maintained auth plugin; SAML via plugin. Manual accounts can be disabled so the IMS is the only identity source.
6. **Enrollment integration** — Manual enrol plugin plus Web Services (`enrol_manual_enrol_users`) gives explicit, revocable enrolment control from the IMS. Supports start/end dates, suspension, and role assignment. This is exactly the control model the IMS needs for fee-driven access.
7. **Grade / progress integration** — Completion tracking and gradebook are queryable per user/course and per activity. Sufficient for "did the student engage and finish" reporting without duplicating assessment logic.
8. **Course authoring** — Native, no code required; supports SCORM, H5P, video, PDF, and external tools. Instructors can be trained in hours, not weeks.
9. **Assessment capabilities** — Question bank with categories, random variants, timers, attempts, adaptive behaviour, manual grading, rubrics, and result review. Covers institute exam needs for online assessment.
10. **Certificate capability** — Native course certificates plus a mature certificate plugin ecosystem for PDF templates. **The IMS remains authoritative for institute-issued certificates** (ADR-006); Moodle certificates are treated as a learning artefact.
11. **Mobile experience** — Official Moodle app with offline support; responsive web theme also fine.
12. **Plugin ecosystem** — Thousands of plugins; attendance, certificates, payment gateways, OIDC, and reporting are all covered.
13. **Hosting requirements** — PHP 8.3+, PostgreSQL 16+ (MySQL/MariaDB also supported), Redis for caching/sessions/locks, cron every minute, S3 via objectfs plugin. Fits on a single well-sized VPS.
14. **Development complexity** — Low for the IMS team: extending Moodle is PHP, the same language as the IMS. No new language for the team.
15. **Maintenance burden** — Moderate: quarterly minor updates, annual major, plugin updates. LTS reduces upgrade frequency pressure.
16. **Integration with a custom IMS** — Strong: token-authenticated Web Services, OIDC SSO, and manual enrolment control cover every integration point the IMS requires.
17. **Long-term suitability** — Highest-confidence choice: guaranteed security support to 2029, massive hiring pool, and no vendor lock-in.

## Required Analysis — Open edX

1. **Strengths** — Excellent learner experience, strong at scale, modern React frontends, good analytics pipeline, credible for MOOC-scale delivery.
2. **Weaknesses** — Operationally heavy (many services, Tutor/Kubernetes), expensive to run for a few hundred students, steep authoring curve, customization requires Python/Django + React MFE work.
3. **Architecture** — Service-oriented: LMS, CMS (Studio), ecommerce, credentials, discovery, forums, plus supporting stores. Designed by/for large institutions.
4. **API capabilities** — Several REST APIs across services, but fragmented across components with inconsistent auth models.
5. **Authentication / SSO** — OAuth2 provider plus third-party auth pipelines; workable but config-heavy.
6. **Enrollment integration** — Program/enrollment APIs exist but are spread across services; revocation semantics are less direct than Moodle's manual enrolment.
7. **Grade / progress integration** — Available via APIs but again multi-service.
8. **Course authoring** — Studio is capable but demands more training; unit/component model is less forgiving for instructors.
9. **Assessment capabilities** — Good for open-response assessment (ORA); weaker, less flexible for quick quizzes and question banks.
10. **Certificate capability** — Credentials service supports program certificates; institution-specific certificate design is more effort.
11. **Mobile experience** — Official apps exist; strong.
12. **Plugin ecosystem** — Smaller; extending means modifying services or building MFEs.
13. **Hosting requirements** — Significant: multiple containers, message broker, multiple datastores, monitoring. Realistically needs a DevOps owner.
14. **Development complexity** — High for a small institute team; a second language ecosystem (Python/React) on top of the IMS.
15. **Maintenance burden** — High; upgrades are known to be involved and orchestration-bound.
16. **Integration with a custom IMS** — Possible but heavier: more endpoints, more auth surface, more failure modes.
17. **Long-term suitability** — Technically strong, but the operational cost is disproportionate to an institute with hundreds, not hundreds of thousands, of learners.

## Decision Rationale

Moodle wins on the dimensions that dominate this project's actual constraints:

- **Assessment depth** for computer-training courses (quizzes, hands-on assignments)
- **Integration control** — explicit, revocable enrolment driven by fee status
- **Operational simplicity** — one PHP app, one database, one cron, sustainable by a small team
- **Development leverage** — the same PHP runtime as the IMS means one skill set, one deployment discipline, and cheap customization
- **Risk** — a 2029 security window on an LTS branch

Open edX's advantages (learner polish, horizontal scale) address problems this institute does not have.

## Conditions of Selection

1. Pin to **Moodle 5.3 LTS**; do not run standard releases in production.
2. All LMS access through Web Services / OIDC / plugins. **No direct database access** (ADR-007).
3. Disable Moodle's self-registration and manual account creation; the IMS is the only identity source.
4. Keep the LMS plugin set minimal and recorded; every plugin is an upgrade liability.
5. Re-evaluate only if any of: cohort size exceeds tens of thousands, synchronous video becomes core, or Moodle's LTS cadence stops fitting the maintenance budget.
