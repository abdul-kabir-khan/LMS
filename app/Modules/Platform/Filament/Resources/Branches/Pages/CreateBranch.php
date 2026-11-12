<?php

declare(strict_types=1);

namespace App\Modules\Platform\Filament\Resources\Branches\Pages;

use App\Modules\Platform\Filament\Resources\Branches\BranchResource;
use Filament\Resources\Pages\CreateRecord;

class CreateBranch extends CreateRecord
{
    protected static string $resource = BranchResource::class;
}
