<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Academics\Enums\SessionStatus;
use App\Modules\Academics\Models\Batch;
use App\Modules\Academics\Models\Course;
use App\Modules\Academics\Models\Enrollment;
use App\Modules\Academics\Models\TimetableSession;
use App\Modules\Platform\Models\AuditLog;
use App\Modules\Platform\Models\Branch;
use App\Modules\Platform\Models\User;
use App\Modules\Students\Models\Student;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class AttendanceRegisterTest extends TestCase
{
    use RefreshDatabase;

    private User $instructor;

    private User $learner;

    private Batch $batch;

    private TimetableSession $slot;

    private Enrollment $enrollment;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(PreventRequestForgery::class);
        $this->travelTo(now()->setDate(2026, 12, 10)->setTime(14, 0));
        $this->seed(RolesAndPermissionsSeeder::class);
        $branch = Branch::factory()->create();
        $this->instructor = User::factory()->create(['branch_id' => $branch->id])->assignRole('instructor');
        $this->learner = User::factory()->create(['branch_id' => $branch->id])->assignRole('applicant');
        $this->batch = Batch::factory()->create([
            'instructor_id' => $this->instructor->id, 'branch_id' => $branch->id,
            'course_id' => Course::factory()->create(['branch_id' => $branch->id])->id,
        ]);
        $this->slot = TimetableSession::factory()->create(['batch_id' => $this->batch->id, 'date' => today()]);
        $this->enrollment = $this->enroll($this->learner);
    }

    private function enroll(?User $user = null): Enrollment
    {
        $branch = $this->batch->branch_id;
        $student = Student::factory()->create(['branch_id' => $branch, 'user_id' => $user?->id]);

        return Enrollment::factory()->create(['branch_id' => $branch, 'batch_id' => $this->batch->id, 'student_id' => $student->id]);
    }

    public function test_roster_is_atomic_audited_and_rejects_stale_corrections(): void
    {
        $second = $this->enroll();
        $url = route('filament.teaching.roster', $this->slot);
        $this->get('/teaching/login')->assertOk();
        $this->actingAs($this->instructor)->get('/teaching')->assertOk()->assertSee($this->batch->code);
        $version = $this->get($url)->assertOk()->assertSee($second->student->student_no)->viewData('version');
        $marks = [$this->enrollment->id => 'absent'];
        $this->post($url, compact('marks', 'version'))->assertSessionHasErrors('marks');
        $marks[99999] = 'late';
        $this->post($url, compact('marks', 'version'))->assertSessionHasErrors('marks');
        $this->assertDatabaseCount('attendance_records', 0);
        unset($marks[99999]);
        $marks[$second->id] = 'late';
        $this->post($url, compact('marks', 'version'))->assertRedirect($url);
        $this->assertSame(SessionStatus::Held, $this->slot->fresh()->status);
        $marks[$second->id] = 'excused';
        $this->post($url, compact('marks', 'version'))->assertSessionHasErrors('version');
        $version = $this->get($url)->assertOk()->viewData('version');
        $this->post($url, compact('marks', 'version'))->assertRedirect($url);
        $this->assertDatabaseCount('attendance_records', 2);
        $this->assertDatabaseHas('attendance_records', ['enrollment_id' => $second->id, 'status' => 'excused', 'revision' => 2]);
        $this->assertSame(2, AuditLog::where('action', 'attendance.saved')->count());
        TimetableSession::factory()->create(['batch_id' => $this->batch->id, 'sequence' => 2, 'room' => 'Next Lab']);
        $this->actingAs($this->learner)->get('/apply/status')->assertOk()
            ->assertSee('Next Lab')->assertSee('Absent')->assertSee('Below the 75%')->assertDontSee($second->student->student_no);
    }

    public function test_staff_cannot_open_or_change_another_instructors_roster(): void
    {
        $url = route('filament.teaching.roster', $this->slot);
        $this->get($url)->assertRedirect(route('filament.teaching.auth.login'));
        $this->actingAs($this->learner)->get($url)->assertForbidden();
        $this->actingAs($this->instructor)->get('/admin')->assertForbidden();
        $version = $this->get($url)->assertOk()->viewData('version');
        $marks = [$this->enrollment->id => 'present'];
        foreach ([$this->batch->branch_id, Branch::factory()->create()->id] as $branchId) {
            $other = User::factory()->create(['branch_id' => $branchId])->assignRole('instructor');
            $this->actingAs($other)->get('/teaching')->assertOk()->assertDontSee($this->batch->code);
            $this->get($url)->assertNotFound();
            $this->post($url, compact('marks', 'version'))->assertNotFound();
        }
        $this->assertDatabaseCount('attendance_records', 0);
    }

    public function test_a_sixty_person_roster_saves_together_and_an_unchanged_resubmission_creates_no_history(): void
    {
        $this->batch->update(['capacity' => 60]);
        $marks = [$this->enrollment->id => 'late'];
        for ($i = 1; $i < 60; $i++) {
            $marks[$this->enroll()->id] = 'present';
        }
        $url = route('filament.teaching.roster', $this->slot);
        $this->actingAs($this->instructor);
        foreach ([1, 2] as $attempt) {
            $response = $this->get($url)->assertOk()->assertSee('Mark remaining present');
            $version = $response->viewData('version');
            $this->post($url, compact('marks', 'version'))->assertRedirect($url);
        }
        $this->assertDatabaseCount('attendance_records', 60);
        $this->assertDatabaseHas('attendance_records', ['enrollment_id' => $this->enrollment->id, 'status' => 'late']);
        $this->assertSame(1, AuditLog::where('action', 'attendance.saved')->count());
    }

    public function test_future_and_cancelled_sessions_cannot_be_marked(): void
    {
        $this->slot->update(['starts_at' => '19:30:00']);
        $url = route('filament.teaching.roster', $this->slot);
        $version = $this->actingAs($this->instructor)->get($url)->assertOk()->assertSee('Preview only')->viewData('version');
        $marks = [$this->enrollment->id => 'present'];
        $this->post($url, compact('marks', 'version'))->assertSessionHasErrors('version');
        $this->slot->update(['status' => SessionStatus::Cancelled]);
        $this->get($url)->assertNotFound();
        $this->assertDatabaseCount('attendance_records', 0);
    }
}
