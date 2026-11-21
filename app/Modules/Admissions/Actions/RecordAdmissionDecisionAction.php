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
 * Records the officer's decision on an application (FR-ADM-05).
 *
 * The status check and the row lock matter more than the insert: a decision is
 * what the applicant is told, so it is recorded once and never rewritten. The
 * unique index on `application_id` is the backstop if two officers slip past the
 * status read at the same moment.
 */
final class RecordAdmissionDecisionAction
{
    /**
     * @throws ValidationException when the application is not awaiting a
     *                             decision, or the reason contradicts the outcome
     */
    public function handle(
        Application $application,
        DecisionOutcome $outcome,
        DecisionReason $reason,
        User $officer,
        ?string $notes = null,
        ?string $internalNotes = null,
    ): AdmissionDecision {
        if ($reason->outcome() !== $outcome) {
            throw ValidationException::withMessages([
                'reason_code' => __('admissions.decision.reason_mismatch'),
            ]);
        }

        $decision = DB::transaction(function () use ($application, $outcome, $reason, $officer, $notes, $internalNotes): AdmissionDecision {
            /** @var Application $locked */
            $locked = Application::query()
                ->whereKey($application->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if (! $locked->isAwaitingDecision()) {
                throw ValidationException::withMessages([
                    'application' => __('admissions.decision.invalid_state'),
                ]);
            }

            $locked->forceFill([
                'status' => $outcome->applicationStatus(),
                'assigned_officer_id' => $locked->assigned_officer_id ?? $officer->getKey(),
            ])->save();

            /** @var AdmissionDecision $decision */
            $decision = AdmissionDecision::query()->create([
                'application_id' => $locked->getKey(),
                'decision' => $outcome,
                'reason_code' => $reason,
                'notes' => $notes,
                'internal_notes' => $internalNotes,
                'decided_by' => $officer->getKey(),
                'decided_at' => now(),
            ]);

            return $decision;
        });

        $application->applicant?->notify(new ApplicationDecisionNotification($application->fresh()));

        return $decision;
    }
}
