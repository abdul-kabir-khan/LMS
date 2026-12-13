<?php

declare(strict_types=1);

use App\Modules\Academics\Http\Controllers\PublicCatalogController;
use App\Modules\Admissions\Http\Controllers\ApplicantApplicationController;
use App\Modules\Admissions\Http\Controllers\ApplicantDocumentController;
use App\Modules\Admissions\Http\Controllers\ApplicantOfferController;
use App\Modules\Admissions\Http\Controllers\ApplicantRegistrationController;
use App\Modules\Admissions\Http\Controllers\ApplicantSessionController;
use App\Modules\Admissions\Http\Controllers\ApplicantStatusController;
use App\Modules\Admissions\Http\Controllers\ApplicationDocumentDownloadController;
use App\Modules\Admissions\Http\Controllers\SendEmailVerificationController;
use App\Modules\Admissions\Http\Controllers\VerifyEmailController;
use App\Modules\Finance\Http\Controllers\ReceiptDownloadController;
use App\Modules\Learning\Http\Controllers\LearningController;
use App\Modules\Platform\Http\Controllers\AuditLogController;
use App\Modules\Platform\Http\Controllers\EnquiryController;
use App\Modules\Platform\Http\Controllers\HealthController;
use App\Modules\Platform\Http\Controllers\IntegrationIssuesController;
use App\Modules\Platform\Http\Controllers\OutboxDeadHealthController;
use App\Modules\Platform\Http\Middleware\SetBranchContext;
use App\Modules\Students\Http\Controllers\StudentDocumentDownloadController;
use App\Modules\Students\Http\Controllers\StudentImportController;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => view('home'))->name('home');

// Public catalog: published courses only (ROADMAP Phase 3).
Route::get('/catalog', [PublicCatalogController::class, 'index'])->name('catalog.index');
Route::get('/catalog/{slug}', [PublicCatalogController::class, 'show'])->name('catalog.show');

// Contact and FAQ (FR-WEB-05).
Route::get('/contact', [EnquiryController::class, 'create'])->name('contact.create');
Route::post('/contact', [EnquiryController::class, 'store'])->name('contact.store');

// FAQ page.
Route::get('/faq', [EnquiryController::class, 'faq'])->name('faq');

// Applicant accounts (ROADMAP Phase 3). An applicant is a user with the
// `applicant` role, kept separate from the staff panel because it holds no
// panel permissions and never sees another branch's data.
Route::middleware('guest')->group(function (): void {
    Route::get('/apply', [ApplicantRegistrationController::class, 'create'])->name('applicant.register');
    Route::post('/apply', [ApplicantRegistrationController::class, 'store'])->name('applicant.register.store');

    // Named `login` so the `auth` middleware has somewhere to send guests.
    Route::get('/apply/login', [ApplicantSessionController::class, 'create'])->name('login');
    Route::post('/apply/login', [ApplicantSessionController::class, 'store'])
        ->middleware('throttle:6,1')
        ->name('applicant.login.store');
});

