<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Academics module strings
|--------------------------------------------------------------------------
*/

return [
    'program' => [
        'label' => 'Program',
        'plural' => 'Programs',
        'code' => 'Code',
        'code_hint' => 'Short institute-wide identifier, e.g. IT.',
        'name' => 'Name',
        'description' => 'Description',
        'duration_months' => 'Duration (months)',
        'is_active' => 'Active',
        'is_active_hint' => 'Inactive programs stay on existing courses but cannot be chosen for new ones.',
        'courses_count' => 'Courses',
    ],

    'course' => [
        'label' => 'Course',
        'plural' => 'Courses',
        'program' => 'Program',
        'branch' => 'Branch',
        'code' => 'Course code',
        'code_hint' => 'Unique within the branch, e.g. DIT-101.',
        'name' => 'Name',
        'slug' => 'Public slug',
        'slug_hint' => 'Used in the public catalog URL. Generated from the name when left blank.',
        'level' => 'Level',
        'mode' => 'Delivery mode',
        'duration_weeks' => 'Duration (weeks)',
        'sessions_count' => 'Sessions',
        'syllabus' => 'Syllabus',
        'fee_total' => 'Total fee (PKR)',
        'fee_total_hint' => 'Entered in rupees; stored as integer paisa.',
        'is_published' => 'Published',
        'is_published_hint' => 'Only published courses appear in the public catalog.',
        'publish' => 'Publish',
        'unpublish' => 'Unpublish',
        'code_taken' => 'This course code is already used in this branch.',
        'slug_taken' => 'This slug is already used in this branch.',
    ],

    'mode' => [
        'online' => 'Online',
        'physical' => 'Physical',
        'hybrid' => 'Hybrid',
    ],

    'batch' => [
        'label' => 'Batch',
        'plural' => 'Batches',
        'code' => 'Batch code',
        'course' => 'Course',
        'start_date' => 'Start date',
        'end_date' => 'End date',
        'capacity' => 'Capacity',
        'mode' => 'Mode',
        'instructor' => 'Instructor',
        'room' => 'Room',
        'status' => 'Status',
        'sessions_count' => 'Sessions',
        'no_instructor' => 'Unassigned',
        'code_hint' => 'Unique within the branch, e.g. DIT-101-01.',
        'code_taken' => 'This batch code is already used in this branch.',
    ],

    'student' => [
        'label' => 'Student',
        'plural' => 'Students',
        'student_no' => 'Student no.',
        'student_no_hint' => 'Generated on save from the branch and year sequence.',
        'code_taken' => 'This student number is already used in this branch.',
        'branch_required' => 'A student needs a branch before it can be given a student number.',
        'first_name' => 'First name',
        'last_name' => 'Last name',
        'full_name' => 'Name',
        'dob' => 'Date of birth',
        'gender' => 'Gender',
        'phone' => 'Phone',
        'email' => 'Email',
        'cnic' => 'CNIC',
        'address' => 'Address',
        'status' => 'Status',
        'admitted_at' => 'Admitted on',
        'enrollments_count' => 'Enrollments',
        'identity' => 'Identity',
        'contact' => 'Contact',
        'invalid_transition' => 'A :from student cannot move to :to.',
    ],

    'student_status' => [
        'active' => 'Active',
        'on_hold' => 'On hold',
        'graduated' => 'Graduated',
        'withdrawn' => 'Withdrawn',
        'dismissed' => 'Dismissed',
    ],

    'gender' => [
        'male' => 'Male',
        'female' => 'Female',
        'other' => 'Other',
    ],

    'enrollment' => [
        'label' => 'Enrollment',
        'plural' => 'Enrollments',
        'student' => 'Student',
        'batch' => 'Batch',
        'enrolled_at' => 'Enrolled on',
        'status' => 'Status',
        'enroll' => 'Enroll student',
        'enroll_help' => 'Only active students from this branch who are not already in the batch are listed.',
        'enrolled' => ':name is enrolled.',
        'already_enrolled' => 'This student is already enrolled in this batch.',
        'cross_branch' => 'That student belongs to another branch.',
        'batch_full' => 'This batch has no free seats.',
        'batch_closed' => 'Enrollment is closed for a completed or cancelled batch.',
        'student_not_active' => 'Only an active student can be enrolled.',
        'seats_left' => 'Seats left',
        'unlimited' => 'Unlimited',
    ],

    'enrollment_status' => [
        'active' => 'Active',
        'completed' => 'Completed',
        'withdrawn' => 'Withdrawn',
        'cancelled' => 'Cancelled',
    ],

    'batch_status' => [
        'planned' => 'Planned',
        'active' => 'Active',
        'completed' => 'Completed',
        'cancelled' => 'Cancelled',
    ],

    'session_status' => [
        'scheduled' => 'Scheduled',
        'held' => 'Held',
        'cancelled' => 'Cancelled',
    ],

    'session' => [
        'label' => 'Timetable session',
        'plural' => 'Timetable',
        'sequence' => '#',
        'date' => 'Date',
        'starts_at' => 'Starts',
        'ends_at' => 'Ends',
        'room' => 'Room',
        'topic' => 'Topic',
        'status' => 'Status',
        'generate' => 'Generate sessions',
        'generate_help' => 'One session per week, repeated for the course\'s session count. Existing sessions are kept.',
        'first_date' => 'First session date',
        'start_time' => 'Start time',
        'duration' => 'Duration (minutes)',
        'generated' => '{1} :count session created|[2,*] :count sessions created',
        'none_created' => 'No sessions were created; the timetable is already complete.',
        'instructor_conflict' => 'The instructor already teaches a session at :time on :date.',
        'overlap' => 'This session overlaps another session of the same instructor.',
    ],

    'fee_structure' => [
        'label' => 'Fee structure',
        'plural' => 'Fee structures',
        'course' => 'Course',
        'version' => 'Version',
        'version_hint' => 'Versions are immutable: raise a new one instead of editing.',
        'total' => 'Total (PKR)',
        'components' => 'Components',
        'component_name' => 'Component',
        'component_amount' => 'Amount (PKR)',
        'effective_from' => 'Effective from',
        'mismatch' => 'The components add up to :sum, which does not match the total of :total.',
        'course_not_in_branch' => 'That course belongs to another branch and cannot be priced here.',
        'immutable' => 'Fee structures cannot be edited. Create a new version instead.',
    ],
];
