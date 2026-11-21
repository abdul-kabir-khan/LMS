<?php

declare(strict_types=1);

namespace App\Modules\Finance\Filament\Resources\Discounts\Pages;

use App\Modules\Finance\Filament\Resources\Discounts\DiscountResource;
use App\Modules\Finance\Filament\Resources\Discounts\Schemas\DiscountForm;
use App\Modules\Finance\Models\Discount;
use Filament\Actions\CreateAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Support\Facades\DB;

class ListDiscounts extends ListRecords
{
    protected static string $resource = DiscountResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label(__('finance.discount.request'))
                ->visible(fn (): bool => auth()->user()?->can('finance.discount.request') === true)
                ->form(fn (): array => DiscountForm::components())
                ->action(function (array $data): void {
                    $data['requested_by'] = auth()->user()?->id;

                    try {
                        $discount = DB::transaction(function () use ($data): Discount {
                            /** @var Discount $discount */
                            $discount = Discount::create($data);

                            return $discount->fresh(['enrollment']);
                        });

                        Notification::make()
                            ->success()
                            ->title(__('finance.discount.requested'))
                            ->send();
                    } catch (\Throwable $exception) {
                        Notification::make()
                            ->danger()
                            ->title($exception->getMessage())
                            ->send();
                    }
                }),

        ];
    }
}
