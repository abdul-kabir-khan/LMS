<?php

declare(strict_types=1);

namespace App\Modules\Students\Filament\Resources\Students\RelationManagers;

use App\Modules\Students\Models\Guardian;
use App\Modules\Students\Models\Student;
use App\Modules\Students\Services\GuardianService;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

/**
 * Guardians are managed from the student because that is where staff look, but
 * the link, the "primary" invariant and guardian creation all go through
 * GuardianService so the panel cannot create two primaries.
 */
class GuardiansRelationManager extends RelationManager
{
    protected static string $relationship = 'guardians';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('academics.guardian.plural');
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components(self::guardianFields());
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->label(__('academics.guardian.name'))
                    ->searchable(),

                TextColumn::make('relationship')
                    ->label(__('academics.guardian.relationship'))
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => __('academics.guardian.relationships.'.$state)),

                TextColumn::make('phone')
                    ->label(__('academics.guardian.phone')),

                IconColumn::make('is_primary')
                    ->label(__('academics.guardian.is_primary'))
                    ->boolean()
                    ->state(fn (Guardian $record): bool => (bool) $record->pivot?->is_primary),
            ])
            ->headerActions([
                $this->createGuardianAction(),
                $this->linkGuardianAction(),
            ])
            ->recordActions([
                Action::make('makePrimary')
                    ->label(__('academics.guardian.make_primary'))
                    ->icon('heroicon-o-star')
                    ->visible(fn (Guardian $record): bool => ! (bool) $record->pivot?->is_primary)
                    ->action(function (Guardian $record): void {
                        app(GuardianService::class)->setPrimary($this->student(), $record);

                        Notification::make()->success()->title(__('academics.guardian.primary_updated'))->send();
                    }),

                EditAction::make(),

                Action::make('unlink')
                    ->label(__('academics.guardian.unlink'))
                    ->icon('heroicon-o-link-slash')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalDescription(__('academics.guardian.unlink_help'))
                    ->action(function (Guardian $record): void {
                        app(GuardianService::class)->unlink($this->student(), $record);

                        Notification::make()->success()->title(__('academics.guardian.unlinked'))->send();
                    }),
            ]);
    }

    private function createGuardianAction(): Action
    {
        return Action::make('createGuardian')
            ->label(__('academics.guardian.create'))
            ->icon('heroicon-o-user-plus')
            ->schema([
                ...self::guardianFields(),
                Toggle::make('is_primary')
                    ->label(__('academics.guardian.is_primary'))
                    ->helperText(__('academics.guardian.is_primary_hint')),
            ])
            ->action(function (array $data): void {
                $primary = (bool) ($data['is_primary'] ?? false);
                unset($data['is_primary']);

                try {
                    app(GuardianService::class)->createFor($this->student(), $data, $primary);
                } catch (ValidationException $exception) {
                    Notification::make()
                        ->danger()
                        ->title(collect($exception->errors())->flatten()->first())
                        ->send();

                    return;
                }

                Notification::make()->success()->title(__('academics.guardian.created'))->send();
            });
    }

    private function linkGuardianAction(): Action
    {
        return Action::make('linkGuardian')
            ->label(__('academics.guardian.link'))
            ->icon('heroicon-o-link')
            ->schema([
                Select::make('guardian_id')
                    ->label(__('academics.guardian.label'))
                    ->options(fn (): array => $this->availableGuardians())
                    ->searchable()
                    ->required(),

                Toggle::make('is_primary')
                    ->label(__('academics.guardian.is_primary'))
                    ->helperText(__('academics.guardian.is_primary_hint')),
            ])
            ->modalDescription(__('academics.guardian.link_help'))
            ->action(function (array $data): void {
                $guardian = Guardian::query()->findOrFail($data['guardian_id']);

                try {
                    app(GuardianService::class)->link(
                        $this->student(),
                        $guardian,
                        (bool) ($data['is_primary'] ?? false),
                    );
                } catch (ValidationException $exception) {
                    Notification::make()
                        ->danger()
                        ->title(collect($exception->errors())->flatten()->first())
                        ->send();

                    return;
                }

                Notification::make()->success()->title(__('academics.guardian.linked'))->send();
            });
    }

    /**
     * @return list<Component>
     */
    private static function guardianFields(): array
    {
        return [
            TextInput::make('name')
                ->label(__('academics.guardian.name'))
                ->required()
                ->maxLength(150),

            Select::make('relationship')
                ->label(__('academics.guardian.relationship'))
                ->options([
                    'father' => __('academics.guardian.relationships.father'),
                    'mother' => __('academics.guardian.relationships.mother'),
                    'guardian' => __('academics.guardian.relationships.guardian'),
                    'sibling' => __('academics.guardian.relationships.sibling'),
                    'other' => __('academics.guardian.relationships.other'),
                ])
                ->required(),

            TextInput::make('phone')
                ->label(__('academics.guardian.phone'))
                ->tel()
                ->maxLength(20),

            TextInput::make('email')
                ->label(__('academics.guardian.email'))
                ->email()
                ->maxLength(255),

            TextInput::make('cnic')
                ->label(__('academics.guardian.cnic'))
                ->maxLength(20),

            TextInput::make('occupation')
                ->label(__('academics.guardian.occupation'))
                ->maxLength(100),
        ];
    }

    /**
     * Branch guardians who are not already linked to this student.
     *
     * @return array<int, string>
     */
    private function availableGuardians(): array
    {
        $student = $this->student();

        return Guardian::query()
            ->where('branch_id', $student->branch_id)
            ->whereNotIn('id', $student->guardians()->pluck('guardians.id'))
            ->orderBy('name')
            ->pluck('name', 'id')
            ->all();
    }

    private function student(): Student
    {
        /** @var Student $student */
        $student = $this->getOwnerRecord();

        return $student;
    }
}
