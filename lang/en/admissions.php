<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Admissions module copy
|--------------------------------------------------------------------------
*/

return [
    'application' => [
        'label' => 'Application',
        'plural' => 'Applications',
        'heading' => 'Apply for a course',
        'intro' => 'Choose the course you want to join and attach your documents. Admissions reviews your application and contacts you at the email address on your account.',
        'course' => 'Course',
        'choose_course' => 'Choose a course',
        'no_courses' => 'No courses are open for admission at your campus right now. Please check back soon.',
        'documents' => 'Documents',
        'documents_hint' => 'PDF, JPEG or PNG up to 5 MB each. Your files are private: only the admissions team can open them.',
        'optional' => 'Optional',
        'submit' => 'Submit application',
        'submitted' => 'Your application is submitted. Admissions will review it and update this page.',
        'course_unavailable' => 'That course is not open for admission at your campus.',
        'duplicate' => 'You already applied for this course in the last 24 hours. Please wait before applying again.',
        'upload_failed' => 'The file could not be stored. Please try again.',
        'status_heading' => 'Your application',
        'status_label' => 'Status',
        'submitted_on' => 'Submitted on',
        'not_submitted_yet' => 'Not submitted yet',
        'start_application' => 'Start your application',
        'applicant' => 'Applicant',
        'email' => 'Email',
        'phone' => 'Phone',
        'cnic' => 'CNIC or B-form',
        'city' => 'City',
        'email_verified' => 'Email verified',
        'course_section' => 'Course and status',
        'documents_section' => 'Documents',
        'documents_empty' => 'No documents attached.',
        'file' => 'File',
        'not_provided' => 'Not provided',
        'decision_section' => 'Decision',
        'decided_by' => 'Decided by',
        'decided_at' => 'Decided on',
        'reason' => 'Reason',
        'notes' => 'Notes',
    ],

    'decision' => [
        'action' => 'Record decision',
        'heading' => 'Record the admission decision',
        'description' => 'The applicant is emailed this decision and its reason. A decision cannot be changed later.',
        'decision' => 'Decision',
        'reason' => 'Reason code',
        'notes' => 'Notes for the applicant',
        'notes_hint' => 'Included in the email the applicant receives.',
        'recorded' => 'Decision recorded and the applicant notified.',
        'already_decided' => 'This application has already been decided.',
        'reason_mismatch' => 'That reason code does not fit the chosen decision.',
    ],

    'decision_outcome' => [
        'approved' => 'Approved',
        'rejected' => 'Not accepted',
    ],

    'decision_reason' => [
        'meets_requirements' => 'Meets the entry requirements',
        'documents_incomplete' => 'Documents incomplete or unreadable',
        'not_eligible' => 'Does not meet the entry requirements',
        'course_full' => 'Course is full',
        'duplicate_application' => 'Duplicate application',
    ],

    'decision_mail' => [
        'subject' => 'Your application for :course',
        'greeting' => 'Hello :name,',
        'outcome' => 'Your application for :course has been reviewed: :outcome.',
        'reason' => 'Reason: :reason.',
        'notes' => 'Admissions note: :notes',
        'action' => 'View your application',
        'salutation' => 'Thank you, Admissions',
        'unknown_course' => 'the course you applied for',
    ],

    'offer' => [
        'action' => 'Issue offer',
        'heading' => 'Offer a seat',
        'description' => 'The applicant is emailed the batch and the deadline. An unanswered offer releases its seat automatically.',
        'section' => 'Offer',
        'batch' => 'Batch',
        'batch_hint' => 'Only batches of this course with a seat left are offered.',
        'batch_unknown' => 'the batch',
        'starts_on' => 'Starts on',
        'expires_on' => 'Answer by',
        'seat' => 'Seat',
        'seat_held' => 'Held',
        'seat_released' => 'Released',
        'accepted_on' => 'Accepted on',
        'declined_on' => 'Declined on',
        'issued' => 'Offer issued and the applicant notified.',
        'not_approved' => 'Only an approved application can be offered a seat.',
        'already_offered' => 'This application has already been offered a seat.',
        'wrong_batch' => 'That batch does not belong to this course and campus.',
        'batch_closed' => 'That batch is no longer taking students.',
        'batch_full' => 'That batch has no seat left.',
        'applicant_heading' => 'Your offer',
        'applicant_intro' => 'You have been offered a seat. Accept it to confirm your place, or decline it to release the seat for someone else.',
        'accept' => 'Accept offer',
        'decline' => 'Decline offer',
        'accepted_note' => 'You accepted this offer. Admissions will be in touch about enrolment.',
        'declined_note' => 'You declined this offer.',
        'expired_note' => 'This offer expired before it was answered.',
        'answered' => 'Your answer has been recorded.',
        'already_answered' => 'This offer has already been answered.',
        'expired' => 'This offer has expired.',
    ],

    'offer_mail' => [
        'subject' => 'Your offer for :course',
        'greeting' => 'Hello :name,',
        'issued' => 'You have been offered a seat on :course.',
        'batch' => 'Batch: :batch.',
        'deadline' => 'Please accept or decline by :date.',
        'action' => 'Review your offer',
        'salutation' => 'Thank you, Admissions',
    ],

    'application_status' => [
        'draft' => 'Draft',
        'submitted' => 'Submitted',
        'under_review' => 'Under review',
        'approved' => 'Approved',
        'rejected' => 'Not accepted',
        'offer_issued' => 'Offer issued',
        'accepted' => 'Offer accepted',
        'declined' => 'Offer declined',
        'expired' => 'Offer expired',
        'converted' => 'Enrolled',
    ],

    'application_document_type' => [
        'photo' => 'Photograph',
        'cnic' => 'CNIC or B-form',
        'transcript' => 'Last transcript',
    ],
];
