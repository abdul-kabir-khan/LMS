<?php

declare(strict_types=1);

namespace App\Modules\Admissions\Models;

use App\Modules\Platform\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * The person behind an application (DATA_MODEL.md §3.2).
 *
 * An applicant is a normal user with the `applicant` role plus this profile; the
 * account exists so an application can be tracked after the browser is closed.
 * Applications themselves arrive in the next slice.
 *
 * @property int $id
 * @property int $user_id
 * @property string $first_name
 * @property string $last_name
 * @property Carbon|null $dob
 * @property string|null $gender
 * @property string $phone
 * @property string|null $cnic
 * @property string|null $city
 * @property string|null $address
 */
class Applicant extends Model
{
    protected $table = 'applicants';

    /** @var list<string> */
    protected $fillable = [
        'user_id',
        'first_name',
        'last_name',
        'dob',
        'gender',
        'phone',
        'cnic',
        'city',
        'address',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'dob' => 'date',
        ];
    }

    public function fullName(): string
    {
        return trim($this->first_name.' '.$this->last_name);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
