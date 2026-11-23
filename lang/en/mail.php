<?php

declare(strict_types=1);

return [
    'subject' => 'Your admission offer is ready',
    'greeting' => 'Hello :name,',
    'body' => 'You now have an offer for :course in :batch. Please visit your application status page to accept or decline it before it expires.',
    'action' => 'View application status',
    'salutation' => 'Thank you, Admissions',
    'course_unknown' => 'the course',
    'batch_unknown' => 'the batch',
    'offer_subject' => 'Your admission offer for :course is ready',
    'offer_body' => 'You now have an offer for :course in :batch. Please visit your application status page to accept or decline it before it expires.',
    'offer_action' => 'View application status',
    'offer_course_unknown' => 'the course',
    'offer_batch_unknown' => 'the batch',
    'application' => [
        'decision_subject' => 'Your application for :course has been decided',
        'decision_body' => 'Your application for :course is now marked as :status.',
        'decision_reason' => 'Reason: :reason',
    ],
    'accept_decline_subject' => 'Reply to your admission offer',
    'accept_decline_body' => 'Your offer for :course in :batch is pending. Please accept or decline it through the applicant portal.',
    'accept_decline_action' => 'Go to your application',
    'receipt' => [
        'subject' => 'Receipt #:number',
        'greeting' => 'Dear :name,',
        'body' => 'Your payment has been received. Please find your receipt attached.',
        'number' => 'Receipt number: :number',
    ],
];
