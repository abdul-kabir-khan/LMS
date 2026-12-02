<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Dead-job alerting (ADR-008)
    |--------------------------------------------------------------------------
    |
    | The Integration Issues screen is pull-only. `outbox:dead-report` runs
    | hourly and `GET /health/outbox-dead` answers on demand; both breach when a
    | branch has *more than* `dead_count_limit` dead rows, or when its oldest
    | dead row is older than `dead_age_minutes`.
    |
    | The count default is zero because a dead row is work that stopped and
    | needs a person — the same rule `/health` already uses. Raise it when a
    | known, accepted failure is being dismissed on a schedule rather than
    | fixed. The age default is an hour: a row spends at most ~25 hours in the
    | retry ladder before it dies, so an hour of being dead means nobody is
    | clearing the screen.
    |
    */

    'dead_count_limit' => (int) env('OUTBOX_DEAD_COUNT_LIMIT', 0),

    'dead_age_minutes' => (int) env('OUTBOX_DEAD_AGE_MINUTES', 60),

];
