<?php

declare(strict_types=1);

namespace App\Modules\Students\Models;

use App\Modules\Platform\Models\File;
use App\Modules\Platform\Models\User;
use App\Modules\Students\Enums\DocumentType;
use Database\Factories\StudentDocumentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A document held for a student: a typed link to a stored file, an optional
 * expiry and who verified it.
 *
 * @property int $id
 * @property int $student_id
 * @property int $file_id
 * @property DocumentType $document_type
 * @property Carbon|null $expires_at
 * @property int|null $verified_by
 * @property File|null $file
 */
class StudentDocument extends Model
{
    /** @use HasFactory<StudentDocumentFactory> */
    use HasFactory;

    protected $table = 'student_documents';

    /** @var list<string> */
    protected $fillable = [
        'student_id',
        'file_id',
        'document_type',
        'expires_at',
        'verified_by',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'document_type' => DocumentType::class,
            'expires_at' => 'date',
        ];
    }

    /** @return BelongsTo<Student, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    /** @return BelongsTo<File, $this> */
    public function file(): BelongsTo
    {
        return $this->belongsTo(File::class);
    }

    /** @return BelongsTo<User, $this> */
    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    /**
     * Expiry is a calendar date, not a timestamp: a document expiring today is
     * still valid until the end of the day.
     */
    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->endOfDay()->isPast();
    }

    public function isVerified(): bool
    {
        return $this->verified_by !== null;
    }

    public static function newFactory(): StudentDocumentFactory
    {
        return StudentDocumentFactory::new();
    }
}
