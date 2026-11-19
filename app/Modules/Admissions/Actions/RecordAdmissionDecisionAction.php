<?php

declare(strict_types=1);

namespace App\Modules\Admissions\Actions;

use App\Modules\Admissions\Enums\DecisionOutcome;
use App\Modules\Admissions\Enums\DecisionReason;
use App\Modules\Admissions\Models\AdmissionDecision;
use App\Modules\Admissions\Models\Application;
use App\Modules\Admissions\Notifications\ApplicationDecisionNotification;
use App\Modules\Platform\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Records an officer's decision on a submitted application (FR-ADM-04).
 *
 * Three things make this more than an insert:
 *
 * 1. The application row is locked before its status is checked, so two officers
 *    deciding the same application queue behind one lock instead of both seeing
 *    `submitted`. The unique index on `admission_decisions.application_id` is the
 *    backstop if they ever do not.
 * 2. Only an application waiting for a decision may be decided. Anything else —
 *    already approved, rejected, or still a draft — is a validation error, not a
 *    silent overwrite of what the applicant was told.
 * 3. The applicant is notified after the transaction commits, so nobody is told
 *    about a decision that rolled back.
 */
final class RecordAdmissionDecisionAction
{
    /**
     * @throws ValidationException when the application is not awaiting a decision
     *                             or the reason does not belong to the outcome
     */
    public function handle(
        Application $application,
        DecisionOutcome $outcome,
        DecisionReason $reason,
        User $officer,
        ?string $notes = null,
    ): AdmissionDecision {
        if ($reason->outcome() !== $outcome) {
            throw ValidationException::withMessages([
                'reason_code' => __('admissions.decision.reason_mismatch'),
            ]);
        }

        $decision = DB::transaction(function () use ($application, $outcome, $reason, $officer, $notes): AdmissionDecision {
            /** @var Application $locked */
            $locked = Application::query()
                ->whereKey($application->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if (! $locked->isAwaitingDecision()) {
                throw ValidationException::withMessages([
                    'application' => __('admissions.decision.already_decided'),
                ]);
            }

            /** @var AdmissionDecision $decision */
            $decision = AdmissionDecision::query()->create([
                'application_id' => $locked->getKey(),
                'decision' => $outcome,
                'reason_code' => $reason,
                'notes' => $notes,
                'decided_by' => $officer->getKey(),
                'decided_at' => now(),
            ]);

            $locked->forceFill([
                'status' => $outcome->applicationStatus(),
                // The first officer to act owns the application unless someone
                // was already assigned to it.
                'assigned_officer_id' => $locked->assigned_officer_id ?? $officer->getKey(),
            ])->save();

            return $decision;
        });

        $application->applicantUser?->notify(new ApplicationDecisionNotification($decision));

        return $decision;
    }
}
