<?php

declare(strict_types=1);

namespace App\Modules\Academics\Filament\Resources\Programs\Pages;

use App\Modules\Academics\Filament\Resources\Programs\ProgramResource;
use Filament\Resources\Pages\CreateRecord;

class CreateProgram extends CreateRecord
{
    protected static string $resource = ProgramResource::class;
}
