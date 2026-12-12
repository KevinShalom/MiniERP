<?php

namespace App\Http\Controllers;

use App\Enums\PurchaseStatus;
use App\Models\PurchaseOrder;
use Barryvdh\DomPDF\Facade\Pdf;

class PurchaseDocumentController extends Controller
{
    public function pdf(PurchaseOrder $order)
    {
        abort_if(in_array($order->status, [PurchaseStatus::Borrador, PurchaseStatus::Cancelada], true), 404);

        return Pdf::loadView('documents.purchase-pdf', [
            'order' => $order->load(['supplier', 'items.product', 'user']),
            'emisor' => config('minierp.emisor'),
        ])->stream($order->folio.'.pdf');
    }
}
