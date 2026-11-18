<?php

declare(strict_types=1);

namespace App\Modules\Admissions\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The application form (FR-ADM-02, FR-ADM-03).
 *
 * Uploads follow SECURITY.md §5: PDF/JPEG/PNG only, 5 MB each, and the type is
 * sniffed from the file rather than trusted from the client. Which courses are
 * open is decided by the catalogue, not by a rule that queries another module's
 * table.
 */
final class SubmitApplicationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        $document = ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'];

        return [
            'course_id' => ['required', 'integer'],
            'photo' => $document,
            'cnic' => $document,
            'transcript' => $document,
        ];
    }
}
