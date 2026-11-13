<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Academics\Models\Batch;
use App\Modules\Academics\Models\Course;
use App\Modules\Academics\Models\TimetableSession;
use App\Modules\Academics\Services\SessionScheduler;
use App\Modules\Platform\Models\Branch;
use App\Modules\Platform\Models\User;
use App\Modules\Platform\Support\BranchContext;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class BatchTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        app(BranchContext::class)->clear();
    }

    protected function tearDown(): void
    {
        app(BranchContext::class)->clear();

        parent::tearDown();
    }

    public function test_a_weekly_pattern_generates_one_session_per_week(): void
    {
        $course = Course::factory()->create(['sessions_count' => 3]);
        $batch = Batch::factory()->create(['course_id' => $course->id]);

        $created = app(SessionScheduler::class)->generateWeekly(
            $batch,
            CarbonImmutable::parse('2026-12-07'),
            '18:00',
            120,
        );

        $this->assertSame(3, $created);

        $sessions = $batch->timetableSessions()->get();

        $this->assertCount(3, $sessions);
        $this->assertSame([1, 2, 3], $sessions->pluck('sequence')->all());
        $this->assertSame(
            ['2026-12-07', '2026-12-14', '2026-12-21'],
            $sessions->map(fn (TimetableSession $session): string => $session->date->toDateString())->all(),
            'Sessions repeat weekly from the first date.',
        );
        $this->assertSame('18:00:00', $sessions->first()->starts_at);
        $this->assertSame('20:00:00', $sessions->first()->ends_at);
        $this->assertSame('2026-12-21', $batch->refresh()->end_date?->toDateString());
    }

    public function test_generation_is_idempotent(): void
    {
        $course = Course::factory()->create(['sessions_count' => 2]);
        $batch = Batch::factory()->create(['course_id' => $course->id]);
        $scheduler = app(SessionScheduler::class);

        $scheduler->generateWeekly($batch, CarbonImmutable::parse('2026-12-07'), '18:00', 120);
        $second = $scheduler->generateWeekly($batch, CarbonImmutable::parse('2026-12-07'), '18:00', 120);

        $this->assertSame(0, $second, 'Re-running must not duplicate sequences.');
        $this->assertSame(2, TimetableSession::query()->where('batch_id', $batch->id)->count());
    }

    public function test_an_instructor_cannot_be_double_booked(): void
    {
        $instructor = User::factory()->create();

        $firstBatch = Batch::factory()->create(['instructor_id' => $instructor->id]);
        $secondBatch = Batch::factory()->create([
            'instructor_id' => $instructor->id,
            'branch_id' => $firstBatch->branch_id,
        ]);

        $scheduler = app(SessionScheduler::class);
        $scheduler->generateWeekly($firstBatch, CarbonImmutable::parse('2026-12-07'), '18:00', 120);

        $this->expectException(ValidationException::class);

        // Same slot, same instructor: the whole run must be rejected.
        $scheduler->generateWeekly($secondBatch, CarbonImmutable::parse('2026-12-07'), '19:00', 120);
    }

    public function test_a_conflicting_run_leaves_no_partial_timetable(): void
    {
        $instructor = User::factory()->create();

        $firstBatch = Batch::factory()->create(['instructor_id' => $instructor->id]);
        $secondBatch = Batch::factory()->create([
            'instructor_id' => $instructor->id,
            'branch_id' => $firstBatch->branch_id,
            'course_id' => Course::factory()->create(['sessions_count' => 2])->id,
        ]);

        $scheduler = app(SessionScheduler::class);
        // First batch occupies the 07th only; the second run collides on week 2.
        TimetableSession::factory()->create([
            'batch_id' => $firstBatch->id,
            'sequence' => 1,
            'date' => '2026-12-14',
            'starts_at' => '18:00:00',
            'ends_at' => '20:00:00',
        ]);

        try {
            $scheduler->generateWeekly($secondBatch, CarbonImmutable::parse('2026-12-07'), '18:00', 120);
            $this->fail('The conflicting run should have been rejected.');
        } catch (ValidationException) {
            $this->assertSame(
                0,
                TimetableSession::query()->where('batch_id', $secondBatch->id)->count(),
                'A rejected run must not leave partial sessions behind.',
            );
        }
    }

    public function test_batches_are_scoped_to_the_active_branch(): void
    {
        $alpha = Branch::factory()->create();
        $beta = Branch::factory()->create();

        $own = Batch::factory()->create(['branch_id' => $alpha->id]);
        Batch::factory()->create(['branch_id' => $beta->id]);

        app(BranchContext::class)->set($alpha->id);

        $this->assertSame([$own->id], Batch::query()->pluck('id')->all());
    }

    public function test_a_duplicate_batch_code_is_a_validation_error_not_a_database_error(): void
    {
        $branch = Branch::factory()->create();

        Batch::factory()->create(['branch_id' => $branch->id, 'code' => 'DIT-101-01']);

        try {
            Batch::factory()->create(['branch_id' => $branch->id, 'code' => 'DIT-101-01']);
            $this->fail('A duplicate batch code must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('code', $exception->errors());
        }
    }

    public function test_the_same_batch_code_may_exist_in_another_branch(): void
    {
        $alpha = Branch::factory()->create();
        $beta = Branch::factory()->create();

        Batch::factory()->create(['branch_id' => $alpha->id, 'code' => 'DIT-101-01']);
        Batch::factory()->create(['branch_id' => $beta->id, 'code' => 'DIT-101-01']);

        $this->assertSame(
            2,
            Batch::withoutBranchScope(fn (): int => Batch::query()->where('code', 'DIT-101-01')->count()),
        );
    }
}
