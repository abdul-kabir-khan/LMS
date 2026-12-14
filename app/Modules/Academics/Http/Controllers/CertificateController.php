<?php

declare(strict_types=1);

namespace App\Modules\Academics\Http\Controllers;

use App\Modules\Academics\Models\Certificate;
use App\Modules\Academics\Models\Enrollment;
use App\Modules\Academics\Services\CredentialService;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final class CertificateController
{
    public function issue(Request $request, int $batch, int $enrollment, CredentialService $credentials): RedirectResponse
    {
        $credentials->issue($request->user(), $batch, $enrollment);

        return back()->with('status', __('assessment.issued'));
    }

    public function revoke(Request $request, int $batch, int $certificate, CredentialService $credentials): RedirectResponse
    {
        $data = $request->validate(['reason' => 'required|string|max:255']);
        $credentials->revoke($request->user(), $batch, $certificate, $data['reason']);

        return back()->with('status', __('assessment.revoked'));
    }

    public function verify(string $serial): Response
    {
        $item = Certificate::query()->select(['student_name', 'course_name', 'issued_at', 'revoked_at'])->where('serial', $serial)->first();

        return response()->view('academics.verify', ['item' => $item], $item ? 200 : 404)
            ->header('Cache-Control', 'private, no-store')->header('X-Robots-Tag', 'noindex');
    }

    public function download(Request $request, Enrollment $enrollment, string $document): Response
    {
        $actor = $request->user();
        abort_unless($actor->isActive() && $actor->branch_id === $enrollment->branch_id && $enrollment->student?->user_id === $actor->id, 404);
        $result = $enrollment->result;
        abort_unless($result !== null, 404);
        $item = $document === 'certificate' ? $enrollment->certificate : null;
        if ($document === 'certificate') {
            abort_unless($item && ! $item->revoked_at && $item->serial === $request->query('serial'), 404);
        }
        $options = new Options;
        $options->set('isRemoteEnabled', false);
        $pdf = new Dompdf($options);
        $pdf->loadHtml(view($item ? 'academics.certificate-v1' : 'academics.transcript', compact('item', 'result', 'enrollment'))->render());
        $pdf->setPaper('a4', $item ? 'landscape' : 'portrait');
        $pdf->render();

        return response((string) $pdf->output(), 200, [
            'Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="'.$document.'.pdf"',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
