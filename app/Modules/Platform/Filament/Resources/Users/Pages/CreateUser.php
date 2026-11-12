<?php

declare(strict_types=1);

namespace App\Modules\Platform\Filament\Resources\Users\Pages;

use App\Modules\Platform\Filament\Resources\Users\UserResource;
use Filament\Resources\Pages\CreateRecord;

class CreateUser extends CreateRecord
{
    protected static string $resource = UserResource::class;
}
