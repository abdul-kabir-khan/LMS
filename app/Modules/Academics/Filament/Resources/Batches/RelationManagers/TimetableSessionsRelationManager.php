<?php

declare(strict_types=1);

namespace App\Modules\Academics\Filament\Resources\Batches\RelationManagers;

use App\Modules\Academics\Enums\CourseMode;
use App\Modules\Academics\Enums\SessionStatus;
use App\Modules\Academics\Models\Batch;
use App\Modules\Academics\Models\TimetableSession;
use App\Modules\Academics\Services\SessionScheduler;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class TimetableSessionsRelationManager extends RelationManager
{
    protected static string $relationship = 'timetableSessions';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('academics.session.plural');
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('sequence')
                    ->label(__('academics.session.sequence'))
                    ->numeric()
                    ->integer()
                    ->required()
                    ->minValue(1),

                DatePicker::make('date')
                    ->label(__('academics.session.date'))
                    ->required()
                    ->native(false),

                TimePicker::make('starts_at')
                    ->label(__('academics.session.starts_at'))
                    ->seconds(false)
                    ->required(),

                TimePicker::make('ends_at')
                    ->label(__('academics.session.ends_at'))
                    ->seconds(false)
                    ->required()
                    ->after('starts_at'),

                TextInput::make('room')
                    ->label(__('academics.session.room'))
                    ->maxLength(60),

                Select::make('mode')
                    ->label(__('academics.batch.mode'))
                    ->options(CourseMode::class)
                    ->required(),

                TextInput::make('topic')
                    ->label(__('academics.session.topic'))
                    ->maxLength(255),

                Select::make('status')
                    ->label(__('academics.session.status'))
                    ->options(SessionStatus::class)
                    ->default(SessionStatus::Scheduled)
                    ->required(),
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('sequence')
                    ->label(__('academics.session.sequence'))
                    ->sortable(),

                TextColumn::make('date')
                    ->label(__('academics.session.date'))
                    ->date()
                    ->sortable(),

                TextColumn::make('starts_at')
                    ->label(__('academics.session.starts_at'))
                    ->time('H:i'),

                TextColumn::make('ends_at')
                    ->label(__('academics.session.ends_at'))
                    ->time('H:i'),

                TextColumn::make('room')
                    ->label(__('academics.session.room')),

                TextColumn::make('status')
                    ->label(__('academics.session.status'))
                    ->badge(),
            ])
            ->defaultSort('sequence')
            ->headerActions([
                $this->generateAction(),
                CreateAction::make()->using(fn (array $data) => $this->saveSlot($data)),
            ])
            ->recordActions([
                EditAction::make()->using(fn (array $data, TimetableSession $record) => $this->saveSlot($data, $record)),
                DeleteAction::make(),
            ]);
    }

    /** @param array<string, mixed> $data */
    private function saveSlot(array $data, ?TimetableSession $session = null): TimetableSession
    {
        try {
            return app(SessionScheduler::class)->save($this->batch(), $data, $session);
        } catch (ValidationException $exception) {
            Notification::make()->danger()->title(collect($exception->errors())->flatten()->first())->send();
            throw $exception;
        }
    }

    private function generateAction(): Action
    {
        return Action::make('generate')
            ->label(__('academics.session.generate'))
            ->authorize(fn (): bool => auth()->user()?->can('academics.session.manage') === true)
            ->icon('heroicon-o-calendar-days')
            ->schema([
                DatePicker::make('first_date')
                    ->label(__('academics.session.first_date'))
                    ->required()
                    ->default(fn (): string => $this->batch()->start_date->toDateString())
                    ->native(false),

                TimePicker::make('start_time')
                    ->label(__('academics.session.start_time'))
                    ->seconds(false)
                    ->required()
                    ->default('18:00'),

                TextInput::make('duration')
                    ->label(__('academics.session.duration'))
                    ->numeric()
                    ->integer()
                    ->minValue(15)
                    ->maxValue(480)
                    ->default(120)
                    ->required(),
            ])
            ->modalDescription(__('academics.session.generate_help'))
            ->action(function (array $data): void {
                $created = 0;

                try {
                    $created = app(SessionScheduler::class)->generateWeekly(
                        $this->batch(),
                        CarbonImmutable::parse((string) $data['first_date']),
                        (string) $data['start_time'],
                        (int) $data['duration'],
                    );
                } catch (ValidationException $exception) {
                    Notification::make()
                        ->danger()
                        ->title(collect($exception->errors())->flatten()->first())
                        ->send();

                    return;
                }

                Notification::make()
                    ->success()
                    ->title($created === 0
                        ? __('academics.session.none_created')
                        : trans_choice('academics.session.generated', $created, ['count' => $created]))
                    ->send();
            });
    }

    private function batch(): Batch
    {
        /** @var Batch $batch */
        $batch = $this->getOwnerRecord();

        return $batch;
    }
}
