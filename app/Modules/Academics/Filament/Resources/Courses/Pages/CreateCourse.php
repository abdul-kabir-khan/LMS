<?php

declare(strict_types=1);

namespace App\Modules\Academics\Filament\Resources\Courses\Pages;

use App\Modules\Academics\Filament\Resources\Courses\CourseResource;
use App\Modules\Platform\Support\BranchContext;
use Filament\Resources\Pages\CreateRecord;

class CreateCourse extends CreateRecord
{
    protected static string $resource = CourseResource::class;

    /**
     * The branch is not a form field: it comes from the active branch context,
     * so a user cannot create a course in a branch they are not working in. The
     * context wins over anything submitted in the payload.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $branchId = app(BranchContext::class)->id();

        if ($branchId !== null) {
            $data['branch_id'] = $branchId;
        }

        return $data;
    }
}
