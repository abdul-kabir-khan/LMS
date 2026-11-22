<?php

declare(strict_types=1);

namespace App\Modules\Finance\Enums;

/**
 * What a provider says happened to a transaction. Only a succeeded callback may
 * credit an invoice; everything else is stored and ignored (FR-FIN-06).
 */
enum GatewayCallbackStatus: string
{
    case Succeeded = 'succeeded';
    case Failed = 'failed';
}
