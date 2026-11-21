<?php

declare(strict_types=1);

namespace App\Modules\Admissions\Filament\Resources\Applications\Actions;

use App\Modules\Admissions\Actions\RecordAdmissionDecisionAction;
use App\Modules\Admissions\Enums\DecisionOutcome;
use App\Modules\Admissions\Enums\DecisionReason;
use App\Modules\Admissions\Models\Application;
use App\Modules\Platform\Models\User;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Illuminate\Validation\ValidationException;

/**
 * The one place a decision is recorded from the panel.
 *
 * The form only offers the reasons that belong to the chosen decision, but the
 * real check is in the action, which also refuses an application that has already
 * been decided — including one a second officer decided a moment earlier.
 */
class RecordDecisionAction
{
    public static function make(): Action
    {
        return Action::make('record_decision')
            ->label(__('admissions.decision.action'))
            ->icon('heroicon-o-check-badge')
            ->color('success')
            ->modalHeading(__('admissions.decision.heading'))
            ->modalDescription(__('admissions.decision.description'))
            ->visible(fn (Application $record): bool => $record->isAwaitingDecision()
                && (auth()->user()?->can('decide', $record) ?? false))
            ->schema([
                Select::make('decision')
                    ->label(__('admissions.decision.decision'))
                    ->options(DecisionOutcome::class)
                    ->required()
                    ->live()
                    ->afterStateUpdated(fn (Set $set): mixed => $set('reason_code', null)),

                Select::make('reason_code')
                    ->label(__('admissions.decision.reason'))
                    ->options(fn (Get $get): array => DecisionReason::optionsFor(self::outcome($get('decision'))))
                    ->required(),

                Textarea::make('notes')
                    ->label(__('admissions.decision.notes_applicant'))
                    ->helperText(__('admissions.decision.notes_applicant_hint'))
                    ->rows(3)
                    ->maxLength(1000),

                Textarea::make('internal_notes')
                    ->label(__('admissions.decision.internal_notes'))
                    ->helperText(__('admissions.decision.internal_notes_hint'))
                    ->rows(2)
                    ->maxLength(1000),
            ])
            ->action(function (Application $record, array $data): void {
                $officer = auth()->user();

                abort_unless($officer instanceof User, 403);

                $outcome = self::outcome($data['decision'] ?? null);
                $reason = $data['reason_code'] ?? null;

                abort_if($outcome === null, 422);

                $reason = $reason instanceof DecisionReason ? $reason : DecisionReason::from((string) $reason);

                try {
                    app(RecordAdmissionDecisionAction::class)->handle(
                        $record,
                        $outcome,
                        $reason,
                        $officer,
                        notes: is_string($data['notes'] ?? null) ? $data['notes'] : null,
                        internalNotes: is_string($data['internal_notes'] ?? null) ? $data['internal_notes'] : null,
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
                    ->title(__('admissions.decision.recorded'))
                    ->send();
            });
    }

    /**
     * Filament hands back the enum once the select is hydrated, and the raw
     * value on first render; an unknown value is no outcome at all.
     */
    private static function outcome(mixed $value): ?DecisionOutcome
    {
        return match (true) {
            $value instanceof DecisionOutcome => $value,
            is_string($value) => DecisionOutcome::tryFrom($value),
            default => null,
        };
    }
}
