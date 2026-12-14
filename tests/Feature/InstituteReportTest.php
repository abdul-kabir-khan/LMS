<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Academics\Models\AttendanceRecord;
use App\Modules\Academics\Models\Batch;
use App\Modules\Academics\Models\Course;
use App\Modules\Academics\Models\Enrollment;
use App\Modules\Academics\Models\TimetableSession;
use App\Modules\Admissions\Models\Application;
use App\Modules\Finance\Models\Installment;
use App\Modules\Finance\Models\Invoice;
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
        $this->get('/admin/reports?type=aging')->assertForbidden();
        $accountant = User::factory()->create(['branch_id' => $this->entry->branch_id])->assignRole('accountant');
        $this->actingAs($accountant)->get($url)->assertForbidden();
        $this->get('/admin/reports?type=progress')->assertForbidden();
        $response = $this->get('/admin/reports?type=finance')->assertOk()->assertSee(__('reports.net_revenue'));
        $csv = $this->get($response->viewData('exports')['csv'])->assertOk()->streamedContent();
        $this->assertStringContainsString('Net collections', $csv);
        $this->assertStringNotContainsString($this->entry->student->student_no, $csv);
    }

    public function test_aging_uses_local_today_includes_legacy_invoices_and_limits_exports_to_the_selected_class(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 14)->setTime(19, 5));
        $other = $this->enroll()->load('batch');
        $entry = $this->entry;
        $branch = $entry->branch_id;
        $today = today('Asia/Karachi');
        $this->assertSame('2026-12-15', $today->toDateString());
        $invoice = Invoice::factory()->create(['enrollment_id' => $entry->id, 'branch_id' => $branch, 'amount_paisa' => 80_008]);
        foreach ([0, 1, 30, 31, 60, 61, 90, 91] as $index => $days) {
            Installment::factory()->create([
                'invoice_id' => $invoice->id, 'sequence' => $index + 1, 'amount_paisa' => 10_001,
                'due_date' => $today->copy()->subDays($days),
            ]);
        }
        Invoice::factory()->create(['enrollment_id' => $other->id, 'branch_id' => $other->branch_id, 'amount_paisa' => 999_999]);
        $legacy = Enrollment::factory()->create(['branch_id' => $branch, 'batch_id' => $entry->batch_id, 'student_id' => Student::factory()->create(['branch_id' => $branch])->id]);
        Invoice::factory()->create(['enrollment_id' => $legacy->id, 'branch_id' => $branch, 'amount_paisa' => 3500, 'due_date' => $today]);
        $accountant = User::factory()->create(['branch_id' => $branch])->assignRole('accountant');
        $this->actingAs($accountant);
        $url = '/admin/reports?type=aging';
        $this->get($url.'&branch='.$other->branch_id)->assertNotFound();
        $this->get($url.'&batch='.$other->batch_id)->assertNotFound();
        $this->get($url.'&course='.$other->batch->course_id)->assertNotFound();
        $report = $this->get($url.'&batch='.$entry->batch_id.'&course='.$entry->batch->course_id.'&from=2025-01-01&to=2025-01-02')
            ->assertOk()->assertSee('835.08')->assertSee('2026-12-15')->assertDontSee(__('reports.review'))
            ->assertDontSee($entry->student->student_no);
        $rows = $report->viewData('rows');
        $this->assertSame([13_501, 20_002, 20_002, 20_002, 10_001, 83_508, 83_508, 0, ''], array_column($rows, 2));
        $this->assertSame(9, $rows[5][1]);
        $links = $report->viewData('exports');
        $csv = $this->get($links['csv'])->assertOk()->streamedContent();
        $this->assertStringContainsString('83508', $csv);
        $this->assertStringNotContainsString('999999', $csv);
        $this->assertStringNotContainsString($entry->student->student_no, $csv);
        $this->assertStringStartsWith('PK', $this->get($links['xlsx'])->assertOk()->streamedContent());
    }

    public function test_report_flags_offsetting_schedule_errors_even_when_the_branch_total_balances(): void
    {
        $entry = $this->entry;
        foreach ([-1, 1] as $offset) {
            $enrollment = Enrollment::factory()->create(['branch_id' => $entry->branch_id, 'batch_id' => $entry->batch_id,
                'student_id' => Student::factory()->create(['branch_id' => $entry->branch_id])->id]);
            $invoice = Invoice::factory()->create(['enrollment_id' => $enrollment->id, 'branch_id' => $entry->branch_id, 'amount_paisa' => 9000]);
            Installment::factory()->create(['invoice_id' => $invoice->id, 'amount_paisa' => 9000 + $offset]);
        }
        $rows = $this->actingAs($this->manager)->get('/admin/reports?type=aging')
            ->assertOk()->assertSee(__('reports.review'))->viewData('rows');
        $this->assertSame(0, $rows[7][2]);
        $this->assertSame(2, $rows[8][1]);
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
