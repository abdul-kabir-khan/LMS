<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Academics\Models\AttendanceRecord;
use App\Modules\Academics\Models\Batch;
use App\Modules\Academics\Models\Course;
use App\Modules\Academics\Models\Enrollment;
use App\Modules\Academics\Models\TimetableSession;
use App\Modules\Admissions\Models\Application;
use App\Modules\Learning\Models\LrnProgressSnapshot;
use App\Modules\Platform\Models\AuditLog;
use App\Modules\Platform\Models\Branch;
use App\Modules\Platform\Models\User;
use App\Modules\Students\Models\Student;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class InstituteReportTest extends TestCase
{
    use RefreshDatabase;

    private User $manager;

    private Enrollment $entry;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 12, 14)->setTime(14, 0));
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->entry = $this->enroll();
        $this->manager = User::factory()->create(['branch_id' => $this->entry->branch_id])->assignRole('branch_admin');
    }

    private function enroll(): Enrollment
    {
        $branch = Branch::factory()->create();
        $student = Student::factory()->create(['branch_id' => $branch->id, 'first_name' => '=1+2']);
        $course = Course::factory()->create(['branch_id' => $branch->id]);
        $batch = Batch::factory()->create(['branch_id' => $branch->id, 'course_id' => $course->id]);

        return Enrollment::factory()->create(['branch_id' => $branch->id, 'student_id' => $student->id, 'batch_id' => $batch->id]);
    }

    public function test_signed_filtered_exports_are_private_safe_and_time_limited(): void
    {
        $other = $this->enroll()->load(['student', 'batch']);
        $url = '/admin/reports?type=enrollments';
        $this->get($url)->assertRedirect();
        $this->actingAs($this->manager)->get($url.'&branch='.$other->branch_id)->assertNotFound();
        $this->get($url.'&course='.$other->batch->course_id)->assertNotFound();
        $this->get($url.'&batch='.$other->batch_id)->assertNotFound();
        $this->get($url.'&from=2026-12-01&to=2026-12-13')->assertOk()->assertDontSee($this->entry->student->student_no);
        $links = $this->get($url.'&from=2026-12-14&to=2026-12-14')->assertOk()
            ->assertSee($this->entry->student->student_no)->assertDontSee($other->student->student_no)->viewData('exports');
        $csv = $this->get($links['csv'])->assertOk()->streamedContent();
        $this->assertStringContainsString("'=1+2", $csv);
        $this->assertStringNotContainsString($other->student->student_no, $csv);
        $this->assertStringStartsWith('PK', $this->get($links['xlsx'])->assertOk()->streamedContent());
        $this->assertSame(2, AuditLog::where('action', 'report.export')->count());
        $this->get($links['csv'].'&batch=111')->assertForbidden();
        $this->actingAs(User::factory()->create(['branch_id' => $this->entry->branch_id])->assignRole('branch_admin'))->get($links['csv'])->assertForbidden();
        $this->actingAs($this->manager);
        $this->travel(11)->minutes();
        $this->get($links['xlsx'])->assertForbidden();
    }

    public function test_admissions_count_uses_branch_midnight_and_reports_require_specific_permissions(): void
    {
        foreach (['2026-12-13 18:59:59', '2026-12-13 19:00:00', '2026-12-14 18:59:59', '2026-12-14 19:00:00'] as $time) {
            $item = Application::create(['branch_id' => $this->entry->branch_id, 'course_id' => $this->entry->batch->course_id,
                'applicant_user_id' => User::factory()->create()->id, 'status' => 'submitted']);
            $item->forceFill(['created_at' => $time])->save();
        }
        $url = '/admin/reports?type=admissions&from=2026-12-14&to=2026-12-14';
        $officer = User::factory()->create(['branch_id' => $this->entry->branch_id])->assignRole('admission_officer');
        $result = $this->actingAs($officer)->get($url)->assertOk();
        $this->assertSame(2, array_sum($result->viewData('stages')));
        $this->assertSame([], $result->viewData('exports'));
        $this->get('/admin/reports?type=attendance')->assertForbidden();
        $this->get('/admin/reports?type=finance')->assertForbidden();
        $accountant = User::factory()->create(['branch_id' => $this->entry->branch_id])->assignRole('accountant');
        $this->actingAs($accountant)->get($url)->assertForbidden();
        $this->get('/admin/reports?type=progress')->assertForbidden();
        $response = $this->get('/admin/reports?type=finance')->assertOk()->assertSee(__('reports.net_revenue'));
        $csv = $this->get($response->viewData('exports')['csv'])->assertOk()->streamedContent();
        $this->assertStringContainsString('Net collections', $csv);
        $this->assertStringNotContainsString($this->entry->student->student_no, $csv);
    }

    public function test_attendance_and_latest_snapshot_do_not_conflate_missing_data_and_zero(): void
    {
        $entry = $this->entry;
        $slot = TimetableSession::factory()->create(['batch_id' => $entry->batch_id, 'date' => today(), 'status' => 'held']);
        AttendanceRecord::create(['session_id' => $slot->id, 'branch_id' => $entry->branch_id, 'enrollment_id' => $entry->id, 'status' => 'late', 'marked_by' => $this->manager->id, 'marked_at' => now()]);
        $this->actingAs($this->manager)->get('/admin/reports?type=attendance')->assertOk()->assertSee('100%');
        $data = ['completion_percent' => null, 'course_grade' => null, 'activities_completed' => null, 'activities_total' => null, 'last_access_at' => null];
        LrnProgressSnapshot::recordForDay($entry->id, $data, now()->subDay());
        LrnProgressSnapshot::recordForDay($entry->id, ['completion_percent' => 0] + $data);
        $this->get('/admin/reports?type=progress')->assertOk()->assertSee('0%');
        $this->get('/admin/reports?type=progress&to=2026-12-13&from=2026-12-01')->assertOk()->assertDontSee('0%');
    }
}