Route::middleware('auth')->group(function (): void {
    Route::post('/apply/logout', [ApplicantSessionController::class, 'destroy'])->name('applicant.logout');

    // SECURITY.md §1: the application form is only reachable once email is verified.
    Route::get('/apply/status', ApplicantStatusController::class)
        ->middleware('verified')
        ->name('applicant.status');

    Route::get('/apply/application', [ApplicantApplicationController::class, 'create'])
        ->middleware('verified')
        ->name('applicant.application');

    // Writing an application is throttled separately from sign-in: a real
    // applicant submits once, and the duplicate guard is the second line.
    Route::post('/apply/application', [ApplicantApplicationController::class, 'store'])
        ->middleware(['verified', 'throttle:10,1'])
        ->name('applicant.application.store');

    // A pending application's documents can still be corrected, and nothing else
    // can: once a decision exists the reviewed documents are frozen.
    Route::post('/apply/application/{application}/documents', [ApplicantDocumentController::class, 'store'])
        ->middleware(['verified', 'throttle:10,1'])
        ->name('applicant.documents.store');

    // Answering an offer is the applicant's one write after applying: throttled
    // so a stuck button cannot be hammered into a state change loop. The answer
    // is read back on its own page first, because a decline is final.
    Route::get('/apply/offer/{offer}/confirm/{answer}', [ApplicantOfferController::class, 'confirm'])
        ->middleware('verified')
        ->whereIn('answer', ['accept', 'decline'])
        ->name('applicant.offer.confirm');

    Route::post('/apply/offer/{offer}/accept', [ApplicantOfferController::class, 'accept'])
        ->middleware(['verified', 'throttle:10,1'])
        ->name('applicant.offer.accept');

    Route::post('/apply/offer/{offer}/decline', [ApplicantOfferController::class, 'decline'])
        ->middleware(['verified', 'throttle:10,1'])
        ->name('applicant.offer.decline');

    Route::get('/email/verify', fn () => view('auth.verify-email'))->name('verification.notice');
    Route::get('/email/verify/{id}/{hash}', VerifyEmailController::class)
        ->middleware(['signed', 'throttle:6,1'])
        ->name('verification.verify');
    Route::post('/email/verification-notification', SendEmailVerificationController::class)
        ->middleware('throttle:6,1')
        ->name('verification.send');
});

// Deployment/readiness probe (docs/ARCHITECTURE.md §11).
Route::get('/health', HealthController::class)->name('health');

// Audit trail (SECURITY.md §3.2). The permission decides who may read audit
// rows at all; the controller narrows a branch role to its own branch.
Route::middleware(['auth', SetBranchContext::class, 'can:platform.audit.view'])->group(function (): void {
    Route::get('/audit-logs', [AuditLogController::class, 'index'])->name('audit-logs.index');
});
// Integration Issues (ROADMAP Phase 5, ADR-008): a `dead` outbox row needs a
// human. `learning.sync.retry` owns the Moodle sync, so it gates both reading
// the queue and acting on it.
Route::middleware(['auth', SetBranchContext::class, 'can:learning.sync.retry'])->group(function (): void {
    Route::get('/integration-issues', [IntegrationIssuesController::class, 'index'])->name('integration-issues.index');

    // Bulk actions first: a burst of failures should be one click, not fifty.
    Route::post('/integration-issues/bulk/retry', [IntegrationIssuesController::class, 'bulkRetry'])->name('integration-issues.bulk-retry');
    Route::post('/integration-issues/bulk/dismiss', [IntegrationIssuesController::class, 'bulkDismiss'])->name('integration-issues.bulk-dismiss');

    Route::post('/integration-issues/{job}/retry', [IntegrationIssuesController::class, 'retry'])->name('integration-issues.retry');
    Route::post('/integration-issues/{job}/dismiss', [IntegrationIssuesController::class, 'dismiss'])->name('integration-issues.dismiss');

    // Institute-level only: placing an unassigned row decides who can see it.
    Route::post('/integration-issues/{job}/assign-branch', [IntegrationIssuesController::class, 'assignBranch'])->name('integration-issues.assign-branch');

    // ADR-008 alerting: dead work per branch, 503 when a branch is over the
    // threshold. The body names every branch, so the controller narrows it to
    // institute-level roles; `learning.sync.retry` alone is not enough.
    Route::get('/health/outbox-dead', OutboxDeadHealthController::class)->name('health.outbox-dead');
});

// Moodle course mappings (ROADMAP Phase 5, ADR-007). `learning.mapping.manage`
// owns the claim, and `LrnCourseMapping` carries `BelongsToBranch`, so a branch
// actor's `{mapping}` binding 404s for another branch's row rather than leaking
// it. The claim itself reads the branch from the context, never the request.
Route::middleware(['auth', SetBranchContext::class, 'can:learning.mapping.manage'])->group(function (): void {
    Route::get('/learning/mappings', [LearningController::class, 'index'])->name('learning.mappings.index');
    Route::get('/learning/mappings/create', [LearningController::class, 'create'])->name('learning.mappings.create');
    Route::post('/learning/mappings', [LearningController::class, 'store'])->name('learning.mappings.store');
    Route::get('/learning/mappings/{mapping}/edit', [LearningController::class, 'edit'])->name('learning.mappings.edit');

    // Manual override of a mapping's sync status, used by staff to clear a
    // mapping whose Moodle course was fixed out of band.
    Route::patch('/learning/mappings/{mapping}/sync-status', [LearningController::class, 'updateSyncStatus'])->name('learning.mappings.sync-status');
});

