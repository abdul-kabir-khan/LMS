<?php

declare(strict_types=1);

use App\Modules\Platform\Models\Enquiry;
use Illuminate\Database\Factory\Factory;

Enquiry::factoryDefine(function (Factory $factory): array {
    return [
        'name' => $factory->faker->name,
        'email' => $factory->faker->safeEmail,
        'phone' => $factory->faker->optional()->e164,
        'subject' => $factory->faker->sentence(4),
        'message' => $factory->faker->paragraph,
        'status' => 'new',
        'branch_id' => null,
    ];
});
