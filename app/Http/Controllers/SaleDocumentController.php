<?php

namespace App\Http\Controllers;

use App\Enums\SaleStatus;
use App\Models\Payment;
use App\Models\Sale;
use App\Services\CfdiXmlBuilder;
use App\Services\PaymentComplementBuilder;
use Barryvdh\DomPDF\Facade\Pdf;

class SaleDocumentController extends Controller
{
    /** Cotización si es borrador, pre-factura si está confirmada. */
    public function pdf(Sale $sale)
    {
        abort_if($sale->status === SaleStatus::Cancelada, 404);

        $sale->load(['customer', 'items.product', 'payments']);
        $name = $sale->isDraft() ? 'COT-'.str_pad((string) $sale->id, 6, '0', STR_PAD_LEFT) : $sale->folio;

        return Pdf::loadView('documents.sale-pdf', [
            'sale' => $sale,
            'emisor' => config('minierp.emisor'),
        ])->stream($name.'.pdf');
    }

    public function xml(Sale $sale, CfdiXmlBuilder $builder)
    {
        abort_unless($sale->status === SaleStatus::Confirmada, 404);

        return $this->xmlResponse($builder->build($sale), $sale->folio.'.xml');
    }

    public function paymentComplement(Sale $sale, Payment $payment, PaymentComplementBuilder $builder)
    {
        abort_unless($payment->sale_id === $sale->id && $sale->payment_method === 'PPD', 404);

        return $this->xmlResponse($builder->build($payment), 'REP-'.$sale->folio.'-'.$payment->id.'.xml');
    }

    private function xmlResponse(string $xml, string $filename)
    {
        return response($xml, 200, [
            'Content-Type' => 'application/xml; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
        ]);
    }
}
