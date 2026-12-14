<?php

declare(strict_types=1);

use App\Modules\Academics\Http\Controllers\CertificateController;
use App\Modules\Academics\Http\Controllers\CheckInController;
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
use App\Modules\Learning\Http\Controllers\LaunchCourseController;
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
Route::view('/about', 'about')->name('about');
Route::get('/verify/{serial}', [CertificateController::class, 'verify'])->whereUuid('serial')->middleware('throttle:60,1')->name('certificate.verify');
Route::match(['get', 'post'], '/apply/check-in/{session}', CheckInController::class)
    ->whereNumber('session')->middleware(['signed', 'auth', 'verified', SetBranchContext::class, 'throttle:20,1'])
    ->name('applicant.checkin');
Route::get('/apply/results/{enrollment}/{document}', [CertificateController::class, 'download'])
    ->whereIn('document', ['certificate', 'transcript'])->middleware(['auth', 'verified', 'signed', SetBranchContext::class])
    ->name('applicant.results.download');

// Public catalog: published courses only (ROADMAP Phase 3).
Route::get('/catalog', [PublicCatalogController::class, 'index'])->name('catalog.index');
Route::get('/catalog/{slug}', [PublicCatalogController::class, 'show'])->name('catalog.show');

// Contact and FAQ (FR-WEB-05).
Route::get('/contact', [EnquiryController::class, 'create'])->name('contact.create');
Route::post('/contact', [EnquiryController::class, 'store'])->middleware('throttle:10,1')->name('contact.store');

// FAQ page.
Route::get('/faq', [EnquiryController::class, 'faq'])->name('faq');

// Applicant accounts (ROADMAP Phase 3). An applicant is a user with the
// `applicant` role, kept separate from the staff panel because it holds no
// panel permissions and never sees another branch's data.
Route::middleware('guest')->group(function (): void {
    Route::get('/apply', [ApplicantRegistrationController::class, 'create'])->name('applicant.register');
    Route::post('/apply', [ApplicantRegistrationController::class, 'store'])->middleware('throttle:10,1')->name('applicant.register.store');

    // Named `login` so the `auth` middleware has somewhere to send guests.
    Route::get('/apply/login', [ApplicantSessionController::class, 'create'])->name('login');
    Route::post('/apply/login', [ApplicantSessionController::class, 'store'])
        ->middleware('throttle:6,1')
        ->name('applicant.login.store');
});

Route::middleware('auth')->group(function (): void {
    Route::post('/apply/logout', [ApplicantSessionController::class, 'destroy'])->name('applicant.logout');

    // SECURITY.md §1: the application form is only reachable once email is verified.
    Route::get('/apply/courses/{enrollment}', LaunchCourseController::class)
        ->whereNumber('enrollment')->middleware(['verified', SetBranchContext::class, 'throttle:30,1'])->name('applicant.learning');
    Route::get('/apply/status', ApplicantStatusController::class)
        ->middleware(['verified', SetBranchContext::class])
        ->name('applicant.status');
    Route::post('/apply/notices/{notice}/read', [ApplicantStatusController::class, 'read'])
        ->whereNumber('notice')->middleware(['verified', SetBranchContext::class])->name('applicant.notice.read');

    Route::get('/apply/receipts/{receipt}', ReceiptDownloadController::class)
        ->middleware(['verified', 'signed', SetBranchContext::class])
        ->name('applicant.receipts.download');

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
Route::middleware(['auth', SetBranchContext::class, 'can:students.student.create'])->group(function (): void {
    Route::get('/students/import', [StudentImportController::class, 'create'])->name('students.import');
    Route::post('/students/import', [StudentImportController::class, 'store'])->name('students.import.store');
});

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
