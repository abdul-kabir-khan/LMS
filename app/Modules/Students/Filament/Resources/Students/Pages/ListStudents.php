<?php

declare(strict_types=1);

namespace App\Modules\Students\Filament\Resources\Students\Pages;

use App\Modules\Students\Filament\Resources\Students\StudentResource;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListStudents extends ListRecords
{
    protected static string $resource = StudentResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('import')
                ->label(__('imports.title'))
                ->url(route('students.import'))
                ->visible(fn (): bool => auth()->user()?->can('students.student.create') === true),
            CreateAction::make(),
        ];
    }
}
