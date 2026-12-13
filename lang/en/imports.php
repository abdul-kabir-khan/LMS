<?php

declare(strict_types=1);

return [
    'title' => 'Import students',
    'guide' => 'Choose a CSV with first_name, last_name and email. Optional columns include student_no, dob (YYYY-MM-DD), phone, cnic, gender and address. Each student will join branch :id. Limit 1,000 rows and 5 MB.',
    'header' => 'Include first_name, last_name and email once each in the header.',
    'limit' => 'Import up to 1,000 students at a time.',
    'invalid' => 'Row :row has missing or invalid details.',
    'duplicate' => 'Row :row matches an existing student number, email or CNIC.',
    'summary' => 'Added :created students and skipped :skipped rows.',
    'file' => 'Student CSV',
    'return' => 'Back to students',
    'confirm' => 'Add all valid student records in this CSV to your branch?',
];
