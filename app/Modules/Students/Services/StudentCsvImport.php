<?php

declare(strict_types=1);

namespace App\Modules\Students\Services;

use App\Modules\Platform\Models\Branch;
use App\Modules\Students\Models\Student;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use SplFileObject;

final class StudentCsvImport
{
    /** @return array{created:int,skipped:int,errors:list<string>} */
    public function handle(UploadedFile $file, int $branchId): array
    {
        $csv = new SplFileObject($file->getPathname(), 'r');
        $columns = array_map(
            static fn ($column): string => str_replace(' ', '_', mb_strtolower(trim(str_replace("\u{FEFF}", '', (string) $column)))),
            $csv->fgetcsv(',', '"', '') ?: [],
        );
        if (array_diff(['first_name', 'last_name', 'email'], $columns) || count(array_unique($columns)) !== count($columns)) {
            throw ValidationException::withMessages(['file' => __('imports.header')]);
        }

        $errors = [];
        $rows = [];
        for ($line = 2; ! $csv->eof(); $line++) {
            $values = $csv->fgetcsv(',', '"', '');
            if ($values === false || $values === [null]) {
                continue;
            }
            if ($line > 1001) {
                throw ValidationException::withMessages(['file' => __('imports.limit')]);
            }
            if (count($values) !== count($columns)) {
                $errors[] = __('imports.invalid', ['row' => $line]);

                continue;
            }
            $row = array_combine($columns, array_map(static fn ($v) => trim((string) $v) === '' ? null : trim((string) $v), $values));
            // Check the entire file before the first insert. The CSV cannot select a campus.
            abort_if(isset($row['branch_id']) && $row['branch_id'] !== (string) $branchId, 404);
            $validator = Validator::make($row, [
                'first_name' => 'required|string|max:100',
                'last_name' => 'required|string|max:100',
                'email' => 'required|email|max:255',
                'student_no' => 'nullable|string|max:30',
                'dob' => 'nullable|date_format:Y-m-d|before:today',
                'gender' => 'nullable|string|max:20',
                'phone' => 'nullable|string|max:20',
                'cnic' => 'nullable|string|max:20',
                'address' => 'nullable|string|max:1000',
            ]);
            if ($validator->fails()) {
                $errors[] = __('imports.invalid', ['row' => $line]);

                continue;
            }
            $rows[$line] = $validator->validated();
        }

        return DB::transaction(function () use ($branchId, $rows, $errors): array {
            // Serialize imports at one branch, including case-insensitive email checks.
            Branch::query()->where('is_active', true)->lockForUpdate()->findOrFail($branchId);
            $created = 0;
            foreach ($rows as $line => $attributes) {
                $attributes['email'] = mb_strtolower($attributes['email']);
                $exists = Student::withTrashed()->where('branch_id', $branchId)
                    ->where(function (Builder $query) use ($attributes): void {
                        $query->whereRaw('LOWER(email) = ?', [$attributes['email']]);
                        foreach (['student_no', 'cnic'] as $key) {
                            if (isset($attributes[$key])) {
                                $query->orWhere($key, $attributes[$key]);
                            }
                        }
                    })->exists();
                if ($exists) {
                    $errors[] = __('imports.duplicate', ['row' => $line]);

                    continue;
                }
                Student::create(['branch_id' => $branchId] + $attributes);
                $created++;
            }

            return ['created' => $created, 'skipped' => count($errors), 'errors' => $errors];
        });
    }
}
