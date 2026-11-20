<?php

declare(strict_types=1);

namespace Database\Factories\Modules\Admissions\Models;

use App\Modules\Academics\Models\Batch;
use App\Modules\Admissions\Models\Offer;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Offer>
 */
class OfferFactory extends Factory
{
    protected $model = Offer::class;

    public function definition(): array
    {
        return [
            'batch_id' => Batch::factory(),
            'application_id' => null,
            'issued_by' => null,
            'expires_at' => now()->addDays(7),
            'seat_held' => true,
            'accepted_by' => null,
            'accepted_at' => null,
            'declined_by' => null,
            'declined_at' => null,
            'issued_at' => null,
            'released_at' => null,
        ];
    }
}
