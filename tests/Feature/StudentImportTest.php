<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Platform\Models\Branch;
use App\Modules\Platform\Models\User;
use App\Modules\Students\Models\Student;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

final class StudentImportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    private function manager(Branch $branch): User
    {
        return User::factory()->create(['branch_id' => $branch->id])->assignRole('branch_admin');
    }

    public function test_only_active_authorized_staff_can_import(): void
    {
        $branch = Branch::factory()->create();
        $this->get(route('students.import'))->assertRedirect(route('login'));
        $this->post(route('students.import.store'))->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create(['branch_id' => $branch->id]))
            ->post(route('students.import.store'))->assertForbidden();
        $staff = $this->manager($branch);
        $this->actingAs($staff)->get(route('students.import'))->assertOk();
        $staff->forceFill(['status' => 'disabled'])->save();
        $this->post(route('students.import.store'))->assertForbidden();
        $this->assertDatabaseCount('students', 0);
    }

    public function test_a_mixed_branch_file_is_rejected_before_any_writes(): void
    {
        $branch = Branch::factory()->create();
        $foreign = Branch::factory()->create();
        $file = UploadedFile::fake()->createWithContent('students.csv',
            "branch_id,first_name,last_name,email\n{$branch->id},Ali,Khan,a@example.test\n{$foreign->id},Sara,Khan,b@example.test\n");
        $this->actingAs($this->manager($branch))->post(route('students.import.store'), ['file' => $file])
            ->assertNotFound();
        $this->assertDatabaseCount('students', 0);
    }

    public function test_a_good_file_creates_every_student_it_lists(): void
    {
        $branch = Branch::factory()->create();
        $user = $this->manager($branch);

        $this->actingAs($user)
            ->post(route('students.import.store'), [
                'file' => $this->csv($branch->id, [
                    ['S-1', 'Ayesha', 'Khan', '2005-03-14', 'ayesha@example.test'],
                    ['S-2', 'Bilal', 'Ahmed', '2004-11-02', 'bilal@example.test'],
                ]),
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $this->assertSame(2, Student::query()->count());
        $this->assertSame(2, session('import_results')['created']);
        $this->assertSame(0, session('import_results')['skipped']);

        $this->assertDatabaseHas('students', [
            'branch_id' => $branch->id,
            'student_no' => 'S-1',
            'first_name' => 'Ayesha',
            'email' => 'ayesha@example.test',
        ]);

        $this->assertSame(
            '2005-03-14',
            Student::where('student_no', 'S-1')
                ->sole()
                ->dob
                ?->toDateString(),
        );
    }

    public function test_a_duplicate_email_inside_the_file_skips_the_second_row(): void
    {
        $branch = Branch::factory()->create();
        $user = $this->manager($branch);

        $this->actingAs($user)
            ->post(route('students.import.store'), [
                'file' => $this->csv($branch->id, [
                    ['S-1', 'Ayesha', 'Khan', '2005-03-14', 'ayesha@example.test'],
                    ['S-2', 'Ayesha', 'Khan', '2005-03-14', 'ayesha@example.test'],
                ]),
            ])
            ->assertRedirect();

        $this->assertSame(1, Student::query()->count());
        $this->assertSame(1, session('import_results')['created']);
        $this->assertSame(1, session('import_results')['skipped']);
    }

    public function test_a_row_for_an_existing_student_is_skipped(): void
    {
        $branch = Branch::factory()->create();
        $existing = Student::factory()->create([
            'branch_id' => $branch->id,
            'email' => 'known@example.test',
        ]);
        $user = $this->manager($branch);

        $this->actingAs($user)
            ->post(route('students.import.store'), [
                'file' => $this->csv($branch->id, [
                    ['S-9', 'Known', 'Student', '2004-01-01', 'known@example.test'],
                ]),
            ])
            ->assertRedirect();

        // The import should have skipped the row - no new student with that email
        $this->assertTrue(
            Student::query()->where('email', 'known@example.test')->exists(),
        );
        $this->assertDatabaseCount('students', 1);
        $this->assertSame(1, session('import_results')['skipped']);
    }

    public function test_a_bad_date_skips_only_that_row(): void
    {
        $branch = Branch::factory()->create();
        $user = $this->manager($branch);

        $this->actingAs($user)
            ->post(route('students.import.store'), [
                'file' => $this->csv($branch->id, [
                    ['S-1', 'Bad', 'Date', '31/31/2020', 'bad@example.test'],
                    ['S-2', 'Good', 'Date', '2004-05-06', 'good@example.test'],
                ]),
            ])
            ->assertRedirect();

        $this->assertTrue(
            Student::query()->where('email', 'good@example.test')->exists(),
        );
        $importResults = session('import_results', []);
        $this->assertSame(1, $importResults['created']);
        $this->assertSame(1, $importResults['skipped']);
    }

    /**
     * Build a CSV upload with the header the controller expects.
     * The controller normalises headers: lower-case, spaces → underscores.
     *
     * @param  list<array{0: string, 1: string, 2: string, 3: string, 4: string, 5: string}>  $rows
     */
    private function csv(int $branchId, array $rows): UploadedFile
    {
        $lines = ['branch_id,student_no,first_name,last_name,dob,email'];

        foreach ($rows as [$studentNo, $firstName, $lastName, $dob, $email]) {
            $lines[] = implode(',', [$branchId, $studentNo, $firstName, $lastName, $dob, $email]);
        }

        return UploadedFile::fake()->createWithContent(
            'students.csv',
            implode("\n", $lines)."\n",
            'text/csv',
        );
    }
}
