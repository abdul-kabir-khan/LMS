<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Learning / LMS module strings
|--------------------------------------------------------------------------
*/

return [
    'mapping' => [
        'branch_not_own' => 'A mapping can only be claimed for your own branch.',
        'course_not_in_branch' => 'That fee structure prices a course in another branch, so it cannot be mapped here.',

        // Claim validation.
        'branch_required' => 'Branch is required',
        'branch_not_found' => 'Selected branch does not exist',
        'fee_structure_not_found' => 'Selected fee structure does not exist',

        // Column headers and the matching detail labels.
        'branch' => 'Branch',
        'moodle_course' => 'Moodle course',
        'fee_structure' => 'Fee structure',
        'sync_status' => 'Sync status',
        'last_sync' => 'Last sync',
        'actions' => 'Actions',
        'edit' => 'Edit',

        // Sync status labels (used in mapping index table).
        'sync_pending' => 'Pending',
        'sync_succeeded' => 'Succeeded',
        'sync_failed' => 'Failed',",

        // Index.
        'index_title' => 'Moodle course mappings',
        'new' => 'New mapping',
        'empty' => 'No course mappings yet.',

        // Create.
        'create_title' => 'New Moodle course mapping',
        'branch_id' => 'Branch ID',
        'moodle_course_id' => 'Moodle course ID',
        'moodle_category_code' => 'Moodle category code',
        'fee_structure_id' => 'Fee structure ID',
        'claim' => 'Claim mapping',
        'claimed' => 'Course mapping claimed successfully.',

        // Edit.
        'edit_title' => 'Course mapping :course',
        'reason' => 'Reason (when failed)',
        'update_status' => 'Update status',
        'status_updated' => 'Sync status updated.',

        // Update status.
        'sync_status_update' => 'Update sync status',
        'sync_status_update_confirm' => 'Are you sure you want to update the sync status?',
    ],

    // Where a student or an enrolment stands with Moodle.
    'sync' => [
        'title' => 'Moodle',
        'state' => [
            'synced' => 'Synced',
            'pending' => 'Not pushed yet',
            'not_provisioned' => 'No Moodle account',
            'not_mapped' => 'Course not mapped',
            'revoked' => 'Access removed',
        ],
        'student_detail' => 'Moodle user :id',
        'no_account' => 'No Moodle account yet',
        'not_pushed' => 'No confirmed push yet',
        'awaiting_progress' => 'No progress pulled yet',
        'progress' => ':percent% complete · grade :grade',
        'progress_untracked' => 'Completion not tracked',
        'grade_ungraded' => 'not graded',
        'last_access' => 'last access :date',
    ],
];
