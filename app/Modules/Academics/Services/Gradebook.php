<?php

declare(strict_types=1);

namespace App\Modules\Academics\Services;

use App\Modules\Academics\Enums\BatchStatus;
use App\Modules\Academics\Enums\EnrollmentStatus;
use App\Modules\Academics\Enums\ExamStatus;
use App\Modules\Academics\Models\Batch;
use App\Modules\Academics\Models\Enrollment;
use App\Modules\Academics\Models\Exam;
use App\Modules\Academics\Models\MarkEntry;
use App\Modules\Academics\Models\PublishedResult;
use App\Modules\Platform\Models\User;
use App\Modules\Platform\Services\AuditLogger;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class Gradebook
{
    public function __construct(private AuditLogger $audit) {}

    /** @return Builder<Batch> */
    public function batches(User $actor): Builder
    {
        abort_unless($actor->isActive() && $actor->can('academics.result.enter'), 403);
        $query = Batch::query()->where('status', '!=', BatchStatus::Cancelled)
            ->whereHas('branch', fn ($q) => $q->where('is_active', true))->with(['course', 'branch']);
        if (! $actor->isSuperAdmin()) {
            $query->where('branch_id', $actor->branch_id);
            if (! $actor->hasAnyRole(['branch_admin', 'course_coordinator'])) {
                $query->where('instructor_id', $actor->id);
            }
        }

        return $query;
    }

    /** @return Collection<int,Enrollment> */
    public function roster(Batch $batch, bool $lock = false): Collection
    {
        $query = $batch->enrollments()->where('branch_id', $batch->branch_id)
            ->whereIn('status', [EnrollmentStatus::Active, EnrollmentStatus::Completed])
            ->whereHas('student', fn ($q) => $q->where('branch_id', $batch->branch_id))
            ->with(['student', 'result', 'certificate'])->orderBy('id');

        return ($lock ? $query->lockForUpdate() : $query)->get();
    }

    /** @return array<string,mixed> */
    public function report(User $actor, int $id): array
    {
        $batch = $this->batches($actor)->findOrFail($id);
        $roster = $this->roster($batch);
        $results = $roster->pluck('result')->filter();
        $exams = $batch->exams()->with('marks')->get();
        $attendance = app(StudentAttendance::class)->attendance($batch, $roster->modelKeys());

        return [
            'batch' => $batch, 'roster' => $roster, 'exams' => $exams, 'weight' => $exams->sum('weight_percent'),
            'results' => $results, 'attendance' => $attendance,
            'revision' => $this->revision($exams, $roster),
            'limits' => $results->first()->boundaries ?? GradeScale::DEFAULTS,
            'passed' => $results->where('passed', true)->count(),
            'average' => round(($results->avg('basis_points') ?? 0) / 100, 2),
            'distribution' => $results->countBy('grade')->sortKeys(),
        ];
    }

    /**
     * @param  Collection<int,Exam>  $exams
     * @param  Collection<int,Enrollment>  $roster
     */
    private function revision(Collection $exams, Collection $roster): string
    {
        return hash('sha256', json_encode([$exams->pluck('revision', 'id'), $roster->modelKeys()], JSON_THROW_ON_ERROR));
    }

    /** @param array<string,mixed> $data */
    public function create(User $actor, int $id, array $data): void
    {
        abort_unless($actor->can('academics.exam.manage'), 403);
        DB::transaction(function () use ($actor, $id, $data): void {
            $batch = $this->batches($actor)->lockForUpdate()->findOrFail($id);
            $weight = $batch->exams()->sum('weight_percent') + $data['weight_percent'];
            if ($weight > 100 || ($weight < 100 && empty($data['partial']))) {
                throw ValidationException::withMessages(['weight_percent' => __('assessment.weights')]);
            }
            if ($batch->exams()->where('title', $data['title'])->exists()) {
                throw ValidationException::withMessages(['title' => __('assessment.duplicate')]);
            }
            unset($data['partial']);
            $exam = $batch->exams()->create($data);
            $this->audit->log('exam.created', $exam, [], $data, $batch->branch_id);
        });
    }

    /** @param array<string,mixed> $data */
    public function record(User $actor, int $id, int $examId, array $data): void
    {
        DB::transaction(function () use ($actor, $id, $examId, $data): void {
            $batch = $this->batches($actor)->lockForUpdate()->findOrFail($id);
            $exam = $batch->exams()->lockForUpdate()->findOrFail($examId);
            if ($exam->revision !== (int) $data['revision']) {
                throw ValidationException::withMessages(['revision' => __('assessment.stale')]);
            }
            if ($data['action'] === 'remove') {
                abort_unless($actor->can('academics.exam.manage') && $exam->status === ExamStatus::Draft && ! $exam->marks()->exists(), 403);
                $this->audit->log('exam.removed', $exam, ['title' => $exam->title], [], $batch->branch_id);
                $exam->delete();

                return;
            }
            if ($data['action'] === 'reopen') {
                abort_unless($actor->hasAnyRole(['super_admin', 'branch_admin']) && $exam->status === ExamStatus::Submitted, 403);
                $exam->update(['status' => ExamStatus::Draft, 'revision' => $exam->revision + 1, 'submitted_at' => null, 'submitted_by' => null]);
                $this->audit->log('exam.reopened', $exam, [], ['reason' => $data['reason']], $batch->branch_id);

                return;
            }
            abort_unless($exam->status === ExamStatus::Draft, 403);
            $roster = $this->roster($batch, true);
            $marks = $data['marks'] ?? [];
            $submit = $data['action'] === 'submit';
            if (! $marks || array_diff(array_keys($marks), $roster->modelKeys()) || ($submit && count($marks) !== $roster->count())) {
                throw ValidationException::withMessages(['marks' => __('assessment.missing')]);
            }
            if ($submit && $exam->exam_date->toDateString() > now($batch->branch->timezone)->toDateString()) {
                throw ValidationException::withMessages(['marks' => __('assessment.future')]);
            }
            $before = $exam->marks()->get()->keyBy('enrollment_id');
            $changes = $previous = $rows = [];
            foreach ($marks as $key => $score) {
                if ($score === null && ! $submit) {
                    continue;
                }
                $absent = $score === 'absent';
                if (! $absent && (! ctype_digit((string) $score) || (int) $score > $exam->full_marks)) {
                    throw ValidationException::withMessages(['marks' => __('assessment.missing')]);
                }
                $old = $before->get($key);
                $value = $absent ? 'absent' : (int) $score;
                $prior = $old?->absent ? 'absent' : $old?->score;
                if ($value === $prior) {
                    continue;
                }
                $changes[$key] = $value;
                $previous[$key] = $prior;
                $rows[] = ['exam_id' => $exam->id, 'enrollment_id' => $key, 'score' => $absent ? null : (int) $score, 'absent' => $absent, 'entered_by' => $actor->id];
            }
            if ($rows) {
                MarkEntry::query()->upsert($rows, ['exam_id', 'enrollment_id'], ['score', 'absent', 'entered_by']);
            }
            $exam->update(['revision' => $exam->revision + 1, 'status' => $submit ? ExamStatus::Submitted : ExamStatus::Draft,
                'submitted_by' => $submit ? $actor->id : null, 'submitted_at' => $submit ? now() : null]);
            $this->audit->log($submit ? 'exam.submitted' : 'exam.saved', $exam, ['marks' => $previous], ['marks' => $changes], $batch->branch_id);
        });
    }

    /** @param array<string,int> $limits */
    public function publish(User $actor, int $id, array $limits, string $revision): void
    {
        abort_unless($actor->can('academics.result.publish'), 403);
        DB::transaction(function () use ($actor, $id, $limits, $revision): void {
            $batch = $this->batches($actor)->lockForUpdate()->findOrFail($id);
            $exams = $batch->exams()->with('marks')->get();
            $roster = $this->roster($batch, true);
            if ($exams->sum('weight_percent') !== 100 || $roster->isEmpty() || $this->revision($exams, $roster) !== $revision ||
                $exams->contains(fn (Exam $exam) => $exam->status !== ExamStatus::Submitted)) {
                throw ValidationException::withMessages(['publish' => __('assessment.not_ready')]);
            }
            if ($batch->course?->independent_review && $exams->contains(fn (Exam $exam) => $exam->submitted_by === $actor->id || $exam->marks->contains('entered_by', $actor->id))) {
                throw ValidationException::withMessages(['publish' => __('assessment.reviewer')]);
            }
            $parts = [];
            foreach ($exams as $exam) {
                $marks = $exam->marks->keyBy('enrollment_id');
                foreach ($roster as $entry) {
                    $mark = $marks->get($entry->id);
                    if (! $mark) {
                        throw ValidationException::withMessages(['publish' => __('assessment.missing')]);
                    }
                    $parts[$entry->id][] = ['title' => $exam->title, 'max' => $exam->full_marks, 'weight' => $exam->weight_percent, 'score' => $mark->score];
                }
                $exam->update(['status' => ExamStatus::Published, 'revision' => $exam->revision + 1]);
            }
            foreach ($roster as $entry) {
                $details = $parts[$entry->id];
                $result = PublishedResult::create(['enrollment_id' => $entry->id, 'details' => $details, 'published_by' => $actor->id,
                    'boundaries' => $limits] + GradeScale::calculate($details, $limits));
                $this->audit->log('result.published', $result, [], ['grade' => $result->grade], $batch->branch_id);
            }
            app(AcademicNotices::class)->send($batch, 'published', $roster->pluck('student.user_id')->all());
        });
    }
}
