<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Platform\Models\Branch;
use App\Modules\Platform\Models\User;
use App\Modules\Platform\Support\BranchContext;
use App\Modules\Students\Filament\Resources\Students\Pages\ListStudents;
use App\Modules\Students\Models\Student;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

final class StaffWorkspaceTest extends TestCase
{
    use RefreshDatabase;

    public function test_daily_staff_screens_render_and_admin_tools_are_linked(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $branch = Branch::factory()->create();
        $admin = User::factory()->create(['branch_id' => $branch->id])->assignRole('super_admin');
        $this->actingAs($admin)->get('/admin')->assertOk()
            ->assertSee(route('learning.mappings.index'))
            ->assertSee(route('audit-logs.index'));
        foreach (['students', 'applications', 'batches', 'courses', 'fee-structures', 'invoices',
            'receipts', 'refunds', 'finance-report', 'ledger-reconciliation-page', 'settings'] as $page) {
            $this->get('/admin/'.$page)->assertOk();
        }
    }

    public function test_admissions_search_finds_email_and_cnic_only_in_its_branch(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $branch = Branch::factory()->create();
        $admin = User::factory()->create(['branch_id' => $branch->id])->assignRole('branch_admin');
        $this->actingAs($admin);
        app(BranchContext::class)->set($branch->id);
        $student = Student::factory()->create(['branch_id' => $branch->id, 'email' => 'enrolled@example.test', 'cnic' => '1234567890123']);
        $another = Student::factory()->create(['branch_id' => $branch->id]);
        foreach ([$student->email, $student->cnic] as $term) {
            Livewire::test(ListStudents::class)->searchTable($term)
                ->assertCanSeeTableRecords([$student])->assertCanNotSeeTableRecords([$another]);
        }
    }
}
