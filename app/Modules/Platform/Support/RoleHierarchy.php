<?php

declare(strict_types=1);

namespace App\Modules\Platform\Support;

use App\Modules\Platform\Models\User;

/**
 * The role-grant ceiling (SECURITY.md §3).
 *
 * A role may only be granted by someone whose own highest role ranks at least as
 * high. Ranks are declared here rather than derived from permissions because a
 * permission set says what an account can do, not how senior it is — a branch
 * admin and an owner may share `students.*` while only one may create another
 * branch admin.
 *
 * Equal ranks are grantable: a branch admin may appoint another branch admin, but
 * never an institute owner or a super administrator.
 */
final class RoleHierarchy
{
    /** @var array<string, int> */
    public const RANKS = [
        'super_admin' => 100,
        'institute_owner' => 90,
        'branch_admin' => 80,
        'admission_officer' => 60,
        'accountant' => 60,
        'course_coordinator' => 50,
        'support' => 40,
        'instructor' => 30,
        'student' => 10,
        'applicant' => 0,
    ];

    /** An unknown role ranks at the bottom, so nobody gains seniority by typo. */
    public static function rankOf(string $role): int
    {
        return self::RANKS[$role] ?? 0;
    }

    public function rankOfUser(User $user): int
    {
        $rank = -1;

        foreach ($user->getRoleNames() as $role) {
            $rank = max($rank, self::rankOf((string) $role));
        }

        return $rank;
    }

    public function canGrant(User $actor, string $role): bool
    {
        return self::rankOf($role) <= $this->rankOfUser($actor);
    }

    /** @return list<string> */
    public function grantableNames(User $actor): array
    {
        $ceiling = $this->rankOfUser($actor);

        return array_keys(array_filter(
            self::RANKS,
            static fn (int $rank): bool => $rank <= $ceiling,
        ));
    }
}
