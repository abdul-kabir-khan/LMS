<?php

declare(strict_types=1);

namespace App\Modules\Academics\Services;

use App\Modules\Academics\Enums\EnrollmentStatus;
use App\Modules\Academics\Models\Certificate;
use App\Modules\Finance\Services\FinanceService;
use App\Modules\Platform\Models\User;
use App\Modules\Platform\Services\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class CredentialService
{
    public function __construct(private Gradebook $book, private FinanceService $finance, private AuditLogger $audit) {}

    public function issue(User $actor, int $batchId, int $enrollmentId): Certificate
    {
        abort_unless($actor->can('academics.certificate.issue'), 403);

        return DB::transaction(function () use ($actor, $batchId, $enrollmentId): Certificate {
            $batch = $this->book->batches($actor)->lockForUpdate()->findOrFail($batchId);
            $entry = $batch->enrollments()->where('branch_id', $batch->branch_id)
                ->whereIn('status', [EnrollmentStatus::Active, EnrollmentStatus::Completed])
                ->lockForUpdate()->findOrFail($enrollmentId);
            $old = $entry->certificate;
            if ($old && ! $old->revoked_at) {
                return $old;
            }
            $result = $entry->result;
            if (! $result?->passed) {
                throw ValidationException::withMessages(['award' => __('assessment.need_result')]);
            }
            $attendance = app(StudentAttendance::class)->attendance($batch, [$entry->id])[$entry->id];
            if (! $attendance['counted'] || $attendance['below']) {
                throw ValidationException::withMessages(['award' => __('assessment.need_attendance')]);
            }
            if (! $this->finance->clearedForCertificate($entry)) {
                throw ValidationException::withMessages(['award' => __('assessment.need_fees')]);
            }
            abort_unless($entry->student && $entry->student->branch_id === $batch->branch_id && $batch->course, 404);
            $certificate = Certificate::create([
                'serial' => (string) Str::uuid(), 'enrollment_id' => $entry->id, 'published_result_id' => $result->id,
                'issued_by' => $actor->id, 'issued_at' => now(), 'template_version' => 'v1', 'supersedes_id' => $old?->id,
                'student_name' => $entry->student->fullName(), 'course_name' => $batch->course->name,
            ]);
            $this->audit->log('certificate.issued', $certificate, [], ['supersedes' => $old?->serial], $batch->branch_id);

            app(AcademicNotices::class)->send($batch, 'issued', [$entry->student->user_id]);

            return $certificate;
        }, 3);
    }

    public function revoke(User $actor, int $batchId, int $id, string $reason): void
    {
        abort_unless($actor->can('academics.certificate.revoke'), 403);
        DB::transaction(function () use ($actor, $batchId, $id, $reason): void {
            $batch = $this->book->batches($actor)->lockForUpdate()->findOrFail($batchId);
            $certificate = Certificate::query()->whereHas('enrollment', fn ($q) => $q->where('batch_id', $batch->id))
                ->whereNull('revoked_at')->lockForUpdate()->findOrFail($id);
            $certificate->forceFill(['revoked_at' => now(), 'revoked_by' => $actor->id, 'revoked_reason' => $reason])->save();
            app(AcademicNotices::class)->send($batch, 'revoked', [$certificate->enrollment->student?->user_id]);
            $this->audit->log('certificate.revoked', $certificate, [], ['reason' => $reason], $batch->branch_id);
        });
    }
}
