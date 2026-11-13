<?php

declare(strict_types=1);

namespace App\Modules\Platform\Filament\Resources\Users\Pages;

use App\Modules\Platform\Filament\Resources\Users\UserResource;
use App\Modules\Platform\Support\BranchContext;
use Filament\Resources\Pages\CreateRecord;

class CreateUser extends CreateRecord
{
    protected static string $resource = UserResource::class;

    /**
     * Only a super administrator may choose the branch (their context is
     * unscoped and the field is visible to them). Everyone else always creates
     * staff in their own branch, whatever the payload says.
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
