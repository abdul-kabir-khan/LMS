<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Roles and permissions from docs/SECURITY.md §3.2.
 *
 * Permissions are named `module.entity.action`. Branch scoping is enforced
 * separately by BranchScope; a permission never grants cross-branch access.
 */
class RolesAndPermissionsSeeder extends Seeder
{
    /** @var list<string> */
    public const PERMISSIONS = [
        // Platform
        'platform.branch.view',
        'platform.branch.create',
        'platform.branch.update',
        'platform.user.view',
        'platform.user.create',
        'platform.user.update',
        'platform.role.manage',
        'platform.setting.manage',
        'platform.audit.view',

        // Admissions
        'admissions.application.view',
        'admissions.application.create',
        'admissions.application.update',
        'admissions.application.decide',
        'admissions.application.convert',

        // Students
        'students.student.view',
        'students.student.create',
        'students.student.update',
        'students.student.change_status',
        'students.document.view',
        'students.document.verify',

        // Academics
        'academics.course.manage',
        'academics.batch.manage',
        'academics.enrollment.manage',
        'academics.session.manage',
        'academics.attendance.view',
        'academics.attendance.mark',
        'academics.exam.manage',
        'academics.result.enter',
        'academics.result.publish',
        'academics.certificate.issue',
        'academics.certificate.revoke',

        // Finance
        'finance.fee_structure.manage',
        'finance.invoice.view',
        'finance.invoice.manage',
        'finance.payment.record',
        'finance.refund.request',
        'finance.refund.approve',
        'finance.discount.request',
        'finance.discount.approve',
        'finance.report.view',

        // Learning / LMS
        'learning.mapping.manage',
        'learning.sync.retry',

        // Reporting
        'reporting.report.view',
        'reporting.report.export',
    ];

    /** @var array<string, list<string>> */
    public const ROLE_PERMISSIONS = [
        'super_admin' => ['*'],

        'institute_owner' => [
            'platform.branch.view',
            'platform.user.view',
            'platform.audit.view',
            'admissions.application.view',
            'students.student.view',
            'students.document.view',
            'academics.attendance.view',
            'academics.certificate.issue',
            'finance.invoice.view',
            'finance.report.view',
            'reporting.report.view',
            'reporting.report.export',
        ],

        'branch_admin' => [
            'platform.branch.view',
            'platform.user.view',
            'platform.user.create',
            'platform.user.update',
            'platform.role.manage',
            'platform.setting.manage',
            'platform.audit.view',
            'admissions.*',
            'students.*',
            'academics.*',
            'finance.invoice.view',
            'finance.invoice.manage',
            'finance.refund.request',
            'finance.discount.request',
            'finance.report.view',
            'learning.mapping.manage',
            'learning.sync.retry',
            'reporting.*',
        ],

        'admission_officer' => [
            'admissions.application.view',
            'admissions.application.create',
            'admissions.application.update',
            'admissions.application.decide',
            'admissions.application.convert',
            'students.student.view',
            'students.document.view',
            'reporting.report.view',
        ],

        'accountant' => [
            'students.student.view',
            'finance.*',
            'reporting.report.view',
            'reporting.report.export',
        ],

        'course_coordinator' => [
            'students.student.view',
            'academics.*',
            'learning.mapping.manage',
            'learning.sync.retry',
            'reporting.report.view',
        ],

        'instructor' => [
            'academics.attendance.view',
            'academics.attendance.mark',
            'academics.result.enter',
            'students.student.view',
        ],

        'support' => [
            'admissions.application.view',
            'students.student.view',
            'students.document.view',
            'learning.sync.retry',
        ],

        'student' => [
            'students.student.view',
            'academics.attendance.view',
            'finance.invoice.view',
        ],

        // Applicants hold no permissions at all: the public application form is
        // their only surface, and nothing in it reads another branch's data.
        'applicant' => [],
    ];

    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (self::PERMISSIONS as $permission) {
            Permission::findOrCreate($permission, 'web');
        }

        foreach (self::ROLE_PERMISSIONS as $roleName => $patterns) {
            $role = Role::findOrCreate($roleName, 'web');
            $role->syncPermissions($this->expand($patterns));
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /**
     * Expand `prefix.*` patterns into concrete permissions.
     *
     * @param  list<string>  $patterns
     * @return list<string>
     */
    private function expand(array $patterns): array
    {
        $resolved = [];

        foreach ($patterns as $pattern) {
            if ($pattern === '*') {
                return self::PERMISSIONS;
            }

            if (str_ends_with($pattern, '.*')) {
                $prefix = substr($pattern, 0, -1);

                foreach (self::PERMISSIONS as $permission) {
                    if (str_starts_with($permission, $prefix)) {
                        $resolved[] = $permission;
                    }
                }

                continue;
            }

            $resolved[] = $pattern;
        }

        return array_values(array_unique($resolved));
    }
}
