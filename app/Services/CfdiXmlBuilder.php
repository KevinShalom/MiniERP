<?php

namespace App\Services;

use App\Exceptions\BusinessRuleException;
use App\Models\Sale;
use App\Services\Cfdi\BuildsComprobante;

/**
 * Genera el XML de un CFDI 4.0 de tipo Ingreso a partir de una venta confirmada.
 *
 * El XML sigue el Anexo 20, se valida contra el XSD oficial y se sella con el CSD
 * configurado (por defecto el CSD de pruebas del SAT). Lo único que falta para que
 * tenga validez fiscal es el timbre: enviarlo a un PAC, que lo valida y le asigna el UUID.
 */
class CfdiXmlBuilder
{
    use BuildsComprobante;

    public function build(Sale $sale): string
    {
        if ($sale->folio === null) {
            throw new BusinessRuleException('Solo se puede generar el XML de ventas confirmadas.');
        }

        $sale->loadMissing('items.product', 'customer');
        [$serie, $folio] = explode('-', $sale->folio, 2) + [1 => $sale->folio];
        $fecha = $sale->confirmed_at ?? $sale->issued_at;

        $comprobante = $this->startComprobante([
            'Serie' => $serie,
            'Folio' => $folio,
            'Fecha' => $fecha->format('Y-m-d\TH:i:s'),
            'FormaPago' => $sale->payment_method === 'PPD' ? '99' : $sale->payment_form,
            // SubTotal es la suma de importes antes de descuentos; el descuento va aparte.
            'SubTotal' => $this->amount((float) $sale->subtotal + (float) $sale->discount),
        ] + ((float) $sale->discount > 0 ? ['Descuento' => $this->amount($sale->discount)] : []) + [
            'Moneda' => 'MXN',
            'Total' => $this->amount($sale->total),
            'TipoDeComprobante' => 'I',
            'Exportacion' => '01',
            'MetodoPago' => $sale->payment_method,
        ]);

        $this->appendParties($comprobante, $sale->customer, $fecha);
        $this->appendConceptos($comprobante, $sale->items->map(fn ($item) => [
            'clave' => $item->product->sat_product_key,
            'sku' => $item->product->sku,
            'cantidad' => $item->quantity,
            'unidad' => $item->product->sat_unit_key,
            'descripcion' => $item->description,
            'valor_unitario' => $item->unit_price,
            'importe' => round((float) $item->subtotal + (float) $item->discount, 2),
            'descuento' => $item->discount,
            'iva' => $item->tax,
            'tasa' => $item->tax_rate,
        ]), $sale->tax);

        return $this->finish($comprobante);
    }

    /**
     * En CFDI 4.0 el nombre del receptor va tal como aparece en su Constancia de Situación
     * Fiscal, en mayúsculas y sin el régimen societario (SA DE CV, SC, AC...).
     */
    public static function fiscalName(string $name): string
    {
        $upper = mb_strtoupper(trim($name));

        return trim((string) preg_replace('/\s+(S\.?\s?A\.?\s?P\.?\s?I\.?\s+DE\s+C\.?\s?V\.?|S\.?\s?A\.?\s+DE\s+C\.?\s?V\.?|S\.?\s?DE\s+R\.?\s?L\.?(\s+DE\s+C\.?\s?V\.?)?|S\.?\s?C\.?|A\.?\s?C\.?)$/u', '', $upper));
    }
}
