<?php

declare(strict_types=1);

namespace App\Modules\Learning\Http\Controllers;

use App\Modules\Academics\Models\Enrollment;
use App\Modules\Learning\Services\LearningService;
use App\Modules\Platform\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class LaunchCourseController
{
    public function __invoke(Request $request, Enrollment $enrollment, LearningService $learning, AuditLogger $audit): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->isActive() && $user->branch_id === $enrollment->branch_id && $enrollment->student?->user_id === $user->id, 404);
        $url = $learning->courseUrl($enrollment);
        abort_if($url === null, 404);
        $audit->log('learning.launched', $enrollment, [], [], $enrollment->branch_id);

        return redirect()->away($url)->header('Referrer-Policy', 'no-referrer')->header('Cache-Control', 'private, no-store');
    }
}
