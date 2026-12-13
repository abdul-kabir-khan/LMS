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
        'catalog' => 'Courses',
        'apply' => 'Apply',
        'status' => 'System status',
        'integration_issues' => 'Integration issues',
        'audit' => 'Audit log',
        'action' => 'Action',
        'portal' => 'Staff portal',
    ],

    'footer' => [
        'locale_notice' => 'English · Urdu and Pashto planned',
    ],

    'applicant' => [
        'title' => 'Create your account',
        'eyebrow' => 'Admissions',
        'heading' => 'Create your applicant account',
        'intro' => 'Your account keeps your application safe if you close the browser. We will email you a link to confirm the address before you can apply.',
        'first_name' => 'First name',
        'last_name' => 'Last name',
        'email' => 'Email address',
        'phone' => 'Phone number',
        'dob' => 'Date of birth',
        'gender' => 'Gender',
        'gender_male' => 'Male',
        'gender_female' => 'Female',
        'gender_other' => 'Other',
        'prefer_not_to_say' => 'Prefer not to say',
        'cnic' => 'CNIC number',
        'city' => 'City',
        'password' => 'Password',
        'password_confirmation' => 'Confirm password',
        'password_hint' => 'At least 10 characters, and not your name or email address.',
        'password_personal' => 'The password must not contain your name or email address.',
        'terms' => 'I agree to the institute’s admission terms and privacy notice.',
        'submit' => 'Create account',
        'have_account' => 'Already registered?',
        'no_account' => 'Do not have an account yet?',
        'create_account' => 'Create one',
        'sign_in' => 'Sign in',
        'sign_out' => 'Sign out',
        'remember' => 'Keep me signed in',
        'invalid_credentials' => 'These details do not match an account.',
        'registered' => 'Your account is ready. Please confirm your email address to continue.',
        'verified' => 'Your email address is confirmed.',
        'verification_sent' => 'A new confirmation link is on its way.',
        'verification' => 'Email status',
        'login_heading' => 'Applicant sign in',
        'login_intro' => 'Sign in to continue an application you have already started.',
        'verify_heading' => 'Confirm your email address',
        'verify_intro' => 'We sent a confirmation link to :email. Open it to finish setting up your account.',
        'resend' => 'Send a new link',
        'status_heading' => 'Your application',
        'status_intro' => 'Welcome, :name. This page keeps your admission in one place.',
        'application_heading' => 'Application form',
        'application_intro' => 'Choose a course, attach your documents and submit the form for review.',
        'browse_catalog' => 'Browse courses while you wait',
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
        'apply' => 'Apply for this course',
        'weeks' => '{1} :count week|[2,*] :count weeks',
        'sessions_count' => '{1} :count session|[2,*] :count sessions',
    ],

    'home' => [
        'title' => 'Home',
        'eyebrow' => 'Computer training',
        'heading' => 'Find your next computer course',
        'intro' => 'Explore online and classroom courses, compare fees and apply for a place. You can return to your account to check your application and respond to an offer.',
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
            'enquiry_sent' => 'Thank you :name, your enquiry has been sent!',
            'faqs' => 'FAQs',
            'contact_us' => 'Contact Us',
            'subject' => 'Subject',
            'message' => 'Message',
            'send_enquiry' => 'Send Enquiry',
            'cancel' => 'Cancel',

        ],
        '503' => [
            'title' => 'The platform is temporarily unavailable',
            'message' => 'We are performing maintenance or recovering from an incident. Please check back shortly.',
        ],
    ],
];