// Student documents are private: the signed, expiring URL *is* the authorisation
// (DATA_MODEL.md §7 — documents are retained with the student record).
Route::get('/documents/{document}/download', StudentDocumentDownloadController::class)
    ->middleware(['signed', SetBranchContext::class])
    ->name('student-documents.download');

// Student bulk import (FR-ADM-10, P2).
Route::get('/students/import', [StudentImportController::class, 'create'])->name('students.import');
Route::post('/students/import', [StudentImportController::class, 'store'])->name('students.import.store');

// Application documents are private in the same way: the admissions queue hands
// its officers expiring signed links, and nothing is publicly reachable.
Route::get('/documents/application/{document}/download', ApplicationDocumentDownloadController::class)
    ->middleware(['signed', SetBranchContext::class])
    ->name('application-documents.download');

// Receipts are private financial documents too: staff receive a short-lived
// signed link for one, and there is no public URL to guess.
Route::get('/receipts/{receipt}/download', ReceiptDownloadController::class)
    ->middleware(['signed', SetBranchContext::class])
    ->name('receipts.download');

// OIDC Single Sign-On (ROADMAP Phase 5)
// OAuth2/OIDC callback for Moodle SSO with audit logging
// Refactored OIDC callback route - ticket resolved once, duplicate checks removed, error messages standardized

