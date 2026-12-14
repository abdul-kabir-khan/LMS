<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Academics\Models\Batch;
use App\Modules\Academics\Models\Certificate;
use App\Modules\Academics\Models\Course;
use App\Modules\Academics\Models\Enrollment;
use App\Modules\Academics\Models\TimetableSession;
use App\Modules\Academics\Notifications\AcademicNotice;
use App\Modules\Academics\Services\GradeScale;
use App\Modules\Platform\Models\AuditLog;
use App\Modules\Platform\Models\Branch;
use App\Modules\Platform\Models\NotificationDelivery;
use App\Modules\Platform\Models\User;
use App\Modules\Students\Models\Student;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Tests\TestCase;

final class AcademicResultsTest extends TestCase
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

    private function admin(): User
    {
        return User::factory()->create(['branch_id' => $this->batch->branch_id])->assignRole('branch_admin');
    }

    private function exam(): string
    {
        $this->actingAs($this->admin())->post(route('filament.teaching.create', $this->batch), [
            'title' => 'Final practical', 'type' => 'practical', 'exam_date' => today()->toDateString(), 'weight_percent' => 100, 'full_marks' => 50,
        ])->assertSessionHasNoErrors()->assertRedirect();

        return route('filament.teaching.marks', [$this->batch, $this->batch->exams()->sole()]);
    }

    public function test_grading_rounds_only_the_total_and_respects_custom_boundaries(): void
    {
        $parts = [['title' => 'Lab', 'score' => 2, 'max' => 3, 'weight' => 75], ['title' => 'Oral', 'score' => null, 'max' => 10, 'weight' => 25]];
        $this->assertSame(['basis_points' => 5000, 'grade' => 'D', 'passed' => true], GradeScale::calculate($parts, GradeScale::DEFAULTS));
        $this->assertFalse(GradeScale::calculate($parts, ['D' => 51] + GradeScale::DEFAULTS)['passed']);
        $parts[1]['score'] = 8;
        $this->assertSame('B', GradeScale::calculate($parts, GradeScale::DEFAULTS)['grade']);
    }

    public function test_unauthorized_access_and_partial_plans_are_restricted(): void
    {
        $book = route('filament.teaching.book', $this->batch);
        $create = route('filament.teaching.create', $this->batch);
        $data = ['title' => 'Lab', 'type' => 'written', 'exam_date' => today()->toDateString(), 'full_marks' => 20, 'weight_percent' => 60];
        $this->actingAs($this->learner)->get($book)->assertForbidden();
        $this->actingAs(User::factory()->create(['branch_id' => $this->batch->branch_id])->assignRole('instructor'))->get($book)->assertNotFound();
        $this->actingAs(User::factory()->create(['branch_id' => Branch::factory()->create()->id])->assignRole('branch_admin'))->post($create, $data)->assertNotFound();
        $this->actingAs($this->instructor)->get('/teaching/results')->assertOk()->assertSee($this->batch->code);
        $this->post($create, $data)->assertForbidden();
        $this->actingAs($this->admin())->post($create, $data)->assertSessionHasErrors('weight_percent');
        $this->post($create, $data + ['partial' => 1])->assertSessionHasNoErrors();
        $this->post($create, ['title' => 'Final'] + $data)->assertSessionHasErrors('weight_percent');
        $this->post(route('filament.teaching.marks', [$this->batch, $this->batch->exams()->sole()]), ['revision' => 1, 'action' => 'submit', 'marks' => [$this->enrollment->id => 0]])->assertSessionHasNoErrors();
        $revision = $this->get($book)->assertOk()->viewData('revision');
        $this->post(route('filament.teaching.publish', $this->batch), ['revision' => $revision, 'limits' => GradeScale::DEFAULTS])->assertSessionHasErrors('publish');
        $this->assertDatabaseCount('published_results', 0);
    }

    public function test_submission_corrections_and_publication_are_atomic_private_and_audited(): void
    {
        Notification::fake();
        $other = $this->enroll();
        $url = $this->exam();
        $book = route('filament.teaching.book', $this->batch);
        $publish = route('filament.teaching.publish', $this->batch);
        $one = [$this->enrollment->id => 40];
        $this->actingAs($this->instructor)->get($book)->assertOk()->assertSee('Final practical');
        $this->post($url, ['revision' => 1, 'action' => 'save', 'marks' => $one])->assertSessionHasNoErrors();
        $marks = $one + [$other->id => 'absent'];
        $this->post($url, ['revision' => 1, 'action' => 'submit', 'marks' => $marks])->assertSessionHasErrors('revision');
        foreach ([$one, $one + [$other->id => 51], $one + [999999 => 12]] as $invalid) {
            $this->post($url, ['revision' => 2, 'action' => 'submit', 'marks' => $invalid])->assertSessionHasErrors('marks');
        }
        $this->assertDatabaseCount('exam_results', 1);
        $this->post($url, ['revision' => 2, 'action' => 'submit', 'marks' => $marks])->assertSessionHasNoErrors();
        $this->post($url, ['revision' => 3, 'action' => 'save', 'marks' => $marks])->assertForbidden();
        $limits = GradeScale::DEFAULTS;
        $revision = $this->get($book)->assertOk()->viewData('revision');
        $this->post($publish, compact('revision', 'limits'))->assertForbidden();
        $this->actingAs($this->learner)->get('/apply/status')->assertOk()->assertDontSee('Final practical');
        $this->actingAs($this->admin())->post($url, ['revision' => 3, 'action' => 'reopen'])->assertSessionHasErrors('reason');
        $this->post($url, ['revision' => 3, 'action' => 'reopen', 'reason' => 'Review absence'])->assertSessionHasNoErrors();
        $this->assertTrue(AuditLog::where('action', 'exam.reopened')->exists());
        $this->post($url, ['revision' => 4, 'action' => 'submit', 'marks' => $marks])->assertSessionHasNoErrors();
        $this->post($publish, compact('revision', 'limits'))->assertSessionHasErrors('publish');
        $revision = $this->get($book)->viewData('revision');
        $this->post($publish, ['revision' => $revision, 'limits' => ['A' => 70] + $limits])->assertSessionHasErrors('limits.A');
        $this->post($publish, compact('revision', 'limits'))->assertSessionHasNoErrors();
        $this->post($publish, compact('revision', 'limits'))->assertSessionHasErrors('publish');
        $this->post($url, ['revision' => 6, 'action' => 'reopen', 'reason' => 'Change'])->assertForbidden();
        $this->assertSame(['A' => 1, 'F' => 1], $this->get($book)->assertOk()->viewData('distribution')->all());
        $this->assertSame(0, $other->result->basis_points);
        $delivery = NotificationDelivery::sole();
        $read = route('applicant.notice.read', $delivery);
        $this->post($read)->assertNotFound();
        $this->post(route('filament.teaching.issue', [$this->batch, $other]))->assertSessionHasErrors('award');
        $this->actingAs($this->learner)->get('/apply/status')->assertOk()->assertSee('Final practical')->assertSee('80.00%')->assertDontSee($other->student->student_no);
        Notification::assertSentTo($this->learner, AcademicNotice::class, fn ($notice) => $notice->event === 'published');
        $this->get('/apply/status')->assertSee(__('assessment.read'));
        $this->post($read)->assertRedirect();
        $this->get('/apply/status')->assertDontSee(__('assessment.read'));
        $this->assertNotNull($delivery->fresh()->read_at);
        $message = Notification::sent($this->learner, AcademicNotice::class)->sole();
        $this->assertTrue($message->shouldSend($this->learner, 'mail'));
        $message->failed(new \RuntimeException);
        $this->assertSame('failed', $delivery->fresh()->status);
        $message->afterSending($this->learner, 'mail', null);
        $this->assertFalse($message->shouldSend($this->learner, 'mail'));
    }

    public function test_independent_review_prevents_the_marker_from_publishing(): void
    {
        Notification::fake();
        $this->batch->course->update(['independent_review' => true]);
        $url = $this->exam();
        $this->post($url, ['revision' => 1, 'action' => 'submit', 'marks' => [$this->enrollment->id => 41]])->assertSessionHasNoErrors();
        $request = ['limits' => GradeScale::DEFAULTS, 'revision' => $this->get(route('filament.teaching.book', $this->batch))->viewData('revision')];
        $publish = route('filament.teaching.publish', $this->batch);
        $this->post($publish, $request)->assertSessionHasErrors(['publish' => __('assessment.reviewer')]);
        Notification::assertNothingSent();
        $this->actingAs($this->admin())->post($publish, $request)->assertSessionHasNoErrors();
        $this->assertDatabaseCount('published_results', 1);
    }

    public function test_awards_require_pass_attendance_and_clearance_and_revocation_invalidates_signed_downloads(): void
    {
        Notification::fake();
        $admin = $this->admin();
        $url = $this->exam();
        $issue = route('filament.teaching.issue', [$this->batch, $this->enrollment]);
        $book = route('filament.teaching.book', $this->batch);
        $this->actingAs($this->instructor)->post($url, ['revision' => 1, 'action' => 'submit', 'marks' => [$this->enrollment->id => 45]])->assertSessionHasNoErrors();
        $this->post($issue)->assertForbidden();
        $this->actingAs($admin)->post($issue)->assertSessionHasErrors(['award' => __('assessment.need_result')]);
        $this->post(route('filament.teaching.publish', $this->batch), ['revision' => $this->get($book)->viewData('revision'), 'limits' => GradeScale::DEFAULTS])->assertSessionHasNoErrors();
        $this->post($issue)->assertSessionHasErrors(['award' => __('assessment.need_attendance')]);
        $roster = route('filament.teaching.roster', $this->slot);
        $this->actingAs($this->instructor)->post($roster, ['version' => $this->get($roster)->viewData('version'), 'marks' => [$this->enrollment->id => 'present']])->assertSessionHasNoErrors();
        $this->actingAs($admin)->post($issue)->assertSessionHasErrors(['award' => __('assessment.need_fees')]);
        $this->enrollment->update(['fee_paisa' => 0]);
        $this->post($issue)->assertSessionHasNoErrors();
        $this->post($issue)->assertSessionHasNoErrors();
        Notification::assertSentToTimes($this->learner, AcademicNotice::class, 2);
        $item = Certificate::sole();
        $verify = route('certificate.verify', $item->serial);
        $this->get($book)->assertOk()->assertSee(__('assessment.revoke'));
        auth()->logout();
        $this->get($verify)->assertOk()->assertSee(__('assessment.valid'))->assertSee($item->student_name)->assertSee($item->course_name)->assertDontSee($this->enrollment->student->student_no)->assertDontSee('90.00%');
        $this->get(route('certificate.verify', (string) Str::uuid()))->assertNotFound()->assertSee(__('assessment.unknown'));
        $link = URL::temporarySignedRoute('applicant.results.download', now()->addMinutes(10), ['enrollment' => $this->enrollment, 'document' => 'certificate', 'serial' => $item->serial]);
        $card = URL::temporarySignedRoute('applicant.results.download', now()->addMinutes(10), ['enrollment' => $this->enrollment, 'document' => 'transcript']);
        $this->actingAs($admin)->get($link)->assertNotFound();
        $this->actingAs($this->learner)->get('/apply/status')->assertOk()->assertSee($link)->assertSee($card);
        $this->get($link)->assertOk()->assertDownload('certificate.pdf');
        $this->get($card)->assertOk()->assertDownload('transcript.pdf');
        $this->get($card.'&extra=1')->assertForbidden();
        $revoke = route('filament.teaching.revoke', [$this->batch, $item]);
        $this->actingAs($admin)->post($revoke)->assertSessionHasErrors('reason');
        $this->post($revoke, ['reason' => 'Spelling error'])->assertSessionHasNoErrors();
        $this->get($verify)->assertOk()->assertSee(__('assessment.revoked'))->assertDontSee('Spelling error');
        $this->actingAs($this->learner)->get($link)->assertNotFound();
        $this->actingAs($admin)->post($issue)->assertSessionHasNoErrors();
        $this->assertSame($item->id, Certificate::whereNull('revoked_at')->sole()->supersedes_id);
        $this->actingAs($this->learner)->get($link)->assertNotFound();
        Notification::assertSentTo($this->learner, AcademicNotice::class, fn ($notice) => $notice->event === 'revoked');
        $this->travel(11)->minutes();
        $this->get($card)->assertForbidden();
    }
}
