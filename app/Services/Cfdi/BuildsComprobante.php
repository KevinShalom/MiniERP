<?php

namespace App\Services\Cfdi;

use App\Models\Customer;
use App\Services\CfdiXmlBuilder;
use DateTimeInterface;
use DOMDocument;
use DOMElement;

/**
 * Piezas comunes de un CFDI 4.0 (raíz, emisor, receptor, conceptos con IVA y sello),
 * compartidas por la factura de venta (tipo I) y la nota de crédito (tipo E).
 */
trait BuildsComprobante
{
    protected DOMDocument $doc;

    /** @param  array<string, string>  $attributes */
    protected function startComprobante(array $attributes): DOMElement
    {
        $this->doc = new DOMDocument('1.0', 'UTF-8');
        $this->doc->formatOutput = true;

        $comprobante = $this->el('Comprobante', ['Version' => '4.0'] + $attributes + [
            'Moneda' => 'MXN',
            'Exportacion' => '01',
            'LugarExpedicion' => config('minierp.emisor.lugar_expedicion'),
        ]);
        $comprobante->setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:xsi', 'http://www.w3.org/2001/XMLSchema-instance');
        $comprobante->setAttributeNS(
            'http://www.w3.org/2001/XMLSchema-instance',
            'xsi:schemaLocation',
            'http://www.sat.gob.mx/cfd/4 http://www.sat.gob.mx/sitio_internet/cfd/4/cfdv40.xsd'
        );
        $this->doc->appendChild($comprobante);

        return $comprobante;
    }

    /** Emisor y receptor. A público en general el SAT exige InformacionGlobal antes del emisor. */
    protected function appendParties(DOMElement $comprobante, Customer $customer, DateTimeInterface $date, ?string $uso = null): void
    {
        $emisor = config('minierp.emisor');
        $isPublic = $customer->rfc === Customer::RFC_PUBLICO_GENERAL;

        if ($isPublic) {
            // Es el primer nodo del comprobante, antes incluso de CfdiRelacionados.
            $comprobante->insertBefore($this->el('InformacionGlobal', [
                'Periodicidad' => '01',
                'Meses' => $date->format('m'),
                'Año' => $date->format('Y'),
            ]), $comprobante->firstChild);
        }

        $comprobante->appendChild($this->el('Emisor', [
            'Rfc' => $emisor['rfc'],
            'Nombre' => $emisor['nombre'],
            'RegimenFiscal' => $emisor['regimen_fiscal'],
        ]));

        $comprobante->appendChild($this->el('Receptor', [
            'Rfc' => $customer->rfc,
            'Nombre' => $isPublic ? 'PUBLICO EN GENERAL' : CfdiXmlBuilder::fiscalName($customer->name),
            'DomicilioFiscalReceptor' => $isPublic ? $emisor['lugar_expedicion'] : $customer->zip_code,
            'RegimenFiscalReceptor' => $isPublic ? '616' : $customer->tax_regime,
            'UsoCFDI' => $isPublic ? 'S01' : ($uso ?? $customer->cfdi_use),
        ]));
    }

    /**
     * Conceptos con su IVA trasladado y el resumen de impuestos del comprobante.
     *
     * El importe es bruto (cantidad × valor unitario); si hay descuento, la base del IVA es el importe menos el descuento.
     *
     * @param  iterable<array{clave:string, sku:string, cantidad:int, unidad:string, descripcion:string, valor_unitario:float|string, importe:float|string, descuento?:float|string, iva:float|string, tasa:float|string}>  $lines
     */
    protected function appendConceptos(DOMElement $comprobante, iterable $lines, float|string $totalTax): void
    {
        $conceptos = $this->el('Conceptos');
        $traslados = [];

        foreach ($lines as $line) {
            $rate = number_format((float) $line['tasa'], 6, '.', '');
            $descuento = (float) ($line['descuento'] ?? 0);
            $base = round((float) $line['importe'] - $descuento, 2);

            $concepto = $this->el('Concepto', [
                'ClaveProdServ' => $line['clave'],
                'NoIdentificacion' => $line['sku'],
                'Cantidad' => (string) $line['cantidad'],
                'ClaveUnidad' => $line['unidad'],
                'Unidad' => config('sat.unidades.'.$line['unidad'], 'Pieza'),
                'Descripcion' => $line['descripcion'],
                'ValorUnitario' => $this->amount($line['valor_unitario']),
                'Importe' => $this->amount($line['importe']),
            ] + ($descuento > 0 ? ['Descuento' => $this->amount($descuento)] : []) + [
                'ObjetoImp' => '02',
            ]);

            $impuestos = $this->el('Impuestos');
            $trasladosConcepto = $this->el('Traslados');
            $trasladosConcepto->appendChild($this->el('Traslado', [
                'Base' => $this->amount($base),
                'Impuesto' => '002',
                'TipoFactor' => 'Tasa',
                'TasaOCuota' => $rate,
                'Importe' => $this->amount($line['iva']),
            ]));
            $impuestos->appendChild($trasladosConcepto);
            $concepto->appendChild($impuestos);
            $conceptos->appendChild($concepto);

            $traslados[$rate]['base'] = ($traslados[$rate]['base'] ?? 0) + $base;
            $traslados[$rate]['importe'] = ($traslados[$rate]['importe'] ?? 0) + (float) $line['iva'];
        }

        $comprobante->appendChild($conceptos);

        $impuestos = $this->el('Impuestos', ['TotalImpuestosTrasladados' => $this->amount($totalTax)]);
        $trasladosNode = $this->el('Traslados');

        foreach ($traslados as $rate => $t) {
            $trasladosNode->appendChild($this->el('Traslado', [
                'Base' => $this->amount($t['base']),
                'Impuesto' => '002',
                'TipoFactor' => 'Tasa',
                'TasaOCuota' => (string) $rate,
                'Importe' => $this->amount($t['importe']),
            ]));
        }

        $impuestos->appendChild($trasladosNode);
        $comprobante->appendChild($impuestos);
    }

    /** Sella el comprobante si el servidor tiene XSL y OpenSSL; si no, lo marca como no sellado. */
    protected function finish(DOMElement $comprobante): string
    {
        if (CfdiSealer::isAvailable()) {
            app(CfdiSealer::class)->seal($this->doc);
            $note = ' Generado por MiniERP: sellado con CSD, sin timbre fiscal (falta PAC) ';
        } else {
            $note = ' Generado por MiniERP: sin sello (el servidor no tiene la extensión XSL de PHP) ';
        }

        $this->doc->insertBefore($this->doc->createComment($note), $comprobante);

        return (string) $this->doc->saveXML();
    }

    /** @param  array<string, string|int|float>  $attributes */
    protected function el(string $name, array $attributes = []): DOMElement
    {
        $element = $this->doc->createElementNS('http://www.sat.gob.mx/cfd/4', 'cfdi:'.$name);

        foreach ($attributes as $key => $value) {
            $element->setAttribute($key, (string) $value);
        }

        return $element;
    }

    protected function amount(float|string $value): string
    {
        return number_format((float) $value, 2, '.', '');
    }
}
