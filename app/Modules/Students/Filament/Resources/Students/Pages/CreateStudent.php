<?php

declare(strict_types=1);

namespace App\Modules\Students\Filament\Resources\Students\Pages;

use App\Modules\Platform\Support\BranchContext;
use App\Modules\Students\Filament\Resources\Students\StudentResource;
use Filament\Resources\Pages\CreateRecord;

class CreateStudent extends CreateRecord
{
    protected static string $resource = StudentResource::class;

    /**
     * The branch comes from context, never from the form; the student number is
     * allocated by the model once the branch is known. The context wins over
     * anything submitted in the payload.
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
