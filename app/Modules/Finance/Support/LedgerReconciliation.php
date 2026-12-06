<?php

declare(strict_types=1);

namespace App\Modules\Finance\Support;

use App\Modules\Finance\Enums\InvoiceStatus;
use App\Modules\Finance\Enums\LedgerAccount;
use App\Modules\Finance\Models\Payment;
use App\Modules\Finance\Models\Refund;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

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

        // --- Ledger source totals per account ---
        $ledgerCredits = [];
        $ledgerDebits = [];

        foreach (LedgerAccount::cases() as $account) {
            $acct = $account->value;
            $query = DB::table('ledger_entries')
                ->where('account', $acct)
                ->whereBetween('entry_date', [$from->toDateString(), $to->toDateString()]);

            if ($branchId !== null) {
                // ledger_entries has no branch_id; scope via the source records.
                $paymentIds = Payment::where('branch_id', $branchId)->pluck('id')->all();
                $refundIds = Refund::where('branch_id', $branchId)->pluck('id')->all();

                $query->where(function ($q) use ($paymentIds, $refundIds) {
                    $q->where(function ($q) use ($paymentIds) {
                        $q->where('reference_type', Payment::class)
                            ->whereIn('reference_id', $paymentIds);
                    })->orWhere(function ($q) use ($refundIds) {
                        $q->where('reference_type', Refund::class)
                            ->whereIn('reference_id', $refundIds);
                    });
                });
            }

            $ledgerCredits[$acct] = (int) $query->sum('credit_paisa');
            $ledgerDebits[$acct] = (int) (clone $query)->sum('debit_paisa');
        }

        // --- Source-of-truth totals per account ---
        $sourceCredits = [];
        $sourceDebits = [];

        $paymentQuery = Payment::query()
            ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
            ->whereHas('invoice', fn ($q) => $q->whereNotIn('status', [InvoiceStatus::Paid->value, InvoiceStatus::Void->value]))
            ->whereHas('invoice', fn ($q) => $q->whereBetween('paid_at', [$from->toDateString(), $to->toDateString()]));

        $sourceCredits[LedgerAccount::FeeRevenue->value] = (int) $paymentQuery->sum('amount_paisa');

        $refundQuery = Refund::query()
            ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
            ->where('status', 'approved')
            ->whereNotNull('processed_at')
            ->whereBetween('processed_at', [$from->toDateString(), $to->toDateString()]);

        $sourceDebits[LedgerAccount::Refund->value] = (int) $refundQuery->sum('amount_paisa');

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
