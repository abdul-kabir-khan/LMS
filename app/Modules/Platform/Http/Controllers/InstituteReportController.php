<?php

declare(strict_types=1);

namespace App\Modules\Platform\Http\Controllers;

use App\Modules\Platform\Services\AuditLogger;
use App\Modules\Platform\Services\InstituteReport;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Illuminate\View\View;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\CSV\Writer as CsvWriter;
use OpenSpout\Writer\XLSX\Writer as ExcelWriter;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class InstituteReportController
{
    public function __construct(private InstituteReport $report) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $filters = $this->report->filters($user, $request->query());
        $exports = [];
        if ($user->can('reporting.report.export')) {
            foreach (['csv', 'xlsx'] as $format) {
                $exports[$format] = URL::temporarySignedRoute('filament.admin.reports.download', now()->addMinutes(10),
                    $filters['params'] + ['actor' => $user->id, 'format' => $format]);
            }
        }
        if ($filters['type'] === 'admissions') {
            return view('platform.reports', $filters + ['exports' => $exports, 'stages' => $this->report->stages($filters)]);
        }
        if (in_array($filters['type'], ['finance', 'aging'], true)) {
            return view('platform.reports', $filters + [
                'exports' => $exports, 'headers' => $this->report->headers($filters['type']), 'rows' => $this->report->finance($filters),
            ]);
        }
        $page = $this->report->enrollments($filters)->paginate(25)->withQueryString();

        return view('platform.reports', $filters + [
            'exports' => $exports, 'page' => $page, 'headers' => $this->report->headers($filters['type']),
            'rows' => $this->report->rows($page->getCollection(), $filters),
        ]);
    }

    public function download(Request $request, string $format, AuditLogger $audit): StreamedResponse
    {
        $user = $request->user();
        abort_unless($user->can('reporting.report.export') && $request->integer('actor') === $user->id, 403);
        $filters = $this->report->filters($user, $request->query());
        $audit->log('report.export', null, [], $filters['params'] + compact('format'), $filters['branch']->id);
        $name = $filters['type'].'-'.$filters['from'].'-'.$filters['to'].'.'.$format;

        return response()->streamDownload(function () use ($filters, $format): void {
            $writer = $format === 'csv' ? new CsvWriter : new ExcelWriter;
            $writer->openToFile('php://output');
            $write = static function (array $cells) use ($writer): void {
                $writer->addRow(Row::fromValues(array_map(static fn ($v) => is_string($v)
                    && preg_match('/^[\p{Z}\p{C}]*[=+@-]/u', $v) ? "'".$v : $v, $cells)));
            };
            try {
                if ($filters['type'] === 'admissions') {
                    $write([__('reports.stage'), __('reports.count')]);
                    foreach ($this->report->stages($filters) as $stage => $count) {
                        $write([$stage, $count]);
                    }
                } elseif (in_array($filters['type'], ['finance', 'aging'], true)) {
                    $write($this->report->headers($filters['type']));
                    foreach ($this->report->finance($filters) as $row) {
                        $write($row);
                    }
                } else {
                    $write($this->report->headers($filters['type']));
                    $this->report->enrollments($filters)->chunkById(250, function ($chunk) use ($filters, $write): void {
                        foreach ($this->report->rows($chunk, $filters) as $row) {
                            $write($row);
                        }
                    });
                }
            } finally {
                $writer->close();
            }
        }, $name, [
            'Content-Type' => $format === 'csv' ? 'text/csv; charset=utf-8' : 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
