<?php

declare(strict_types=1);

namespace App\Modules\Platform\Filament\Concerns;

use App\Modules\Platform\Support\BranchContext;

/**
 * A record's branch is fixed once it exists: moving it would move its students,
 * invoices and documents with it, which is a deliberate super-admin operation,
 * not something an edit form should do.
 *
 * Create pages already force the context branch; edit pages must do the same,
 * because a payload can change branch_id after the form was mounted even when
 * the field is not visible to the actor.
 */
trait KeepsBranchOnSave
{
    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        $branchId = app(BranchContext::class)->id();

        if ($branchId !== null) {
            $data['branch_id'] = $branchId;
        }

        return $data;
    }
}
