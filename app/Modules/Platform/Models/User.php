<?php

declare(strict_types=1);

namespace App\Modules\Platform\Models;

use App\Modules\Platform\Concerns\BelongsToBranch;
use Database\Factories\UserFactory;
use Filament\Auth\MultiFactor\App\Concerns\InteractsWithAppAuthentication;
use Filament\Auth\MultiFactor\App\Concerns\InteractsWithAppAuthenticationRecovery;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthentication;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthenticationRecovery;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\Permission\Traits\HasRoles;

/**
 * @property int $id
 * @property int|null $branch_id
 * @property string $name
 * @property string $email
 * @property string $status
 * @property string $locale
 */
class User extends Authenticatable implements FilamentUser, HasAppAuthentication, HasAppAuthenticationRecovery, MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use BelongsToBranch, HasFactory, HasRoles, InteractsWithAppAuthentication, InteractsWithAppAuthenticationRecovery, Notifiable;

    /**
     * Roles that act on the whole institute rather than one branch. Only a super
     * administrator may grant them, otherwise a branch admin could escalate.
     */
    public const INSTITUTE_LEVEL_ROLES = [
        'super_admin',
        'institute_owner',
    ];

    /** Roles that may enter the administration panel. */
    public const STAFF_ROLES = [
        'super_admin',
        'institute_owner',
        'branch_admin',
        'admission_officer',
        'accountant',
        'course_coordinator',
        'support',
    ];

    protected $fillable = [
        'branch_id',
        'name',
        'email',
        'password',
        'status',
        'locale',
        'timezone',
        'last_login_at',
        'email_verified_at',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function isSuperAdmin(): bool
    {
        return $this->hasRole('super_admin');
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    public function canAccessPanel(Panel $panel): bool
    {
        if ($panel->getId() === 'teaching') {
            return $this->isActive() && $this->can('academics.attendance.mark')
                && ($this->isSuperAdmin() || $this->branch?->is_active === true);
        }

        return $this->isActive() && $this->hasAnyRole(self::STAFF_ROLES);
    }

    public static function newFactory(): UserFactory
    {
        return UserFactory::new();
    }
}
