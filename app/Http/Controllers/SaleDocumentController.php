<?php

namespace App\Http\Controllers;

use App\Enums\SaleStatus;
use App\Models\Sale;
use App\Services\CfdiXmlBuilder;
use Barryvdh\DomPDF\Facade\Pdf;

class SaleDocumentController extends Controller
{
    public function pdf(Sale $sale)
    {
        abort_unless($sale->status === SaleStatus::Confirmada, 404);

        $sale->load(['customer', 'items.product', 'payments']);

        return Pdf::loadView('documents.sale-pdf', [
            'sale' => $sale,
            'emisor' => config('minierp.emisor'),
        ])->stream($sale->folio.'.pdf');
    }

    public function xml(Sale $sale, CfdiXmlBuilder $builder)
    {
        abort_unless($sale->status === SaleStatus::Confirmada, 404);

        return response($builder->build($sale), 200, [
            'Content-Type' => 'application/xml; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$sale->folio.'.xml"',
        ]);
    }
}
