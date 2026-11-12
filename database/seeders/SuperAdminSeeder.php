<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Modules\Platform\Models\Branch;
use App\Modules\Platform\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Creates the launch branch and the first super administrator.
 *
 * Credentials come from config (and therefore the environment), so production
 * never inherits a known password.
 */
class SuperAdminSeeder extends Seeder
{
    public function run(): void
    {
        // Branch is the tenant root: it is not itself branch-scoped.
        $branch = Branch::query()->firstOrCreate(
            ['code' => (string) config('institute.default_branch_code')],
            [
                'name' => (string) config('institute.default_branch_name'),
                'timezone' => 'Asia/Karachi',
                'currency' => 'PKR',
                'is_active' => true,
            ],
        );

        $email = (string) config('institute.super_admin.email');
        $password = (string) config('institute.super_admin.password');

        if ($password === '') {
            $password = Str::password(16);
            $this->command?->warn("Generated super admin password for {$email}: {$password}");
        }

        $admin = User::withoutBranchScope(fn () => User::query()->firstOrCreate(
            ['email' => $email],
            [
                'name' => 'Super Administrator',
                'password' => Hash::make($password),
                'status' => 'active',
                'branch_id' => $branch->id,
                'email_verified_at' => now(),
                'locale' => 'en',
                'timezone' => 'Asia/Karachi',
            ],
        ));

        $admin->syncRoles(['super_admin']);

        $this->command?->info("Branch: {$branch->name} ({$branch->code})");
        $this->command?->info("Super admin: {$admin->email}");
    }
}
