<?php

declare(strict_types=1);

namespace App\Modules\Finance\Enums;

/**
 * Accounts of the append-only ledger (DATA_MODEL.md §3.5).
 *
 * A collected payment credits fee revenue. Refunds debit it; gateway fees are
 * deducted at settlement. Only the fee-revenue account is posted to in this slice.
 */
enum LedgerAccount: string
{
    case FeeRevenue = 'fee_revenue';
    case Refund = 'refund';
    case GatewayFee = 'gateway_fee';
}
