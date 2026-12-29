<?php

namespace App\Services;

use App\Models\Business;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Renders a report as a downloadable CSV or PDF.
 *
 * A report is described as a set of sections, each with a heading, a list of
 * column labels and a list of rows. The same description is used for both
 * formats, so a CSV and a PDF of the same report always agree.
 */
class ReportExporter
{
    /**
     * Stream the report as a CSV file.
     *
     * @param  array{title: string, sections: array<int, array{heading?: string, columns: array<int, string>, rows: array<int, array<int, mixed>>, totals?: array<int, mixed>}>}  $report
     * @param  array<string, mixed>  $meta
     */
    public function csv(array $report, array $meta = []): StreamedResponse
    {
        $lines = [];

        $lines[] = [$report['title']];
        foreach ($meta as $label => $value) {
            $lines[] = [$label.':', (string) $value];
        }
        $lines[] = [];

        foreach ($report['sections'] as $section) {
            if (! empty($section['heading'])) {
                $lines[] = [$section['heading']];
            }

            $lines[] = $section['columns'];

            foreach ($section['rows'] as $row) {
                $lines[] = $row;
            }

            if (! empty($section['totals'])) {
                $lines[] = $section['totals'];
            }

            $lines[] = [];
        }

        $handle = fopen('php://temp', 'r+');

        foreach ($lines as $line) {
            fputcsv($handle, $line);
        }

        rewind($handle);
        $csv = stream_get_contents($handle);
        fclose($handle);

        // A byte-order mark makes Excel open the file as UTF-8 instead of
        // mangling the naira sign and other non-ASCII characters.
        $csv = "\xEF\xBB\xBF".$csv;

        return response()->streamDownload(function () use ($csv): void {
            echo $csv;
        }, $this->filename($report['title']).'.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * Render the report as a PDF file.
     *
     * @param  array{title: string, sections: array<int, array{heading?: string, columns: array<int, string>, rows: array<int, array<int, mixed>>, totals?: array<int, mixed>}>}  $report
     * @param  array<string, mixed>  $meta
     */
    public function pdf(array $report, Business $business, array $meta = []): Response
    {
        $pdf = Pdf::loadView('reports.pdf', [
            'report' => $report,
            'meta' => $meta,
            'business' => $business,
            'generatedAt' => now(),
        ]);

        // A4 portrait for the classic reports; the wide list exports
        // (9-10 columns) read much better turned sideways.
        $widest = max(array_map(fn (array $section): int => count($section['columns']), $report['sections']));

        $pdf->setPaper('a4', $widest > 6 ? 'landscape' : 'portrait');

        return $pdf->download($this->filename($report['title']).'.pdf');
    }

    /**
     * Build the meta lines shown at the top of an export.
     *
     * @return array<string, string>
     */
    public function meta(Business $business, ?Carbon $start = null, ?Carbon $end = null, ?string $branch = null): array
    {
        $meta = [
            'Business' => $business->name,
        ];

        if ($branch) {
            $meta['Branch'] = $branch;
        }

        if ($start && $end) {
            $meta['Period'] = $start->toFormattedDateString().' - '.$end->toFormattedDateString();
        }

        $meta['Generated'] = now()->toDayDateTimeString();

        return $meta;
    }

    /**
     * A safe, readable file name for the export.
     */
    private function filename(string $title): string
    {
        $base = Str::slug($title);

        return $base.'-'.now()->format('Ymd-His');
    }
}
