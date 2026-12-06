<?php

declare(strict_types=1);

namespace App\Modules\Admissions\Jobs;

use Carbon\Carbon;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Purges old rejected applicant data older than the retention period.
 *
 * Retention: Application data of rejected applicants is retained for 2 years
 * (per DATA_MODEL.md), then purged to minimize PII exposure.
 *
 * This job never touches ledger, audit, or certificate rows.
 */
class PurgeRejectedApplicants implements ShouldQueue
{
    use Queueable, SerializesModels;

    /**
     * How long to retain rejected applicant data (years).
     * Per DATA_MODEL.md §2, application data of rejected applicants is retained
     * for 2 years from application date, then purged.
     */
    public const RETENTION_YEARS = 2;

    public function handle(): void
    {
        $retentionCutoff = Carbon::now()->subYears(self::RETENTION_YEARS);
        $purged = 0;
        $errors = 0;

        try {
            // Purge old rejected applicant records - only applicant-specific tables
            // Never touches: plt_audit_logs, fin_ledger_entries, issued certificates
            $purged = DB::table('applications')
                ->where('status', 'rejected')
                ->where('created_at', '<', $retentionCutoff)
                ->delete();

            // Purge old applicant documents that are past retention
            $docPurged = DB::table('applicant_documents')
                ->where('created_at', '<', $retentionCutoff)
                ->delete();

            $purged += $docPurged;

            Log::info('PurgeRejectedApplicants job completed', [
                'purged' => $purged,
                'cutoff' => $retentionCutoff->toDateString(),
            ]);
        } catch (\Throwable $e) {
            $errors++;
            Log::error('PurgeRejectedApplicants job failed', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
            throw $e; // Re-throw so the job can be retried
        }
    }
}
