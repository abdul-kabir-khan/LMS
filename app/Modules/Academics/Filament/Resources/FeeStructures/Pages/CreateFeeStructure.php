<?php

declare(strict_types=1);

namespace App\Modules\Academics\Filament\Resources\FeeStructures\Pages;

use App\Modules\Academics\Filament\Resources\FeeStructures\FeeStructureResource;
use App\Modules\Academics\Models\FeeStructure;
use Filament\Resources\Pages\CreateRecord;

class CreateFeeStructure extends CreateRecord
{
    protected static string $resource = FeeStructureResource::class;

    /**
     * The total is never typed: it is summed from the components so the two can
     * never disagree. The version is the next one for the course, which keeps
     * older invoices pointing at the price they were raised with.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        /** @var list<array{name: string, amount: int}> $components */
        $components = array_values($data['components'] ?? []);

        $total = 0;

        foreach ($components as $component) {
            $total += (int) $component['amount'];
        }

        $data['components'] = array_map(
            fn (array $component): array => [
                'name' => (string) $component['name'],
                'amount_paisa' => (int) $component['amount'],
            ],
            $components,
        );

        $data['total_paisa'] = $total;
        $data['version'] = FeeStructure::nextVersionFor((int) $data['course_id']);

        return $data;
    }
}
