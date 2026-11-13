<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Academics\Enums\BatchStatus;
use App\Modules\Academics\Enums\CourseMode;
use App\Modules\Academics\Filament\Resources\Batches\Pages\CreateBatch;
use App\Modules\Academics\Filament\Resources\Batches\Pages\EditBatch;
use App\Modules\Academics\Filament\Resources\Courses\Pages\CreateCourse;
use App\Modules\Academics\Filament\Resources\Courses\Pages\EditCourse;
use App\Modules\Academics\Models\Batch;
use App\Modules\Academics\Models\Course;
use App\Modules\Academics\Models\Program;
use App\Modules\Platform\Filament\Pages\ManageSettings;
use App\Modules\Platform\Filament\Resources\Users\Pages\CreateUser;
use App\Modules\Platform\Filament\Resources\Users\Pages\EditUser;
use App\Modules\Platform\Models\Branch;
use App\Modules\Platform\Models\Setting;
use App\Modules\Platform\Models\User;
use App\Modules\Platform\Services\Settings;
use App\Modules\Platform\Support\BranchContext;
use App\Modules\Students\Filament\Resources\Students\Pages\CreateStudent;
use App\Modules\Students\Filament\Resources\Students\Pages\EditStudent;
use App\Modules\Students\Models\Student;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Branch boundaries on writes and on the settings screen (ROADMAP Phase 2.1).
 *
 * The cross-branch read tests prove a foreign record cannot be opened. These
 * prove the other half: a branch admin cannot create data for another branch by
 * posting an id the form never offered, and cannot change another branch's
 * settings from the shared settings page.
 */
final class BranchWriteProtectionTest extends TestCase
{
    use RefreshDatabase;

    private Branch $alpha;

    private Branch $beta;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('institute.require_mfa', false);

        $this->seed(RolesAndPermissionsSeeder::class);
        app(BranchContext::class)->clear();
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $this->alpha = Branch::factory()->create(['code' => 'ALPHA']);
        $this->beta = Branch::factory()->create(['code' => 'BETA']);

        $this->admin = $this->userWithRole('branch_admin', $this->alpha);

