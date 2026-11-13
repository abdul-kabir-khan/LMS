<?php

declare(strict_types=1);

namespace App\Modules\Academics\Models;

use App\Modules\Academics\Enums\CourseMode;
use App\Modules\Academics\Enums\SessionStatus;
use Database\Factories\TimetableSessionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A single dated slot in a batch timetable. Not branch-scoped itself: it is
 * reached through its batch, which carries the branch.
 *
 * @property int $id
 * @property int $batch_id
 * @property int $sequence
 * @property Carbon $date
 * @property string $starts_at
 * @property string $ends_at
 * @property string|null $room
 * @property CourseMode $mode
 * @property string|null $topic
 * @property SessionStatus $status
 */
class TimetableSession extends Model
{
    /** @use HasFactory<TimetableSessionFactory> */
    use HasFactory;

    protected $table = 'timetable_sessions';

    /** @var list<string> */
    protected $fillable = [
        'batch_id',
        'sequence',
        'date',
        'starts_at',
        'ends_at',
        'room',
        'mode',
        'topic',
        'status',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'sequence' => 'integer',
            'date' => 'date',
            'mode' => CourseMode::class,
            'status' => SessionStatus::class,
        ];
    }

    /** @return BelongsTo<Batch, $this> */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(Batch::class);
    }

    public static function newFactory(): TimetableSessionFactory
    {
        return TimetableSessionFactory::new();
    }
}
