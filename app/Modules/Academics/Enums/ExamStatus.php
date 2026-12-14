<?php

declare(strict_types=1);

namespace App\Modules\Academics\Enums;

/** Lifecycle of an exam: drafted, sat, then results published. */
enum ExamStatus: string
{
    case Draft = 'draft';
    case Submitted = 'submitted';
    case Published = 'published';
}
