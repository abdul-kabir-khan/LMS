<?php

declare(strict_types=1);

namespace App\Modules\Academics\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;

/**
 * Tracks individual student attendance for a timetable session.
 *
 * The `attendable` morph relation allows this model to track attendance
 * for different entity types (currently TimetableSession).
 *
 * @property int $id
 * @property string $attendable_type
 * @property int $attendable_id
 * @property bool $present
 * @property Carbon|null $checked_in_at
 * @property string|null $qr_token
 * @property Carbon|null $qr_expires_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Model|null $session
 */
final class Attendance extends Model
{
    protected $table = 'attendances';

    /** @var list<string> */
    protected $fillable = [
        'attendable_type',
        'attendable_id',
        'present',
        'checked_in_at',
        'qr_token',
        'qr_expires_at',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'present' => 'boolean',
            'checked_in_at' => 'datetime',
            'qr_expires_at' => 'datetime',
        ];
    }

    /** The record attendance was taken against (a timetable session today).
     *
     * @return MorphTo<Model, $this>
     */
    public function session(): MorphTo
    {
        return $this->morphTo('attendable', 'attendable_type', 'attendable_id');
    }

    /** Mark a student as present with QR check-in. */
    public function markPresent(?string $qrToken = null): void
    {
        $this->forceFill([
            'present' => true,
            'checked_in_at' => now(),
            'qr_token' => $qrToken,
            'qr_expires_at' => now()->addMinutes(15),
        ])->save();
    }

    /** Mark a student as absent. */
    public function markAbsent(): void
    {
        $this->forceFill([
            'present' => false,
            'checked_in_at' => null,
            'qr_token' => null,
            'qr_expires_at' => null,
        ])->save();
    }

    /** Check if the QR token is valid (exists and not expired). */
    public static function isValidQrToken(string $token): bool
    {
        return self::where('qr_token', $token)
            ->whereNotNull('qr_expires_at')
            ->where('qr_expires_at', '>', now())
            ->exists();
    }
}
