<?php

declare(strict_types=1);

namespace App\Modules\Platform\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Spatie\Permission\Models\Role;

/**
 * Rejects roles the actor may not grant.
 *
 * The user form hides institute-level roles from everyone but a super
 * administrator, but hiding is not a control: a tampered payload could still
 * post the super_admin role id, and the relationship select would attach it.
 * This rule checks the ids on the server, accepting either the whole array (one
 * rule on the field) or a single id (a rule applied per selected item).
 */
final class AssignableRoles implements ValidationRule
{
    /** @param  list<string>  $forbidden */
    public function __construct(private readonly array $forbidden) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $ids = is_array($value) ? $value : [$value];
        $ids = array_values(array_filter($ids, fn (mixed $id): bool => $id !== null && $id !== ''));

        if ($ids === []) {
            return;
        }

        $roleIds = array_map(static fn (mixed $id): int => (int) $id, $ids);

        $names = Role::query()
            ->whereIn('id', $roleIds)
            ->pluck('name')
            ->all();

        if (count($names) !== count(array_unique($roleIds))) {
            $fail(__('platform.user.role_missing'));

            return;
        }

        foreach ($names as $name) {
            if (in_array($name, $this->forbidden, true)) {
                $fail(__('platform.user.role_not_allowed'));

                return;
            }
        }
    }
}
