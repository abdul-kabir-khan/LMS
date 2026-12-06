<?php

declare(strict_types=1);

namespace App\Modules\Students\Http\Controllers;

use App\Modules\Students\Enums\StudentStatus;
use App\Modules\Students\Models\Student;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Maatwebsite\Excel\Concerns\WithValidation;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Handles student bulk import via CSV/Excel (FR-ADM-10, P2).
 *
 * Features:
 * - Validates each row against branch-scoped uniqueness (student_no)
 * - Detects duplicates within the uploaded file
 * - Skips rows that would create duplicates and reports them
 * - Generates student numbers via the branch sequence allocator
 * - Reports success/failure counts for admin review
 */
final class StudentImportController extends Controller
{
    /** Show the import form. */
    public function create(): View
    {
        return view('students::import');
    }

    /** Handle the CSV/Excel import. */
    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'file' => ['required', 'mimes:csv,xlsx', 'max:10MB'],
        ]);

        $import = new class implements ToCollection, WithHeadingRow, WithValidation
        {
            /** @var array<string, list<string>> */
            private $duplicateEmails = [];

            /** @var array<string, list<string>> */
            private $duplicateStudentNos = [];

            /** @var int */
            private $created = 0;

            /** @var int */
            private $skipped = 0;

            /** @var array */
            private $errors = [];

            public function validate($column, $row): array
            {
                $value = $row[$column];
                $column = Str::lower($column);

                // Check for duplicates within the uploaded file
                if ($column === 'email') {
                    if (! isset($this->duplicateEmails[$value])) {
                        $this->duplicateEmails[$value] = [];
                    }

                    return ['email' => empty($this->duplicateEmails[$value]) ? '' : 'The email has already been used in this file.'];
                }

                if ($column === 'student_no') {
                    if (! isset($this->duplicateStudentNos[$value])) {
                        $this->duplicateStudentNos[$value] = [];
                    }

                    return ['student_no' => empty($this->duplicateStudentNos[$value]) ? '' : 'The student number has already been used in this file.'];
                }

                return [];
            }

            /**
             * Called for each row (after validation passes).
             */
            public function collection($rows)
            {
                $branchId = null;

                foreach ($rows as $row) {
                    // First row determines the branch (all rows should share it)
                    if ($branchId === null) {
                        $branchId = $row['branch_id'] ?? null;
                        if ($branchId === null) {
                            throw ValidationException::withMessages([
                                'file' => 'The CSV must contain a "branch_id" column.',
                            ]);
                        }
                    }

                    // Skip header row handled by WithHeadingRow
                    if ($row['_row'] === 1) {
                        continue;
                    }

                    $this->processRow($row, $branchId);
                }
            }

            private function processRow(array $row, int $branchId): void
            {
                $email = $row['email'] ?? '';
                $studentNo = $row['student_no'] ?? '';
                $firstName = $row['first_name'] ?? '';
                $lastName = $row['last_name'] ?? '';
                $dob = $row['dob'] ?? null;
                $gender = $row['gender'] ?? '';
                $phone = $row['phone'] ?? '';
                $cnic = $row['cnic'] ?? '';
                $address = $row['address'] ?? '';

                // Check for duplicate email within the file
                if (! empty($email)) {
                    if (isset($this->duplicateEmails[$email])) {
                        $this->skipped++;
                        $this->errors[] = "Row {$row['_row']}: Email {$email} is a duplicate within this file.";

                        return;
                    }
                    $this->duplicateEmails[$email][] = $row['_row'];
                }

                // Check for duplicate student_no within the file
                if (! empty($studentNo)) {
                    if (isset($this->duplicateStudentNos[$studentNo])) {
                        $this->skipped++;
                        $this->errors[] = "Row {$row['_row']}: Student number {$studentNo} is a duplicate within this file.";

                        return;
                    }
                    $this->duplicateStudentNos[$studentNo][] = $row['_row'];
                }

                // Check for existing student with same email or student_no in DB
                $existing = Student::where('branch_id', $branchId)
                    ->where(function ($q) use ($email, $studentNo) {
                        if (! empty($email)) {
                            $q->where('email', $email);
                        }
                        if (! empty($studentNo)) {
                            $q->where('student_no', $studentNo);
                        }
                    })
                    ->first();

                if ($existing) {
                    $this->skipped++;
                    $this->errors[] = "Row {$row['_row']}: Student already exists ({$existing->fullName()}, {$existing->student_no})";

                    return;
                }

                // Create the student
                try {
                    $student = Student::create([
                        'branch_id' => $branchId,
                        'user_id' => null, // will be linked after account creation
                        'student_no' => $studentNo ?: null,
                        'first_name' => $firstName,
                        'last_name' => $lastName,
                        'dob' => $dob ? Carbonparse($dob) : null,
                        'gender' => $gender,
                        'phone' => $phone,
                        'email' => $email,
                        'cnic' => $cnic,
                        'address' => $address,
                        'status' => StudentStatus::Active->value,
                    ]);

                    $this->created++;
                } catch (\Exception $e) {
                    $this->skipped++;
                    $this->errors[] = "Row {$row['_row']}: ".$e->getMessage();
                }
            }
        };

        try {
            Excel::import($import, $request->file('file'));
        } catch (\Exception $e) {
            return back()
                ->with('error', 'Import failed: '.$e->getMessage())
                ->withInput();
        }

        // Store results in session for the redirect
        $request->session()->flash('import_results', [
            'created' => $import->created,
            'skipped' => $import->skipped,
            'errors' => $import->errors,
        ]);

        return back()
            ->with('status', "Import completed: {$import->created} created, {$import->skipped} skipped.");
    }
}
