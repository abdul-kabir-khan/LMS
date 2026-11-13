<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Modules\Platform\Models\File;
use App\Modules\Students\Enums\DocumentType;
use App\Modules\Students\Models\Student;
use App\Modules\Students\Models\StudentDocument;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<StudentDocument> */
class StudentDocumentFactory extends Factory
{
    protected $model = StudentDocument::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'student_id' => Student::factory(),
            'file_id' => File::factory(),
            'document_type' => fake()->randomElement(DocumentType::cases()),
            'expires_at' => null,
            'verified_by' => null,
        ];
    }

    public function expired(): static
    {
        return $this->state(fn (): array => ['expires_at' => now()->subMonth()->toDateString()]);
    }
}
