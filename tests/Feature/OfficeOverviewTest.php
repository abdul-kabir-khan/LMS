<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Academics\Models\Batch;
use App\Modules\Academics\Models\Enrollment;
use App\Modules\Academics\Notifications\AcademicNotice;
use App\Modules\Platform\Filament\Widgets\OfficeOverview;
use App\Modules\Platform\Models\Branch;
use App\Modules\Platform\Models\User;
use App\Modules\Platform\Services\OfficeSummary;
use App\Modules\Students\Filament\Resources\Students\Pages\ListStudents;
use App\Modules\Students\Models\Student;
use App\Modules\Students\Models\StudentDocument;
use App\Modules\Students\Services\DocumentReminders;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

final class OfficeOverviewTest extends TestCase
{
    use RefreshDatabase;

    public function test_document_window_is_inclusive_and_each_verified_owner_gets_one_notice_per_expiry(): void
    {
        Notification::fake();
        $branch = Branch::factory()->create();
        $this->travelTo(now($branch->timezone)->setDate(2026, 12, 14)->setTime(12, 0));
        $user = User::factory()->create(['branch_id' => $branch->id]);
        $owner = Student::factory()->create(['branch_id' => $branch->id, 'user_id' => $user->id]);
        foreach ([-1, 0, 30, 31] as $offset) {
            StudentDocument::factory()->create(['student_id' => $owner->id, 'expires_at' => today($branch->timezone)->addDays($offset)->toDateString()]);
        }
        $reminders = app(DocumentReminders::class);
        $this->assertSame(2, $reminders->run(true));
        Notification::assertNothingSent();
        $this->assertSame(2, $reminders->run());
        $this->assertSame(0, $reminders->run());
        Notification::assertSentToTimes($user, AcademicNotice::class, 2);
        $this->actingAs($user)->get('/apply/status')->assertOk()->assertSee(__('assessment.due'))->assertSee('13 Jan 2027')->assertDontSee('14 Jan 2027');
        $this->travel(1)->day();
        $this->assertSame(1, $reminders->run());
        $this->assertDatabaseCount('notification_deliveries', 3);
    }

    public function test_summary_and_expiry_filter_are_branch_and_permission_scoped(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $branch = Branch::factory()->create();
        $this->travelTo(now()->setDate(2026, 12, 14)->setTime(12, 0));
        $officer = User::factory()->create(['branch_id' => $branch->id])->assignRole('admission_officer');
        $owner = Student::factory()->create(['branch_id' => $branch->id]);
        $other = Student::factory()->create();
        $clear = Student::factory()->create(['branch_id' => $branch->id]);
        foreach ([$owner, $other] as $student) {
            $batch = Batch::factory()->create(['branch_id' => $student->branch_id]);
            Enrollment::factory()->create(['student_id' => $student->id, 'batch_id' => $batch->id]);
            StudentDocument::factory()->create(['student_id' => $student->id, 'expires_at' => now()->addWeek()]);
        }
        $this->actingAs($officer);
        $totals = app(OfficeSummary::class)->forUser($officer);
        $this->assertSame(['occupied' => 1, 'capacity' => 20, 'held' => 0, 'month' => 1, 'due' => 1], $totals);
        Livewire::test(OfficeOverview::class)->assertSee(__('assessment.due'))->assertDontSee(__('assessment.late_fees'));
        Livewire::test(ListStudents::class)->filterTable('expiring')->assertCanSeeTableRecords([$owner])->assertCanNotSeeTableRecords([$other, $clear]);
    }
}
