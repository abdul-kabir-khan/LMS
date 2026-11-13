<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Shell, home and error strings
|--------------------------------------------------------------------------
|
| UI copy lives here (ADR-015). Nothing user-facing is hardcoded in Blade.
|
*/

return [
    'nav' => [
        'skip' => 'Skip to content',
        'primary' => 'Primary',
        'status' => 'System status',
        'portal' => 'Staff portal',
    ],

    'footer' => [
        'locale_notice' => 'English · Urdu and Pashto planned',
    ],

    'catalog' => [
        'title' => 'Courses',
        'eyebrow' => 'Course catalog',
        'heading' => 'Courses open for admission',
        'intro' => 'Published courses at :branch with their fee, duration and weekly commitment.',
        'empty' => 'No courses are published yet. Please check back soon.',
        'view' => 'View course',
        'back' => 'All courses',
        'fee' => 'Course fee',
        'duration' => 'Duration',
        'sessions' => 'Sessions',
        'mode' => 'Delivery',
        'level' => 'Level',
        'syllabus' => 'Syllabus',
        'no_syllabus' => 'The syllabus for this course is being finalised.',
        'weeks' => '{1} :count week|[2,*] :count weeks',
        'sessions_count' => '{1} :count session|[2,*] :count sessions',
    ],

    'home' => [
        'title' => 'Home',
        'eyebrow' => 'Institute Management System',
        'heading' => 'One platform for admissions, academics and finance.',
        'intro' => 'The institute platform brings applications, enrolment, fees, attendance, examinations and learning together, while Moodle handles course delivery.',
        'browse_courses' => 'Browse courses',
        'staff_login' => 'Open staff portal',
        'health' => 'View system status',
        'status_heading' => 'What is available',
        'staff_portal' => 'Staff portal',
        'staff_portal_state' => 'Live — branches, staff accounts and audit log',
        'student_portal' => 'Student portal',
        'student_portal_state' => 'In development',
        'public_site' => 'Course catalog and online admissions',
        'public_site_state' => 'In development',
    ],

    'errors' => [
        'back_home' => 'Back to home',
        'status_page' => 'System status',

        '403' => [
            'title' => 'You do not have access to this page',
            'message' => 'Your account does not hold the permission required for this action. If you believe this is a mistake, contact your branch administrator.',
        ],
        '404' => [
            'title' => 'Page not found',
            'message' => 'The page you requested does not exist, or it belongs to a record you cannot access.',
        ],
        '419' => [
            'title' => 'Your session has expired',
            'message' => 'For your security, the form timed out. Go back, reload the page and try again.',
        ],
        '429' => [
            'title' => 'Too many requests',
            'message' => 'You have made too many attempts in a short period. Wait a minute before trying again.',
        ],
        '500' => [
            'title' => 'Something went wrong',
            'message' => 'The problem has been logged. Please try again, and contact support if it keeps happening.',
        ],
        '503' => [
            'title' => 'The platform is temporarily unavailable',
            'message' => 'We are performing maintenance or recovering from an incident. Please check back shortly.',
        ],
    ],
];
