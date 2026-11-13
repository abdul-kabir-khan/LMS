<?php

declare(strict_types=1);

namespace App\Modules\Academics\Filament\Resources\Batches\Pages;

use App\Modules\Academics\Filament\Resources\Batches\BatchResource;
use App\Modules\Platform\Support\BranchContext;
use Filament\Resources\Pages\CreateRecord;

class CreateBatch extends CreateRecord
{
    protected static string $resource = BatchResource::class;

    /**
     * The branch comes from context, never from the form, so a batch cannot be
     * created in a branch the actor is not working in. The context wins even if
     * a branch_id somehow reaches the payload (it is not a form field).
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $branchId = app(BranchContext::class)->id();

        if ($branchId !== null) {
            $data['branch_id'] = $branchId;
        }

        return $data;
    }
}
