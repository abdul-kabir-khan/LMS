<?php

declare(strict_types=1);

namespace App\Modules\Students\Models;

use App\Modules\Platform\Concerns\BelongsToBranch;
use Database\Factories\GuardianFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A guardian is a person responsible for one or more students.
 *
 * @property int $id
 * @property int $branch_id
 * @property string $name
 * @property string $relationship
 * @property string|null $phone
 * @property string|null $email
 * @property string|null $cnic
 * @property string|null $occupation
 * @property StudentGuardian|null $pivot
 */
class Guardian extends Model
{
    /** @use HasFactory<GuardianFactory> */
    use BelongsToBranch, HasFactory, SoftDeletes;

    protected $table = 'guardians';

    /** @var list<string> */
    protected $fillable = [
        'branch_id',
        'name',
        'relationship',
        'phone',
        'email',
        'cnic',
        'occupation',
    ];

    /** @return BelongsToMany<Student, $this, StudentGuardian, 'pivot'> */
    public function students(): BelongsToMany
    {
        return $this->belongsToMany(Student::class, 'student_guardians')
            ->using(StudentGuardian::class)
            ->withPivot('is_primary')
            ->withTimestamps();
    }

    public static function newFactory(): GuardianFactory
    {
        return GuardianFactory::new();
    }
}
