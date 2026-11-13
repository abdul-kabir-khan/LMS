<?php

declare(strict_types=1);

namespace App\Modules\Platform\Filament\Actions;

use App\Modules\Platform\Models\Branch;
use App\Modules\Platform\Services\BranchMoveService;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

/**
 * Explicit, audited branch move for super administrators.
 *
 * The edit forms keep branch_id fixed (KeepsBranchOnSave); this action is the
 * only way to change it, and BranchMoveService enforces the super-admin rule,
 * the dependent-record checks and the target-branch identifier collisions.
 */
final class MoveToBranchAction
{
    public static function make(): Action
    {
        return Action::make('moveToBranch')
            ->label(__('platform.branch.move'))
            ->icon('heroicon-o-arrows-right-left')
            ->color('gray')
            ->visible(fn (): bool => (bool) auth()->user()?->isSuperAdmin())
            ->schema([
                Select::make('branch_id')
                    ->label(__('platform.branch.move_target'))
                    ->options(fn (): array => Branch::query()->orderBy('name')->pluck('name', 'id')->all())
                    ->required(),
            ])
            ->modalHeading(__('platform.branch.move'))
            ->modalDescription(__('platform.branch.move_help'))
            ->modalSubmitActionLabel(__('platform.branch.move_confirm'))
            ->action(function (Model $record, array $data): void {
                $target = Branch::query()->findOrFail((int) $data['branch_id']);

                try {
                    app(BranchMoveService::class)->move($record, $target);
                } catch (ValidationException $exception) {
                    Notification::make()
                        ->danger()
                        ->title(collect($exception->errors())->flatten()->first())
                        ->send();

                    return;
                }

                Notification::make()
                    ->success()
                    ->title(__('platform.branch.moved', ['branch' => $target->name]))
                    ->send();
            });
    }
}
