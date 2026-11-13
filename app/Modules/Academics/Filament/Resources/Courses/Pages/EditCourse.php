<?php

declare(strict_types=1);

namespace App\Modules\Academics\Filament\Resources\Courses\Pages;

use App\Modules\Academics\Filament\Resources\Courses\CourseResource;
use App\Modules\Platform\Filament\Concerns\KeepsBranchOnSave;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditCourse extends EditRecord
{
    use KeepsBranchOnSave;

    protected static string $resource = CourseResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