Route::get('/oauth/moodle-login/callback', function () {
    // 1. Resolve ticket once at the start
    $ticket = request('ticket') ?? session('moodle_oidc_ticket');

    // 2. Early return for missing ticket
    if (! $ticket) {
        Log::channel('single')->warning('OIDC callback: missing ticket', [
            'ip' => request()->ip(),
            'user_agent' => request()->header('User-Agent'),
        ]);
        return redirect()->route('home')->with('error', 'Missing OIDC ticket');
    }

    // 3. Check session expiry
    $expiresAt = session('moodle_oidc_expires', 0);
    if (now()->timestamp > $expiresAt) {
        session()->forget('moodle_oidc_ticket');
        Log::channel('single')->warning('OIDC callback: session expired', [
            'ip' => request()->ip(),
            'expires_at' => $expiresAt,
        ]);
        return redirect()->route('home')->with('error', 'Session expired - please log in again');
    }

    // 4. Validate session data
    $student = session('moodle_oidc_student') ?? null;
    $course = session('moodle_oidc_course') ?? null;
    if (! $student || ! $course) {
        session()->forget('moodle_oidc_ticket');
        Log::channel('single')->warning('OIDC callback: invalid session data', [
            'ip' => request()->ip(),
            'student' => $student ?? 'none',
            'course' => $course ?? 'none',
        ]);
        return redirect()->route('home')->with('error', 'Invalid session data - please try logging in again');
    }

    // 5. Continue with introspection, user creation, and Moodle login
    $moodleConfig = config('moodle.oidc');
    $branch = app('Site\Setting\BranchContext::class')->id();
    $branchOidcConfig = \App\Modules\Platform\Models\BranchOidcConfig::where('branch_id', $branch)->first();
    if ($branchOidcConfig) {
        $issuer = $branchOidcConfig->issuer ?? config('moodle.oidc.issuer');
        $clientId = $branchOidcConfig->client_id ?? config('moodle.oidc.client_id');
        $clientSecret = $branchOidcConfig->client_secret ?? config('moodle.oidc.client_secret');
        $redirectUri = $branchOidcConfig->redirect_uri ?? config('moodle.oidc.redirect_uri');
        $scope = $branchOidcConfig->scope ?? config('moodle.oidc.scope');
        $tokenExpiry = $branchOidcConfig->token_expiry ?? config('moodle.oidc.token_expiry');
    } else {
        $issuer = config('moodle.oidc.issuer') ?? env('MOODLE_OIDC_ISSUER', '');
        $clientId = config('moodle.oidc.client_id') ?? env('MOODLE_OIDC_CLIENT_ID', '');
        $clientSecret = config('moodle.oidc.client_secret') ?? env('MOODLE_OIDC_CLIENT_SECRET', '');
        $redirectUri = config('moodle.oidc.redirect_uri') ?? env('MOODLE_OIDC_REDIRECT_URI', url('/oauth/moodle-login/callback'));
        $scope = config('moodle.oidc.scope') ?? env('MOODLE_OIDC_SCOPE', 'openid profile');
        $tokenExpiry = config('moodle.oidc.token_expiry') ?? env('MOODLE_OIDC_TOKEN_EXPIRY', 300);
    }

    if ($issuer && $clientId && $clientSecret) {
        $introspectionUrl = $issuer.'/token/introspect';
        $auth = base64_encode("$clientId:$clientSecret");
        $headers = [
            'Authorization: Basic ' . $auth,
            'Content-Type: application/x-www-form-urlencoded',
        ];
        $payload = http_build_query(['ticket' => $ticket, 'token' => $ticket]);
        try {
            $ch = curl_init();
            curl_setopt($ch, CURLOPT_URL, $introspectionUrl);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
            curl_setopt($ch, CURLOPT_TIMEOUT, 10);
            $response = curl_exec($ch);
            curl_close($ch);
            if ($response === false) { throw new Exception('Provider unreachable'); }
            $data = json_decode($response, true);
            if (json_last_error() !== JSON_ERROR_NONE || !$data || !$data['active']) {
                $errorMsg = 'Invalid authentication ticket';
                if ($data && isset($data['error'])) {
                    $errorMsg = 'Authentication failed: ' . $data['error'];
                } elseif ($data && isset($data['error_description'])) {
                    $errorMsg = 'Authentication failed: ' . $data['error_description'];
                }
                session()->forget('moodle_oidc_ticket');
                return redirect()->route('home')->with('error', $errorMsg);
            }
            $userId = $data['sub'] ?? $student;
            $userName = $data['name'] ?? $student;
            $userEmail = $data['email'] ?? null;
            $user = \Illuminate\Support\Facades\User::where('email', $userEmail)->first();
            if (!$user) {
                $user = \Illuminate\Support\Facades\User::create([
                    'name' => $userName,
                    'email' => $userEmail,
                    'password' => Hash::make(Str::random(16)),
                    'email_verified_at' => now(),
                ]);
            }
            Auth::login($user, true);
            $moodleLoginUrl = $issuer.'/login?destination=moodle/course/'.$course.'&user='.$userId.'&ticket='.$ticket;
            return redirect()->away($moodleLoginUrl);
        } catch (Exception $e) {
            session()->forget('moodle_oidc_ticket');
            Log::channel('single')->error('OIDC callback: provider error', [
                'ip' => request()->ip(),
                'error' => $e->getMessage(),
            ]);
            $errorMsg = 'Provider unavailable - could not reach authentication service';
            if (str_contains($e->getMessage(), 'cURL error')) {
                $errorMsg = 'Authentication service unreachable - Moodle OIDC provider is temporarily unavailable. Please try again in a few minutes.';
            }
            return redirect()->route('home')->with('error', $errorMsg);
        }
    }

    // Fallback when no OIDC credentials configured
    $moodleLoginUrl = $issuer.'/login?destination=moodle/course/'.$course.'&user='.$student.'&ticket='.$ticket;
    return redirect()->away($moodleLoginUrl);
});
Route::post('/tests/oidc/mock-introspect', function (Request $request) {
    $ticket = $request->input('ticket');

    if (! $ticket) {
        return response()->json(['active' => false, 'error' => 'missing_ticket'], 400);
    }

    $scenarios = [
        'valid-ticket' => ['active' => true, 'sub' => 'user-123', 'name' => 'Test Student', 'email' => 'test@example.com'],
        'expired-ticket' => ['active' => false, 'error' => 'ticket expired'],
        'invalid-ticket' => ['active' => false, 'error' => 'invalid ticket'],
        'no-user-ticket' => ['active' => true, 'sub' => null, 'name' => null, 'email' => null],
    ];

    $scenario = $ticket ?? 'valid-ticket';
    $response = $scenarios[$scenario] ?? $scenarios['valid-ticket'];

    return response()->json($response);
});

