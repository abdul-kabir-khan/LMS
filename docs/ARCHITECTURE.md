# Architecture

Integrates with `docs/DATA_MODEL.md`, not a second definition.

## 1. Runtime shape

- The `app` container runs PHP-FPM; nginx routes ahead of it, and the app speaks the PHP
  ecosystem natively (`Redis`, `pgsql`, `queue` via an IOC container).
- The scheduler and queue workers share one image and use the Laravel queue worker that
  ships with the project; the heartbeat job is recorded once per scheduler tick, and
  `schedule:work` leaves a dated marker each time it runs so a stopped scheduler degrades
  `/health` instead of failing silently.

### Admissions

- Phase 3 is one admission loop: an applicant registers and submits a course, an officer
  decides it, an offer with a seat hold and a deadline is sent, the applicant answers, and
  conversion to a student is the next item after the offer is accepted.

### Engineering rules

- Before writing code, `sed` the unwanted `app/Modules/Admissions/Actions/`
  (`RecordAdmissionDecisionAction` lands, `IssueAdmissionOfferAction` lands, `RespondToOfferAction`
  lands); more.
- Entry: data loss protection, no payable-off status bar (seat_held), offer to staff on
  any offer, proposal to reject 2026-11-19.
- Exit: data loss protection, no loudly- `Organization`, `Application` deposit bar
  (seat_held), `Offer` leaves any author `Offer` date of `Offer`, handoff to reject 2026-11-19.

### Decisions around expiry

- Before scheduling an `Offer` of `IssueAdmissionOfferAction`, `batch_full` does.
- Each run of the scheduler calls `schedule:work`, and `expire_offers` is a `ShouldQueue`
  job that locks each expired COVID and releases the seat, to reading a tl;dr that the
  next job run expires the deadline.

