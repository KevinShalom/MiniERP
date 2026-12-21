<?php

namespace App\Services;

use App\Models\CreditNote;
use App\Services\Cfdi\BuildsComprobante;

/**
 * CFDI 4.0 de tipo Egreso (nota de crédito) por devolución de mercancía.
 *
 * Se relaciona con la factura original mediante CfdiRelacionados con
 * TipoRelacion 01 (nota de crédito de los documentos relacionados), siempre es
 * PUE y lleva los mismos productos devueltos con su IVA. Como la factura, se valida
 * contra el XSD del SAT y se sella con el CSD; el timbre requeriría un PAC.
 */
class CreditNoteXmlBuilder
{
    use BuildsComprobante;

    /** Uso de CFDI del SAT para devoluciones, descuentos o bonificaciones. */
    public const USO_DEVOLUCIONES = 'G02';

    /** Forma de pago cuando el importe se compensa contra el saldo de la factura. */
    public const FORMA_COMPENSACION = '17';

    public function build(CreditNote $note): string
    {
        $note->loadMissing('items.product', 'customer', 'sale');
        [$serie, $folio] = explode('-', $note->folio, 2) + [1 => $note->folio];

        $comprobante = $this->startComprobante([
            'Serie' => $serie,
            'Folio' => $folio,
            'Fecha' => $note->issued_at->format('Y-m-d\TH:i:s'),
            // Si se reembolsó dinero se usa esa forma; si solo bajó el saldo, es compensación.
            'FormaPago' => (float) $note->refunded_total > 0 ? (string) $note->refund_form : self::FORMA_COMPENSACION,
            'SubTotal' => $this->amount((float) $note->subtotal + (float) $note->items->sum('discount')),
        ] + ((float) $note->items->sum('discount') > 0 ? ['Descuento' => $this->amount($note->items->sum('discount'))] : []) + [
            'Moneda' => 'MXN',
            'Total' => $this->amount($note->total),
            'TipoDeComprobante' => 'E',
            'Exportacion' => '01',
            'MetodoPago' => 'PUE',
        ]);

        $relacionados = $this->el('CfdiRelacionados', ['TipoRelacion' => '01']);
        $relacionados->appendChild($this->el('CfdiRelacionado', ['UUID' => mb_strtoupper((string) $note->sale->uuid)]));
        $comprobante->appendChild($relacionados);

        $this->appendParties($comprobante, $note->customer, $note->issued_at, self::USO_DEVOLUCIONES);
        $this->appendConceptos($comprobante, $note->items->map(fn ($item) => [
            'clave' => $item->product->sat_product_key,
            'sku' => $item->product->sku,
            'cantidad' => $item->quantity,
            'unidad' => $item->product->sat_unit_key,
            'descripcion' => 'Devolución: '.$item->description,
            'valor_unitario' => $item->unit_price,
            'importe' => round((float) $item->subtotal + (float) $item->discount, 2),
            'descuento' => $item->discount,
            'iva' => $item->tax,
            'tasa' => $item->tax_rate,
        ]), $note->tax);

        return $this->finish($comprobante);
    }
}
