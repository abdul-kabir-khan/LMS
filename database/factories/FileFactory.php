<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Modules\Platform\Models\File;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<File> */
class FileFactory extends Factory
{
    protected $model = File::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'disk' => 'local',
            'key' => 'student-documents/'.Str::uuid()->toString().'.pdf',
            'original_name' => fake()->word().'.pdf',
            'mime' => 'application/pdf',
            'size' => fake()->numberBetween(1_000, 5_000_000),
            'checksum' => hash('sha256', Str::random()),
            'visibility' => 'private',
            'uploaded_by' => null,
        ];
    }
}
