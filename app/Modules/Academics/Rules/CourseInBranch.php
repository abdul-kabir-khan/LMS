<?php

declare(strict_types=1);

namespace App\Modules\Academics\Rules;

use App\Modules\Academics\Models\Course;
use App\Modules\Platform\Support\BranchContext;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * A fee structure may only price a course the actor's branch actually offers.
 *
 * The form's course select is already filtered, but a select's options are a
 * UI affordance: a crafted request can submit any id. This rule is the check
 * that holds regardless of what the browser sends.
 */
final class CourseInBranch implements ValidationRule
{
    public function __construct(private readonly ?int $branchId) {}

    public static function forCurrentContext(): self
    {
        $branchId = app(BranchContext::class)->id() ?? auth()->user()?->getAttribute('branch_id');

        return new self($branchId === null ? null : (int) $branchId);
    }

    /** For a super administrator, the branch is whatever they selected in the form. */
    public static function forBranch(?int $branchId): self
    {
        return new self($branchId);
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($this->branchId === null) {
            return;
        }

        $course = Course::withoutBranchScope(
            // @allow-cross-branch: validating that the submitted id really is in the actor's branch
            fn (): ?Course => Course::query()->find($value),
        );

        if (! $course instanceof Course) {
            return;
        }

        if ((int) $course->branch_id !== $this->branchId) {
            $fail(__('academics.fee_structure.course_not_in_branch'));
        }
    }
}
