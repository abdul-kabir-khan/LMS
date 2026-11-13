<?php

declare(strict_types=1);

namespace App\Modules\Platform\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Str;

/**
 * SECURITY.md §1: reject a password containing the user's name or email local-part.
 *
 * Breach-list checking is not here yet: it needs a bundled list or a lookup, and
 * no synchronous third-party call may run inside a request (AI_DEVELOPMENT_RULES).
 */
final class NotPersonalPassword implements ValidationRule
{
    public function __construct(
        private readonly string $firstName,
        private readonly string $lastName,
        private readonly string $email,
    ) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || $value === '') {
            return;
        }

        $password = Str::lower($value);
        $tokens = [
            $this->firstName,
            $this->lastName,
            Str::before($this->email, '@'),
        ];

        foreach ($tokens as $token) {
            $token = Str::lower(trim($token));

            // Two-letter fragments would make almost every password invalid.
            if (Str::length($token) < 3) {
                continue;
            }

            if (str_contains($password, $token)) {
                $fail(__('ui.applicant.password_personal'));

                return;
            }
        }
    }
}
