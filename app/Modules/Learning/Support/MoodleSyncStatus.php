<?php

declare(strict_types=1);

namespace App\Modules\Learning\Support;

use App\Modules\Learning\Enums\LrnSyncState;
use Carbon\CarbonInterface;

/**
 * One read-only answer to "where does this stand with Moodle?".
 *
 * It carries the facts a staff member needs to decide what to do next — the
 * state, the Moodle ids, when the push was confirmed, and the newest progress
 * reading — and nothing about how it is displayed.
 */
final readonly class MoodleSyncStatus
{
    public function __construct(
        public LrnSyncState $state,
        public ?int $moodleUserId = null,
        public ?int $moodleCourseId = null,
        public ?CarbonInterface $pushedAt = null,
        public ?CarbonInterface $capturedAt = null,
        public ?int $completionPercent = null,
        public ?float $courseGrade = null,
        public ?CarbonInterface $lastAccessAt = null,
    ) {}
}
