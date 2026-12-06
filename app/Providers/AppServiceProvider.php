<?php

declare(strict_types=1);

namespace App\Providers;

use App\Modules\Academics\Models\Batch;
use App\Modules\Academics\Models\Course;
use App\Modules\Academics\Models\Enrollment;
use App\Modules\Academics\Models\FeeStructure;
use App\Modules\Academics\Models\Program;
use App\Modules\Academics\Models\TimetableSession;
use App\Modules\Academics\Policies\BatchPolicy;
use App\Modules\Academics\Policies\CoursePolicy;
use App\Modules\Academics\Policies\EnrollmentPolicy;
use App\Modules\Academics\Policies\FeeStructurePolicy;
use App\Modules\Academics\Policies\ProgramPolicy;
use App\Modules\Academics\Policies\TimetableSessionPolicy;
use App\Modules\Admissions\Models\AdmissionDecision;
use App\Modules\Admissions\Models\Application;
use App\Modules\Admissions\Policies\ApplicationPolicy;
use App\Modules\Finance\Gateways\FakePaymentGateway;
use App\Modules\Finance\Gateways\PaymentGateway;
use App\Modules\Finance\Gateways\SafepayGateway;
use App\Modules\Finance\Models\Discount;
use App\Modules\Finance\Models\FeeAssignment;
use App\Modules\Finance\Models\Invoice;
use App\Modules\Finance\Models\InvoiceLine;
use App\Modules\Finance\Models\Payment;
use App\Modules\Finance\Models\Receipt;
use App\Modules\Finance\Policies\DiscountPolicy;
use App\Modules\Finance\Policies\InvoicePolicy;
use App\Modules\Finance\Policies\ReceiptPolicy;
use App\Modules\Learning\Moodle\HttpMoodleWebService;
use App\Modules\Learning\Moodle\MoodleWebService;
use App\Modules\Learning\Observers\EnrollmentMoodleObserver;
use App\Modules\Learning\Observers\StudentMoodleObserver;
use App\Modules\Platform\Models\Branch;
use App\Modules\Platform\Models\Outbox;
use App\Modules\Platform\Models\User;
use App\Modules\Platform\Observers\AuditObserver;
use App\Modules\Platform\Policies\BranchPolicy;
use App\Modules\Platform\Policies\OutboxPolicy;
use App\Modules\Platform\Policies\UserPolicy;
use App\Modules\Platform\Services\Settings;
use App\Modules\Platform\Support\BranchContext;
use App\Modules\Students\Models\Guardian;
use App\Modules\Students\Models\Student;
use App\Modules\Students\Models\StudentDocument;
use App\Modules\Students\Policies\GuardianPolicy;
use App\Modules\Students\Policies\StudentDocumentPolicy;
use App\Modules\Students\Policies\StudentPolicy;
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
        $this->app->singleton(Settings::class);

        // The provider is chosen by configuration, never by application code
        // (ADR-013). Unknown drivers fail loudly instead of silently accepting
        // unverified callbacks.
        $this->app->bind(PaymentGateway::class, function (): PaymentGateway {
            $driver = (string) config('finance.gateway.driver');

            return match ($driver) {
                'fake' => new FakePaymentGateway((string) config('finance.gateway.fake.secret')),
                'safepay' => new SafepayGateway(
                    (string) config('finance.gateway.safepay.webhook_secret'),
                    (int) config('finance.gateway.safepay.tolerance_seconds'),
                ),
                default => throw new \RuntimeException("Unsupported payment gateway driver [{$driver}]."),
            };
        });

        // Moodle is reached through one client (ADR-007), so callers ask for the
        // interface and never for HTTP.
        $this->app->bind(MoodleWebService::class, HttpMoodleWebService::class);
    }

    public function boot(): void
    {
        if ($this->app->isProduction()) {
            URL::forceScheme('https');
        }

        $this->registerAuthorization();
        $this->registerAuditObservers();
        $this->registerMoodleObservers();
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

        Gate::policy(Program::class, ProgramPolicy::class);
        Gate::policy(Course::class, CoursePolicy::class);
        Gate::policy(FeeStructure::class, FeeStructurePolicy::class);
        Gate::policy(Batch::class, BatchPolicy::class);
        Gate::policy(TimetableSession::class, TimetableSessionPolicy::class);
        Gate::policy(Enrollment::class, EnrollmentPolicy::class);
        Gate::policy(Outbox::class, OutboxPolicy::class);
        Gate::policy(Student::class, StudentPolicy::class);
        Gate::policy(Guardian::class, GuardianPolicy::class);
        Gate::policy(StudentDocument::class, StudentDocumentPolicy::class);
        Gate::policy(Application::class, ApplicationPolicy::class);

        Gate::policy(Invoice::class, InvoicePolicy::class);
        Gate::policy(Discount::class, DiscountPolicy::class);
        Gate::policy(Receipt::class, ReceiptPolicy::class);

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

        // Catalog and price changes are audited: they decide what students are charged.
        Program::observe($observer);
        Course::observe($observer);
        FeeStructure::observe($observer);
        Batch::observe($observer);
        TimetableSession::observe($observer);

        // Admissions decisions are privileged staff actions and are quoted back
        // to applicants; the status change and the decision row are both audited.
        Application::observe($observer);
        AdmissionDecision::observe($observer);

        // Roster and student changes decide eligibility for certificates and fees.
        Enrollment::observe($observer);
        Student::observe($observer);
        Guardian::observe($observer);
        StudentDocument::observe($observer);

        // Money history: the fee snapshot, discounts and every invoice change must
        // be traceable to an actor and a before/after diff.
        FeeAssignment::observe($observer);
        Discount::observe($observer);
        Invoice::observe($observer);
        InvoiceLine::observe($observer);
        Payment::observe($observer);
        Receipt::observe($observer);
    }

    /**
     * Moodle access follows the roster (ADR-008).
     *
     * The panel writes status columns directly, so these hooks — not a service
     * call — are what every enrolment and student change passes through. Each
     * queues an outbox row; nothing here calls Moodle in-request.
     */
    private function registerMoodleObservers(): void
    {
        Enrollment::observe(EnrollmentMoodleObserver::class);
        Student::observe(StudentMoodleObserver::class);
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
