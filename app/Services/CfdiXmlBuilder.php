<?php

namespace App\Services;

use App\Exceptions\BusinessRuleException;
use App\Models\Sale;
use DOMDocument;
use DOMElement;

/**
 * Genera el XML de un CFDI 4.0 de tipo Ingreso a partir de una venta confirmada.
 *
 * Es una "pre-factura": el XML sigue la estructura del Anexo 20, pero NO lleva
 * sello digital ni timbre fiscal. Para timbrarlo se enviaría a un PAC con el
 * CSD del emisor.
 */
class CfdiXmlBuilder
{
    private const NS = 'http://www.sat.gob.mx/cfd/4';

    private DOMDocument $doc;

    public function build(Sale $sale): string
    {
        if ($sale->folio === null) {
            throw new BusinessRuleException('Solo se puede generar el XML de ventas confirmadas.');
        }

        $sale->loadMissing('items.product', 'customer');
        $emisor = config('minierp.emisor');
        $customer = $sale->customer;

        $this->doc = new DOMDocument('1.0', 'UTF-8');
        $this->doc->formatOutput = true;

        [$serie, $folio] = explode('-', $sale->folio, 2) + [1 => $sale->folio];

        $comprobante = $this->el('Comprobante', [
            'Version' => '4.0',
            'Serie' => $serie,
            'Folio' => $folio,
            'Fecha' => ($sale->confirmed_at ?? $sale->issued_at)->format('Y-m-d\TH:i:s'),
            'FormaPago' => $sale->payment_method === 'PPD' ? '99' : $sale->payment_form,
            'SubTotal' => $this->amount($sale->subtotal),
            'Moneda' => 'MXN',
            'Total' => $this->amount($sale->total),
            'TipoDeComprobante' => 'I',
            'Exportacion' => '01',
            'MetodoPago' => $sale->payment_method,
            'LugarExpedicion' => $emisor['lugar_expedicion'],
        ]);
        $comprobante->setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:xsi', 'http://www.w3.org/2001/XMLSchema-instance');
        $comprobante->setAttributeNS(
            'http://www.w3.org/2001/XMLSchema-instance',
            'xsi:schemaLocation',
            self::NS.' http://www.sat.gob.mx/sitio_internet/cfd/4/cfdv40.xsd'
        );
        $this->doc->appendChild($comprobante);
        $this->doc->insertBefore($this->doc->createComment(' Pre-factura generada por MiniERP: sin sello ni timbre fiscal '), $comprobante);

        $comprobante->appendChild($this->el('Emisor', [
            'Rfc' => $emisor['rfc'],
            'Nombre' => $emisor['nombre'],
            'RegimenFiscal' => $emisor['regimen_fiscal'],
        ]));

        $comprobante->appendChild($this->el('Receptor', [
            'Rfc' => $customer->rfc,
            'Nombre' => mb_strtoupper($customer->name),
            'DomicilioFiscalReceptor' => $customer->zip_code,
            'RegimenFiscalReceptor' => $customer->tax_regime,
            'UsoCFDI' => $customer->cfdi_use,
        ]));

        $conceptos = $this->el('Conceptos');
        $traslados = [];

        foreach ($sale->items as $item) {
            $rate = number_format((float) $item->tax_rate, 6, '.', '');

            $concepto = $this->el('Concepto', [
                'ClaveProdServ' => $item->product->sat_product_key,
                'NoIdentificacion' => $item->product->sku,
                'Cantidad' => (string) $item->quantity,
                'ClaveUnidad' => $item->product->sat_unit_key,
                'Unidad' => config('sat.unidades.'.$item->product->sat_unit_key, 'Pieza'),
                'Descripcion' => $item->description,
                'ValorUnitario' => $this->amount($item->unit_price),
                'Importe' => $this->amount($item->subtotal),
                'ObjetoImp' => '02',
            ]);

            $impuestos = $this->el('Impuestos');
            $trasladosConcepto = $this->el('Traslados');
            $trasladosConcepto->appendChild($this->el('Traslado', [
                'Base' => $this->amount($item->subtotal),
                'Impuesto' => '002',
                'TipoFactor' => 'Tasa',
                'TasaOCuota' => $rate,
                'Importe' => $this->amount($item->tax),
            ]));
            $impuestos->appendChild($trasladosConcepto);
            $concepto->appendChild($impuestos);
            $conceptos->appendChild($concepto);

            $traslados[$rate]['base'] = ($traslados[$rate]['base'] ?? 0) + (float) $item->subtotal;
            $traslados[$rate]['importe'] = ($traslados[$rate]['importe'] ?? 0) + (float) $item->tax;
        }

        $comprobante->appendChild($conceptos);

        $impuestos = $this->el('Impuestos', ['TotalImpuestosTrasladados' => $this->amount($sale->tax)]);
        $trasladosNode = $this->el('Traslados');

        foreach ($traslados as $rate => $t) {
            $trasladosNode->appendChild($this->el('Traslado', [
                'Base' => $this->amount($t['base']),
                'Impuesto' => '002',
                'TipoFactor' => 'Tasa',
                'TasaOCuota' => $rate,
                'Importe' => $this->amount($t['importe']),
            ]));
        }

        $impuestos->appendChild($trasladosNode);
        $comprobante->appendChild($impuestos);

        return $this->doc->saveXML();
    }

    private function el(string $name, array $attributes = []): DOMElement
    {
        $element = $this->doc->createElementNS(self::NS, 'cfdi:'.$name);

        foreach ($attributes as $key => $value) {
            $element->setAttribute($key, (string) $value);
        }

        return $element;
    }

    private function amount(float|string $value): string
    {
        return number_format((float) $value, 2, '.', '');
    }
}
