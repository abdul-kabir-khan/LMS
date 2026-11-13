<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Modules\Platform\Models\Setting;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Setting> */
class SettingFactory extends Factory
{
    protected $model = Setting::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'key' => fake()->unique()->slug(2),
            'value' => fake()->word(),
            'branch_id' => null,
            'updated_by' => null,
        ];
    }
}
