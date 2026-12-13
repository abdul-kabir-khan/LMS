<?php

declare(strict_types=1);

namespace App\Modules\Finance\Support;

use App\Modules\Finance\Enums\LedgerAccount;
use App\Modules\Finance\Services\FinanceService;
use Carbon\Carbon;

/**
 * Reconciles the append-only ledger against authoritative source records
 * (payments that post fee_revenue, refunds that post refund entries).
 *
 * Phase 4 exit criterion: for any date range / branch filter, ledger totals
 * must equal the sum of recorded payments minus approved refunds. A non-zero
 * variance means a refund was approved but never posted to the ledger, or a
 * payment was recorded but the ledger entry is missing — surface now rather
 * than in audit.
 */
final class LedgerReconciliation
{
    /**
     * @return array{as_of:string,to:string,branch_id:?string,ledger_credits:array<string,int>,ledger_debits:array<string,int>,source_credits:array<string,int>,source_debits:array<string,int>,variances:list<array{account:string,ledger_credit_paisa:int,source_credit_paisa:int,credit_variance_paisa:int,ledger_debit_paisa:int,source_debit_paisa:int,debit_variance_paisa:int}>,any_variance:bool}
     */
    public static function reconcile(?string $branchId = null, ?Carbon $from = null, ?Carbon $to = null): array
    {
        $from ??= now()->startOfMonth();
        $to ??= now();

        // Match the staff report's branch scope, dates and source transactions.
        $report = app(FinanceService::class)->ledgerReport($from, $to, $branchId === null ? null : (int) $branchId);
        $ledgerCredits = [];
        $ledgerDebits = [];
        foreach ($report['accounts'] as $account => $totals) {
            $ledgerCredits[$account] = $totals['credit'];
            $ledgerDebits[$account] = $totals['debit'];
        }

        // One receipt credits revenue. Each approved refund debits revenue
        // and credits the refund account, so both legs must be present.
        $sourceCredits = [
            LedgerAccount::FeeRevenue->value => $report['collections'],
            LedgerAccount::Refund->value => $report['refunds'],
        ];
        $sourceDebits = [LedgerAccount::FeeRevenue->value => $report['refunds']];

        // --- Variance ---
        $variances = [];
        $anyVariance = false;

        foreach (LedgerAccount::cases() as $account) {
            $acct = $account->value;
            $lc = $ledgerCredits[$acct] ?? 0;
            $ld = $ledgerDebits[$acct] ?? 0;
            $sc = $sourceCredits[$acct] ?? 0;
            $sd = $sourceDebits[$acct] ?? 0;

            $cv = $lc - $sc; // credit variance: ledger - source
            $dv = $ld - $sd; // debit variance: ledger - source

            if ($cv !== 0 || $dv !== 0) {
                $anyVariance = true;
                $variances[] = [
                    'account' => $acct,
                    'ledger_credit_paisa' => $lc,
                    'source_credit_paisa' => $sc,
                    'credit_variance_paisa' => $cv,
                    'ledger_debit_paisa' => $ld,
                    'source_debit_paisa' => $sd,
                    'debit_variance_paisa' => $dv,
                ];
            }
        }

        return [
            'as_of' => $from->toDateString(),
            'to' => $to->toDateString(),
            'branch_id' => $branchId,
            'ledger_credits' => $ledgerCredits,
            'ledger_debits' => $ledgerDebits,
            'source_credits' => $sourceCredits,
            'source_debits' => $sourceDebits,
            'variances' => $variances,
            'any_variance' => $anyVariance,
        ];
    }
}
