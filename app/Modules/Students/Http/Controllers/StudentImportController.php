<?php

declare(strict_types=1);

namespace App\Modules\Students\Http\Controllers;

use App\Modules\Students\Enums\StudentStatus;
use App\Modules\Students\Models\Student;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Throwable;

/**
 * Handles student bulk import from CSV (FR-ADM-10, P2).
 *
 * Features:
 * - Validates each row against branch-scoped uniqueness (student_no)
 * - Detects duplicates within the uploaded file
 * - Skips rows that would create duplicates and reports them
 * - Reports success/failure counts for admin review
 *
 * The reader is `fgetcsv`: the previous version called the Maatwebsite Excel
 * facade, which is not a dependency of this project, so every import fatal
 * errored. Only CSV is accepted now, matching what the reader can parse.
 */
final class StudentImportController extends Controller
{
    /** Show the import form. */
    public function create(): View
    {
        /** @var view-string $template */
        $template = 'students::import';

        return view($template);
    }

    /** Handle the CSV import. */
    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'mimes:csv,txt', 'max:10240'],
        ]);

        $uploaded = $request->file('file');
        $path = $uploaded?->getRealPath();

        if ($path === null || $path === false) {
            return back()->with('error', 'Import failed: the uploaded file could not be read.');
        }

        $handle = fopen($path, 'rb');

        if ($handle === false) {
            return back()->with('error', 'Import failed: the uploaded file could not be read.');
        }

        try {
            $result = $this->import($handle);
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            return back()
                ->with('error', 'Import failed: '.$exception->getMessage())
                ->withInput();
        } finally {
            fclose($handle);
        }

        $request->session()->flash('import_results', $result);

        return back()
            ->with('status', "Import completed: {$result['created']} created, {$result['skipped']} skipped.");
    }

    /**
     * Read the CSV and create the students it describes.
     *
     * @param  resource  $handle
     * @return array{created: int, skipped: int, errors: list<string>}
     */
    private function import($handle): array
    {
        $header = fgetcsv($handle);

        if ($header === false) {
            throw ValidationException::withMessages(['file' => 'The file is empty.']);
        }

        $columns = array_map(fn ($column): string => $this->normalizeHeader((string) $column), $header);

        if (! in_array('branch_id', $columns, true)) {
            throw ValidationException::withMessages([
                'file' => 'The CSV must contain a "branch_id" column.',
            ]);
        }

        $created = 0;
        $skipped = 0;
        $errors = [];

        /** @var array<string, int> $seenEmails */
        $seenEmails = [];

        /** @var array<string, int> $seenStudentNos */
        $seenStudentNos = [];

        $branchId = null;
        $line = 1;

        while (($values = fgetcsv($handle)) !== false) {
            $line++;

            if ($values === [null]) {
                continue;
            }

            /** @var array<string, string> $row */
            $row = [];

            foreach ($columns as $index => $column) {
                $row[$column] = trim((string) ($values[$index] ?? ''));
            }

            // First row determines the branch (all rows should share it).
            if ($branchId === null) {
                $branchId = (int) ($row['branch_id'] === '' ? 0 : $row['branch_id']);

                if ($branchId === 0) {
                    throw ValidationException::withMessages([
                        'file' => 'The CSV must contain a "branch_id" value on its first data row.',
                    ]);
                }
            }

            $email = $row['email'] ?? '';
            $studentNo = $row['student_no'] ?? '';

            if ($email !== '') {
                if (isset($seenEmails[$email])) {
                    $skipped++;
                    $errors[] = "Row {$line}: Email {$email} is a duplicate within this file.";

                    continue;
                }

                $seenEmails[$email] = $line;
            }

            if ($studentNo !== '') {
                if (isset($seenStudentNos[$studentNo])) {
                    $skipped++;
                    $errors[] = "Row {$line}: Student number {$studentNo} is a duplicate within this file.";

                    continue;
                }

                $seenStudentNos[$studentNo] = $line;
            }

            // Check for an existing student with the same email or student_no.
            $existing = Student::where('branch_id', $branchId)
                ->where(function ($query) use ($email, $studentNo): void {
                    if ($email !== '') {
                        $query->where('email', $email);
                    }

                    if ($studentNo !== '') {
                        $query->where('student_no', $studentNo);
                    }
                })
                ->first();

            if ($existing !== null) {
                $skipped++;
                $errors[] = "Row {$line}: Student already exists ({$existing->fullName()}, {$existing->student_no})";

                continue;
            }

            try {
                $dob = $row['dob'] ?? '';

                Student::create([
                    'branch_id' => $branchId,
                    'user_id' => null, // linked after account creation
                    'student_no' => $studentNo === '' ? null : $studentNo,
                    'first_name' => $row['first_name'] ?? '',
                    'last_name' => $row['last_name'] ?? '',
                    'dob' => $dob === '' ? null : Carbon::parse($dob),
                    'gender' => $row['gender'] ?? '',
                    'phone' => $row['phone'] ?? '',
                    'email' => $email,
                    'cnic' => $row['cnic'] ?? '',
                    'address' => $row['address'] ?? '',
                    'status' => StudentStatus::Active->value,
                ]);

                $created++;
            } catch (Throwable $exception) {
                $skipped++;
                $errors[] = "Row {$line}: ".$exception->getMessage();
            }
        }

        return ['created' => $created, 'skipped' => $skipped, 'errors' => $errors];
    }

    /** Lower-case a header cell and turn spaces into underscores. */
    private function normalizeHeader(string $column): string
    {
        $column = str_replace("\u{FEFF}", '', $column);

        return str_replace(' ', '_', mb_strtolower(trim($column)));
    }
}