        // The panel sets this per request; Livewire tests call the page directly.
        app(BranchContext::class)->set($this->alpha->id);
    }

    protected function tearDown(): void
    {
        app(BranchContext::class)->clear();

        parent::tearDown();
    }

    public function test_a_batch_cannot_be_scheduled_against_another_branchs_course(): void
    {
        $foreignCourse = Course::factory()->create(['branch_id' => $this->beta->id]);

        $this->actingAs($this->admin);

        Livewire::test(CreateBatch::class)
            ->fillForm([
                'course_id' => $foreignCourse->id,
                'code' => 'BETA-BORROW',
                'start_date' => now()->addWeek()->toDateString(),
                'capacity' => 12,
                'mode' => CourseMode::Physical->value,
                'status' => BatchStatus::Planned->value,
                'room' => 'Room 1',
            ])
            ->call('create')
            ->assertHasFormErrors(['course_id']);

        $this->assertDatabaseMissing('batches', ['code' => 'BETA-BORROW']);
    }

    public function test_a_created_batch_always_belongs_to_the_admins_branch(): void
    {
        $ownCourse = Course::factory()->create(['branch_id' => $this->alpha->id]);

        $this->actingAs($this->admin);

        Livewire::test(CreateBatch::class)
            ->fillForm([
                'course_id' => $ownCourse->id,
                'code' => 'ALPHA-B1',
                'start_date' => now()->addWeek()->toDateString(),
                'capacity' => 12,
                'mode' => CourseMode::Physical->value,
                'status' => BatchStatus::Planned->value,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $batch = Batch::query()->where('code', 'ALPHA-B1')->firstOrFail();

        $this->assertSame($this->alpha->id, $batch->branch_id);
    }

    public function test_a_submitted_branch_id_cannot_move_a_new_course_to_another_branch(): void
    {
        $program = Program::factory()->create();

        $this->actingAs($this->admin);

        // The form has no branch field, so this is what a tampered payload would
        // try: set the branch directly in the component state.
        Livewire::test(CreateCourse::class)
            ->fillForm([
                'program_id' => $program->id,
                'code' => 'X-100',
                'name' => 'Cross Branch Course',
                'slug' => 'cross-branch-course',
                'mode' => CourseMode::Physical->value,
                'duration_weeks' => 12,
                'sessions_count' => 24,
                'fee_total_paisa' => '35000.00',
            ])
            ->set('data.branch_id', $this->beta->id)
            ->call('create')
            ->assertHasNoFormErrors();

        $course = Course::query()->where('code', 'X-100')->first();

        $this->assertNotNull($course, 'The course should be created in the admin’s own branch.');
        $this->assertSame($this->alpha->id, $course->branch_id);
    }

    public function test_a_user_cannot_be_created_in_another_branch(): void
    {
        $this->actingAs($this->admin);

        $roleId = Role::findByName('course_coordinator')->id;

        Livewire::test(CreateUser::class)
            ->fillForm([
                'name' => 'New Coordinator',
                'email' => 'coordinator@example.test',
                'status' => 'active',
                'password' => 'staff-password-123',
                'roles' => [$roleId],
            ])
            ->set('data.branch_id', $this->beta->id)
            ->call('create');

        $created = User::query()->where('email', 'coordinator@example.test')->first();

        $this->assertNotNull($created, 'The user should be created in the admin’s own branch.');
        $this->assertSame($this->alpha->id, $created->branch_id);
    }

    public function test_the_edit_pages_force_the_context_branch_on_save(): void
    {
        // Livewire drops state for fields the actor cannot see, so a hidden
        // branch_id never reaches the model today. This asserts the page hook
        // itself, which is what protects the record if the field becomes visible
        // or a custom save path is added.
        $course = Course::factory()->create(['branch_id' => $this->alpha->id]);
        $batch = Batch::factory()->create([
            'branch_id' => $this->alpha->id,
            'course_id' => Course::factory()->create(['branch_id' => $this->alpha->id])->id,
        ]);
        $student = Student::factory()->create(['branch_id' => $this->alpha->id]);
        $colleague = $this->userWithRole('support', $this->alpha);

        $this->actingAs($this->admin);

        $pages = [
            [EditCourse::class, $course],
            [EditBatch::class, $batch],
            [EditStudent::class, $student],
            [EditUser::class, $colleague],
        ];

        foreach ($pages as [$pageClass, $record]) {
            $page = Livewire::test($pageClass, ['record' => $record->getRouteKey()])->instance();

            $method = new \ReflectionMethod($page, 'mutateFormDataBeforeSave');
            $data = $method->invoke($page, ['branch_id' => $this->beta->id, 'code' => 'TAMPER']);

            $this->assertIsArray($data);
            $this->assertSame(
                $this->alpha->id,
                $data['branch_id'],
                $pageClass.' must replace a submitted branch_id with the context branch.',
            );
        }
    }

    public function test_a_tampered_edit_cannot_move_a_course_to_another_branch(): void
    {
        $course = Course::factory()->create([
            'branch_id' => $this->alpha->id,
            'code' => 'ALPHA-E1',
        ]);

        $this->actingAs($this->admin);

        Livewire::test(EditCourse::class, ['record' => $course->getRouteKey()])
            ->set('data.branch_id', $this->beta->id)
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame($this->alpha->id, $course->fresh()->branch_id);
    }

    public function test_a_tampered_edit_cannot_move_a_batch_to_another_branch(): void
    {
        $course = Course::factory()->create(['branch_id' => $this->alpha->id]);

        $batch = Batch::factory()->create([
            'branch_id' => $this->alpha->id,
            'course_id' => $course->id,
            'code' => 'ALPHA-EB1',
        ]);

        $this->actingAs($this->admin);

        Livewire::test(EditBatch::class, ['record' => $batch->getRouteKey()])
            ->set('data.branch_id', $this->beta->id)
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame($this->alpha->id, $batch->fresh()->branch_id);
    }

    public function test_a_tampered_edit_cannot_move_a_student_to_another_branch(): void
    {
        $student = Student::factory()->create([
            'branch_id' => $this->alpha->id,
            'last_name' => 'Stayer',
        ]);

        $this->actingAs($this->admin);

        Livewire::test(EditStudent::class, ['record' => $student->getRouteKey()])
            ->set('data.branch_id', $this->beta->id)
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame($this->alpha->id, $student->fresh()->branch_id);
    }

    public function test_a_tampered_edit_cannot_move_a_user_to_another_branch(): void
    {
        $colleague = $this->userWithRole('support', $this->alpha);

        $this->actingAs($this->admin);

        Livewire::test(EditUser::class, ['record' => $colleague->getRouteKey()])
            ->set('data.branch_id', $this->beta->id)
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame($this->alpha->id, $colleague->fresh()->branch_id);
    }

    public function test_a_branch_admin_cannot_grant_the_super_admin_role(): void
    {
        $this->actingAs($this->admin);

        $superAdminRoleId = Role::findByName('super_admin')->id;

        // The role is not offered in the select, but a tampered payload can still
        // post its id, so the field must reject it server-side.
        Livewire::test(CreateUser::class)
            ->fillForm([
                'name' => 'Escalation Attempt',
                'email' => 'escalation@example.test',
                'status' => 'active',
                'password' => 'staff-password-123',
                'roles' => [$superAdminRoleId],
            ])
            ->call('create')
            ->assertHasFormErrors(['roles']);

        $this->assertDatabaseMissing('users', ['email' => 'escalation@example.test']);
    }

    public function test_a_branch_admin_cannot_grant_a_role_above_their_own(): void
    {
        $this->actingAs($this->admin);

        $ownerRoleId = Role::findByName('institute_owner')->id;

        Livewire::test(CreateUser::class)
            ->fillForm([
                'name' => 'Owner Attempt',
                'email' => 'owner.attempt@example.test',
                'status' => 'active',
                'password' => 'staff-password-123',
                'roles' => [$ownerRoleId],
            ])
            ->call('create')
            ->assertHasFormErrors(['roles']);

        $this->assertDatabaseMissing('users', ['email' => 'owner.attempt@example.test']);
    }

    public function test_a_branch_admin_may_grant_a_role_at_their_own_level(): void
    {
        $this->actingAs($this->admin);

        $branchAdminRoleId = Role::findByName('branch_admin')->id;

        Livewire::test(CreateUser::class)
            ->fillForm([
                'name' => 'Second Branch Admin',
                'email' => 'second.admin@example.test',
                'status' => 'active',
                'password' => 'staff-password-123',
                'roles' => [$branchAdminRoleId],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $created = User::query()->where('email', 'second.admin@example.test')->firstOrFail();

        $this->assertTrue($created->hasRole('branch_admin'));
        $this->assertSame($this->alpha->id, $created->branch_id);
    }

    public function test_a_super_admin_creates_a_course_in_the_branch_they_choose(): void
    {
        $superAdmin = $this->userWithRole('super_admin', $this->alpha);

        $this->actingAs($superAdmin);
        app(BranchContext::class)->set(null);

        $program = Program::factory()->create();

        Livewire::test(CreateCourse::class)
            ->fillForm([
                'branch_id' => $this->beta->id,
                'program_id' => $program->id,
                'code' => 'SUP-100',
                'name' => 'Super Admin Course',
                'slug' => 'super-admin-course',
                'mode' => CourseMode::Physical->value,
                'duration_weeks' => 8,
                'sessions_count' => 16,
                'fee_total_paisa' => '12000.00',
                'is_published' => false,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $course = Course::query()->where('code', 'SUP-100')->firstOrFail();

        $this->assertSame($this->beta->id, $course->branch_id, 'An unscoped actor must not create a branchless course.');
    }

    public function test_a_super_admin_creates_a_batch_in_the_branch_they_choose(): void
    {
        $superAdmin = $this->userWithRole('super_admin', $this->alpha);

        $this->actingAs($superAdmin);
        app(BranchContext::class)->set(null);

        $course = Course::factory()->create(['branch_id' => $this->beta->id]);

        Livewire::test(CreateBatch::class)
            ->fillForm([
                'branch_id' => $this->beta->id,
                'course_id' => $course->id,
                'code' => 'SUP-B1',
                'start_date' => now()->addWeek()->toDateString(),
                'capacity' => 15,
                'mode' => CourseMode::Physical->value,
                'status' => BatchStatus::Planned->value,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $batch = Batch::query()->where('code', 'SUP-B1')->firstOrFail();

        $this->assertSame($this->beta->id, $batch->branch_id);
        $this->assertSame($course->id, $batch->course_id);
    }

    public function test_a_super_admin_creates_a_student_in_the_branch_they_choose(): void
    {
        $superAdmin = $this->userWithRole('super_admin', $this->alpha);

        $this->actingAs($superAdmin);
        app(BranchContext::class)->set(null);

        Livewire::test(CreateStudent::class)
            ->fillForm([
                'branch_id' => $this->beta->id,
                'first_name' => 'Super',
                'last_name' => 'Student',
                'dob' => '2000-01-01',
                'gender' => 'male',
                'phone' => '03001112223',
                'admitted_at' => now()->toDateString(),
                'status' => 'active',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $student = Student::query()->where('first_name', 'Super')->firstOrFail();

        $this->assertSame($this->beta->id, $student->branch_id);
        $this->assertStringStartsWith('INS-', $student->student_no);
    }

    public function test_a_super_admin_may_grant_the_super_admin_role(): void
    {
        $superAdmin = $this->userWithRole('super_admin', $this->alpha);

        $this->actingAs($superAdmin);
        app(BranchContext::class)->set(null);

        $superAdminRoleId = Role::findByName('super_admin')->id;

        Livewire::test(CreateUser::class)
            ->fillForm([
                'name' => 'Second Root',
                'email' => 'root.second@example.test',
                'status' => 'active',
                'password' => 'root-password-123',
                'branch_id' => $this->alpha->id,
                'roles' => [$superAdminRoleId],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $created = User::query()->where('email', 'root.second@example.test')->firstOrFail();

        $this->assertTrue($created->hasRole('super_admin'));
    }

    public function test_a_settings_save_does_not_pin_the_values_it_inherits(): void
    {
        $this->actingAs($this->admin);

        // Every field starts at its effective value; only the threshold is edited.
        Livewire::test(ManageSettings::class)
            ->fillForm([
                'currency' => (string) config('institute.currency'),
                'fee_grace_days' => (int) config('institute.fee_grace_days'),
                'student_number_prefix' => (string) config('institute.student_number_prefix'),
                'student_number_padding' => (int) config('institute.student_number_padding'),
                'attendance_threshold_percent' => 88,
            ])
            ->call('save');

        $this->assertSame(
            1,
            Setting::query()->where('branch_id', $this->alpha->id)->count(),
            'Only the edited key may become a branch override.',
        );

        $this->assertDatabaseHas('settings', [
            'key' => 'attendance_threshold_percent',
            'branch_id' => $this->alpha->id,
        ]);

        // The untouched values stay inherited, so a later institute change reaches
        // this branch instead of being shadowed by an accidental override.
        $settings = app(Settings::class);

        app(BranchContext::class)->set(null);
        $settings->set('currency', 'USD');
        app(BranchContext::class)->set($this->alpha->id);

        $this->assertSame('USD', $settings->currency());
    }

    public function test_a_branch_admin_saves_settings_to_their_own_branch_only(): void
    {
        $this->actingAs($this->admin);

        Livewire::test(ManageSettings::class)
            ->fillForm([
                'currency' => 'PKR',
                'fee_grace_days' => 3,
                'student_number_prefix' => 'ALP',
                'student_number_padding' => 4,
                'attendance_threshold_percent' => 88,
            ])
            ->call('save');

        $this->assertDatabaseHas('settings', [
            'key' => 'attendance_threshold_percent',
            'branch_id' => $this->alpha->id,
        ]);

        $this->assertDatabaseMissing('settings', [
            'key' => 'attendance_threshold_percent',
            'branch_id' => null,
        ]);

        // Another branch must still read the institute default.
        app(BranchContext::class)->set($this->beta->id);

        $this->assertSame(
            (int) config('institute.attendance_threshold_percent'),
            app(Settings::class)->attendanceThresholdPercent(),
            'Saving in one branch must not change what another branch reads.',
        );
    }

    public function test_a_super_admin_saves_settings_as_the_institute_default(): void
    {
        $superAdmin = $this->userWithRole('super_admin', $this->alpha);

        $this->actingAs($superAdmin);
        app(BranchContext::class)->set(null);

        Livewire::test(ManageSettings::class)
            ->fillForm([
                'currency' => 'PKR',
                'fee_grace_days' => 2,
                'student_number_prefix' => 'INS',
                'student_number_padding' => 5,
                'attendance_threshold_percent' => 81,
            ])
            ->call('save');

        $this->assertDatabaseHas('settings', [
            'key' => 'attendance_threshold_percent',
            'branch_id' => null,
        ]);

        app(BranchContext::class)->set($this->beta->id);

        $this->assertSame(81, app(Settings::class)->attendanceThresholdPercent());
    }

    private function userWithRole(string $role, Branch $branch): User
    {
        $user = User::factory()->create(['branch_id' => $branch->id]);
        $user->assignRole($role);

        return $user;
    }
}
