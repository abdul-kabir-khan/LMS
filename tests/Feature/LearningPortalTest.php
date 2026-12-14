<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Academics\Models\Batch;
use App\Modules\Academics\Models\Course;
use App\Modules\Academics\Models\Enrollment;
use App\Modules\Learning\Models\LrnProgressSnapshot;
use App\Modules\Learning\Models\LrnUserMapping;
use App\Modules\Platform\Models\Branch;
use App\Modules\Platform\Models\User;
use App\Modules\Students\Models\Student;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class LearningPortalTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_current_owner_can_open_a_confirmed_course_and_see_latest_snapshot(): void
    {
        $branch = Branch::factory()->create();
        $owner = User::factory()->create(['branch_id' => $branch->id]);
        $other = User::factory()->create(['branch_id' => $branch->id]);
        $student = Student::factory()->create(['branch_id' => $branch->id, 'user_id' => $owner->id]);
        $course = Course::factory()->create(['branch_id' => $branch->id]);
        $batch = Batch::factory()->create(['branch_id' => $branch->id, 'course_id' => $course->id]);
        $entry = Enrollment::factory()->create(['batch_id' => $batch->id, 'branch_id' => $branch->id, 'student_id' => $student->id]);
        $url = route('applicant.learning', $entry);
        $this->actingAs($owner)->get($url)->assertNotFound();
        config(['moodle.portal_url' => 'https://learning.example.test']);
        $entry->forceFill(['learning_course_id' => 15, 'learning_suspended' => false, 'lms_user_id' => 29, 'lms_synced_at' => now()])->save();
        $this->get($url)->assertNotFound();
        LrnUserMapping::recordForStudent($student->id, 29, $branch->id)->markSynced();
        $data = ['completion_percent' => 32, 'course_grade' => null, 'last_access_at' => null, 'activities_completed' => null, 'activities_total' => null];
        LrnProgressSnapshot::recordForDay($entry->id, $data);
        LrnProgressSnapshot::recordForDay($entry->id, ['completion_percent' => 7] + $data, now()->subDays(4));
        $this->get('/apply/status')->assertOk()->assertSee($url)->assertSee('32%')->assertDontSee('7%');
        $this->get($url)->assertRedirect('https://learning.example.test/course/view.php?id=15');
        $this->actingAs($other)->get($url)->assertNotFound();
        $this->get('/apply/status')->assertDontSee($url)->assertDontSee('32%');
        $entry->forceFill(['learning_suspended' => true])->save();
        $this->actingAs($owner)->get($url)->assertNotFound();
        $this->get('/apply/status')->assertOk()->assertDontSee($url)->assertSee('32%');
    }
}
