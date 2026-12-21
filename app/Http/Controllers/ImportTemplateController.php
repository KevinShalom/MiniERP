<?php

namespace App\Http\Controllers;

use App\Exports\ReportExport;
use App\Services\Import\ImportService;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;

/** Plantilla de Excel con los encabezados y dos filas de ejemplo. */
class ImportTemplateController extends Controller
{
    public function __invoke(Request $request, string $type, ImportService $imports)
    {
        abort_unless(isset(ImportService::TYPES[$type]), 404);
        abort_unless($request->user()->can(ImportService::TYPES[$type]['permission']), 403);

        return Excel::download(
            new ReportExport('Plantilla '.ImportService::TYPES[$type]['label'], $imports->headings($type), $imports->template($type)),
            "plantilla-{$type}.xlsx"
        );
    }
}
