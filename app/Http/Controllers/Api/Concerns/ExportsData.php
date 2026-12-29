<?php

namespace App\Http\Controllers\Api\Concerns;

use App\Models\Branch;
use App\Models\Business;
use App\Services\ReportExporter;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Shared CSV/PDF export responder for list controllers.
 *
 * A controller builds a report description (title + sections of columns/rows)
 * and hands it here; this reads ?format=csv|pdf, resolves the business and the
 * branch label from the request, and returns the download. The caller is
 * responsible for scoping its own query, so an export never leaks data the user
 * could not already see on the list page.
 */
trait ExportsData
{
    /**
     * @param  array{title: string, sections: array<int, array{heading?: string, columns: array<int, string>, rows: array<int, array<int, mixed>>, totals?: array<int, mixed>}>}  $export
     */
    protected function respondExport(Request $request, array $export, ?Carbon $start = null, ?Carbon $end = null): Response|StreamedResponse
    {
        $format = strtolower((string) $request->query('format', 'csv'));

        $exporter = app(ReportExporter::class);
        $business = Business::findOrFail($request->user()->business_id);

        $branchName = null;
        if ($request->filled('branch_id')) {
            $branchName = Branch::where('business_id', $request->user()->business_id)
                ->find((int) $request->query('branch_id'))?->name;
        } elseif ($request->user()->branch_id) {
            $branchName = Branch::find($request->user()->branch_id)?->name;
        }

        $meta = $exporter->meta($business, $start, $end, $branchName);

        if ($format === 'pdf') {
            return $exporter->pdf($export, $business, $meta);
        }

        return $exporter->csv($export, $meta);
    }
}
