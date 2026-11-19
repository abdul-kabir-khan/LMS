<?php

declare(strict_types=1);

namespace App\Modules\Admissions\Filament\Resources\Applications\Actions;

use App\Modules\Academics\Enums\BatchStatus;
use App\Modules\Academics\Models\Batch;
use App\Modules\Admissions\Actions\IssueAdmissionOfferAction;
use App\Modules\Admissions\Enums\ApplicationStatus;
use App\Modules\Admissions\Models\Application;
use App\Modules\Platform\Models\User;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * The one place an offer is issued from the panel.
 *
 * Only the batches this course actually runs are offered, and the date defaults
 * to the institute's expiry window so an officer does not have to remember it.
 * The real checks — approval, capacity, one offer — live in the action.
 */
class IssueOfferAction
{
    public static function make(): Action
    {
        return Action::make('issue_offer')
            ->label(__('admissions.offer.action'))
            ->icon('heroicon-o-paper-airplane')
            ->color('info')
            ->modalHeading(__('admissions.offer.heading'))
            ->modalDescription(__('admissions.offer.description'))
            ->visible(fn (Application $record): bool => $record->status === ApplicationStatus::Approved
                && (auth()->user()?->can('offer', $record) ?? false))
            ->schema([
                Select::make('batch_id')
                    ->label(__('admissions.offer.batch'))
                    ->options(fn (Application $record): array => Batch::query()
                        ->where('course_id', $record->course_id)
                        ->whereIn('status', [BatchStatus::Planned, BatchStatus::Active])
                        ->orderBy('start_date')
                        ->get()
                        ->mapWithKeys(fn (Batch $batch): array => [
                            $batch->id => $batch->code.' · '.$batch->start_date->toFormattedDateString(),
                        ])
                        ->all())
                    ->required()
                    ->helperText(__('admissions.offer.batch_hint')),

                DatePicker::make('expires_on')
                    ->label(__('admissions.offer.expires_on'))
                    ->required()
                    ->minDate(today())
                    ->default(fn (): string => today()
                        ->addDays((int) config('institute.offer_expiry_days', 7))
                        ->toDateString()),
            ])
            ->action(function (Application $record, array $data): void {
                $officer = auth()->user();

                abort_unless($officer instanceof User, 403);

                $batch = Batch::query()->find($data['batch_id'] ?? null);

                abort_if($batch === null, 404);

                try {
                    app(IssueAdmissionOfferAction::class)->handle(
                        $record,
                        $batch,
                        $officer,
                        // A deadline is the applicant's last whole day, not midnight
                        // at its start.
                        Carbon::parse((string) $data['expires_on'])->endOfDay(),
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
                    ->title(__('admissions.offer.issued'))
                    ->send();
            });
    }
}
