<?php

declare(strict_types=1);

namespace App\Providers;

use App\Modules\Platform\Models\Branch;
use App\Modules\Platform\Models\User;
use App\Modules\Platform\Observers\AuditObserver;
use App\Modules\Platform\Policies\BranchPolicy;
use App\Modules\Platform\Policies\UserPolicy;
use App\Modules\Platform\Support\BranchContext;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(BranchContext::class);
    }

    public function boot(): void
    {
        if ($this->app->isProduction()) {
            URL::forceScheme('https');
        }

        $this->registerAuthorization();
        $this->registerAuditObservers();
        $this->registerRateLimiters();
    }

    /**
     * Module models live outside App\Models, so policy discovery cannot find
     * them; register them explicitly.
     */
    private function registerAuthorization(): void
    {
        Gate::policy(Branch::class, BranchPolicy::class);
        Gate::policy(User::class, UserPolicy::class);

        // Super administrators bypass ability checks; their actions are audited.
        Gate::before(function (User $user): ?bool {
            return $user->isSuperAdmin() ? true : null;
        });
    }

    private function registerAuditObservers(): void
    {
        $observer = AuditObserver::class;

        Branch::observe($observer);
        User::observe($observer);
    }

    /**
     * Login throttling keyed on identity *and* IP (SECURITY.md §1).
     */
    private function registerRateLimiters(): void
    {
        RateLimiter::for('login', function (Request $request): Limit {
            $email = (string) $request->input('email');

            return Limit::perMinute(5)->by(mb_strtolower($email).'|'.$request->ip());
        });

        RateLimiter::for('public-forms', function (Request $request): Limit {
            return Limit::perMinute(10)->by($request->ip());
        });
    }
}
