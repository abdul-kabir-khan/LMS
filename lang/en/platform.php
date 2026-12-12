<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Platform module strings
|--------------------------------------------------------------------------
|
| Every user-facing string lives here, never inline in a view or component
| (ADR-015). Urdu and Pashto files will mirror this structure.
|
*/

return [
    'created_at' => 'Created',
    'never' => 'Never',

    'branch' => [
        'label' => 'Branch',
        'plural' => 'Branches',
        'code' => 'Code',
        'code_hint' => 'Short unique code, used on receipts and student numbers.',
        'name' => 'Name',
        'address' => 'Address',
        'phone' => 'Phone',
        'email' => 'Email',
        'timezone' => 'Timezone',
        'timezone_hint' => 'IANA timezone, e.g. Asia/Karachi.',
        'currency' => 'Currency',
        'is_active' => 'Active',
        'choose_hint' => 'Super administrators choose which branch this belongs to.',
        'move' => 'Move to another branch',
        'move_target' => 'Target branch',
        'move_confirm' => 'Move record',
        'move_help' => 'Moving changes which campus owns this record. It is audited and refused while dependent records exist.',
        'move_unsupported' => 'This kind of record cannot be moved between branches.',
        'moved' => 'Moved to :branch.',
        'same_branch' => 'The record already belongs to that branch.',
        'trashed' => 'Deleted records cannot be moved between branches.',
        'concurrent_move' => 'Another change overlapped this move, so nothing was moved. Please try again.',
        'has_batches' => 'This course still has batches. Move it together with them, or close them first.',
        'batches_have_enrollments' => 'One of this course’s batches has enrolments, so the course cannot be moved with them.',
        'move_with_batches' => 'Move the course’s batches too',
        'move_with_batches_help' => 'Refused if any batch has enrolments, because an enrolment ties a student to a campus.',
        'has_enrollments' => 'This record still has enrolments. Resolve them before moving it.',
        'identifier_taken' => 'The target branch already uses :identifier.',
        'only_super_admin' => 'Only a super administrator can move records between branches.',
        'is_active_hint' => 'Inactive branches cannot accept new enrolments.',
        'users_count' => 'Users',
    ],

    'integration_issues' => [
        'dead_tab' => 'Dead jobs',
        'failed_tab' => 'Failed jobs',
        'dismissed_tab' => 'Dismissed',
        'failed_for' => 'Failed for',
        'empty_failed' => 'No failed job is waiting to retry.',
        'failed_count' => ':count failed job(s) still retrying; the reason is below.',
        'retry_now' => 'Retry now',
        'dead_for' => 'Dead for',
        'dismissed_for' => 'Dismissed for',
        'empty_dead' => 'No dead jobs need attention.',
        'empty_dismissed' => 'No job has been dismissed.',
        'dismissed_count' => ':count dismissed job(s).',
        'retention' => 'Dismissed rows are kept for :days days after they were queued, then deleted.',
    ],

    'user' => [
        'label' => 'User',
        'plural' => 'Users',
        'name' => 'Name',
        'email' => 'Email',
        'branch_hint' => 'The branch this account belongs to.',
        'status' => 'Status',
        'status_active' => 'Active',
        'status_suspended' => 'Suspended',
        'status_inactive' => 'Inactive',
        'roles' => 'Roles',
        'roles_hint' => 'Roles determine what this account can do.',
        'role_not_allowed' => 'Only a super administrator can grant that role.',
        'role_missing' => 'One of the selected roles no longer exists.',
        'password' => 'Password',
        'password_hint' => 'Minimum 10 characters. Leave blank to keep the current password.',
        'locale' => 'Language',
        'last_login' => 'Last login',
    ],
];
