<?php

declare(strict_types=1);

namespace App\Modules\Admissions\Filament\Resources\Applications;

use App\Modules\Admissions\Filament\Resources\Applications\Pages\ListApplications;
use App\Modules\Admissions\Filament\Resources\Applications\Pages\ViewApplication;
use App\Modules\Admissions\Filament\Resources\Applications\Schemas\ApplicationInfolist;
use App\Modules\Admissions\Filament\Resources\Applications\Tables\ApplicationsTable;
use App\Modules\Admissions\Models\Application;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * The admissions review queue (ROADMAP Phase 3).
 *
 * Read-only apart from the decision: applications are created by the applicant
 * through the public form, so there is no create or edit page. The table opens on
 * the applications still waiting for a decision, oldest first, so the queue is
 * worked in the order it arrived.
 */
class ApplicationResource extends Resource
{
    protected static ?string $model = Application::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentCheck;

    protected static ?string $recordTitleAttribute = 'id';

    protected static ?int $navigationSort = 5;

    public static function getNavigationGroup(): ?string
    {
        return 'People';
    }

    public static function getModelLabel(): string
    {
        return __('admissions.application.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('admissions.application.plural');
    }

    public static function table(Table $table): Table
    {
        return ApplicationsTable::configure($table);
    }

    public static function infolist(Schema $schema): Schema
    {
        return ApplicationInfolist::configure($schema);
    }

    /** @return Builder<Application> */
    public static function getEloquentQuery(): Builder
    {
        /** @var Builder<Application> $query */
        $query = parent::getEloquentQuery()->with(['applicant', 'applicantUser', 'course', 'decision.decidedBy']);

        return $query;
    }

    /** @return array<string, mixed> */
    public static function getPages(): array
    {
        return [
            'index' => ListApplications::route('/'),
            'view' => ViewApplication::route('/{record}'),
        ];
    }
}