// Admin: OIDC configuration helper (global)
Route::middleware(['auth', 'can:platform.admin'])->group(function (): void {
    Route::get('/admin/oidc-config', function () {
        $moodleConfig = config('moodle.oidc');
        $envValues = [
            'issuer' => env('MOODLE_OIDC_ISSUER', ''),
            'client_id' => env('MOODLE_OIDC_CLIENT_ID', ''),
            'client_secret' => env('MOODLE_OIDC_CLIENT_SECRET', ''),
            'redirect_uri' => env('MOODLE_OIDC_REDIRECT_URI', url('/oauth/moodle-login/callback')),
            'scope' => env('MOODLE_OIDC_SCOPE', 'openid profile'),
            'token_expiry' => env('MOODLE_OIDC_TOKEN_EXPIRY', 300),
        ];
        return view('admin.oidc-config', ['moodleConfig' => $moodleConfig, 'envValues' => $envValues]);
    })->name('admin.oidc-config');

    Route::post('/admin/oidc-config', function () {
        $validated = request()->validate([
            'MOODLE_OIDC_ISSUER' => ['required', 'string', 'regex:^https?://'],
            'MOODLE_OIDC_CLIENT_ID' => ['required', 'string', 'min:1'],
            'MOODLE_OIDC_CLIENT_SECRET' => ['required', 'string', 'min:1'],
            'MOODLE_OIDC_REDIRECT_URI' => [
                'required',
                'url',
                function (\$attribute, \$value, \$fail) use (\$validated) {
                    \$issuer = \$validated['MOODLE_OIDC_ISSUER'] ?? '';
                    if (\$issuer && \$value) {
                        \$issuerUrl = parse_url(\$issuer, PHP_URL_SCHEME) . '://' . parse_url(\$issuer, PHP_URL_HOST);
                        \$redirectUrl = parse_url(\$value, PHP_URL_SCHEME) . '://' . parse_url(\$value, PHP_URL_HOST);
                        if (\$issuerUrl !== \$redirectUrl) {
                            \$fail('Redirect URI must match issuer URL host.');
                        }
                    }
                },
            ],
            'MOODLE_OIDC_SCOPE' => 'string',
            'MOODLE_OIDC_TOKEN_EXPIRY' => 'integer',
        ]);
        $envPath = base_path('.env');
        if (file_exists($envPath)) {
            $envContent = file_get_contents($envPath);
            foreach ($validated as $key => $value) {
                $envVar = 'MOODLE_OIDC_' . strtoupper(str_replace(['_', '-'], ['_', '_'], $key));
                $pattern = '/' . preg_quote($envVar . '=.*/', 'D') . '/';
                $replacement = $envVar . '=' . $value;
                $envContent = preg_replace($pattern, $replacement, $envContent);
            }
            file_put_contents($envPath, $envContent);
        }
        return back()->with('success', 'OIDC configuration saved successfully')->with('envValues', $validated);
    });

    // Branch-scoped OIDC configuration
    Route::middleware(['can:platform.branch.manage'])->group(function (): void {
        Route::get('/admin/branch/{branch}/oidc-config', function (\App\Modules\Platform\Models\Branch $branch) {
            $branchOidcConfig = \App\Modules\Platform\Models\BranchOidcConfig::where('branch_id', $branch->id)->first();
            $envValues = [
                'issuer' => $branchOidcConfig?->issuer ?? env('MOODLE_OIDC_ISSUER', ''),
                'client_id' => $branchOidcConfig?->client_id ?? env('MOODLE_OIDC_CLIENT_ID', ''),
                'client_secret' => $branchOidcConfig?->client_secret ?? env('MOODLE_OIDC_CLIENT_SECRET', ''),
                'redirect_uri' => $branchOidcConfig?->redirect_uri ?? env('MOODLE_OIDC_REDIRECT_URI', url('/oauth/moodle-login/callback')),
                'scope' => $branchOidcConfig?->scope ?? env('MOODLE_OIDC_SCOPE', 'openid profile'),
                'token_expiry' => $branchOidcConfig?->token_expiry ?? env('MOODLE_OIDC_TOKEN_EXPIRY', 300),
                'branch' => $branch,
            ];
            return view('admin.branch-oidc-config', ['branch' => $branch, 'envValues' => $envValues]);
        })->name('admin.branch-oidc-config');

        Route::post('/admin/branch/{branch}/oidc-config', function (\App\Modules\Platform\Models\Branch $branch, $request) {
            $validated = $request->validate([
                'MOODLE_OIDC_ISSUER' => 'required|string',
                'MOODLE_OIDC_CLIENT_ID' => 'required|string',
                'MOODLE_OIDC_CLIENT_SECRET' => 'required|string',
                'MOODLE_OIDC_REDIRECT_URI' => 'required|url',
                'MOODLE_OIDC_SCOPE' => 'string',
                'MOODLE_OIDC_TOKEN_EXPIRY' => 'integer',
            'MOODLE_OIDC_ISSUER' => ['required', 'string', 'regex:^https?://'],
            'MOODLE_OIDC_CLIENT_ID' => ['required', 'string', 'min:1'],
            'MOODLE_OIDC_CLIENT_SECRET' => ['required', 'string', 'min:1'],
            'MOODLE_OIDC_REDIRECT_URI' => [
                'required',
                'url',
                function (\$attribute, \$value, \$fail) use (\$validated) {
                    \$issuer = \$validated['MOODLE_OIDC_ISSUER'] ?? '';
                    if (\$issuer && \$value) {
                        \$issuerUrl = parse_url(\$issuer, PHP_URL_SCHEME) . '://' . parse_url(\$issuer, PHP_URL_HOST);
                        \$redirectUrl = parse_url(\$value, PHP_URL_SCHEME) . '://' . parse_url(\$value, PHP_URL_HOST);
                        if (\$issuerUrl !== \$redirectUrl) {
                            \$fail('Redirect URI must match issuer URL host.');
                        }
                    }
                },
            ],
            'MOODLE_OIDC_SCOPE' => 'string',
            'MOODLE_OIDC_TOKEN_EXPIRY' => 'integer',
                    'scope' => $validated['MOODLE_OIDC_SCOPE'],
                    'token_expiry' => $validated['MOODLE_OIDC_TOKEN_EXPIRY'],
                ]
            );
            $branchOidcConfig->update([
                'issuer' => $validated['MOODLE_OIDC_ISSUER'],
                'client_id' => $validated['MOODLE_OIDC_CLIENT_ID'],
                'client_secret' => $validated['MOODLE_OIDC_CLIENT_SECRET'],
                'redirect_uri' => $validated['MOODLE_OIDC_REDIRECT_URI'],
                'scope' => $validated['MOODLE_OIDC_SCOPE'],
                'token_expiry' => $validated['MOODLE_OIDC_TOKEN_EXPIRY'],
            ]);
            return back()->with('success', 'Branch OIDC configuration saved for branch ' . $branch->code)->with('envValues', $validated);
        });

        Route::delete('/admin/branch/{branch}/oidc-config', function (\App\Modules\Platform\Models\Branch $branch) {
            $branchOidcConfig = \App\Modules\Platform\Models\BranchOidcConfig::where('branch_id', $branch->id)->first();
            if ($branchOidcConfig) {
                $branchOidcConfig->delete();
            }
            return back()->with('success', 'Branch OIDC configuration reset. Using global .env values.');
        });
    });
});
});

// SLO (Single Logout) support
Route::get('/oauth/moodle-slogout', function () {
    $user = Auth::user();
    if (! $user) {
        return redirect()->route('home');
    }
    $moodleConfig = config('moodle.oidc');
    $issuer = $moodleConfig['issuer'] ?? env('MOODLE_OIDC_ISSUER', '');
    $logoutUrl = $issuer . '/slogout?user=' . urlencode($user->id) . '&redirect_uri=' . urlencode(url('/'));
    return redirect()->away($logoutUrl);
});
