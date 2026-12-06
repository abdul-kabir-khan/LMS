<?php

declare(strict_types=1);

namespace App\Modules\Academics\Models;

use App\Modules\Students\Models\Student;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Represents a certificate issued to a student.
 *
 * Stores certificate metadata including serial number, template version,
 * issue date, and verification status. A certificate can be revoked and
 * re-issued; revocation invalidates the public verification link.
 *
 * @property int $id
 * @property int $student_id
 * @property int|null $exam_id
 * @property string $serial_number
 * @property string $template_version
 * @property Carbon $issued_at
 * @property Carbon|null $revoked_at
 * @property string $verification_code
 */
final class Certificate extends Model
{
    protected $table = 'certificates';

    protected $fillable = [
        'student_id',
        'exam_id',
        'serial_number',
        'template_version',
        'issued_at',
        'revoked_at',
        'verification_code',
    ];

    protected $casts = [
        'issued_at' => 'datetime',
        'revoked_at' => 'datetime',
    ];

    /** @return BelongsTo<Student, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    /** @return BelongsTo<Exam, $this> */
    public function exam(): BelongsTo
    {
        return $this->belongsTo(Exam::class);
    }

    /** Check if the certificate is currently valid (not revoked). */
    public function isValid(): bool
    {
        return $this->revoked_at === null;
    }

    /** Check if the verification code matches. */
    public static function verifyCode(string $code): bool
    {
        return self::where('verification_code', $code)
            ->where('revoked_at', null)
            ->exists();
    }
}
